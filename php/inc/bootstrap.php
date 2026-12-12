<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/layout.php';

date_default_timezone_set(APP_TIMEZONE);

// work out the app folder so links also work from a subfolder
(function (): void {
    if (APP_BASE_URL !== null) {
        define('BASE_URL', rtrim((string) APP_BASE_URL, '/'));
        return;
    }
    $docRoot = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $appRoot = str_replace('\\', '/', (string) realpath(__DIR__ . '/../..'));
    $base = ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) ? substr($appRoot, strlen($docRoot)) : '';
    define('BASE_URL', $base);
})();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
// scripts only from this site, fonts from Google Fonts
header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
    . "font-src https://fonts.gstatic.com; img-src 'self' data:; "
    . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('notely_sid');
// httponly + samesite so the cookie isn't exposed to JS or cross-site posts
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,   // cookie only over HTTPS when available
    'httponly' => true,       // not readable from JavaScript
    'samesite' => 'Lax',      // basic CSRF protection
]);
session_start();

const CATEGORY_COLORS = [
    '#eabf62', '#6b9ed6', '#8f83d8', '#de8c72', '#6fb59a',
    '#d98ba5', '#5eb5c9', '#9bb86a', '#e07a8c',
];
const DEFAULT_CATEGORIES = [
    ['Personal', '#eabf62'],
    ['Work',     '#6b9ed6'],
    ['Study',    '#8f83d8'],
    ['Ideas',    '#de8c72'],
];

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // keep MySQL NOW() on the same timezone as PHP
            $pdo->exec("SET time_zone = '" . date('P') . "'");
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database connection failed. Please check config.php.');
        }
    }
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// asset URL with a version query so browsers reload CSS/JS after every change
function asset(string $path): string
{
    $file = __DIR__ . '/../../' . $path;
    $version = is_file($file) ? filemtime($file) : 1;
    return url($path) . '?v=' . $version;
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function pull_flash(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function time_label(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts >= strtotime('today')) {
        return 'Edited today, ' . date('g:i A', $ts);
    }
    if ($ts >= strtotime('yesterday')) {
        return 'Edited yesterday';
    }
    return date('M j, Y', $ts);
}

function note_preview(string $html, int $max = 150): string
{
    $text = preg_replace('/<\/(p|div|li)>|<br\s*\/?>/i', ' ', $html) ?? $html;
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) . '…' : $text;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function require_csrf(): void
{
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, first_name, last_name, email, theme, compact_cards, autosave FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
        if ($user === null) {
            unset($_SESSION['uid']);
        } else {
            $user['name'] = $user['first_name'] . ' ' . $user['last_name'];
        }
    }
    return $user;
}

function login_user(int $id): void
{
    session_regenerate_id(true); // new id on login (session fixation)
    $_SESSION['uid'] = $id;
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('php/login.php');
    }
    return $user;
}

function require_guest(): void
{
    if (current_user() !== null) {
        redirect('php/dashboard.php');
    }
}

function password_error(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    return null;
}

function clean_name(string $name): string
{
    return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
}

// returns an error message, or null when the name is valid
function name_error(string $value, string $label): ?string
{
    $len = mb_strlen($value);
    if ($len < 1 || $len > 40) {
        return $label . ' must be between 1 and 40 characters.';
    }
    if (!preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} '’.-]*$/u", $value)) {
        return $label . ' contains invalid characters.';
    }
    return null;
}