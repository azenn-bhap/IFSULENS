<?php
require 'config.php';

// Jika sudah login, langsung arahkan ke dashboard masing-masing role
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    redirect(dashboard_for_role($_SESSION['role']));
}

$error = '';
$identity_number = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('login.php');
    $identity_number = trim($_POST['identity_number'] ?? '');
    $password        = $_POST['password'] ?? '';

    if ($identity_number === '' || $password === '') {
        $error = "Please enter your NIS/NIP and password.";
    } elseif (login_is_locked($pdo, $identity_number)) {
        $error = "Too many failed attempts. Please wait " . LOGIN_LOCK_MINUTES . " minutes and try again.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE identity_number = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$identity_number]);
        $user = $stmt->fetch();

        // password_verify tetap dijalankan walau user tidak ada (waktu respons seragam)
        $hash = $user['password'] ?? '$2y$10$usesomesillystringforsaltuOK0Q1l3y5r5hQp9dY3Qk3m5mXl8eC';
        $ok   = password_verify($password, $hash);

        if ($user && $ok) {
            login_clear_failures($pdo, $identity_number);
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user($user);
            redirect(dashboard_for_role($user['role']));
        }

        login_record_failure($pdo, $identity_number);
        $error = "Invalid NIS/NIP or password. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - IFSU Lens</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/login.css">
    <link rel="stylesheet" href="assets/css/common.css">
    <link rel="stylesheet" href="assets/css/dark.css">
</head>
<body>

    <header class="top-navbar">
        <a href="index.php" class="brand-logo">📷 IFSU <span>Lens</span></a>
        <div style="display:flex;gap:10px;align-items:center;">
            <?php include __DIR__ . '/includes/quick_prefs.php'; ?>
            <a href="index.php" class="nav-link">&larr; Back to Catalog</a>
        </div>
    </header>

    <div class="auth-container">
        <div class="auth-card">
            <!-- Left Panel -->
            <div class="gradient-panel">
                <div class="school-pill">
                    <span class="dot-amber"></span>
                    SMK INFORMATIKA SUMEDANG
                </div>

                <div class="panel-content">
                    <h1>Multimedia Lab Equipment Portal.</h1>
                    <p>Sign in with your NIS or NIP to borrow cameras, review student requests, or manage lab inventory.</p>
                </div>

                <div class="feature-mini-cards">
                    <div class="mini-item">📷 Live Camera & Lens Availability</div>
                    <div class="mini-item">🛡️ Fast Digital Teacher Approval</div>
                    <div class="mini-item">🖨️ Instant Printable Borrowing Slip</div>
                </div>
            </div>

            <!-- Right Form -->
            <div class="form-area">
                <div class="form-head">
                    <div class="title-icon">🔐</div>
                    <div>
                        <h2>Welcome Back</h2>
                        <p>Sign in to access your dashboard</p>
                    </div>
                </div>

                <?php $flash = flash_get(); if (!$error && $flash['error']) { $error = $flash['error']; } ?>
                <?php if (!empty($flash['success'])): ?>
                    <div class="alert-success"><?= e($flash['success']) ?></div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="alert-error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label for="identity_number">NIS / NIP (Login ID)</label>
                        <input type="text" name="identity_number" id="identity_number" value="<?= e($identity_number) ?>" placeholder="Enter your NIS or NIP" autocomplete="username" required autofocus>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" name="password" id="password" placeholder="Enter your password" autocomplete="current-password" required>
                    </div>

                    <button type="submit" class="btn-cta">Sign In to Dashboard &rarr;</button>
                </form>

                <div class="form-footer">
                    Student without an account? <a href="register.php">Create Student Account</a>
                </div>
            </div>
        </div>
    </div>

</body>
</html>