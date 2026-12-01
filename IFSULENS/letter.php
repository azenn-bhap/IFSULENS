<?php
/**
 * Menyajikan file surat izin hanya untuk pemiliknya, guru, dan admin.
 * Pemakaian: letter.php?code=BRW-20261130-0001
 */
define('NO_I18N', true);
require 'config.php';
$user = require_role($pdo, ['student', 'teacher', 'admin']);

$stmt = $pdo->prepare('SELECT user_id, permission_letter_url FROM borrowings WHERE borrowing_code = ? LIMIT 1');
$stmt->execute([(string) ($_GET['code'] ?? '')]);
$loan = $stmt->fetch();

$allowed = $loan && !empty($loan['permission_letter_url'])
    && ($user['role'] !== 'student' || (int) $loan['user_id'] === (int) $user['id']);

if (!$allowed) {
    http_response_code(404);
    exit('File not found.');
}

$base = realpath(APP_ROOT . '/uploads/letters');
$full = realpath(APP_ROOT . '/' . $loan['permission_letter_url']);
if (!$base || !$full || !str_starts_with($full, $base . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    exit('File not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
if (!isset(UPLOAD_MIME_EXT[$mime])) {
    http_response_code(404);
    exit('File not found.');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: inline; filename="letter-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $_GET['code']) . '.' . UPLOAD_MIME_EXT[$mime] . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, no-store');
readfile($full);
