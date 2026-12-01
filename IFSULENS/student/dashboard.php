<?php
require '../config.php';

// Proteksi halaman khusus Student (data user dibaca ulang dari database)
$user    = require_role($pdo, ['student'], '../');
$user_id = (int) $user['id'];

sync_overdue($pdo);

$flash     = flash_get();
$msg       = $flash['success'] ?? '';
$error     = $flash['error'] ?? '';
$activeTab = in_array($_GET['tab'] ?? '', ['catalog', 'history'], true) ? $_GET['tab'] : 'catalog';

// Nilai form yang dipertahankan bila validasi gagal
$old = ['event_name' => '', 'organization_name' => $user['class_or_unit'] ?? '', 'borrow_date' => '', 'return_date' => '', 'items' => []];

// ==========================================
// AKSI POST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('dashboard.php');
    $action = $_POST['action'] ?? '';

    // --- Batalkan pengajuan pending milik sendiri ---
    if ($action === 'cancel_request') {
        if (cancel_borrowing($pdo, (int) ($_POST['borrowing_id'] ?? 0), $user_id)) {
            flash_set('success', 'Your borrowing request has been cancelled.');
        } else {
            flash_set('error', 'Only your own pending requests can be cancelled.');
        }
        redirect('dashboard.php?tab=history');
    }

    // --- Pengajuan baru ---
    if ($action === 'submit_borrow') {
        $activeTab = 'catalog';
        $old['items']             = array_values(array_unique(array_map('intval', (array) ($_POST['equipment_ids'] ?? []))));
        $old['event_name']        = trim((string) ($_POST['event_name'] ?? ''));
        $old['organization_name'] = trim((string) ($_POST['organization_name'] ?? ''));
        $old['borrow_date']       = (string) ($_POST['borrow_date'] ?? '');
        $old['return_date']       = (string) ($_POST['return_date'] ?? '');

        if (empty($old['items'])) {
            $error = "Please select at least 1 camera or equipment to borrow.";
        } elseif ($old['event_name'] === '' || $old['organization_name'] === '') {
            $error = "Please complete all event and schedule details.";
        } elseif (mb_strlen($old['event_name']) > 150 || mb_strlen($old['organization_name']) > 100) {
            $error = "Event or organization name is too long.";
        } else {
            [$from, $to, $dateError] = validate_borrow_window($old['borrow_date'], $old['return_date']);
            if ($dateError) {
                $error = $dateError;
            } else {
                // simpan surat izin hanya setelah semua validasi dasar lolos
                [$letterPath, $uploadError] = save_upload(
                    $_FILES['permission_letter'] ?? [],
                    ['image/jpeg', 'image/png', 'application/pdf'],
                    LETTER_MAX_BYTES, 'letters', 'letter'
                );
                if ($uploadError) {
                    $error = $uploadError;
                } else {
                    [$code, $createError] = create_borrowing(
                        $pdo, $user_id, $old['items'], $old['event_name'],
                        $old['organization_name'], $from, $to, $letterPath
                    );
                    if ($createError) {
                        delete_upload($letterPath); // jangan tinggalkan file yatim
                        $error = $createError;
                    } else {
                        flash_set('success', "Borrowing request ($code) submitted! Waiting for Teacher / Advisor approval.");
                        redirect('dashboard.php?tab=history');
                    }
                }
            }
        }
    }
}

