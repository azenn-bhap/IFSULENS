<?php
require '../config.php';

// Slip hanya boleh dilihat pemiliknya; guru & admin boleh melihat semua.
$user = require_role($pdo, ['student', 'teacher', 'admin'], '../');

$code   = (string) ($_GET['code'] ?? '');
$sql    = "
    SELECT b.*, u.full_name, u.identity_number, u.class_or_unit, t.full_name AS approver_name, t.identity_number AS approver_nip
    FROM borrowings b
    JOIN users u ON b.user_id = u.id
    LEFT JOIN users t ON b.approved_by = t.id
    WHERE b.borrowing_code = ?";
$params = [$code];
if ($user['role'] === 'student') {
    $sql .= ' AND b.user_id = ?';
    $params[] = (int) $user['id'];
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$loan = $stmt->fetch();

if (!$loan) {
    http_response_code(404);
    exit('Borrowing record not found.');
}
if (!in_array($loan['status'], ['approved', 'borrowed', 'overdue', 'returned'], true)) {
    http_response_code(403);
    exit('The borrowing slip is only available after the request has been approved.');
}

// Ambil daftar alat
$itemsStmt = $pdo->prepare("
    SELECT e.item_code, e.name, e.included_accessories
    FROM borrowing_details bd
    JOIN equipments e ON bd.equipment_id = e.id
    WHERE bd.borrowing_id = ?
");
$itemsStmt->execute([$loan['id']]);
$items = $itemsStmt->fetchAll();

$backUrl = dashboard_for_role($user['role'], '../') . ($user['role'] === 'student' ? '?tab=history' : '');
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <title>Borrowing Slip - <?= e($loan['borrowing_code']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/receipt.css">
    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/dark.css">
</head>
<body>

    <div class="slip">
        <div class="header">
            <div>
                <h2>SMK INFORMATIKA SUMEDANG</h2>
                <p>Multimedia Laboratory — Official Equipment Borrowing Slip (IFSU Lens)</p>
            </div>
            <div class="code-box">
                <span>BORROWING CODE</span>
                <b><?= e($loan['borrowing_code']) ?></b>
            </div>
        </div>

        <div class="info-grid">
            <div><small>Borrower Name</small><b><?= e($loan['full_name']) ?></b></div>
            <div><small>Student ID (NIS)</small><b><?= e($loan['identity_number']) ?></b></div>
            <div><small>Class / Organization</small><b><?= e($loan['class_or_unit']) ?> — <?= e($loan['organization_name']) ?></b></div>
            <div><small>Event / Purpose</small><b><?= e($loan['event_name']) ?></b></div>
            <div><small>Pickup Schedule</small><b><?= date('d M Y, H:i', strtotime($loan['borrow_date'])) ?> WIB</b></div>
            <div><small>Return Deadline</small><b><?= date('d M Y, H:i', strtotime($loan['return_date'])) ?> WIB</b></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:40px;">No</th>
                    <th>Asset Code</th>
                    <th>Equipment Name</th>
                    <th>Included Accessories Checklist</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $item): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td><b><?= e($item['item_code']) ?></b></td>
                        <td><?= e($item['name']) ?></td>
                        <td><?= e($item['included_accessories']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p style="font-size:12px; color:#475569; line-height:1.5;">
            <b>Note:</b> Borrower must hand over their active <b>Student ID Card (Kartu Pelajar)</b> as collateral upon pickup and return all accessories on time in good condition.
        </p>

        <div class="signatures">
            <div>
                <span>Borrower,</span>
                <div class="sig-space"></div>
                <b><u><?= e($loan['full_name']) ?></u></b>
            </div>
            <div>
                <span>Approved by Advisor/Teacher,</span>
                <div class="sig-space">
                    <?php if (in_array($loan['status'], ['approved', 'borrowed', 'overdue', 'returned'], true)): ?>
                        <div class="digital-stamp">DIGITALLY APPROVED</div>
                    <?php endif; ?>
                </div>
                <b><u><?= e($loan['approver_name'] ?: '....................') ?></u></b>
            </div>
            <div>
                <span>Lab Multimedia Admin,</span>
                <div class="sig-space"></div>
                <b><u>( .......................... )</u></b>
            </div>
        </div>
    </div>

    <div class="actions">
        <a href="<?= e($backUrl) ?>" class="btn btn-back">&larr; Back to Dashboard</a>
        <button onclick="window.print()" class="btn btn-print">🖨️ Print Slip / Save PDF</button>
    </div>

</body>
</html>