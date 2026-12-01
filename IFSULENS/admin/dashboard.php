<?php
require '../config.php';

// Proteksi halaman khusus Admin (data user dibaca ulang dari database)
$user = require_role($pdo, ['admin'], '../');

sync_overdue($pdo);

$flash     = flash_get();
$msg       = $flash['success'] ?? '';
$error     = $flash['error'] ?? '';
$activeTab = in_array($_GET['tab'] ?? '', ['dashboard', 'inventory', 'users'], true) ? $_GET['tab'] : 'dashboard';

/** Validasi input alat. Mengembalikan [data|null, error|null]. */
function validate_gear_input(PDO $pdo): array
{
    $d = [
        'category_id' => (int) ($_POST['category_id'] ?? 0),
        'item_code'   => strtoupper(trim((string) ($_POST['item_code'] ?? ''))),
        'name'        => trim((string) ($_POST['name'] ?? '')),
        'brand'       => trim((string) ($_POST['brand'] ?? '')),
        'serial'      => trim((string) ($_POST['serial_number'] ?? '')),
        'accessories' => trim((string) ($_POST['included_accessories'] ?? '')),
    ];
    $c = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = ?');
    $c->execute([$d['category_id']]);
    if (!(int) $c->fetchColumn()) {
        return [null, 'Please choose a valid category.'];
    }
    if (!preg_match('/^[A-Z0-9._-]{2,30}$/', $d['item_code'])) {
        return [null, 'Asset code must be 2-30 characters: letters, numbers, dot, dash or underscore.'];
    }
    if ($d['name'] === '' || mb_strlen($d['name']) > 100) {
        return [null, 'Equipment name is required (max 100 characters).'];
    }
    if (mb_strlen($d['brand']) > 50 || mb_strlen($d['serial']) > 100) {
        return [null, 'Brand (max 50) or serial number (max 100) is too long.'];
    }
    if ($d['accessories'] === '' || mb_strlen($d['accessories']) > 2000) {
        return [null, 'Included accessories are required (max 2000 characters).'];
    }
    return [$d, null];
}

