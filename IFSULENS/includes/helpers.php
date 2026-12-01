<?php
/**
 * Fungsi bantu umum: escaping, CSRF, flash message, autentikasi, upload, pagination.
 */

// ============================================================================
// Output & utilitas
// ============================================================================

/** Escape untuk HTML (aman untuk null). */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Daftar alat hasil GROUP_CONCAT(... SEPARATOR '|||') -> HTML aman dengan <br>. */
function items_html(?string $concat): string
{
    if ($concat === null || $concat === '') {
        return '-';
    }
    return implode('<br>', array_map('e', explode('|||', $concat)));
}

function fmt_dt(?string $dt, string $format = 'd M Y H:i'): string
{
    if (empty($dt)) {
        return '-';
    }
    $ts = strtotime($dt);
    return $ts ? date($format, $ts) : '-';
}

/** Parse input datetime-local ("2026-12-01T10:00") atau "Y-m-d H:i[:s]" ke DateTime. */
function parse_local_datetime(?string $value): ?DateTime
{
    $value = trim((string) $value);
    foreach (['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt && $dt->format($format) === $value) {
            return $dt;
        }
    }
    return null;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function log_error(Throwable $e): void
{
    error_log('[IFSU Lens] ' . get_class($e) . ': ' . $e->getMessage());
}

// ============================================================================
// Flash message (Post/Redirect/Get)
// ============================================================================

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

/** @return array{success:?string,error:?string} */
function flash_get(): array
{
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return ['success' => $flash['success'] ?? null, 'error' => $flash['error'] ?? null];
}

// ============================================================================
// CSRF
// ============================================================================

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Panggil di awal setiap handler POST. Jika token salah: kembali ke halaman dengan pesan. */
function csrf_require(?string $redirectTo = null): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        flash_set('error', 'Your session expired or the form was invalid. Please try again.');
        redirect($redirectTo ?? ($_SERVER['PHP_SELF'] ?? 'login.php'));
    }
}

// ============================================================================
// Autentikasi
// ============================================================================

function dashboard_for_role(string $role, string $prefix = ''): string
{
    return $prefix . match ($role) {
        'admin'   => 'admin/dashboard.php',
        'teacher' => 'teacher/dashboard.php',
        default   => 'student/dashboard.php',
    };
}

/**
 * Wajib login dengan salah satu role. Data user selalu dibaca ulang dari database,
 * jadi akun yang dinonaktifkan/dihapus atau berubah role langsung kehilangan akses.
 *
 * @param string[] $roles
 * @param string   $prefix prefix path relatif ke root aplikasi ('' atau '../')
 */
function require_role(PDO $pdo, array $roles, string $prefix = ''): array
{
    $uid = $_SESSION['user_id'] ?? null;
    if (!$uid) {
        redirect($prefix . 'login.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();

    if (!$user) {
        session_unset();
        session_destroy();
        redirect($prefix . 'login.php');
    }

    $_SESSION['role']            = $user['role'];
    $_SESSION['full_name']       = $user['full_name'];
    $_SESSION['identity_number'] = $user['identity_number'];
    $_SESSION['class_or_unit']   = $user['class_or_unit'];
    apply_user_prefs($user);

    if (!in_array($user['role'], $roles, true)) {
        redirect(dashboard_for_role($user['role'], $prefix));
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']         = (int) $user['id'];
    $_SESSION['full_name']       = $user['full_name'];
    $_SESSION['identity_number'] = $user['identity_number'];
    $_SESSION['role']            = $user['role'];
    $_SESSION['class_or_unit']   = $user['class_or_unit'];
    $_SESSION['csrf_token']      = bin2hex(random_bytes(32));
    apply_user_prefs($user);
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 45);
}

/**
 * Pembatasan percobaan login: kunci sementara PER AKUN bila terlalu banyak gagal.
 * Batas per-IP sengaja jauh lebih longgar supaya satu IP bersama (jaringan sekolah)
 * tidak mengunci semua orang gara-gara beberapa salah ketik.
 */
const LOGIN_MAX_ATTEMPTS_PER_IP = 40;

function login_is_locked(PDO $pdo, string $identity): bool
{
    $window = 'attempted_at > (NOW() - INTERVAL ' . (int) LOGIN_LOCK_MINUTES . ' MINUTE)';

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE identity_number = ? AND $window");
    $stmt->execute([$identity]);
    if ((int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS) {
        return true;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND $window");
    $stmt->execute([client_ip()]);
    return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS_PER_IP;
}

function login_record_failure(PDO $pdo, string $identity): void
{
    $pdo->prepare('INSERT INTO login_attempts (identity_number, ip_address) VALUES (?, ?)')
        ->execute([substr($identity, 0, 30), client_ip()]);
    // bersihkan catatan lama
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
}

function login_clear_failures(PDO $pdo, string $identity): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE identity_number = ?')->execute([$identity]);
}

// ============================================================================
// Upload file yang aman
// ============================================================================

const UPLOAD_MIME_EXT = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/pdf' => 'pdf',
];

/**
 * Simpan file upload setelah validasi: MIME asli (bukan ekstensi dari klien), ukuran,
 * isi file, dan nama acak. Mengembalikan [path relatif | null, pesan error | null].
 * Jika tidak ada file yang dipilih -> [null, null].
 *
 * @param string[] $allowedMimes
 * @return array{0:?string,1:?string}
 */
function save_upload(array $file, array $allowedMimes, int $maxBytes, string $subdir, string $prefix): array
{
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        return [null, 'File is too large (max ' . round($maxBytes / 1048576) . ' MB).'];
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Upload failed. Please try again.'];
    }
    if ($file['size'] > $maxBytes) {
        return [null, 'File is too large (max ' . round($maxBytes / 1048576) . ' MB).'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $allowedMimes, true) || !isset(UPLOAD_MIME_EXT[$mime])) {
        $names = array_map(fn($m) => strtoupper(UPLOAD_MIME_EXT[$m]), $allowedMimes);
        return [null, 'Invalid file type. Allowed: ' . implode(', ', $names) . '.'];
    }
    if ($mime === 'application/pdf') {
        $head = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($head !== '%PDF-') {
            return [null, 'The PDF file looks corrupted.'];
        }
    } elseif (@getimagesize($file['tmp_name']) === false) {
        return [null, 'The image file looks corrupted.'];
    }

    $dir = APP_ROOT . '/uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return [null, 'Server could not store the file.'];
    }
    $name = $prefix . '_' . bin2hex(random_bytes(10)) . '.' . UPLOAD_MIME_EXT[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return [null, 'Server could not store the file.'];
    }
    @chmod($dir . '/' . $name, 0644);
    return ['uploads/' . $subdir . '/' . $name, null];
}

