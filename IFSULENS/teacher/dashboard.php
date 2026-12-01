<?php
require '../config.php';

// Proteksi halaman khusus Teacher / Pembina
$user       = require_role($pdo, ['teacher'], '../');
$teacher_id = (int) $user['id'];

sync_overdue($pdo);

$flash = flash_get();
$msg   = $flash['success'] ?? '';
$error = $flash['error'] ?? '';

// ==========================================
// HANDLER PERSETUJUAN / PENOLAKAN PEMINJAMAN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('dashboard.php');
    $action       = $_POST['action'] ?? '';
    $borrowing_id = (int) ($_POST['borrowing_id'] ?? 0);

    if ($action === 'approve' && $borrowing_id > 0) {
        $err = approve_borrowing($pdo, $borrowing_id, $teacher_id);
        $err ? flash_set('error', $err)
             : flash_set('success', 'Borrowing request APPROVED! Student can now pick up the gear at Multimedia Lab.');
    } elseif ($action === 'reject' && $borrowing_id > 0) {
        $reason = trim($_POST['rejection_reason'] ?? '');
        if ($reason === '') {
            flash_set('error', 'Please provide a reason when rejecting a borrowing request.');
        } elseif (mb_strlen($reason) > 500) {
            flash_set('error', 'The rejection reason is too long (max 500 characters).');
        } else {
            $err = reject_borrowing($pdo, $borrowing_id, $teacher_id, $reason);
            $err ? flash_set('error', $err)
                 : flash_set('success', 'Borrowing request REJECTED and reason sent to student.');
        }
    }
    redirect('dashboard.php');
}

// ==========================================
// QUERY STATISTIK & DAFTAR PENGAJUAN
// ==========================================
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM borrowings WHERE status = 'pending'")->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM borrowings WHERE approved_by = ? AND status IN ('approved', 'borrowed', 'overdue', 'returned')");
$st->execute([$teacher_id]);
$approvedCount = (int) $st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM borrowings WHERE approved_by = ? AND status = 'rejected'");
$st->execute([$teacher_id]);
$rejectedCount = (int) $st->fetchColumn();