// ==========================================
// HANDLER SEMUA FORM POST (semua aksi mengubah data wajib POST + CSRF)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tabFor = [
        'handover' => 'dashboard', 'return' => 'dashboard',
        'add_gear' => 'inventory', 'edit_gear' => 'inventory', 'toggle_gear' => 'inventory', 'delete_gear' => 'inventory',
        'add_user' => 'users', 'toggle_user' => 'users', 'reset_password' => 'users',
    ];
    $backTo = 'dashboard.php?tab=' . ($tabFor[$action] ?? 'dashboard');
    csrf_require($backTo);

    try {
        switch ($action) {

            // 1. Serah terima (Approved -> Borrowed)
            case 'handover':
                $note = trim((string) ($_POST['pickup_checklist'] ?? ''));
                if ($note === '') { $note = 'All accessories checked & complete.'; }
                $err = handover_borrowing($pdo, (int) ($_POST['borrowing_id'] ?? 0), mb_substr($note, 0, 1000), isset($_POST['guarantor_card_held']));
                $err ? flash_set('error', $err) : flash_set('success', 'Equipment handed over successfully! Status is now BORROWED.');
                break;

            // 2. Pengembalian (Borrowed/Overdue -> Returned), kondisi per alat
            case 'return':
                $note = trim((string) ($_POST['return_checklist'] ?? ''));
                if ($note === '') { $note = 'Returned in complete condition.'; }
                $conds = [];
                foreach ((array) ($_POST['condition'] ?? []) as $detailId => $cond) {
                    $conds[(int) $detailId] = (string) $cond;
                }
                $err = return_borrowing($pdo, (int) ($_POST['borrowing_id'] ?? 0), mb_substr($note, 0, 1000), $conds);
                $err ? flash_set('error', $err) : flash_set('success', 'Return processed! Student ID card returned and gear status updated.');
                break;

            // 3. Tambah alat
            case 'add_gear':
                [$g, $err] = validate_gear_input($pdo);
                $photo = null;
                if (!$err) {
                    [$photo, $err] = save_upload($_FILES['image'] ?? [], ['image/jpeg', 'image/png', 'image/webp'], PHOTO_MAX_BYTES, 'equipment', 'cam');
                }
                if (!$err) {
                    try {
                        $pdo->prepare("
                            INSERT INTO equipments (category_id, item_code, name, brand, serial_number, included_accessories, image_url, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'available')
                        ")->execute([$g['category_id'], $g['item_code'], $g['name'], $g['brand'], $g['serial'], $g['accessories'], $photo]);
                        flash_set('success', "New camera/equipment ({$g['item_code']}) added successfully!");
                    } catch (PDOException $e) {
                        delete_upload($photo);
                        if ($e->getCode() !== '23000') { throw $e; }
                        flash_set('error', 'Failed to add equipment: that asset code already exists.');
                    }
                } else {
                    flash_set('error', $err);
                }
                break;

            // 4. Edit alat
            case 'edit_gear':
                $editId = (int) ($_POST['edit_id'] ?? 0);
                [$g, $err] = validate_gear_input($pdo);
                $old = $pdo->prepare('SELECT image_url FROM equipments WHERE id = ?');
                $old->execute([$editId]);
                $oldRow = $old->fetch();
                if (!$err && !$oldRow) { $err = 'Equipment not found.'; }
                $photo = $oldRow['image_url'] ?? null;
                $newPhoto = null;
                if (!$err) {
                    [$newPhoto, $err] = save_upload($_FILES['image'] ?? [], ['image/jpeg', 'image/png', 'image/webp'], PHOTO_MAX_BYTES, 'equipment', 'cam');
                }
                if (!$err) {
                    try {
                        $pdo->prepare("
                            UPDATE equipments
                            SET category_id = ?, item_code = ?, name = ?, brand = ?, serial_number = ?, included_accessories = ?, image_url = ?
                            WHERE id = ?
                        ")->execute([$g['category_id'], $g['item_code'], $g['name'], $g['brand'], $g['serial'], $g['accessories'], $newPhoto ?? $photo, $editId]);
                        if ($newPhoto) { delete_upload($photo); }
                        flash_set('success', "Equipment ({$g['item_code']}) updated successfully!");
                    } catch (PDOException $e) {
                        delete_upload($newPhoto);
                        if ($e->getCode() !== '23000') { throw $e; }
                        flash_set('error', 'Failed to update equipment: that asset code already exists.');
                    }
                } else {
                    flash_set('error', $err);
                }
                break;

            // 5. Available <-> Maintenance
            case 'toggle_gear':
                $stmt = $pdo->prepare("
                    UPDATE equipments
                    SET status = IF(status = 'available', 'maintenance', 'available')
                    WHERE id = ? AND status IN ('available', 'maintenance')
                ");
                $stmt->execute([(int) ($_POST['gear_id'] ?? 0)]);
                $stmt->rowCount() ? flash_set('success', 'Equipment status updated.')
                                  : flash_set('error', 'Equipment that is currently on loan cannot be changed.');
                break;

            // 6. Hapus alat
            case 'delete_gear':
                $gid = (int) ($_POST['gear_id'] ?? 0);
                $photoStmt = $pdo->prepare("SELECT image_url FROM equipments WHERE id = ? AND status <> 'borrowed'");
                $photoStmt->execute([$gid]);
                $row = $photoStmt->fetch();
                if (!$row) {
                    flash_set('error', 'Equipment not found or currently on loan.');
                    break;
                }
                try {
                    $pdo->prepare("DELETE FROM equipments WHERE id = ? AND status <> 'borrowed'")->execute([$gid]);
                    delete_upload($row['image_url']);
                    flash_set('success', 'Equipment deleted successfully.');
                } catch (PDOException $e) {
                    if ($e->getCode() !== '23000') { throw $e; }
                    flash_set('error', 'Cannot delete equipment with borrowing history. Set it to Maintenance instead.');
                }
                break;

            // 7. Tambah akun
            case 'add_user':
                $role = (string) ($_POST['role'] ?? '');
                $full = trim((string) ($_POST['full_name'] ?? ''));
                $nid  = trim((string) ($_POST['identity_number'] ?? ''));
                $unit = trim((string) ($_POST['class_or_unit'] ?? ''));
                $tel  = preg_replace('/[\s\-]/', '', (string) ($_POST['phone_number'] ?? ''));
                $pass = (string) ($_POST['password'] ?? '');
                if (!in_array($role, ['student', 'teacher', 'admin'], true)) {
                    flash_set('error', 'Invalid role.');
                } elseif ($full === '' || $nid === '' || $pass === '') {
                    flash_set('error', 'Full name, NIS/NIP, and password are required.');
                } elseif (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $nid)) {
                    flash_set('error', 'NIS/NIP must be 3-30 characters (letters, numbers, dot, dash or underscore).');
                } elseif (mb_strlen($full) > 100 || mb_strlen($unit) > 50) {
                    flash_set('error', 'Name (max 100) or class/unit (max 50) is too long.');
                } elseif ($tel !== '' && !preg_match('/^(\+62|62|0)8[0-9]{7,12}$/', $tel)) {
                    flash_set('error', 'Please enter a valid Indonesian WhatsApp number.');
                } elseif (strlen($pass) < MIN_PASSWORD_LENGTH) {
                    flash_set('error', 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.');
                } else {
                    try {
                        $pdo->prepare("
                            INSERT INTO users (full_name, identity_number, password, role, class_or_unit, phone_number)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ")->execute([$full, $nid, password_hash($pass, PASSWORD_DEFAULT), $role, $unit, $tel]);
                        flash_set('success', "New " . strtoupper($role) . " account ($full) created successfully!");
                    } catch (PDOException $e) {
                        if ($e->getCode() !== '23000') { throw $e; }
                        flash_set('error', 'Failed to create account: NIS/NIP is already registered.');
                    }
                }
                break;

            // 8. Aktif/nonaktifkan akun (riwayat peminjaman tetap tersimpan)
            case 'toggle_user':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $t = $pdo->prepare('SELECT id, role, is_active FROM users WHERE id = ?');
                $t->execute([$uid]);
                $target = $t->fetch();
                if (!$target) {
                    flash_set('error', 'User not found.');
                } elseif ($uid === (int) $user['id']) {
                    flash_set('error', 'You cannot deactivate your own active Admin account.');
                } elseif ($target['role'] === 'admin' && (int) $target['is_active'] === 1
                          && (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn() <= 1) {
                    flash_set('error', 'There must be at least one active admin.');
                } else {
                    $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$uid]);
                    flash_set('success', ((int) $target['is_active'] === 1) ? 'Account deactivated. The user can no longer sign in.' : 'Account re-activated.');
                }
                break;

            // 9. Reset password oleh admin (untuk yang lupa password)
            case 'reset_password':
                $uid  = (int) ($_POST['user_id'] ?? 0);
                $pass = (string) ($_POST['new_password'] ?? '');
                if (strlen($pass) < MIN_PASSWORD_LENGTH) {
                    flash_set('error', 'New password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.');
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                    $stmt->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
                    flash_set('success', 'Password has been reset. Tell the user to sign in and keep it safe.');
                }
                break;
        }
    } catch (Throwable $e) {
        log_error($e);
        flash_set('error', 'Something went wrong while saving. Please try again.');
    }
    redirect($backTo);
}

// ==========================================
// QUERY DATA STATISTIK & TABEL
// ==========================================
$totalGear       = (int) $pdo->query("SELECT COUNT(*) FROM equipments")->fetchColumn();
$availableGear   = (int) $pdo->query("SELECT COUNT(*) FROM equipments WHERE status = 'available'")->fetchColumn();
$borrowedGear    = (int) $pdo->query("SELECT COUNT(*) FROM equipments WHERE status = 'borrowed'")->fetchColumn();
$maintenanceGear = (int) $pdo->query("SELECT COUNT(*) FROM equipments WHERE status = 'maintenance'")->fetchColumn();
$readyPickup     = (int) $pdo->query("SELECT COUNT(*) FROM borrowings WHERE status = 'approved'")->fetchColumn();

$pctAvail = $totalGear > 0 ? round(($availableGear / $totalGear) * 100) : 0;
$pctBorr  = $totalGear > 0 ? round(($borrowedGear / $totalGear) * 100) : 0;
$pctMaint = $totalGear > 0 ? round(($maintenanceGear / $totalGear) * 100) : 0;

$dueTodayLoans = $pdo->query("
    SELECT b.*, u.full_name, u.phone_number, u.class_or_unit
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    WHERE b.status IN ('borrowed', 'overdue') AND DATE(b.return_date) <= CURDATE()
    ORDER BY b.return_date ASC
")->fetchAll();

$activeLoans = $pdo->query("
    SELECT b.*, u.full_name, u.identity_number, u.class_or_unit, u.phone_number,
           GROUP_CONCAT(CONCAT(e.item_code, ' - ', e.name) SEPARATOR '|||') AS items_list
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    LEFT JOIN borrowing_details bd ON b.id = bd.borrowing_id
    LEFT JOIN equipments e ON bd.equipment_id = e.id
    WHERE b.status IN ('approved', 'borrowed', 'overdue')
    GROUP BY b.id
    ORDER BY FIELD(b.status, 'overdue', 'approved', 'borrowed'), b.borrow_date ASC
")->fetchAll();

// Rincian alat per peminjaman aktif (untuk modal pengembalian per alat)
$loanItems = [];
$activeIds = array_map(fn($l) => (int) $l['id'], $activeLoans);
if ($activeIds) {
    $in = implode(',', array_fill(0, count($activeIds), '?'));
    $stmt = $pdo->prepare("
        SELECT bd.id AS detail_id, bd.borrowing_id, e.item_code, e.name
        FROM borrowing_details bd JOIN equipments e ON e.id = bd.equipment_id
        WHERE bd.borrowing_id IN ($in) ORDER BY bd.id
    ");
    $stmt->execute($activeIds);
    foreach ($stmt->fetchAll() as $r) {
        $loanItems[(int) $r['borrowing_id']][] = [
            'detail_id' => (int) $r['detail_id'], 'code' => $r['item_code'], 'name' => $r['name'],
        ];
    }
}

$topGearStats = $pdo->query("
    SELECT e.name, COUNT(bd.id) AS total_borrowed
    FROM equipments e
    LEFT JOIN borrowing_details bd ON e.id = bd.equipment_id
    GROUP BY e.id
    ORDER BY total_borrowed DESC, e.id ASC
    LIMIT 6
")->fetchAll();

$chartLabels = [];
$chartCounts = [];
foreach ($topGearStats as $stat) {
    $chartLabels[] = mb_strlen($stat['name']) > 14 ? mb_substr($stat['name'], 0, 14) . '..' : $stat['name'];
    $chartCounts[] = (int) $stat['total_borrowed'];
}

// Kondisi terburuk dari semua alat dalam satu peminjaman (damaged > incomplete > good)
$recentReturns = $pdo->query("
    SELECT b.borrowing_code, b.event_name, b.actual_return_date, u.full_name, u.class_or_unit,
           GROUP_CONCAT(e.name SEPARATOR ', ') AS items_list,
           MAX(CASE bd.return_condition WHEN 'damaged' THEN 3 WHEN 'incomplete' THEN 2 ELSE 1 END) AS worst_condition,
           MAX(bd.return_checklist) AS return_checklist
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    LEFT JOIN borrowing_details bd ON b.id = bd.borrowing_id
    LEFT JOIN equipments e ON bd.equipment_id = e.id
    WHERE b.status = 'returned'
    GROUP BY b.id
    ORDER BY b.actual_return_date DESC
    LIMIT 5
")->fetchAll();
$conditionNames = [3 => 'damaged', 2 => 'incomplete', 1 => 'good'];

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$equipments = $pdo->query("
    SELECT e.*, c.name AS category_name
    FROM equipments e
    JOIN categories c ON e.category_id = c.id
    ORDER BY e.id DESC
")->fetchAll();

// Daftar user: pencarian + pagination di sisi server
$uq     = trim((string) ($_GET['uq'] ?? ''));
$uWhere = '1=1';
$uParam = [];
if ($uq !== '') {
    $uWhere = '(full_name LIKE ? OR identity_number LIKE ? OR class_or_unit LIKE ?)';
    $like = '%' . addcslashes($uq, '%_\\') . '%';
    $uParam = [$like, $like, $like];
}
$cntU = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $uWhere");
$cntU->execute($uParam);
$totalUsers = (int) $cntU->fetchColumn();
$pgUsers = paginate($totalUsers, (int) ($_GET['upage'] ?? 1), 15);
$usersStmt = $pdo->prepare("
    SELECT * FROM users WHERE $uWhere
    ORDER BY FIELD(role, 'admin', 'teacher', 'student'), id DESC
    LIMIT {$pgUsers['per']} OFFSET {$pgUsers['offset']}
");
$usersStmt->execute($uParam);
$allUsers = $usersStmt->fetchAll();

$initials = strtoupper(mb_substr($user['full_name'], 0, 2));
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - IFSU Lens</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="../assets/vendor/chart.umd.js"></script>
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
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
                <input type="text" id="globalSearch" onkeyup="filterAllTables()" placeholder="Search borrower, event, camera, or user...">
            </div>
        </div>
        <div class="nav-right">
            <div class="nav-user">
                <?= avatar_html($user, '../') ?>
                <span><?= e($user['full_name']) ?></span>
            </div>
            <button onclick="window.print()" class="icon-btn" title="Print Report">🖨️</button>
            <button onclick="switchTab('dashboard')" class="icon-btn" title="Reminders">
                🔔
                <?php if (count($dueTodayLoans) > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </button>
            <a href="../settings.php" class="icon-btn gear" title="Settings" aria-label="Settings">⚙️</a>
            <form method="POST" action="../logout.php" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="icon-btn" title="Sign Out" aria-label="Sign out">⏻</button>
            </form>
        </div>
    </header>

    <!-- Left Sidebar -->
    <aside class="sidebar">
        <div>
            <div class="profile-widget">
                <div class="profile-info">
                    <?= avatar_html($user, '../') ?>
                    <div>
                        <h4><?= e($user['full_name']) ?></h4>
                        <small>Lab Administrator</small>
                    </div>
                </div>
                <div class="verified-badge">✓</div>
            </div>

            <nav class="menu-list">
                <button type="button" id="nav-dashboard" class="menu-item <?= $activeTab === 'dashboard' ? 'active' : '' ?>" onclick="switchTab('dashboard')">
                    <span>Dashboard Overview</span>
                    <span>🏠</span>
                </button>
                <button type="button" id="nav-inventory" class="menu-item <?= $activeTab === 'inventory' ? 'active' : '' ?>" onclick="switchTab('inventory')">
                    <span>Camera Inventory</span>
                    <span>📷</span>
                </button>
                <button type="button" id="nav-users" class="menu-item <?= $activeTab === 'users' ? 'active' : '' ?>" onclick="switchTab('users')">
                    <span>Manage Users</span>
                    <span>👥</span>
                </button>
            </nav>

            <div class="sidebar-section">
                <small>Quick Action</small>
                <button type="button" class="btn-sidebar-cta" onclick="switchTab('inventory')">+ Add New Camera</button>

                <div class="cat-legend">
                    <small style="margin-bottom:2px; margin-top:10px;">Fleet Summary</small>
                    <div>
                        <span class="cat-left"><span class="ring-dot" style="border-color:#10B981;"></span> Available</span>
                        <b><?= $availableGear ?></b>
                    </div>
                    <div>
                        <span class="cat-left"><span class="ring-dot" style="border-color:#2563EB;"></span> Borrowed</span>
                        <b><?= $borrowedGear ?></b>
                    </div>
                    <div>
                        <span class="cat-left"><span class="ring-dot" style="border-color:#F59E0B;"></span> Maintenance</span>
                        <b><?= $maintenanceGear ?></b>
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <?php if (!empty($msg)): ?><div class="alert-success"><?= e($msg) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert-error"><?= e($error) ?></div><?php endif; ?>

        <!-- ========================================================= -->
        <!-- TAB 1: DASHBOARD OVERVIEW                                 -->
        <!-- ========================================================= -->
        <div id="tab-dashboard" class="tab-panel <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
            <div class="page-header">
                <div class="page-title">
                    <div class="title-icon">🏠</div>
                    <h2>Dashboard</h2>
                </div>
                <div class="overview-tag">SMK Informatika Sumedang Overview ⓘ</div>
            </div>

            <!-- Due Today Alert -->
            <?php if (count($dueTodayLoans) > 0): ?>
                <div class="due-banner">
                    <h4>⏰ Due Today / Overdue Return Alerts (<?= count($dueTodayLoans) ?>)</h4>
                    <?php foreach ($dueTodayLoans as $due): 
                        $waNumber = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $due['phone_number'] ?? ''));
                        $waText = urlencode("Halo {$due['full_name']}, mengingatkan jadwal pengembalian alat kamera ({$due['borrowing_code']}) ke Lab Multimedia SMK Informatika Sumedang jatuh tempo pada " . date('d M Y H:i', strtotime($due['return_date'])) . ". Terima kasih!");
                    ?>
                        <div class="due-item">
                            <div>
                                <b><?= e($due['full_name']) ?></b> (<?= e($due['class_or_unit']) ?>) — 
                                <span style="color:#B45309; font-weight:700;"><?= e($due['borrowing_code']) ?></span> • Due: <b><?= date('d M H:i', strtotime($due['return_date'])) ?></b>
                            </div>
                            <?php if (!empty($waNumber)): ?>
                                <a href="https://wa.me/<?= $waNumber ?>?text=<?= $waText ?>" target="_blank" class="btn-wa">💬 Chat WhatsApp</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- 3 Gradient Cards -->
            <div class="gradient-cards">
                <div class="g-card amber-grad">
                    <div class="g-card-top">
                        <span>Total Camera Fleet</span>
                        <span>📷</span>
                    </div>
                    <h1><?= $totalGear ?> Units</h1>
                    <p><?= $availableGear ?> units ready in Multimedia Lab</p>
                </div>

                <div class="g-card blue-grad">
                    <div class="g-card-top">
                        <span>Currently Borrowed</span>
                        <span>🔖</span>
                    </div>
                    <h1><?= $borrowedGear ?> Units</h1>
                    <p>Active school event documentation</p>
                </div>

                <div class="g-card teal-grad">
                    <div class="g-card-top">
                        <span>Ready for Pickup</span>
                        <span>💎</span>
                    </div>
                    <h1><?= $readyPickup ?> Requests</h1>
                    <p>Approved by teacher, awaiting handover</p>
                </div>
            </div>

            <!-- 2 Charts Side-by-Side -->
            <div class="charts-row">
                <div class="white-card">
                    <div class="card-head">
                        <h3>Most Borrowed Equipment Statistics</h3>
                    </div>
                    <canvas id="topGearChart" height="145" data-labels="<?= e(json_encode($chartLabels)) ?>" data-values="<?= e(json_encode($chartCounts)) ?>"></canvas>
                </div>

                <div class="white-card">
                    <div class="card-head">
                        <h3>Equipment Availability</h3>
                    </div>
                    <div style="max-width: 210px; margin: 0 auto;">
                        <canvas id="statusChart" data-values="<?= e(json_encode([$availableGear, $borrowedGear, $maintenanceGear])) ?>"></canvas>
                    </div>
                    <div class="doughnut-legend">
                        <div class="legend-row">
                            <div class="legend-label"><span class="dot" style="background:#10B981;"></span> Available Units</div>
                            <b><?= $pctAvail ?>%</b>
                        </div>
                        <div class="legend-row">
                            <div class="legend-label"><span class="dot" style="background:#2563EB;"></span> Currently Borrowed</div>
                            <b><?= $pctBorr ?>%</b>
                        </div>
                        <div class="legend-row">
                            <div class="legend-label"><span class="dot" style="background:#F59E0B;"></span> Maintenance</div>
                            <b><?= $pctMaint ?>%</b>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Active Handover & Return Queue -->
            <div class="white-card" id="queueSection">
                <div class="card-head">
                    <h3>Active Borrowing & Handover Queue</h3>
                </div>
                <?php if (count($activeLoans) === 0): ?>
                    <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 24px 0;">
                        No active pickups or borrowed equipment at the moment.
                    </p>
                <?php else: ?>
                    <table class="searchable-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Borrower</th>
                                <th>Event / Purpose</th>
                                <th>Equipment</th>
                                <th>Schedule</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeLoans as $loan): ?>
                                <tr>
                                    <td><b><?= e($loan['borrowing_code']) ?></b></td>
                                    <td>
                                        <b><?= e($loan['full_name']) ?></b><br>
                                        <small style="color: var(--text-muted);"><?= e($loan['identity_number']) ?> • <?= e($loan['class_or_unit']) ?></small>
                                    </td>
                                    <td>
                                        <?= e($loan['event_name']) ?><br>
                                        <small style="color: var(--primary-blue); font-weight: 600;"><?= e($loan['organization_name']) ?></small>
                                    </td>
                                    <td><?= items_html($loan['items_list']) ?></td>
                                    <td>
                                        <small><b>Out:</b> <?= date('d M H:i', strtotime($loan['borrow_date'])) ?></small><br>
                                        <small><b>In:</b> <?= date('d M H:i', strtotime($loan['return_date'])) ?></small>
                                    </td>
                                    <td>
                                        <?php if ($loan['status'] === 'approved'): ?>
                                            <span class="badge badge-approved">Approved (Ready)</span>
                                        <?php elseif ($loan['status'] === 'borrowed'): ?>
                                            <span class="badge badge-borrowed">Borrowed</span>
                                        <?php else: ?>
                                            <span class="badge badge-overdue">Overdue</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($loan['status'] === 'approved'): ?>
                                            <button type="button" class="btn-sm btn-handover" data-id="<?= (int) $loan['id'] ?>" data-code="<?= e($loan['borrowing_code']) ?>" onclick="openHandoverModal(this)">
                                                Handover Gear
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn-sm btn-return" data-id="<?= (int) $loan['id'] ?>" data-code="<?= e($loan['borrowing_code']) ?>" data-items="<?= e(json_encode($loanItems[(int) $loan['id']] ?? [])) ?>" onclick="openReturnModal(this)">
                                                Process Return
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Recent Return History -->
            <div class="white-card" id="historySection">
                <div class="card-head">
                    <h3>Recent Return History (Audit Log)</h3>
                </div>
                <?php if (count($recentReturns) === 0): ?>
                    <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 20px 0;">
                        No completed return history yet.
                    </p>
                <?php else: ?>
                    <table class="searchable-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Borrower</th>
                                <th>Event</th>
                                <th>Equipment</th>
                                <th>Returned At</th>
                                <th>Condition & Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentReturns as $ret): ?>
                                <tr>
                                    <td><b><?= e($ret['borrowing_code']) ?></b></td>
                                    <td>
                                        <b><?= e($ret['full_name']) ?></b><br>
                                        <small style="color: var(--text-muted);"><?= e($ret['class_or_unit']) ?></small>
                                    </td>
                                    <td><?= e($ret['event_name']) ?></td>
                                    <td><?= e($ret['items_list']) ?></td>
                                    <td><?= $ret['actual_return_date'] ? date('d M Y H:i', strtotime($ret['actual_return_date'])) : '-' ?></td>
                                    <td>
                                        <?php $cond = $conditionNames[(int) ($ret['worst_condition'] ?? 1)] ?? 'good'; ?>
                                        <span class="badge badge-<?= e($cond) ?>"><?= e(strtoupper($cond)) ?></span><br>
                                        <small style="color: var(--text-muted);"><?= e($ret['return_checklist'] ?? '-') ?></small>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- TAB 2: CAMERA INVENTORY                                   -->
        <!-- ========================================================= -->
        <div id="tab-inventory" class="tab-panel <?= $activeTab === 'inventory' ? 'active' : '' ?>">
            <div class="page-header">
                <div class="page-title">
                    <div class="title-icon">📷</div>
                    <h2>Camera & Equipment Inventory</h2>
                </div>
                <div class="overview-tag">Manage School Multimedia Gear</div>
            </div>

            <div class="inventory-grid">
                <div class="white-card">
                    <div class="card-head">
                        <h3>+ Add New Gear</h3>
                    </div>
                    <form method="POST" action="dashboard.php?tab=inventory" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_gear">

                        <div class="form-group">
                            <label>Category *</label>
                            <select name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>School Asset Code *</label>
                            <input type="text" name="item_code" placeholder="e.g. IFSU-CAM-01" required>
                        </div>

                        <div class="form-group">
                            <label>Camera / Equipment Name *</label>
                            <input type="text" name="name" placeholder="e.g. Sony Alpha A6400 Kit" required>
                        </div>

                        <div class="form-group">
                            <label>Brand</label>
                            <input type="text" name="brand" placeholder="e.g. Sony, Canon, DJI">
                        </div>

                        <div class="form-group">
                            <label>Serial Number</label>
                            <input type="text" name="serial_number" placeholder="e.g. SN-8829102">
                        </div>

                        <div class="form-group">
                            <label>Included Accessories (Checklist) *</label>
                            <textarea name="included_accessories" rows="3" placeholder="e.g. 1x Body, 1x Kit Lens, 2x Batteries, Charger, SD Card 64GB, Bag" required></textarea>
                        </div>

                        <div class="form-group">
                            <label>Photo (JPG/PNG/WEBP)</label>
                            <input type="file" name="image" accept="image/*">
                        </div>

                        <button type="submit" class="btn-sidebar-cta" style="margin-top: 8px;">Save to Inventory</button>
                    </form>
                </div>

                <div class="white-card">
                    <div class="card-head">
                        <h3>Registered School Equipment (<?= count($equipments) ?> Units)</h3>
                    </div>
                    <?php if (count($equipments) === 0): ?>
                        <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 30px 0;">
                            No cameras registered yet. Use the form on the left to add your first unit!
                        </p>
                    <?php else: ?>
                        <table class="searchable-table">
                            <thead>
                                <tr>
                                    <th>Photo</th>
                                    <th>Asset & Model</th>
                                    <th>Included Accessories</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($equipments as $eq): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($eq['image_url'])): ?>
                                                <img src="../<?= e($eq['image_url']) ?>" class="thumb" alt="Gear">
                                            <?php else: ?>
                                                <div class="thumb">📷</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small style="color: var(--primary-blue); font-weight: 700;"><?= e($eq['item_code']) ?> • <?= e($eq['category_name']) ?></small><br>
                                            <b><?= e($eq['name']) ?></b><br>
                                            <small style="color: var(--text-muted);">SN: <?= e($eq['serial_number'] ?: '-') ?></small>
                                        </td>
                                        <td style="max-width: 230px; font-size: 12.5px; color: var(--text-muted);">
                                            <?= e($eq['included_accessories']) ?>
                                        </td>
                                        <td>
                                            <?php if ($eq['status'] === 'available'): ?>
                                                <span class="badge badge-available">Available</span>
                                            <?php elseif ($eq['status'] === 'borrowed'): ?>
                                                <span class="badge badge-borrowed">Borrowed</span>
                                            <?php else: ?>
                                                <span class="badge badge-maintenance">Maintenance</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button type="button" class="action-link link-edit" onclick="openEditGearModal(this)"
                                               data-gear="<?= e(json_encode([
                                                   'id' => (int) $eq['id'],
                                                   'category_id' => (int) $eq['category_id'],
                                                   'item_code' => $eq['item_code'],
                                                   'name' => $eq['name'],
                                                   'brand' => $eq['brand'],
                                                   'serial_number' => $eq['serial_number'],
                                                   'included_accessories' => $eq['included_accessories'],
                                               ])) ?>">Edit</button>

                                            <?php if ($eq['status'] !== 'borrowed'): ?>
                                                <form method="POST" action="dashboard.php?tab=inventory" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="toggle_gear">
                                                    <input type="hidden" name="gear_id" value="<?= (int) $eq['id'] ?>">
                                                    <button type="submit" class="action-link link-toggle">
                                                        <?= $eq['status'] === 'available' ? 'Set Maint.' : 'Set Avail.' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="dashboard.php?tab=inventory" class="inline-form" onsubmit="return confirm('Delete this camera from inventory?')">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_gear">
                                                    <input type="hidden" name="gear_id" value="<?= (int) $eq['id'] ?>">
                                                    <button type="submit" class="action-link link-del">Delete</button>
                                                </form>
                                            <?php else: ?>
                                                <small style="color: var(--text-muted);">In Use</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- TAB 3: MANAGE USERS (GURU, ADMIN, SISWA)                  -->
        <!-- ========================================================= -->
        <div id="tab-users" class="tab-panel <?= $activeTab === 'users' ? 'active' : '' ?>">
            <div class="page-header">
                <div class="page-title">
                    <div class="title-icon">👥</div>
                    <h2>User Accounts Management</h2>
                </div>
                <div class="overview-tag">Create Teacher / Advisor & Lab Admin Accounts</div>
            </div>

            <div class="inventory-grid">
                <!-- Form Tambah Akun -->
                <div class="white-card">
                    <div class="card-head">
                        <h3>+ Create New Account</h3>
                    </div>
                    <form method="POST" action="dashboard.php?tab=users">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_user">

                        <div class="form-group">
                            <label>Role *</label>
                            <select name="role" required>
                                <option value="teacher">Teacher / Advisor (Pembina)</option>
                                <option value="admin">Lab Admin (Petugas Lab)</option>
                                <option value="student">Student (Siswa)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Full Name *</label>
                            <input type="text" name="full_name" placeholder="e.g. Budi Santoso, S.Kom." required>
                        </div>

                        <div class="form-group">
                            <label>NIS / NIP (Login ID) *</label>
                            <input type="text" name="identity_number" placeholder="e.g. 19850412201001" required>
                        </div>

                        <div class="form-group">
                            <label>Class / Unit / Position *</label>
                            <input type="text" name="class_or_unit" placeholder="e.g. Pembina OSIS / Lab Multimedia" required>
                        </div>

                        <div class="form-group">
                            <label>WhatsApp Number</label>
                            <input type="text" name="phone_number" placeholder="e.g. 081234567890">
                        </div>

                        <div class="form-group">
                            <label>Password *</label>
                            <input type="password" name="password" placeholder="Min. 8 characters" minlength="8" autocomplete="new-password" required>
                        </div>

                        <button type="submit" class="btn-sidebar-cta" style="margin-top: 8px;">Create User Account</button>
                    </form>
                </div>

                <!-- Daftar Akun -->
                <div class="white-card">
                    <div class="card-head">
                        <h3>Registered Users (<?= $totalUsers ?> Accounts)</h3>
                    </div>
                    <form method="GET" class="user-search">
                        <input type="hidden" name="tab" value="users">
                        <input type="search" name="uq" value="<?= e($uq) ?>" placeholder="Search name, NIS/NIP or class…" aria-label="Search users">
                        <button type="submit" class="btn-sm btn-handover">Search</button>
                        <?php if ($uq !== ''): ?><a href="?tab=users" class="action-link">Clear</a><?php endif; ?>
                    </form>
                    <table class="searchable-table">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>NIS / NIP</th>
                                <th>Role</th>
                                <th>Class / Unit</th>
                                <th class="col-phone">WhatsApp</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allUsers as $u): ?>
                                <tr<?= $u['is_active'] ? '' : ' class="row-inactive"' ?>>
                                    <td>
                                        <b><?= e($u['full_name']) ?></b>
                                        <?php if (!$u['is_active']): ?><span class="badge badge-inactive">INACTIVE</span><?php endif; ?>
                                    </td>
                                    <td><?= e($u['identity_number']) ?></td>
                                    <td><span class="badge badge-<?= e($u['role']) ?>"><?= e(strtoupper($u['role'])) ?></span></td>
                                    <td><?= e($u['class_or_unit'] ?: '-') ?></td>
                                    <td class="col-phone"><?= e($u['phone_number'] ?: '-') ?></td>
                                    <td class="user-actions">
                                        <button type="button" class="action-link link-edit" data-id="<?= (int) $u['id'] ?>" data-name="<?= e($u['full_name']) ?>" onclick="openResetModal(this)">Reset PW</button>
                                        <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                            <form method="POST" action="dashboard.php?tab=users" class="inline-form" onsubmit="return confirm('<?= $u['is_active'] ? 'Deactivate' : 'Re-activate' ?> this account?')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_user">
                                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                <button type="submit" class="action-link <?= $u['is_active'] ? 'link-del' : 'link-toggle' ?>"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                            </form>
                                        <?php else: ?>
                                            <small style="color:var(--text-muted);">Current</small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?= pagination_html($pgUsers, ['tab' => 'users', 'uq' => $uq], 'upage') ?>
                </div>
            </div>
        </div>

    </main>

    <!-- Modal Handover -->
    <div id="handoverModal" class="modal">
        <div class="modal-box">
            <h3>Handover Equipment (<span id="hoCode"></span>)</h3>
            <form method="POST" action="dashboard.php?tab=dashboard">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="handover">
                <input type="hidden" name="borrowing_id" id="hoId">
                <div class="form-group">
                    <label>Pickup Accessories Checklist</label>
                    <textarea name="pickup_checklist" rows="3" required>Body, Lens, Battery, Charger, SD Card, and Camera Bag verified complete.</textarea>
                </div>
                <div class="form-group">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="checkbox" name="guarantor_card_held" required>
                        Student ID Card (Kartu Pelajar) collected as guarantee
                    </label>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeModals()">Cancel</button>
                    <button type="submit" class="btn-sm btn-handover" style="padding:10px 16px;">Confirm Handover</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Return -->
    <div id="returnModal" class="modal">
        <div class="modal-box">
            <h3>Process Gear Return (<span id="retCode"></span>)</h3>
            <form method="POST" action="dashboard.php?tab=dashboard">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="borrowing_id" id="retId">
                <div class="form-group">
                    <label>Condition of each item</label>
                    <div class="return-items" id="retItems"></div>
                </div>
                <div class="form-group">
                    <label>Return Inspection Note</label>
                    <textarea name="return_checklist" rows="3" maxlength="1000" required>All accessories returned in good working condition.</textarea>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeModals()">Cancel</button>
                    <button type="submit" class="btn-sm btn-return" style="padding:10px 16px;">Complete Return</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Kamera -->
    <div id="editGearModal" class="modal">
        <div class="modal-box">
            <h3>✏️ Edit Camera / Equipment</h3>
            <form method="POST" action="dashboard.php?tab=inventory" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_gear">
                <input type="hidden" name="edit_id" id="edit_id">

                <div class="form-group">
                    <label>Category *</label>
                    <select name="category_id" id="edit_category_id" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>School Asset Code *</label>
                    <input type="text" name="item_code" id="edit_item_code" required>
                </div>

                <div class="form-group">
                    <label>Camera / Equipment Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>

                <div class="form-group">
                    <label>Brand</label>
                    <input type="text" name="brand" id="edit_brand">
                </div>

                <div class="form-group">
                    <label>Serial Number</label>
                    <input type="text" name="serial_number" id="edit_serial_number">
                </div>

                <div class="form-group">
                    <label>Included Accessories *</label>
                    <textarea name="included_accessories" id="edit_included_accessories" rows="3" required></textarea>
                </div>

                <div class="form-group">
                    <label>Replace Photo (Leave blank to keep current photo)</label>
                    <input type="file" name="image" accept="image/*">
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeModals()">Cancel</button>
                    <button type="submit" class="btn-sm btn-handover" style="padding:10px 18px;">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Reset Password -->
    <div id="resetModal" class="modal">
        <div class="modal-box">
            <h3>🔑 Reset Password (<span id="resName"></span>)</h3>
            <form method="POST" action="dashboard.php?tab=users">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="resId">
                <div class="form-group">
                    <label>New Password * (min. <?= MIN_PASSWORD_LENGTH ?> characters)</label>
                    <input type="password" name="new_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password" required>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeModals()">Cancel</button>
                    <button type="submit" class="btn-sm btn-handover" style="padding:10px 16px;">Save New Password</button>
                </div>
            </form>
        </div>
    </div>

    <?= i18n_js(['Good & complete','Incomplete accessories','Damaged (→ Maintenance)','Total Borrowed','Available','Borrowed','Maintenance']) ?>
    <script src="../assets/js/i18n.js"></script>
    <script src="../assets/js/admin-dashboard.js"></script>
</body>
</html>