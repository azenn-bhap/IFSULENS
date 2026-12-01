<?php
/**
 * Preferensi tampilan (bahasa & tema) dan penerjemah antarmuka.
 *
 * Bahasa sumber adalah English. Bila bahasa = 'id', seluruh HTML yang dihasilkan halaman
 * diterjemahkan di akhir request memakai kamus includes/lang/id.php (key = teks English,
 * value = teks Indonesia). Yang diterjemahkan HANYA teks antar-tag dan atribut
 * placeholder/title/aria-label/data-confirm/confirm(), jadi data dari database
 * (nama, kode, catatan) tidak pernah tersentuh.
 *
 * Kunci kamus boleh memakai %s sebagai penampung bagian dinamis, misalnya:
 *   'Borrowing request (%s) submitted!' => 'Pengajuan peminjaman (%s) terkirim!'
 */

const APP_LANGS  = ['en', 'id'];
const APP_THEMES = ['light', 'dark', 'auto'];

// ============================================================================
// Preferensi
// ============================================================================

function app_lang(): string
{
    $l = $_SESSION['lang'] ?? ($_COOKIE['ifsu_lang'] ?? 'en');
    return in_array($l, APP_LANGS, true) ? $l : 'en';
}

function app_theme(): string
{
    $t = $_SESSION['theme'] ?? ($_COOKIE['ifsu_theme'] ?? 'light');
    return in_array($t, APP_THEMES, true) ? $t : 'light';
}

/** Mode awal untuk atribut data-mode (mode 'auto' diselesaikan oleh assets/js/theme.js). */
function app_mode(): string
{
    return app_theme() === 'dark' ? 'dark' : 'light';
}

/** Atribut untuk tag <html>. */
function html_attrs(): string
{
    return 'lang="' . e(app_lang()) . '" data-theme="' . e(app_theme()) . '" data-mode="' . e(app_mode()) . '"';
}

function set_pref_cookies(string $lang, string $theme): void
{
    if (headers_sent()) {
        return;
    }
    $opts = ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax',
             'httponly' => true, 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')];
    setcookie('ifsu_lang', $lang, $opts);
    setcookie('ifsu_theme', $theme, $opts);
    $_COOKIE['ifsu_lang']  = $lang;
    $_COOKIE['ifsu_theme'] = $theme;
}

/** Terapkan preferensi dari baris user (dipanggil saat login & tiap request ber-login). */
function apply_user_prefs(array $user): void
{
    $lang  = in_array($user['language'] ?? '', APP_LANGS, true) ? $user['language'] : 'en';
    $theme = in_array($user['theme'] ?? '', APP_THEMES, true) ? $user['theme'] : 'light';
    $changed = (($_SESSION['lang'] ?? null) !== $lang) || (($_SESSION['theme'] ?? null) !== $theme)
        || (($_COOKIE['ifsu_lang'] ?? null) !== $lang) || (($_COOKIE['ifsu_theme'] ?? null) !== $theme);
    $_SESSION['lang']  = $lang;
    $_SESSION['theme'] = $theme;
    if ($changed) {
        set_pref_cookies($lang, $theme);
    }
}

// ============================================================================
// Kamus & penerjemah
// ============================================================================

/**
 * Kamus dimuat sekali. Kunci dengan penampung:
 *   %s = bagian dinamis yang disalin apa adanya (nama, kode, angka)
 *   %t = bagian dinamis yang ikut diterjemahkan bila cocok kunci persis (mis. peran STUDENT -> SISWA)
 * @return array{exact: array<string,string>, patterns: array<int, array{0:string,1:string,2:string[]}>, raw: array<string,string>}
 */
function i18n_dict(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $file = __DIR__ . '/lang/id.php';
    $raw = is_file($file) ? require $file : [];
    $cache = ['exact' => [], 'patterns' => [], 'raw' => $raw];
    foreach ($raw as $en => $id) {
        if (preg_match('/%[st]/', $en)) {
            $types = [];
            $parts = preg_split('/(%[st])/', $en, -1, PREG_SPLIT_DELIM_CAPTURE);
            $regex = '';
            foreach ($parts as $part) {
                if ($part === '%s' || $part === '%t') {
                    $types[] = $part;
                    $regex .= '(.+?)';
                } else {
                    $regex .= preg_quote($part, '/');
                }
            }
            $cache['patterns'][] = ['/^' . $regex . '$/us', $id, $types];
        } else {
            $cache['exact'][$en] = $id;
        }
    }
    return $cache;
}

