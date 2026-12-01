<?php
require 'config.php';

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    redirect(dashboard_for_role($_SESSION['role']));
}

$error = '';
$success = '';
$old = ['identity_number' => '', 'full_name' => '', 'email' => '', 'class_or_unit' => '', 'phone_number' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('register.php');
    $role = 'student'; // pendaftaran publik selalu student
    foreach ($old as $k => $_) {
        $old[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $password     = $_POST['password'] ?? '';
    $confirm_pass = $_POST['confirm_password'] ?? '';
    $phone        = preg_replace('/[\s\-]/', '', $old['phone_number']);

    if (in_array('', [$old['identity_number'], $old['full_name'], $old['email'], $old['class_or_unit'], $phone], true) || $password === '') {
        $error = "Please fill in all required fields.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{4,30}$/', $old['identity_number'])) {
        $error = "NIS must be 4-30 characters (letters, numbers, dot, dash or underscore).";
    } elseif (mb_strlen($old['full_name']) > 100 || mb_strlen($old['class_or_unit']) > 50) {
        $error = "Name or class is too long.";
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 100) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match('/^(\+62|62|0)8[0-9]{7,12}$/', $phone)) {
        $error = "Please enter a valid Indonesian WhatsApp number (e.g. 08123456789).";
    } elseif (strlen($password) < MIN_PASSWORD_LENGTH) {
        $error = "Password must be at least " . MIN_PASSWORD_LENGTH . " characters long.";
    } elseif ($password !== $confirm_pass) {
        $error = "Password confirmation does not match.";
    } else {
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE identity_number = ? OR email = ? LIMIT 1");
        $checkStmt->execute([$old['identity_number'], $old['email']]);

        if ($checkStmt->fetch()) {
            $error = "Student ID (NIS) or Email is already registered.";
        } else {
            try {
                $pdo->prepare("
                    INSERT INTO users (identity_number, full_name, email, password, role, class_or_unit, phone_number)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $old['identity_number'], $old['full_name'], $old['email'],
                    password_hash($password, PASSWORD_DEFAULT), $role, $old['class_or_unit'], $phone,
                ]);
                flash_set('success', 'Student account created successfully! You can now sign in.');
                redirect('login.php');
            } catch (PDOException $e) {
                $error = ($e->getCode() === '23000')
                    ? "Student ID (NIS) or Email is already registered."
                    : "Failed to create account. Please try again.";
                if ($e->getCode() !== '23000') { log_error($e); }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <script src="assets/js/theme.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration - IFSU Lens</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/register.css">
    <link rel="stylesheet" href="assets/css/common.css">
    <link rel="stylesheet" href="assets/css/dark.css">
</head>
<body>

    <header class="top-navbar">
        <a href="index.php" class="brand-logo">📷 IFSU <span>Lens</span></a>
        <div style="display:flex;gap:10px;align-items:center;">
            <?php include __DIR__ . '/includes/quick_prefs.php'; ?>
            <a href="login.php" class="nav-link">Sign In &rarr;</a>
        </div>
    </header>

    <div class="auth-container">
        <div class="auth-card">
            <!-- Left Panel -->
            <div class="gradient-panel">
                <div class="school-pill">
                    <span class="dot-amber"></span>
                    STUDENT PORTAL REGISTRATION
                </div>

                <div class="panel-content">
                    <h1>Join IFSU Lens Equipment Portal.</h1>
                    <p>Register using your active Student ID (NIS) to check camera availability and submit documentation requests.</p>
                </div>

                <div class="steps-list">
                    <div class="step-item"><span class="step-badge">1</span> Register with valid school NIS</div>
                    <div class="step-item"><span class="step-badge">2</span> Pick gear & upload permission letter</div>
                    <div class="step-item"><span class="step-badge">3</span> Pick up at Lab with Student ID Card</div>
                </div>
            </div>

            <!-- Right Form -->
            <div class="form-area">
                <div class="form-head">
                    <div class="title-icon">🎓</div>
                    <div>
                        <h2>Create Student Account</h2>
                        <p>Fill in your school details below</p>
                    </div>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="identity_number">NIS (Student ID) *</label>
                            <input type="text" name="identity_number" id="identity_number" value="<?= e($old['identity_number']) ?>" placeholder="e.g. 232410089" maxlength="30" required>
                        </div>

                        <div class="form-group">
                            <label for="class_or_unit">Class / Extracurricular *</label>
                            <input type="text" name="class_or_unit" id="class_or_unit" value="<?= e($old['class_or_unit']) ?>" placeholder="e.g. XI RPL 2 / OSIS" maxlength="50" required>
                        </div>

                        <div class="form-group full-width">
                            <label for="full_name">Full Name *</label>
                            <input type="text" name="full_name" id="full_name" value="<?= e($old['full_name']) ?>" placeholder="Enter your full name" maxlength="100" required>
                        </div>

                        <div class="form-group">
                            <label for="email">Active Email *</label>
                            <input type="email" name="email" id="email" value="<?= e($old['email']) ?>" placeholder="name@smkifsu.sch.id" maxlength="100" required>
                        </div>

                        <div class="form-group">
                            <label for="phone_number">WhatsApp Number *</label>
                            <input type="text" name="phone_number" id="phone_number" value="<?= e($old['phone_number']) ?>" placeholder="08xxxxxxxxxx" inputmode="tel" maxlength="20" required>
                        </div>

                        <div class="form-group">
                            <label for="password">Password (min. 8 chars) *</label>
                            <input type="password" name="password" id="password" placeholder="Create password" minlength="8" autocomplete="new-password" required>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Confirm Password *</label>
                            <input type="password" name="confirm_password" id="confirm_password" placeholder="Repeat password" minlength="8" autocomplete="new-password" required>
                        </div>
                    </div>

                    <button type="submit" class="btn-cta">Register Student Account</button>
                </form>

                <div class="form-footer">
                    Already registered? <a href="login.php">Sign In Here</a>
                </div>
            </div>
        </div>
    </div>

</body>
</html>