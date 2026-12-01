<?php
/**
 * Logika inti peminjaman: ketersediaan, pengajuan, persetujuan, serah terima, pengembalian.
 *
 * Aturan ketersediaan satu alat untuk rentang [from, to):
 *  - alat berstatus 'maintenance'                         -> tidak tersedia
 *  - ada peminjaman 'approved'/'borrowed' yang jadwalnya beririsan -> bentrok
 *  - ada peminjaman 'overdue' (alat belum kembali)         -> tidak tersedia
 * Status 'pending' tidak memblokir; bentrok dicek ulang saat guru menyetujui.
 */

/** Ubah status borrowed -> overdue untuk yang lewat batas. Murah, aman dipanggil tiap halaman. */
function sync_overdue(PDO $pdo): void
{
    $pdo->exec("UPDATE borrowings SET status = 'overdue' WHERE status = 'borrowed' AND return_date < NOW()");
}

/**
 * Cek ketersediaan sekumpulan alat pada rentang waktu.
 * Mengembalikan daftar alat yang TIDAK tersedia: [['id'=>, 'name'=>, 'reason'=>'maintenance'|'booked'|'overdue'], ...]
 *
 * @param int[] $equipmentIds
 */
function unavailable_equipment(PDO $pdo, array $equipmentIds, string $from, string $to, ?int $excludeBorrowingId = null): array
{
    $equipmentIds = array_values(array_unique(array_map('intval', $equipmentIds)));
    if (!$equipmentIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($equipmentIds), '?'));
    $result = [];

    // 1) Maintenance
    $stmt = $pdo->prepare("SELECT id, name FROM equipments WHERE id IN ($in) AND status = 'maintenance'");
    $stmt->execute($equipmentIds);
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => $row['name'], 'reason' => 'maintenance'];
    }

    // 2) Jadwal bentrok / overdue
    $sql = "
        SELECT DISTINCT e.id, e.name, b.status
        FROM borrowing_details bd
        JOIN borrowings b ON b.id = bd.borrowing_id
        JOIN equipments e ON e.id = bd.equipment_id
        WHERE bd.equipment_id IN ($in)
          AND (
                (b.status IN ('approved','borrowed') AND b.borrow_date < ? AND b.return_date > ?)
                OR b.status = 'overdue'
          )";
    $params = array_merge($equipmentIds, [$to, $from]);
    if ($excludeBorrowingId !== null) {
        $sql .= ' AND b.id <> ?';
        $params[] = $excludeBorrowingId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $id = (int) $row['id'];
        if (!isset($result[$id])) {
            $result[$id] = [
                'id' => $id,
                'name' => $row['name'],
                'reason' => $row['status'] === 'overdue' ? 'overdue' : 'booked',
            ];
        }
    }
    return array_values($result);
}

function describe_unavailable(array $list): string
{
    $parts = [];
    foreach ($list as $u) {
        $parts[] = match ($u['reason']) {
            'maintenance' => t("'%s' is under maintenance", $u['name']),
            'overdue'     => t("'%s' has not been returned yet", $u['name']),
            default       => t("'%s' is already booked during that time", $u['name']),
        };
    }
    return implode('; ', $parts) . '.';
}

/**
 * Jadwal mendatang (approved/borrowed/overdue) per alat, untuk ditampilkan di katalog.
 * @return array<int, array<int, array{from:string,to:string,status:string}>>
 */