// ==========================================
// DATA KATALOG
// ==========================================
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$equipments = $pdo->query("
    SELECT e.*, c.name AS category_name
    FROM equipments e
    JOIN categories c ON e.category_id = c.id
    ORDER BY FIELD(e.status, 'available', 'borrowed', 'maintenance'), e.name ASC
")->fetchAll();
$bookings = upcoming_bookings($pdo);

// ==========================================
// STATISTIK & RIWAYAT (dengan filter + pagination)
// ==========================================
$stat = $pdo->prepare("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(status = 'pending'), 0) AS pending,
           COALESCE(SUM(status IN ('approved','borrowed','overdue')), 0) AS active
    FROM borrowings WHERE user_id = ?
");
$stat->execute([$user_id]);
$stat = $stat->fetch();
$myTotal = (int) $stat['total'];
$myPending = (int) $stat['pending'];
$myActive = (int) $stat['active'];

$statusGroups = [
    'all'      => ['label' => 'All',       'statuses' => null],
    'pending'  => ['label' => 'Pending',   'statuses' => ['pending']],
    'approved' => ['label' => 'Approved',  'statuses' => ['approved']],
    'active'   => ['label' => 'On loan',   'statuses' => ['borrowed', 'overdue']],
    'returned' => ['label' => 'Returned',  'statuses' => ['returned']],
    'closed'   => ['label' => 'Rejected / Cancelled', 'statuses' => ['rejected', 'cancelled']],
];
$statusFilter = isset($statusGroups[$_GET['status'] ?? '']) ? $_GET['status'] : 'all';
$where  = 'b.user_id = ?';
$params = [$user_id];
if ($statusGroups[$statusFilter]['statuses']) {
    $sts = $statusGroups[$statusFilter]['statuses'];
    $where .= ' AND b.status IN (' . implode(',', array_fill(0, count($sts), '?')) . ')';
    $params = array_merge($params, $sts);
}

$cnt = $pdo->prepare("SELECT COUNT(*) FROM borrowings b WHERE $where");
$cnt->execute($params);
$pg = paginate((int) $cnt->fetchColumn(), (int) ($_GET['page'] ?? 1));

$myLoans = $pdo->prepare("
    SELECT b.*, t.full_name AS approver_name,
           GROUP_CONCAT(CONCAT(e.item_code, ' - ', e.name) SEPARATOR '|||') AS items_list
    FROM borrowings b
    LEFT JOIN users t ON b.approved_by = t.id
    LEFT JOIN borrowing_details bd ON b.id = bd.borrowing_id
    LEFT JOIN equipments e ON bd.equipment_id = e.id
    WHERE $where
    GROUP BY b.id
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT {$pg['per']} OFFSET {$pg['offset']}
");
$myLoans->execute($params);
$myLoansList = $myLoans->fetchAll();

// Peringatan pengembalian (selalu tampil, tidak terpengaruh filter)
$dueStmt = $pdo->prepare("
    SELECT borrowing_code, return_date, status FROM borrowings
    WHERE user_id = ? AND status IN ('borrowed','overdue')
      AND (status = 'overdue' OR return_date <= (NOW() + INTERVAL 24 HOUR))
    ORDER BY return_date ASC
");
$dueStmt->execute([$user_id]);
$dueAlerts = $dueStmt->fetchAll();

$initials = strtoupper(mb_substr($user['full_name'], 0, 2));
$nowLocal = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal - IFSU Lens</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student-dashboard.css">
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
                <input type="search" id="catalogSearch" placeholder="Search camera, lens, or accessories..." aria-label="Search catalog">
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
                <?= avatar_html($user, '../') ?>
                <div>
                    <h4><?= e($user['full_name']) ?></h4>
                    <small><?= e($user['identity_number']) ?> • <?= e($user['class_or_unit']) ?></small>
                </div>
            </div>

            <nav class="menu-list">
                <button type="button" id="nav-catalog" class="menu-item <?= $activeTab === 'catalog' ? 'active' : '' ?>" data-tab="catalog">
                    <span>Camera Catalog</span>
                    <span>📷</span>
                </button>
                <button type="button" id="nav-history" class="menu-item <?= $activeTab === 'history' ? 'active' : '' ?>" data-tab="history">
                    <span>My Borrowing History</span>
                    <span>📋</span>
                </button>
            </nav>
        </div>

        <div class="rules-box">
            <b>📌 Borrowing Rules:</b>
            1. Submit request & upload event permission letter.<br>
            2. Wait for Teacher/Advisor approval.<br>
            3. Bring your <b>Student ID Card (Kartu Pelajar)</b> when picking up gear at Multimedia Lab.<br>
            4. Maximum loan: <b><?= BORROW_MAX_DAYS ?> days</b>. Return on time!
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <?php if (!empty($msg)): ?><div class="alert-success" role="status"><?= e($msg) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <?php foreach ($dueAlerts as $d): ?>
            <?php $isLate = $d['status'] === 'overdue'; ?>
            <div class="<?= $isLate ? 'alert-error' : 'alert-warn' ?>" role="alert">
                <?= $isLate ? '⚠️ OVERDUE:' : '⏰ Return soon:' ?>
                <b><?= e($d['borrowing_code']) ?></b> —
                <?= $isLate ? 'was due on' : 'due on' ?> <b><?= e(fmt_dt($d['return_date'])) ?></b>.
                Please return the gear to the Multimedia Lab<?= $isLate ? ' as soon as possible.' : '.' ?>
            </div>
        <?php endforeach; ?>

        <!-- Summary Cards -->
        <div class="gradient-cards">
            <div class="g-card blue-grad">
                <span>Total My Requests</span>
                <h1><?= $myTotal ?></h1>
            </div>
            <div class="g-card amber-grad">
                <span>Waiting Approval</span>
                <h1><?= $myPending ?></h1>
            </div>
            <div class="g-card teal-grad">
                <span>Approved / Active</span>
                <h1><?= $myActive ?></h1>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- TAB 1: CAMERA CATALOG & BORROW FORM                       -->
        <!-- ========================================================= -->
        <div id="tab-catalog" class="tab-panel <?= $activeTab === 'catalog' ? 'active' : '' ?>">
            <div class="page-header">
                <div class="page-title">
                    <div class="title-icon">📷</div>
                    <h2>School Camera Catalog</h2>
                </div>
            </div>

            <form method="POST" action="dashboard.php" enctype="multipart/form-data" class="catalog-layout" id="borrowForm" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_borrow">

                <!-- Left: Equipment Grid -->
                <div>
                    <div class="filter-bar">
                        <div class="filter-pills">
                            <button type="button" class="pill active" data-cat="all">All Equipment</button>
                            <?php foreach ($categories as $cat): ?>
                                <button type="button" class="pill" data-cat="<?= e($cat['name']) ?>"><?= e($cat['name']) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <label class="toggle-available">
                            <input type="checkbox" id="onlyAvailable"> Available only
                        </label>
                    </div>
                    <p class="result-count" id="resultCount" aria-live="polite"></p>

                    <?php if (count($equipments) === 0): ?>
                        <div class="white-card" style="text-align:center; color:var(--text-muted); padding:40px;">
                            No cameras available in the inventory yet. Ask Lab Admin to add equipment first!
                        </div>
                    <?php else: ?>
                        <div class="gear-grid" id="gearGrid">
                            <?php foreach ($equipments as $eq):
                                $eid       = (int) $eq['id'];
                                $physical  = $eq['status']; // available | borrowed | maintenance
                                $myBooks   = $bookings[$eid] ?? [];
                                $isOverdue = $myBooks && in_array('overdue', array_column($myBooks, 'status'), true);
                                $blocked   = ($physical === 'maintenance') || $isOverdue;
                                $badgeCls  = $physical === 'maintenance' ? 'maintenance' : ($physical === 'borrowed' ? 'borrowed' : 'available');
                                $badgeTxt  = $physical === 'maintenance' ? 'Maintenance' : ($isOverdue ? 'Not returned' : ($physical === 'borrowed' ? 'On loan' : 'Available'));
                                $checked   = in_array($eid, $old['items'], true) && !$blocked;
                            ?>
                                <div class="gear-card<?= $checked ? ' selected' : '' ?>"
                                     id="card-<?= $eid ?>"
                                     data-id="<?= $eid ?>"
                                     data-name="<?= e($eq['name']) ?>"
                                     data-code="<?= e($eq['item_code']) ?>"
                                     data-category="<?= e($eq['category_name']) ?>"
                                     data-blocked="<?= $blocked ? '1' : '0' ?>"
                                     data-free-now="<?= ($physical === 'available') ? '1' : '0' ?>">
                                    <div>
                                        <?php if (!empty($eq['image_url'])): ?>
                                            <img src="../<?= e($eq['image_url']) ?>" class="gear-img" alt="<?= e($eq['name']) ?>" loading="lazy">
                                        <?php else: ?>
                                            <div class="gear-img">📷</div>
                                        <?php endif; ?>

                                        <div class="gear-body">
                                            <div class="gear-meta">
                                                <span class="gear-code"><?= e($eq['item_code']) ?> • <?= e($eq['category_name']) ?></span>
                                                <span class="badge badge-<?= $badgeCls ?>"><?= e($badgeTxt) ?></span>
                                            </div>
                                            <h4><?= e($eq['name']) ?></h4>
                                            <p class="gear-acc"><b>Includes:</b> <?= e($eq['included_accessories']) ?></p>

                                            <?php if ($myBooks): ?>
                                                <div class="gear-schedule">
                                                    <b>📅 Booked:</b>
                                                    <?php foreach (array_slice($myBooks, 0, 3) as $bk): ?>
                                                        <span><?= e(fmt_dt($bk['from'], 'd M H:i')) ?> → <?= e(fmt_dt($bk['to'], 'd M H:i')) ?></span>
                                                    <?php endforeach; ?>
                                                    <?php if (count($myBooks) > 3): ?><span>+<?= count($myBooks) - 3 ?> more</span><?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <div class="gear-conflict" hidden></div>
                                        </div>
                                    </div>

                                    <?php if (!$blocked): ?>
                                        <label class="select-box">
                                            <input type="checkbox" name="equipment_ids[]" value="<?= $eid ?>" <?= $checked ? 'checked' : '' ?>>
                                            <span class="select-label">Select This Gear</span>
                                        </label>
                                    <?php else: ?>
                                        <div class="select-box disabled"><?= $physical === 'maintenance' ? 'Under Maintenance' : 'Not Returned Yet' ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="white-card empty-filter" id="emptyFilter" hidden style="text-align:center; color:var(--text-muted); padding:36px;">
                            No equipment matches your search or filter.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right: Request Form -->
                <div class="white-card sticky-form">
                    <h3>📝 Borrowing Request Form</h3>
                    <div class="selected-counter" id="selectedCounter">0 Equipment Selected</div>
                    <ul class="selected-list" id="selectedList"></ul>

                    <div class="form-group">
                        <label for="event_name">Event / Activity Name *</label>
                        <input type="text" id="event_name" name="event_name" maxlength="150" value="<?= e($old['event_name']) ?>" placeholder="e.g. Dokumentasi Classmeeting IFSU" required>
                    </div>

                    <div class="form-group">
                        <label for="organization_name">Organization / Class *</label>
                        <input type="text" id="organization_name" name="organization_name" maxlength="100" value="<?= e($old['organization_name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="borrow_date">Pickup Date & Time *</label>
                        <input type="datetime-local" id="borrow_date" name="borrow_date" min="<?= e($nowLocal) ?>" value="<?= e($old['borrow_date']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="return_date">Return Date & Time *</label>
                        <input type="datetime-local" id="return_date" name="return_date" min="<?= e($nowLocal) ?>" value="<?= e($old['return_date']) ?>" required>
                        <small class="field-hint" id="durationHint" data-max-days="<?= BORROW_MAX_DAYS ?>">Max <?= BORROW_MAX_DAYS ?> days. Gear already booked for your dates is greyed out automatically.</small>
                    </div>

                    <div class="form-group">
                        <label for="permission_letter">Permission Letter / Disposisi (JPG/PNG/PDF, max <?= (int) (LETTER_MAX_BYTES / 1048576) ?> MB)</label>
                        <input type="file" id="permission_letter" name="permission_letter" accept=".jpg,.jpeg,.png,.pdf" data-max-bytes="<?= LETTER_MAX_BYTES ?>">
                    </div>

                    <p class="form-error" id="formError" role="alert" hidden></p>
                    <button type="submit" class="btn-submit" id="submitBtn">Submit Borrowing Request</button>
                </div>
            </form>
        </div>

        <!-- ========================================================= -->
        <!-- TAB 2: MY BORROWING HISTORY                               -->
        <!-- ========================================================= -->
        <div id="tab-history" class="tab-panel <?= $activeTab === 'history' ? 'active' : '' ?>">
            <div class="page-header">
                <div class="page-title">
                    <div class="title-icon">📋</div>
                    <h2>My Borrowing History</h2>
                </div>
            </div>

            <div class="filter-pills history-filter">
                <?php foreach ($statusGroups as $key => $grp): ?>
                    <a class="pill<?= $statusFilter === $key ? ' active' : '' ?>" href="?tab=history&status=<?= e($key) ?>"><?= e($grp['label']) ?></a>
                <?php endforeach; ?>
            </div>

            <div class="white-card">
                <?php if (count($myLoansList) === 0): ?>
                    <p style="text-align:center; color:var(--text-muted); padding:30px 0;">
                        <?= $statusFilter === 'all'
                            ? "You haven't submitted any camera borrowing requests yet."
                            : 'No requests with this status.' ?>
                    </p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Event & Organization</th>
                                <th>Borrowed Gear</th>
                                <th>Schedule</th>
                                <th>Status & Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myLoansList as $loan): ?>
                                <tr>
                                    <td>
                                        <b><?= e($loan['borrowing_code']) ?></b><br>
                                        <small style="color:var(--text-muted);">Submitted <?= e(fmt_dt($loan['created_at'], 'd M Y')) ?></small>
                                    </td>
                                    <td>
                                        <b><?= e($loan['event_name']) ?></b><br>
                                        <small style="color:var(--primary-blue); font-weight:600;"><?= e($loan['organization_name']) ?></small>
                                    </td>
                                    <td><?= items_html($loan['items_list']) ?></td>
                                    <td>
                                        <small><b>Out:</b> <?= e(fmt_dt($loan['borrow_date'])) ?></small><br>
                                        <small><b>In:</b> <?= e(fmt_dt($loan['return_date'])) ?></small>
                                        <?php if ($loan['actual_return_date']): ?>
                                            <br><small style="color:#15803D;"><b>Returned:</b> <?= e(fmt_dt($loan['actual_return_date'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($loan['status']) ?>"><?= e(strtoupper($loan['status'])) ?></span><br>
                                        <?php if ($loan['status'] === 'pending'): ?>
                                            <small style="color:var(--text-muted);">Waiting for Teacher approval.</small><br>
                                            <form method="POST" action="dashboard.php" class="inline-form" data-confirm="Cancel this borrowing request?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="cancel_request">
                                                <input type="hidden" name="borrowing_id" value="<?= (int) $loan['id'] ?>">
                                                <button type="submit" class="btn-cancel-req">✕ Cancel request</button>
                                            </form>
                                        <?php elseif ($loan['status'] === 'approved'): ?>
                                            <small style="color:#15803D; font-weight:600;">Approved by <?= e($loan['approver_name'] ?? 'Teacher') ?>! Go to Multimedia Lab with your Student ID Card.</small><br>
                                            <a href="receipt.php?code=<?= urlencode($loan['borrowing_code']) ?>" target="_blank" rel="noopener" class="btn-slip">🖨️ Print Approval Slip</a>
                                        <?php elseif ($loan['status'] === 'overdue'): ?>
                                            <small style="color:#DC2626; font-weight:600;">Overdue! Please return the gear immediately.</small><br>
                                            <a href="receipt.php?code=<?= urlencode($loan['borrowing_code']) ?>" target="_blank" rel="noopener" class="btn-slip">🖨️ View Borrowing Slip</a>
                                        <?php elseif (in_array($loan['status'], ['borrowed', 'returned'], true)): ?>
                                            <a href="receipt.php?code=<?= urlencode($loan['borrowing_code']) ?>" target="_blank" rel="noopener" class="btn-slip">🖨️ View Borrowing Slip</a>
                                        <?php elseif ($loan['status'] === 'rejected'): ?>
                                            <small style="color:#DC2626;">Reason: <?= e($loan['rejection_reason'] ?: 'Not specified') ?></small>
                                        <?php elseif ($loan['status'] === 'cancelled'): ?>
                                            <small style="color:var(--text-muted);">You cancelled this request.</small>
                                        <?php endif; ?>
                                        <?php if (!empty($loan['permission_letter_url'])): ?>
                                            <br><a href="../letter.php?code=<?= urlencode($loan['borrowing_code']) ?>" target="_blank" rel="noopener" class="link-letter">📄 My letter</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?= pagination_html($pg, ['tab' => 'history', 'status' => $statusFilter]) ?>
                <?php endif; ?>
            </div>
        </div>

    </main>

    <?= i18n_js(['Showing {shown} of {total} items','{n} Equipment Selected','Remove','Return time must be after pickup time.','Duration: {d} day(s) {h} h','— exceeds the {n}-day limit.','Already booked for your dates','Under maintenance','Not returned yet','Select This Gear','Unavailable','Unavailable for these dates','The permission letter is too large.','Please select at least 1 equipment.','Please fill in the event and organization name.','Please choose pickup and return date & time.','Maximum borrowing duration is {n} days.','Pickup time cannot be in the past.','Submitting…']) ?>
    <script src="../assets/js/i18n.js"></script>
    <script src="../assets/js/student-dashboard.js"></script>
</body>
</html>