/** Hapus file di dalam folder uploads/ (aman dari path traversal). */
function delete_upload(?string $relPath): void
{
    if (empty($relPath)) {
        return;
    }
    $base = realpath(APP_ROOT . '/uploads');
    $full = realpath(APP_ROOT . '/' . $relPath);
    if ($base && $full && str_starts_with($full, $base . DIRECTORY_SEPARATOR) && is_file($full)) {
        @unlink($full);
    }
}

// ============================================================================
// Pagination
// ============================================================================

/** @return array{page:int,pages:int,offset:int,per:int} */
function paginate(int $total, int $page, int $per = PER_PAGE): array
{
    $pages = max(1, (int) ceil($total / $per));
    $page  = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per, 'per' => $per];
}

/** HTML pagination sederhana. $params = parameter query lain yang dipertahankan. */
function pagination_html(array $pg, array $params = [], string $pageKey = 'page'): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($params, $pageKey) {
        if ($disabled) {
            return '<span class="pg-btn disabled">' . $label . '</span>';
        }
        $q = http_build_query(array_merge($params, [$pageKey => $p]));
        return '<a class="pg-btn' . ($active ? ' active' : '') . '" href="?' . e($q) . '">' . $label . '</a>';
    };
    $html = '<nav class="pagination" aria-label="Pagination">';
    $html .= $link($pg['page'] - 1, '&larr; Prev', false, $pg['page'] <= 1);
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($i === 1 || $i === $pg['pages'] || abs($i - $pg['page']) <= 1) {
            $html .= $link($i, (string) $i, $i === $pg['page']);
        } elseif (abs($i - $pg['page']) === 2) {
            $html .= '<span class="pg-gap">…</span>';
        }
    }
    $html .= $link($pg['page'] + 1, 'Next &rarr;', false, $pg['page'] >= $pg['pages']);
    return $html . '</nav>';
}


// ============================================================================
// Foto profil
// ============================================================================

/**
 * Lingkaran avatar: foto bila ada, kalau tidak inisial nama.
 * @param string $prefix prefix path relatif ke root aplikasi ('' atau '../')
 */
function avatar_html(array $user, string $prefix = '', string $extraClass = ''): string
{
    $cls = trim('avatar-circle ' . $extraClass);
    if (!empty($user['avatar_url'])) {
        return '<div class="' . e($cls) . ' has-img"><img src="' . e($prefix . $user['avatar_url']) . '" alt=""></div>';
    }
    return '<div class="' . e($cls) . '">' . e(strtoupper(mb_substr((string) $user['full_name'], 0, 2))) . '</div>';
}

/**
 * Simpan foto profil: validasi MIME asli, batasi ukuran, lalu (jika GD tersedia) potong persegi
 * dan kecilkan ke 256x256 JPEG — sekaligus membuang metadata (EXIF/GPS) dan payload tersembunyi.
 *
 * @return array{0:?string,1:?string} [path relatif | null, pesan error | null]
 */
function save_avatar(array $file, int $userId): array
{
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) {
        return [null, 'Please choose a photo first.'];
    }
    if (!function_exists('imagecreatefromstring')) {
        return save_upload($file, ['image/jpeg', 'image/png', 'image/webp'], AVATAR_MAX_BYTES, 'avatars', 'avatar_' . $userId);
    }
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > AVATAR_MAX_BYTES) {
        return [null, 'Photo is too large (max ' . round(AVATAR_MAX_BYTES / 1048576) . ' MB).'];
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Upload failed. Please try again.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return [null, 'Invalid file type. Allowed: JPG, PNG, WEBP.'];
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || $info[0] < 32 || $info[1] < 32) {
        return [null, 'The image file looks corrupted or too small.'];
    }
    if ($info[0] * $info[1] > 25_000_000) { // cegah gambar raksasa menghabiskan memori
        return [null, 'Image dimensions are too large.'];
    }
    $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$src) {
        return [null, 'The image file looks corrupted.'];
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $dst = imagecreatetruecolor(256, 256);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 256, 256, $side, $side);
    imagedestroy($src);

    $dir = APP_ROOT . '/uploads/avatars';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        imagedestroy($dst);
        return [null, 'Server could not store the file.'];
    }
    $name = 'avatar_' . $userId . '_' . bin2hex(random_bytes(8)) . '.jpg';
    $ok = imagejpeg($dst, $dir . '/' . $name, 86);
    imagedestroy($dst);
    if (!$ok) {
        return [null, 'Server could not store the file.'];
    }
    @chmod($dir . '/' . $name, 0644);
    return ['uploads/avatars/' . $name, null];
}
