<?php
define('NO_I18N', true);
require 'config.php';

// Logout hanya lewat POST + token CSRF (mencegah logout paksa lewat link/gambar).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(csrf_token(), (string) ($_POST['csrf_token'] ?? ''))) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    redirect('login.php');
}

redirect(!empty($_SESSION['role']) ? dashboard_for_role($_SESSION['role']) : 'login.php');
