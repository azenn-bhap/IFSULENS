<?php
require 'config.php';

// Ambil semua kamera beserta kategorinya
$equipments =$pdo->query("
    SELECT e.*, c.name AS category_name 
    FROM equipments e 
    JOIN categories c ON e.category_id = c.id 
    ORDER BY FIELD(e.status, 'available', 'borrowed', 'maintenance'), e.id DESC
")->fetchAll();

$totalGear = count($equipments);
$availGear = count(array_filter($equipments, fn($e) =>$e['status'] === 'available'));
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IFSU Lens — SMK Informatika Sumedang Equipment Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="assets/css/common.css">
    <link rel="stylesheet" href="assets/css/dark.css">
</head>
<body>

    <nav class="navbar">
        <a href="index.php" class="brand">📷 IFSU <span>Lens</span></a>
        <div class="nav-btns">
            <?php include __DIR__ . '/includes/quick_prefs.php'; ?>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="<?= e(dashboard_for_role($_SESSION['role'] ?? 'student')) ?>" class="btn-primary">Go to My Dashboard &rarr;</a>
            <?php else: ?>
                <a href="register.php" class="btn-outline">Register</a>
                <a href="login.php" class="btn-primary">Sign In</a>
            <?php endif; ?>
        </div>
    </nav>

    <section class="hero">
        <div class="hero-badge">SMK INFORMATIKA SUMEDANG • MULTIMEDIA LAB</div>
        <h1>Official School Camera & Gear <span>Borrowing Portal</span></h1>
        <p>Check live equipment availability, submit event documentation requests, and get fast digital approval from your extracurricular advisor.</p>
        <div class="hero-stats">
            <div><b><?= $totalGear ?></b><span>Total Equipment</span></div>
            <div><b><?= $availGear ?></b><span>Available Today</span></div>
            <div><b>3 Steps</b><span>Fast Digital Approval</span></div>
        </div>
    </section>

    <section class="container">
        <div class="section-head">
            <div>
                <h2>Live Equipment Availability</h2>
                <p>Real-time status directly synced with Multimedia Lab inventory.</p>
            </div>
            <a href="login.php" class="btn-primary">Borrow Equipment</a>
        </div>

        <div class="gear-grid">
            <?php foreach ($equipments as$eq): ?>
                <div class="card">
                    <div>
                        <?php if (!empty($eq['image_url'])): ?>
                            <img src="<?= e($eq['image_url']) ?>" class="card-img" alt="Gear">
                        <?php else: ?>
                            <div class="card-img">📷</div>
                        <?php endif; ?>
                        <div class="card-body">
                            <div class="meta">
                                <span class="code"><?= e($eq['item_code']) ?> • <?= e($eq['category_name']) ?></span>
                                <span class="badge badge-<?= e($eq['status']) ?>"><?= e(ucfirst($eq['status'])) ?></span>
                            </div>
                            <h3><?= e($eq['name']) ?></h3>
                            <p><b>Includes:</b> <?= e($eq['included_accessories']) ?></p>
                        </div>
                    </div>
                    <div class="card-foot">
                        <?php if ($eq['status'] === 'available'): ?>
                            <a href="login.php">Sign in to Book This Unit &rarr;</a>
                        <?php else: ?>
                            <span style="font-size:12.5px; color:#94A3B8; font-weight:600;">Currently Unavailable</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <footer>
        &copy; <?= date('Y') ?> IFSU Lens — Multimedia Laboratory, SMK Informatika Sumedang.
    </footer>

</body>
</html>