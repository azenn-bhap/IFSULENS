<?php
/**
 * IFSU Lens — konfigurasi utama.
 *
 * Kredensial database bisa diganti lewat environment variable (DB_HOST, DB_NAME,
 * DB_USER, DB_PASS) atau lewat file config.local.php (tidak ikut di-commit) yang
 * me-return array ['host'=>..., 'name'=>..., 'user'=>..., 'pass'=>...].
 */

define('APP_ROOT', __DIR__);
define('APP_DEBUG', false);          // true hanya saat development

// ---- Aturan bisnis ----------------------------------------------------------
const BORROW_MAX_DAYS      = 7;                  // durasi pinjam maksimum
const LETTER_MAX_BYTES     = 5 * 1024 * 1024;    // surat izin 5 MB
const PHOTO_MAX_BYTES      = 3 * 1024 * 1024;    // foto alat 3 MB
const AVATAR_MAX_BYTES     = 3 * 1024 * 1024;    // foto profil 3 MB
const LOGIN_MAX_ATTEMPTS   = 5;                  // gagal login sebelum dikunci sementara
const LOGIN_LOCK_MINUTES   = 15;
const PER_PAGE             = 10;                 // baris per halaman (riwayat)
const MIN_PASSWORD_LENGTH  = 8;

// ---- Zona waktu: PHP dan MySQL harus sama -----------------------------------
date_default_timezone_set('Asia/Jakarta');

// ---- Header keamanan dasar ---------------------------------------------------
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

// ---- Error handling: jangan bocorkan detail ke pengguna ----------------------
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $e) {
    error_log('[IFSU Lens] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo APP_DEBUG
        ? '<pre>' . htmlspecialchars((string) $e) . '</pre>'
        : 'Something went wrong on our side. Please try again in a moment.';
    exit;
});

// ---- Session yang lebih aman -------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
}

// ---- Database -----------------------------------------------------------------
$local = is_file(__DIR__ . '/config.local.php') ? (require __DIR__ . '/config.local.php') : [];
$host     = $local['host'] ?? getenv('DB_HOST') ?: 'localhost';
$dbname   = $local['name'] ?? getenv('DB_NAME') ?: 'db_ifsu_lens';
$username = $local['user'] ?? getenv('DB_USER') ?: 'root';
$password = $local['pass'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
        ]
    );
} catch (PDOException $e) {
    error_log('[IFSU Lens] DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    die('Database connection failed. Please contact the Lab Admin.');
}

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/includes/borrowing.php';

// Terjemahan antarmuka (bahasa Indonesia) diterapkan di akhir request.
// Endpoint non-HTML (JSON / file) mendefinisikan NO_I18N sebelum require config.php.
if (!defined('NO_I18N')) {
    ob_start('i18n_filter');
}