function i18n_lookup(string $s): ?string
{
    $d = i18n_dict();
    if (isset($d['exact'][$s])) {
        return $d['exact'][$s];
    }
    foreach ($d['patterns'] as [$regex, $tpl, $types]) {
        if (preg_match($regex, $s, $m)) {
            array_shift($m);
            $i = 0;
            return preg_replace_callback('/%s/', function () use (&$i, $m, $types, $d) {
                $val = $m[$i] ?? '';
                if (($types[$i] ?? '%s') === '%t') {
                    $val = $d['exact'][$val] ?? $val;
                }
                $i++;
                return $val;
            }, $tpl);
        }
    }
    return null;
}

function i18n_log_miss(string $s): void
{
    $log = getenv('I18N_LOG');
    if ($log) {
        file_put_contents($log, $s . "\n", FILE_APPEND);
    }
}

/** Singkatan bulan English -> Indonesia untuk tanggal seperti "02 Dec 2026". */
function i18n_months(string $s): string
{
    return preg_replace_callback('/\b(\d{1,2}) (May|Aug|Oct|Dec)\b/', function ($m) {
        $map = ['May' => 'Mei', 'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des'];
        return $m[1] . ' ' . $map[$m[2]];
    }, $s);
}

function i18n_translate_text(string $raw): string
{
    if (!preg_match('/^(\s*)(.*?)(\s*)$/us', $raw, $m)) {
        return $raw;
    }
    [, $lead, $core, $trail] = $m;
    if ($core === '' || !preg_match('/\p{L}/u', $core)) {
        return $raw;
    }
    $decoded = html_entity_decode(preg_replace('/\s+/u', ' ', $core), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $tr = i18n_lookup($decoded);
    if ($tr === null) {
        $withMonths = i18n_months($decoded);
        if ($withMonths !== $decoded) {
            return $lead . htmlspecialchars($withMonths, ENT_NOQUOTES, 'UTF-8') . $trail;
        }
        i18n_log_miss($decoded);
        return $raw;
    }
    return $lead . htmlspecialchars(i18n_months($tr), ENT_NOQUOTES, 'UTF-8') . $trail;
}

function i18n_translate_tag(string $tag): string
{
    $tag = preg_replace_callback('/\b(placeholder|title|aria-label|data-confirm)="([^"]*)"/u', function ($m) {
        $val = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('/\p{L}/u', $val)) {
            return $m[0];
        }
        $tr = i18n_lookup($val);
        if ($tr === null) {
            i18n_log_miss('[attr] ' . $val);
            return $m[0];
        }
        return $m[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
    }, $tag);

    // confirm('...') di dalam onsubmit/onclick
    return preg_replace_callback("/confirm\\('([^']*)'\\)/u", function ($m) {
        $tr = i18n_lookup(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($tr === null) {
            i18n_log_miss('[confirm] ' . $m[1]);
            return $m[0];
        }
        return "confirm('" . htmlspecialchars(addcslashes($tr, "'\\"), ENT_QUOTES, 'UTF-8') . "')";
    }, $tag);
}

/** Callback ob_start: terjemahkan halaman HTML bila bahasa = id. */
function i18n_filter(string $html)
{
    try {
        if (app_lang() !== 'id' || $html === '') {
            return false; // false = keluarkan apa adanya
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
                return false; // JSON, gambar, dll.
            }
        }
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $skip = null;
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($i % 2 === 1) { // tag
                if (preg_match('/^<\s*(script|style)\b/i', $part, $m)) {
                    $skip = strtolower($m[1]);
                } elseif (preg_match('/^<\s*\/\s*(script|style)\b/i', $part)) {
                    $skip = null;
                } elseif ($part[1] !== '!' && $part[1] !== '/') {
                    $parts[$i] = i18n_translate_tag($part);
                }
                continue;
            }
            if ($skip === null) {
                $parts[$i] = i18n_translate_text($part);
            }
        }
        return implode('', $parts);
    } catch (Throwable $e) {
        error_log('[IFSU Lens] i18n_filter: ' . $e->getMessage());
        return false;
    }
}

/** Terjemahan eksplisit di PHP: t('Hello %s', $name). */
function t(string $en, ...$args): string
{
    $out = (app_lang() === 'id') ? (i18n_dict()['raw'][$en] ?? $en) : $en;
    return $args ? vsprintf($out, $args) : $out;
}

/**
 * Tag <script> berisi teks terjemahan untuk JavaScript (window.I18N).
 * @param string[] $keys teks English yang dipakai JS lewat T('...')
 */
function i18n_js(array $keys): string
{
    $map = [];
    if (app_lang() === 'id') {
        foreach ($keys as $k) {
            $tr = i18n_dict()['exact'][$k] ?? null;
            if ($tr !== null) {
                $map[$k] = $tr;
            }
        }
    }
    return '<script>window.I18N = ' . json_encode($map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
}