function upcoming_bookings(PDO $pdo): array
{
    $rows = $pdo->query("
        SELECT bd.equipment_id, b.borrow_date, b.return_date, b.status
        FROM borrowing_details bd
        JOIN borrowings b ON b.id = bd.borrowing_id
        WHERE b.status IN ('approved','borrowed','overdue')
          AND (b.return_date >= NOW() OR b.status = 'overdue')
        ORDER BY b.borrow_date ASC
    ")->fetchAll();

    $map = [];
    foreach ($rows as $r) {
        $map[(int) $r['equipment_id']][] = [
            'from' => $r['borrow_date'], 'to' => $r['return_date'], 'status' => $r['status'],
        ];
    }
    return $map;
}

/**
 * Validasi tanggal pengajuan. Mengembalikan [from, to, error] (string 'Y-m-d H:i:s').
 * @return array{0:?string,1:?string,2:?string}
 */
function validate_borrow_window(?string $fromInput, ?string $toInput): array
{
    $from = parse_local_datetime($fromInput);
    $to   = parse_local_datetime($toInput);
    if (!$from || !$to) {
        return [null, null, 'Please enter a valid pickup and return date & time.'];
    }
    if ($from < new DateTime('-5 minutes')) {
        return [null, null, 'Pickup time cannot be in the past.'];
    }
    if ($to <= $from) {
        return [null, null, 'Return date/time must be after the pickup date/time.'];
    }
    if ($to > (clone $from)->modify('+' . BORROW_MAX_DAYS . ' days')) {
        return [null, null, 'Maximum borrowing duration is ' . BORROW_MAX_DAYS . ' days.']; // diterjemahkan lewat pola kamus
    }
    return [$from->format('Y-m-d H:i:00'), $to->format('Y-m-d H:i:00'), null];
}

/**
 * Buat pengajuan baru (status pending). Kode dibuat dari ID sehingga selalu unik.
 * @param int[] $equipmentIds
 * @return array{0:?string,1:?string} [kode, error]
 */
function create_borrowing(PDO $pdo, int $userId, array $equipmentIds, string $event, string $org, string $from, string $to, ?string $letterPath): array
{
    $equipmentIds = array_values(array_unique(array_filter(array_map('intval', $equipmentIds), fn($i) => $i > 0)));
    if (!$equipmentIds) {
        return [null, 'Please select at least 1 camera or equipment to borrow.'];
    }

    $in = implode(',', array_fill(0, count($equipmentIds), '?'));
    $pdo->beginTransaction();
    try {
        // kunci baris alat agar dua pengajuan bersamaan tidak saling menyalip
        $stmt = $pdo->prepare("SELECT id FROM equipments WHERE id IN ($in) FOR UPDATE");
        $stmt->execute($equipmentIds);
        if (count($stmt->fetchAll()) !== count($equipmentIds)) {
            $pdo->rollBack();
            return [null, 'One or more selected items no longer exist.'];
        }

        $bad = unavailable_equipment($pdo, $equipmentIds, $from, $to);
        if ($bad) {
            $pdo->rollBack();
            return [null, t('Schedule conflict!') . ' ' . describe_unavailable($bad)];
        }

        $tmp = 'TMP-' . bin2hex(random_bytes(6));
        $pdo->prepare("
            INSERT INTO borrowings (borrowing_code, user_id, event_name, organization_name, borrow_date, return_date, permission_letter_url, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ")->execute([$tmp, $userId, $event, $org, $from, $to, $letterPath]);
        $id   = (int) $pdo->lastInsertId();
        $code = 'BRW-' . date('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE borrowings SET borrowing_code = ? WHERE id = ?')->execute([$code, $id]);

        $det = $pdo->prepare('INSERT INTO borrowing_details (borrowing_id, equipment_id) VALUES (?, ?)');
        foreach ($equipmentIds as $eid) {
            $det->execute([$id, $eid]);
        }
        $pdo->commit();
        return [$code, null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_error($e);
        return [null, 'Failed to submit the request. Please try again.'];
    }
}

/** Siswa membatalkan pengajuan miliknya yang masih pending. */
function cancel_borrowing(PDO $pdo, int $borrowingId, int $userId): bool
{
    $stmt = $pdo->prepare("UPDATE borrowings SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'");
    $stmt->execute([$borrowingId, $userId]);
    return $stmt->rowCount() === 1;
}

/** Guru menyetujui. Cek ulang bentrok di dalam transaksi. Mengembalikan pesan error atau null. */
function approve_borrowing(PDO $pdo, int $borrowingId, int $approverId): ?string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM borrowings WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmt->execute([$borrowingId]);
        $loan = $stmt->fetch();
        if (!$loan) {
            $pdo->rollBack();
            return 'This request is no longer pending (it may have been cancelled or already processed).';
        }

        $stmt = $pdo->prepare('SELECT equipment_id FROM borrowing_details WHERE borrowing_id = ?');
        $stmt->execute([$borrowingId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $lock = $pdo->prepare("SELECT id FROM equipments WHERE id IN ($in) FOR UPDATE");
            $lock->execute($ids);
            $lock->fetchAll();
        }

        $bad = unavailable_equipment($pdo, $ids, $loan['borrow_date'], $loan['return_date'], $borrowingId);
        if ($bad) {
            $pdo->rollBack();
            return t('Cannot approve:') . ' ' . describe_unavailable($bad) . ' ' . t('Please reject this request or ask the student to reschedule.');
        }

        $pdo->prepare("
            UPDATE borrowings
            SET status = 'approved', approved_by = ?, approved_at = NOW(), rejection_reason = NULL
            WHERE id = ?
        ")->execute([$approverId, $borrowingId]);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_error($e);
        return 'Failed to approve the request. Please try again.';
    }
}

function reject_borrowing(PDO $pdo, int $borrowingId, int $approverId, string $reason): ?string
{
    $stmt = $pdo->prepare("
        UPDATE borrowings
        SET status = 'rejected', approved_by = ?, approved_at = NOW(), rejection_reason = ?
        WHERE id = ? AND status = 'pending'
    ");
    $stmt->execute([$approverId, $reason, $borrowingId]);
    return $stmt->rowCount() === 1 ? null : 'This request is no longer pending.';
}

/** Admin: serah terima (approved -> borrowed). Semua alat harus benar-benar ada di lab. */
function handover_borrowing(PDO $pdo, int $borrowingId, string $note, bool $cardHeld): ?string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM borrowings WHERE id = ? AND status = 'approved' FOR UPDATE");
        $stmt->execute([$borrowingId]);
        if (!$stmt->fetch()) {
            $pdo->rollBack();
            return 'Only APPROVED requests can be handed over.';
        }

        $stmt = $pdo->prepare("
            SELECT e.id, e.name, e.status FROM borrowing_details bd
            JOIN equipments e ON e.id = bd.equipment_id
            WHERE bd.borrowing_id = ? FOR UPDATE
        ");
        $stmt->execute([$borrowingId]);
        $items = $stmt->fetchAll();
        foreach ($items as $it) {
            if ($it['status'] !== 'available') {
                $pdo->rollBack();
                return t("'%s' is currently %s and cannot be handed over.", $it['name'], strtoupper(t($it['status'])));
            }
        }

        $pdo->prepare("UPDATE borrowings SET status = 'borrowed', guarantor_card_held = ? WHERE id = ?")
            ->execute([$cardHeld ? 1 : 0, $borrowingId]);
        $pdo->prepare('UPDATE borrowing_details SET pickup_checklist = ? WHERE borrowing_id = ?')
            ->execute([$note, $borrowingId]);
        $pdo->prepare("UPDATE equipments SET status = 'borrowed' WHERE id IN (SELECT equipment_id FROM borrowing_details WHERE borrowing_id = ?)")
            ->execute([$borrowingId]);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_error($e);
        return 'Failed to process the handover. Please try again.';
    }
}

/**
 * Admin: pengembalian (borrowed/overdue -> returned) dengan kondisi PER ALAT.
 * @param array<int,string> $conditions detail_id => good|incomplete|damaged
 */
function return_borrowing(PDO $pdo, int $borrowingId, string $note, array $conditions): ?string
{
    $allowed = ['good', 'incomplete', 'damaged'];
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM borrowings WHERE id = ? AND status IN ('borrowed','overdue') FOR UPDATE");
        $stmt->execute([$borrowingId]);
        if (!$stmt->fetch()) {
            $pdo->rollBack();
            return 'Only borrowed or overdue requests can be returned.';
        }

        $stmt = $pdo->prepare('SELECT id, equipment_id FROM borrowing_details WHERE borrowing_id = ?');
        $stmt->execute([$borrowingId]);
        $details = $stmt->fetchAll();

        $updDetail = $pdo->prepare('UPDATE borrowing_details SET return_checklist = ?, return_condition = ? WHERE id = ?');
        $updEquip  = $pdo->prepare('UPDATE equipments SET status = ? WHERE id = ?');
        foreach ($details as $d) {
            $cond = $conditions[$d['id']] ?? 'good';
            if (!in_array($cond, $allowed, true)) {
                $cond = 'good';
            }
            $updDetail->execute([$note, $cond, $d['id']]);
            $updEquip->execute([$cond === 'damaged' ? 'maintenance' : 'available', $d['equipment_id']]);
        }

        $pdo->prepare("UPDATE borrowings SET status = 'returned', actual_return_date = NOW(), guarantor_card_held = 0 WHERE id = ?")
            ->execute([$borrowingId]);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_error($e);
        return 'Failed to process the return. Please try again.';
    }
}