// Antrean Pengajuan Pending
$pendingRequests = $pdo->query("
    SELECT b.*, u.full_name, u.identity_number, u.class_or_unit, u.phone_number,
           GROUP_CONCAT(CONCAT(e.item_code, ' - ', e.name) SEPARATOR '|||') AS items_list
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    LEFT JOIN borrowing_details bd ON b.id = bd.borrowing_id
    LEFT JOIN equipments e ON bd.equipment_id = e.id
    WHERE b.status = 'pending'
    GROUP BY b.id
    ORDER BY b.created_at ASC
")->fetchAll();

// Peringatan bentrok untuk tiap pengajuan pending (jadwal / maintenance / belum kembali)
$conflicts = [];
if ($pendingRequests) {
    $ids = array_map(fn($r) => (int) $r['id'], $pendingRequests);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT borrowing_id, equipment_id FROM borrowing_details WHERE borrowing_id IN ($in)");
    $stmt->execute($ids);
    $itemsByLoan = [];
    foreach ($stmt->fetchAll() as $row) {
        $itemsByLoan[(int) $row['borrowing_id']][] = (int) $row['equipment_id'];
    }
    foreach ($pendingRequests as $r) {
        $bad = unavailable_equipment($pdo, $itemsByLoan[(int) $r['id']] ?? [], $r['borrow_date'], $r['return_date'], (int) $r['id']);
        if ($bad) {
            $conflicts[(int) $r['id']] = describe_unavailable($bad);
        }
    }
}

// Riwayat Keputusan (dengan pagination)
$pgHist = paginate((int) $pdo->query("SELECT COUNT(*) FROM borrowings WHERE status <> 'pending'")->fetchColumn(), (int) ($_GET['page'] ?? 1));
$decisionHistory = $pdo->query("
    SELECT b.*, u.full_name, u.identity_number, u.class_or_unit, t.full_name AS approver_name,
           GROUP_CONCAT(CONCAT(e.item_code, ' - ', e.name) SEPARATOR '|||') AS items_list
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    LEFT JOIN users t ON b.approved_by = t.id
    LEFT JOIN borrowing_details bd ON b.id = bd.borrowing_id
    LEFT JOIN equipments e ON bd.equipment_id = e.id
    WHERE b.status <> 'pending'
    GROUP BY b.id
    ORDER BY b.id DESC
    LIMIT {$pgHist['per']} OFFSET {$pgHist['offset']}
")->fetchAll();

$initials = strtoupper(mb_substr($user['full_name'], 0, 2));
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Approval Portal - IFSU Lens</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/teacher-dashboard.css">
    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/dark.css">
</head>
<body>

    <!-- Top Navbar -->
    <header class="top-navbar">
        <div class="nav-left">
            <a href="dashboard.php" class="brand-logo">📷 IFSU <span>Lens</span></a>
            <div class="search-bar">
                <span>🔍</span>
                <input type="text" id="teacherSearch" onkeyup="filterTables()" placeholder="Search student name, class, or event...">
            </div>
        </div>
        <div class="nav-right">
            <div class="nav-user">
                <?= avatar_html($user, '../') ?>
                <span><?= e($user['full_name']) ?></span>
            </div>
            <a href="../settings.php" class="icon-btn gear" title="Settings" aria-label="Settings">⚙️</a>
            <form method="POST" action="../logout.php" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="icon-btn" title="Sign Out" aria-label="Sign out">⏻</button>
            </form>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="sidebar">
        <div>
            <div class="profile-widget">
                <div class="profile-info">
                    <?= avatar_html($user, '../') ?>
                    <div>
                        <h4><?= e($user['full_name']) ?></h4>
                        <small>Teacher / Advisor</small>
                    </div>
                </div>
                <div class="verified-badge">✓</div>
            </div>

            <nav class="menu-list">
                <a href="#topOverview" class="menu-item active">
                    <span>Approval Overview</span>
                    <span>🏠</span>
                </a>
                <a href="#pendingSection" class="menu-item">
                    <span>Pending Requests</span>
                    <?php if ($pendingCount > 0): ?>
                        <span class="count-pill"><?= $pendingCount ?></span>
                    <?php else: ?>
                        <span>⏳</span>
                    <?php endif; ?>
                </a>
                <a href="#historySection" class="menu-item">
                    <span>Decision History</span>
                    <span>📋</span>
                </a>
            </nav>
        </div>

        <div class="info-box">
            <b>🛡️ Verification Checklist:</b>
            1. Check student identity & organization.<br>
            2. Verify the attached permission letter / disposisi.<br>
            3. Once approved, Lab Admin will prepare the gear for handover.
        </div>
    </aside>

    <!-- Main Content (Semua dalam 1 Halaman) -->
    <main class="main-content" id="topOverview">

        <?php if (!empty($msg)): ?><div class="alert-success"><?= e($msg) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert-error"><?= e($error) ?></div><?php endif; ?>

        <div class="page-header">
            <div class="page-title">
                <div class="title-icon">🛡️</div>
                <h2>Teacher Approval Dashboard</h2>
            </div>
        </div>

        <!-- 3 Gradient Cards -->
        <div class="gradient-cards">
            <div class="g-card amber-grad">
                <span>Awaiting My Approval</span>
                <h1><?= $pendingCount ?> Requests</h1>
                <p>Student requests needing review</p>
            </div>
            <div class="g-card teal-grad">
                <span>Approved by Me</span>
                <h1><?= $approvedCount ?> Requests</h1>
                <p>Cleared for Multimedia Lab pickup</p>
            </div>
            <div class="g-card blue-grad">
                <span>Rejected by Me</span>
                <h1><?= $rejectedCount ?> Requests</h1>
                <p>Returned with revision notes</p>
            </div>
        </div>

        <!-- BAGIAN 1: PENDING APPROVAL QUEUE -->
        <div class="white-card" id="pendingSection">
            <div class="card-head">
                <h3>⏳ Pending Student Borrowing Requests (<?= $pendingCount ?>)</h3>
            </div>

            <?php if (count($pendingRequests) === 0): ?>
                <p style="text-align:center; color:var(--text-muted); padding:28px 0;">
                    All caught up! No pending borrowing requests waiting for approval.
                </p>
            <?php else: ?>
                <table class="searchable-table">
                    <thead>
                        <tr>
                            <th>Code & Date</th>
                            <th>Student</th>
                            <th>Event & Organization</th>
                            <th>Requested Gear</th>
                            <th>Borrow Schedule</th>
                            <th>Permission Letter</th>
                            <th>Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRequests as $req): ?>
                            <tr>
                                <td>
                                    <b><?= e($req['borrowing_code']) ?></b><br>
                                    <small style="color:var(--text-muted);"><?= date('d M H:i', strtotime($req['created_at'])) ?></small>
                                </td>
                                <td>
                                    <b><?= e($req['full_name']) ?></b><br>
                                    <small style="color:var(--text-muted);"><?= e($req['identity_number']) ?> • <?= e($req['class_or_unit']) ?></small>
                                </td>
                                <td>
                                    <b><?= e($req['event_name']) ?></b><br>
                                    <small style="color:var(--primary-blue); font-weight:600;"><?= e($req['organization_name']) ?></small>
                                </td>
                                <td><?= items_html($req['items_list']) ?></td>
                                <td>
                                    <small><b>Out:</b> <?= date('d M Y H:i', strtotime($req['borrow_date'])) ?></small><br>
                                    <small><b>In:</b> <?= date('d M Y H:i', strtotime($req['return_date'])) ?></small>
                                    <?php if (isset($conflicts[(int) $req['id']])): ?>
                                        <div class="conflict-note">⚠️ <?= e($conflicts[(int) $req['id']]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($req['permission_letter_url'])): ?>
                                        <a href="../letter.php?code=<?= urlencode($req['borrowing_code']) ?>" target="_blank" rel="noopener" class="btn-letter">📄 View File</a>
                                    <?php else: ?>
                                        <small style="color:var(--text-muted);">No file attached</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-group">
                                        <form method="POST" action="dashboard.php" onsubmit="return confirm('Approve this borrowing request?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="borrowing_id" value="<?= $req['id'] ?>">
                                            <button type="submit" class="btn-approve">✓ Approve</button>
                                        </form>
                                        <button type="button" class="btn-reject" onclick="openRejectModal(<?= $req['id'] ?>, '<?= e($req['borrowing_code']) ?>')">✕ Reject</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- BAGIAN 2: APPROVAL HISTORY (LANGSUNG DI BAWAHNYA) -->
        <div class="white-card" id="historySection">
            <div class="card-head">
                <h3>📋 Approval & Borrowing History</h3>
            </div>

            <?php if (count($decisionHistory) === 0): ?>
                <p style="text-align:center; color:var(--text-muted); padding:28px 0;">
                    No processed borrowing requests yet.
                </p>
            <?php else: ?>
                <table class="searchable-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Student</th>
                            <th>Event</th>
                            <th>Equipment</th>
                            <th>Status</th>
                            <th>Reviewed By & Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($decisionHistory as $hist): ?>
                            <tr>
                                <td><b><?= e($hist['borrowing_code']) ?></b></td>
                                <td>
                                    <b><?= e($hist['full_name']) ?></b><br>
                                    <small style="color:var(--text-muted);"><?= e($hist['class_or_unit']) ?></small>
                                </td>
                                <td><?= e($hist['event_name']) ?></td>
                                <td><?= items_html($hist['items_list']) ?></td>
                                <td><span class="badge badge-<?= e($hist['status']) ?>"><?= e(strtoupper($hist['status'])) ?></span></td>
                                <td>
                                    <small><b>By:</b> <?= e($hist['approver_name'] ?? '-') ?></small><br>
                                    <?php if ($hist['status'] === 'rejected'): ?>
                                        <small style="color:#DC2626;">Reason: <?= e($hist['rejection_reason']) ?></small>
                                    <?php elseif ($hist['status'] === 'cancelled'): ?>
                                        <small style="color:var(--text-muted);">Cancelled by student</small>
                                    <?php else: ?>
                                        <small style="color:var(--text-muted);">Approved & verified</small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?= pagination_html($pgHist) ?>
            <?php endif; ?>
        </div>

    </main>

    <!-- Modal Reject Reason -->
    <div id="rejectModal" class="modal">
        <div class="modal-box">
            <h3>✕ Reject Request (<span id="rejCode"></span>)</h3>
            <form method="POST" action="dashboard.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="borrowing_id" id="rejId">
                <div class="form-group">
                    <label>Reason for Rejection *</label>
                    <textarea name="rejection_reason" rows="3" maxlength="500" placeholder="e.g. Surat disposisi belum ditandatangani pembina OSIS / jadwal bentrok dengan acara sekolah." required></textarea>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeModals()">Cancel</button>
                    <button type="submit" class="btn-reject" style="background:#DC2626; color:#fff; padding:10px 16px;">Confirm Reject</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/teacher-dashboard.js" defer></script>
</body>
</html>