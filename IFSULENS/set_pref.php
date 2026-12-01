<?php
/** Ganti bahasa/tema dengan cepat (dipakai tombol kecil di halaman publik). Hanya POST + CSRF. */
define('NO_I18N', true);
require 'config.php';

$back = (string) ($_POST['back'] ?? '');
// hanya path lokal yang aman (cegah open redirect)
if (!preg_match('#^/[A-Za-z0-9_./?=&%\-]*$#', $back) || str_starts_with($back, '//')) {
    $back = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($back);
}
if (!hash_equals(csrf_token(), (string) ($_POST['csrf_token'] ?? ''))) {
    redirect($back);
}

$lang  = in_array($_POST['language'] ?? '', APP_LANGS, true) ? $_POST['language'] : app_lang();
$theme = in_array($_POST['theme'] ?? '', APP_THEMES, true) ? $_POST['theme'] : app_theme();

if (!empty($_SESSION['user_id'])) {
    $pdo->prepare('UPDATE users SET language = ?, theme = ? WHERE id = ?')->execute([$lang, $theme, (int) $_SESSION['user_id']]);
}
$_SESSION['lang']  = $lang;
$_SESSION['theme'] = $theme;
set_pref_cookies($lang, $theme);
redirect($back);
