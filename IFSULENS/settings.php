<?php
require 'config.php';

// Semua peran (student, teacher, admin) memakai halaman pengaturan yang sama.
$user = require_role($pdo, ['student', 'teacher', 'admin']);
$uid  = (int) $user['id'];

$flash = flash_get();
$msg   = $flash['success'] ?? '';
$error = $flash['error'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('settings.php');
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {

            case 'upload_avatar':
                [$path, $err] = save_avatar($_FILES['avatar'] ?? [], $uid);
                if ($err) {
                    flash_set('error', $err);
                    break;
                }
                $pdo->prepare('UPDATE users SET avatar_url = ? WHERE id = ?')->execute([$path, $uid]);
                delete_upload($user['avatar_url']);
                flash_set('success', 'Profile photo updated.');
                break;

            case 'remove_avatar':
                $pdo->prepare('UPDATE users SET avatar_url = NULL WHERE id = ?')->execute([$uid]);
                delete_upload($user['avatar_url']);
                flash_set('success', 'Profile photo removed.');
                break;

            case 'save_prefs':
                $theme = $_POST['theme'] ?? '';
                $lang  = $_POST['language'] ?? '';
                if (!in_array($theme, APP_THEMES, true) || !in_array($lang, APP_LANGS, true)) {
                    flash_set('error', 'Invalid appearance or language option.');
                    break;
                }
                $pdo->prepare('UPDATE users SET theme = ?, language = ? WHERE id = ?')->execute([$theme, $lang, $uid]);
                apply_user_prefs(['theme' => $theme, 'language' => $lang]);
                flash_set('success', 'Appearance and language saved.');
                break;

            case 'change_password':
                $key     = 'chpw:' . $uid;
                $current = (string) ($_POST['current_password'] ?? '');
                $new     = (string) ($_POST['new_password'] ?? '');
                $confirm = (string) ($_POST['confirm_password'] ?? '');

                if (login_is_locked($pdo, $key)) {
                    flash_set('error', 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.');
                } elseif ($current === '' || $new === '' || $confirm === '') {
                    flash_set('error', 'Please fill in all password fields.');
                } elseif (!password_verify($current, $user['password'])) {
                    login_record_failure($pdo, $key);
                    flash_set('error', 'Your current password is incorrect.');
                } elseif (strlen($new) < MIN_PASSWORD_LENGTH) {
                    flash_set('error', 'New password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.');
                } elseif ($new !== $confirm) {
                    flash_set('error', 'Password confirmation does not match.');
                } elseif (hash_equals($current, $new)) {
                    flash_set('error', 'The new password must be different from the current one.');
                } else {
                    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                    login_clear_failures($pdo, $key);
                    session_regenerate_id(true);
                    flash_set('success', 'Password changed successfully.');
                }
                break;
        }
    } catch (Throwable $e) {
        log_error($e);
        flash_set('error', 'Something went wrong while saving. Please try again.');
    }
    redirect('settings.php');
}

$backUrl  = dashboard_for_role($user['role']);
$roleName = ['student' => 'Student', 'teacher' => 'Teacher / Advisor', 'admin' => 'Lab Admin'][$user['role']] ?? 'User';
$theme    = $user['theme'];
$lang     = $user['language'];
?>
<!DOCTYPE html>
<html <?= html_attrs() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - IFSU Lens</title>
    <script src="assets/js/theme.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/settings.css">
    <link rel="stylesheet" href="assets/css/common.css">
    <link rel="stylesheet" href="assets/css/dark.css">
</head>
<body>

    <header class="top-navbar">
        <a href="<?= e($backUrl) ?>" class="brand-logo">📷 IFSU <span>Lens</span></a>
        <div class="nav-right">
            <a href="<?= e($backUrl) ?>" class="nav-link">&larr; Back to Dashboard</a>
            <form method="POST" action="logout.php" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="icon-btn" title="Sign Out" aria-label="Sign out">⏻</button>
            </form>
        </div>
    </header>

    <main class="set-wrap">

        <?php if ($msg): ?><div class="alert-success" role="status"><?= e($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <!-- Profil + foto -->
        <section class="set-card profile-card">
            <?= avatar_html($user, '', 'avatar-xl') ?>
            <div class="profile-info">
                <h2><?= e($user['full_name']) ?></h2>
                <p><?= e($user['identity_number']) ?> • <?= e($roleName) ?></p>
                <p class="muted"><?= e($user['class_or_unit']) ?></p>
            </div>
            <div class="profile-actions">
                <form method="POST" action="settings.php" enctype="multipart/form-data" class="avatar-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_avatar">
                    <label class="btn-outline" for="avatarInput">📷 Choose photo</label>
                    <input type="file" id="avatarInput" name="avatar" accept="image/jpeg,image/png,image/webp" hidden data-max-bytes="<?= AVATAR_MAX_BYTES ?>">
                    <button type="submit" class="btn-primary" id="avatarSave" hidden>Save photo</button>
                </form>
                <?php if (!empty($user['avatar_url'])): ?>
                    <form method="POST" action="settings.php" class="inline-form" data-confirm="Remove your profile photo?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_avatar">
                        <button type="submit" class="btn-link-danger">Remove photo</button>
                    </form>
                <?php endif; ?>
                <small class="field-hint">JPG, PNG or WEBP, max <?= (int) (AVATAR_MAX_BYTES / 1048576) ?> MB. It will be cropped to a square.</small>
                <p class="form-error" id="avatarError" hidden></p>
            </div>
        </section>

        <div class="set-grid">
            <!-- Tampilan & bahasa -->
            <section class="set-card">
                <h3>🎨 Appearance &amp; Language</h3>
                <form method="POST" action="settings.php" id="prefsForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_prefs">

                    <fieldset class="choice-group">
                        <legend>Theme</legend>
                        <?php foreach (['light' => ['☀️', 'Light'], 'dark' => ['🌙', 'Dark'], 'auto' => ['💻', 'Auto (follow device)']] as $val => [$icon, $label]): ?>
                            <label class="choice">
                                <input type="radio" name="theme" value="<?= e($val) ?>" <?= $theme === $val ? 'checked' : '' ?>>
                                <span><?= $icon ?> <?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <fieldset class="choice-group">
                        <legend>Language</legend>
                        <?php foreach (['en' => 'English', 'id' => 'Bahasa Indonesia'] as $val => $label): ?>
                            <label class="choice">
                                <input type="radio" name="language" value="<?= e($val) ?>" <?= $lang === $val ? 'checked' : '' ?>>
                                <span>🌐 <?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <button type="submit" class="btn-primary">Save preferences</button>
                </form>
            </section>

            <!-- Ganti password -->
            <section class="set-card">
                <h3>🔐 Change Password</h3>
                <form method="POST" action="settings.php" id="pwForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-group">
                        <label for="current_password">Current password</label>
                        <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">New password (min. <?= MIN_PASSWORD_LENGTH ?> characters)</label>
                        <input type="password" id="new_password" name="new_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm new password</label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password" required>
                    </div>
                    <label class="show-pw"><input type="checkbox" id="showPw"> Show passwords</label>
                    <p class="form-error" id="pwError" role="alert" hidden></p>
                    <button type="submit" class="btn-primary">Update password</button>
                </form>
            </section>
        </div>

    </main>

    <?= i18n_js(['Passwords do not match.', 'Password is too short.', 'The photo is too large.']) ?>
    <script src="assets/js/i18n.js"></script>
    <script src="assets/js/settings.js"></script>
</body>
</html>
