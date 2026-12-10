<?php
declare(strict_types=1);

use App\Core\Settings;

/** HTML-escape for output. Use on every echo of user data. */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Prefixed table name. */
function tbl(string $name): string
{
    return App\Core\DB::prefix() . $name;
}

function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = BASE_PATH . '/config/config.php';
        $config = is_file($file) ? require $file : [];
    }
    if ($key === null) {
        return $config;
    }
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function base_url(string $path = ''): string
{
    $base = rtrim((string)(Settings::get('base_url') ?: config('base_url', '')), '/');
    return $base . '/' . ltrim($path, '/');
}

function admin_url(string $path = ''): string
{
    return base_url('admin' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

function asset_url(string $path): string
{
    $v = (string)Settings::get('asset_version', '1');
    return base_url('assets/' . ltrim($path, '/')) . '?v=' . rawurlencode($v);
}

function upload_url(string $relative): string
{
    return base_url('uploads/' . ltrim($relative, '/'));
}

function redirect(string $url, int $code = 302): never
{
    header('Location: ' . $url, true, $code);
    exit;
}

function request_ip(): string
{
    return (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
}

function request_agent(): string
{
    return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function fmt_date(?string $dt, bool $withTime = false): string
{
    if (!$dt) {
        return '—';
    }
    $format = (string)Settings::get('date_format', 'd-m-Y');
    $ts = strtotime($dt);
    if ($ts === false) {
        return '—';
    }
    return date($format . ($withTime ? ' h:i A' : ''), $ts);
}

function fmt_money(mixed $amount): string
{
    $symbol = (string)Settings::get('currency_symbol', '₹');
    return $symbol . number_format((float)$amount, 2);
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function json_response(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    $view = BASE_PATH . '/app/Views/errors/' . $code . '.php';
    if (is_file($view)) {
        $error_message = $message;
        include $view;
    } else {
        echo e($message !== '' ? $message : 'Error ' . $code);
    }
    exit;
}

/** Flash messages (toast on next page load). */
function flash(?string $type = null, ?string $message = null): mixed
{
    if ($type !== null && $message !== null) {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
        return null;
    }
    $all = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $all;
}

/** Old input helper for form redisplay. */
function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function keep_old(array $data): void
{
    $_SESSION['_old'] = $data;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

/** Normalise a phone number to international digits (default country code from Settings). */
function normalize_phone(?string $raw): ?string
{
    $digits = preg_replace('/[^0-9]/', '', (string)$raw);
    if ($digits === '' || $digits === null) {
        return null;
    }
    $digits = ltrim($digits, '0');
    $cc = (string)Settings::get('wa_country_code', '91');
    if (strlen($digits) === 10) {
        $digits = $cc . $digits;
    }
    if (strlen($digits) < 11 || strlen($digits) > 15) {
        return null;
    }
    return $digits;
}

/** 10-digit local phone for storage/display. */
function local_phone(?string $raw): ?string
{
    $digits = preg_replace('/[^0-9]/', '', (string)$raw);
    if (!$digits) {
        return null;
    }
    // Drop leading zeros first (Indian mobiles never start with 0), so a number
    // typed as "0", "+91", "091…" or with spaces all collapse to the same 10 digits.
    $digits = ltrim($digits, '0');
    $cc = (string)Settings::get('wa_country_code', '91');
    if (str_starts_with($digits, $cc) && strlen($digits) === strlen($cc) + 10) {
        $digits = substr($digits, strlen($cc));
    }
    return strlen($digits) === 10 ? $digits : null;
}

/**
 * Colour-coded priority badge: urgent/rush are RED so hot jobs jump off the screen,
 * normal is GREEN. Used on every list, board and order page so the code reads the same everywhere.
 */
function priority_badge(?string $priority, bool $small = true): string
{
    $p = strtolower(trim((string)$priority)) ?: 'normal';
    $map = [
        'rush' => ['kp-prio-rush', '⚡ RUSH'],
        'urgent' => ['kp-prio-urgent', 'URGENT'],
        'normal' => ['kp-prio-normal', 'NORMAL'],
    ];
    [$cls, $label] = $map[$p] ?? ['kp-prio-normal', strtoupper($p)];
    return '<span class="badge ' . $cls . ($small ? ' badge-status' : '') . '">' . e($label) . '</span>';
}

/** Row/card modifier class for a priority — only hot jobs get tinted, so lists stay readable. */
function priority_class(?string $priority): string
{
    $p = strtolower(trim((string)$priority));
    return in_array($p, ['urgent', 'rush'], true) ? 'prio-hot' : '';
}

/** Decorative screen-print CMYK 3D cube cluster as an inline SVG string. */
function kp_cubes_svg(string $class = 'kp-cubes'): string
{
    $cube = static function (float $x, float $y, float $d, float $e, array $c): string {
        $p = static fn(array $pts): string => implode(' ', array_map(fn($pt) => round($pt[0], 1) . ',' . round($pt[1], 1), $pts));
        return '<polygon points="' . $p([[$x, $y], [$x + $e, $y - $e], [$x + $d + $e, $y - $e], [$x + $d, $y]]) . '" fill="' . $c[1] . '"/>'
            . '<polygon points="' . $p([[$x, $y], [$x + $d, $y], [$x + $d, $y + $d], [$x, $y + $d]]) . '" fill="' . $c[0] . '"/>'
            . '<polygon points="' . $p([[$x + $d, $y], [$x + $d + $e, $y - $e], [$x + $d + $e, $y - $e + $d], [$x + $d, $y + $d]]) . '" fill="' . $c[2] . '"/>';
    };
    $C = [
        'magenta' => ['#EC008C', '#FF5CB8', '#B4006E'], 'yellow' => ['#FFD400', '#FFE95C', '#D6B000'],
        'cyan' => ['#00AEEF', '#5CCBF5', '#0086BA'], 'green' => ['#39B54A', '#6FD07C', '#2A8B38'],
        'blue' => ['#2E3192', '#5A5DB8', '#1F2168'], 'pink' => ['#F06EAA', '#F7A8CE', '#C94E86'],
    ];
    $svg = '';
    foreach ([[18, 70, 34, 16, 'magenta'], [58, 44, 30, 14, 'yellow'], [92, 78, 30, 14, 'cyan'],
              [30, 118, 26, 12, 'green'], [128, 52, 26, 12, 'pink'], [150, 96, 24, 11, 'blue']] as [$x, $y, $d, $e, $col]) {
        $svg .= $cube((float)$x, (float)$y, (float)$d, (float)$e, $C[$col]);
    }
    return '<svg class="' . e($class) . '" viewBox="0 0 200 150" xmlns="http://www.w3.org/2000/svg">' . $svg . '</svg>';
}

/** Bootstrap-icon name for a category — its own icon, else a keyword guess, else a default. */
function category_icon(array $category): string
{
    if (!empty($category['icon'])) {
        return preg_replace('/[^a-z0-9\-]/', '', strtolower((string)$category['icon'])) ?: 'box-seam';
    }
    $name = strtolower(trim((string)($category['name'] ?? '') . ' ' . (string)($category['slug'] ?? '')));
    $map = [
        'visiting' => 'person-vcard', 'card' => 'person-vcard', 'business card' => 'person-vcard',
        'flex' => 'flag', 'banner' => 'flag', 'hoarding' => 'badge-ad',
        'bill' => 'journal-text', 'book' => 'journal-text', 'letterhead' => 'file-earmark-text', 'stationery' => 'file-earmark-text',
        'sticker' => 'sticky', 'label' => 'tag', 'board' => 'easel', 'signage' => 'signpost', 'sunboard' => 'easel',
        'stamp' => 'stamp', 'brochure' => 'file-richtext', 'pamphlet' => 'file-richtext', 'flyer' => 'file-richtext',
        'invitation' => 'envelope-paper', 'wedding' => 'envelope-heart', 'poster' => 'image',
        'mug' => 'cup-hot', 'tshirt' => 'person', 't-shirt' => 'person', 'id' => 'person-badge',
        'calendar' => 'calendar3', 'certificate' => 'award', 'menu' => 'card-list',
    ];
    foreach ($map as $kw => $icon) {
        if (str_contains($name, $kw)) {
            return $icon;
        }
    }
    return 'box-seam';
}

function is_installed(): bool
{
    return is_file(BASE_PATH . '/storage/installed.lock') && is_file(BASE_PATH . '/config/config.php');
}

function maintenance_active(): bool
{
    return is_file(BASE_PATH . '/storage/maintenance.flag');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    // How long a login may sit idle. The app has always had its own setting for this and
    // has always shown it in Settings, but PHP was never told: its own gc_maxlifetime is
    // 24 minutes on most hosting, so the session file was being deleted out from under a
    // login the app still considered valid. Writing up a large order takes longer than
    // that, and the first the shop knew of it was "419 Security token mismatch" with
    // everything they had typed gone. PHP is now told the same number the app uses.
    $idleMinutes = 120;
    try {
        if (class_exists(\App\Core\Settings::class)) {
            $idleMinutes = max(15, \App\Core\Settings::getInt('idle_timeout_minutes', 120));
        }
    } catch (\Throwable) {
        // Settings needs the database; before it is up, the default stands.
    }
    $seconds = $idleMinutes * 60;
    @ini_set('session.gc_maxlifetime', (string)$seconds);

    // Our own directory for session files. On shared hosting every site writes into one
    // shared folder, and whichever site runs the garbage collector first deletes anything
    // older than ITS gc_maxlifetime — including ours. Keeping them here means only this
    // installation can expire its own logins.
    $path = BASE_PATH . '/storage/sessions';
    if (!is_dir($path)) {
        @mkdir($path, 0700, true);
    }
    if (is_dir($path) && is_writable($path)) {
        @ini_set('session.save_path', $path);
        // PHP's own collector only runs by chance on a request. With our own folder we
        // can sweep it ourselves, rarely, and be certain nothing lingers for ever.
        if (random_int(1, 200) === 1) {
            session_cleanup($path, $seconds);
        }
    }

    session_set_cookie_params([
        // The cookie outlives the browser window so closing a tab by accident does not
        // end the shift. How long the login really lasts is decided by the idle timeout
        // above, which is checked on the server where it cannot be edited.
        'lifetime' => $seconds,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('kp_session');
    session_start();
}

/** Delete session files older than the idle timeout. Called occasionally, not every request. */
function session_cleanup(string $path, int $seconds): void
{
    $cutoff = time() - $seconds - 300;   // a little grace, so nothing is cut off mid-request
    foreach (glob($path . '/sess_*') ?: [] as $file) {
        if (@filemtime($file) < $cutoff) {
            @unlink($file);
        }
    }
}

/**
 * Trim a value to what its database column can actually hold.
 *
 * A column has a width; a person typing has none. Nobody should lose a written-up order
 * because a word ran two letters past a limit they cannot see, and nobody should be shown
 * "SQLSTATE[22001]" for it either. Length is counted in CHARACTERS, not bytes, because the
 * columns are utf8mb4 and the shop writes in Gujarati.
 *
 * @return string|null the fitted value, or null when nothing was typed
 */
function fit(mixed $value, int $max): ?string
{
    $s = trim((string)($value ?? ''));
    if ($s === '') {
        return null;
    }
    return mb_substr($s, 0, $max);
}

/**
 * Turn a database complaint into a sentence the shop can act on.
 *
 * The counter staff cannot do anything with a driver error, but they can shorten a word if
 * they are told which box is too long.
 */
function friendly_db_error(\Throwable $e): string
{
    $msg = $e->getMessage();
    if (preg_match("/Data too long for column '([^']+)'/", $msg, $m)) {
        $labels = [
            'unit' => 'Unit',
            'job_no' => 'Job No',
            'name' => 'Name',
            'address' => 'Address',
            'city' => 'City',
            'gstin' => 'GSTIN',
            'email' => 'Email',
            'designation' => 'Designation',
            'phone' => 'Mobile number',
            'item_name_snapshot' => 'Item name',
            'delivery_address' => 'Delivery address',
        ];
        $field = $labels[$m[1]] ?? $m[1];
        return 'The "' . $field . '" box has more text than it can hold — shorten it and save again.';
    }
    if (str_contains($msg, 'Duplicate entry')) {
        return 'Something with that number already exists. Change it and save again.';
    }
    if (str_contains($msg, 'SQLSTATE')) {
        return 'The order could not be saved. Nothing was lost — check the figures and try again.';
    }
    return $msg;
}

/**
 * Relative luminance of a hex colour, per WCAG 2.1.
 */
function colour_luminance(string $hex): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return 0.2;   // a mid value, so a bad setting does not produce a silly result
    }
    $channel = static function (int $v): float {
        $c = $v / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $channel((int)hexdec(substr($hex, 0, 2)))
         + 0.7152 * $channel((int)hexdec(substr($hex, 2, 2)))
         + 0.0722 * $channel((int)hexdec(substr($hex, 4, 2)));
}

/**
 * How much black has to sit over a colour before white text on it is readable.
 *
 * The hero takes its colour from the shop's own brand setting, which could be anything —
 * a deep blue reads fine under white text, a bright yellow does not. Rather than pick one
 * overlay and hope, work out what this particular colour needs: WCAG wants 4.5:1 for
 * ordinary text, and compositing black at alpha a over an sRGB colour scales each channel
 * by (1 - a). Search for the smallest a that clears the bar, so a dark brand colour keeps
 * its full strength and only a light one is dimmed.
 *
 * @return float an alpha between 0 and 0.6, for rgba(0,0,0,<alpha>)
 */
function hero_scrim(string $hex, float $target = 4.5): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return 0.25;
    }
    $rgb = [
        (int)hexdec(substr($hex, 0, 2)),
        (int)hexdec(substr($hex, 2, 2)),
        (int)hexdec(substr($hex, 4, 2)),
    ];
    $channel = static function (float $v): float {
        $c = $v / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    for ($a = 0.0; $a <= 0.60001; $a += 0.01) {
        $lum = 0.2126 * $channel($rgb[0] * (1 - $a))
             + 0.7152 * $channel($rgb[1] * (1 - $a))
             + 0.0722 * $channel($rgb[2] * (1 - $a));
        if ((1.05) / ($lum + 0.05) >= $target) {
            // A touch of headroom, because the gradient's other stops and the white
            // highlights in .hero::after both lighten parts of it again.
            return min(0.6, round($a + 0.06, 2));
        }
    }
    return 0.6;
}

/**
 * A "go back where you came from" URL that cannot leave this site.
 *
 * Several admin actions carry a `back` field so that changing a job number or a status
 * from a list returns you to that list instead of the order page. That value arrives in a
 * POST, which means it arrives from the browser, which means it can be anything: a form
 * planted elsewhere can POST `back=https://example.invalid` and bounce a logged-in member
 * of staff straight off the site, with our own domain in the address bar on the way out.
 * That is the open-redirect trick phishing pages are built on.
 *
 * So only a path on this installation is allowed through. Anything with a scheme, a host,
 * a protocol-relative "//", or a backslash (which some browsers read as a slash) is
 * discarded in favour of the caller's own fallback.
 */
function safe_back(?string $url, string $fallback): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return $fallback;
    }
    // Our own absolute address is fine, and is what admin_url() produces, so strip it to a
    // path first — before the checks below, which would otherwise throw it out for having
    // a scheme.
    $base = rtrim(base_url(), '/');
    if ($base !== '' && str_starts_with($url, $base . '/')) {
        $url = substr($url, strlen($base));
    } elseif ($url === $base) {
        $url = '/';
    }
    // Whatever is left must be a plain path. Anything that could name another host goes.
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '//') || str_contains($url, '\\')) {
        return $fallback;
    }
    if ($url === '' || $url[0] !== '/') {
        return $fallback;
    }
    $parts = parse_url($url);
    if ($parts === false || isset($parts['host']) || isset($parts['scheme'])) {
        return $fallback;
    }
    return $base . ($parts['path'] ?? '/')
        . (isset($parts['query']) ? '?' . $parts['query'] : '')
        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
}
