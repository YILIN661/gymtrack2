<?php
/**
 * config.php - shared tools for every PHP file in Gym Tracker.
 *
 * HOW TO USE
 *   Entry file : require 'config.php'; login_as('member', 3);
 *   Page shell : require 'config.php'; require_role('member', false);
 *   API file   : require 'config.php'; require_api('member');
 *
 * This file must never print anything on its own.
 */
require_once __DIR__ . '/db.php';
// ===== 1. SETTINGS (change these for your machine) =====
const DEMO_MODE       = true;              // 2.9: entry files work only when true
const BASE_URL        = '/Gymtrack';    // folder name under Apache htdocs
const DB_HOST         = 'localhost';
const DB_NAME         = 'gym_tracker';
const DB_USER         = 'root';
const DB_PASS         = 'root';
const APP_TIMEZONE    = 'Asia/Manila';     // 9.4
const DB_TIMEZONE     = '+08:00';          // Philippine time for MySQL
const SESSION_TIMEOUT = 1800;              // 2.5: seconds of inactivity (30 min)

// 2.4: each role has its own session name
const SESSION_NAMES = [
    'manager' => 'GYM_MANAGER_SID',
    'member'  => 'GYM_MEMBER_SID',
];

// ===== 2. ERRORS AND TIME ZONE =====
ini_set('display_errors', '0');            // never show PHP errors to users
error_reporting(E_ALL);
date_default_timezone_set(APP_TIMEZONE);

// Any uncaught error becomes a clean JSON reply (details go to the Apache log)
set_exception_handler(function (Throwable $e) {
    error_log('Gym Tracker error: ' . $e->getMessage());
    json_response(false, 'Server error. Please try again.', null, 500);
});


// ===== 4. JSON RESPONSES (9.7: always {success, message, data}) =====
function json_response(bool $success, string $message = '', $data = null, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['success' => $success, 'message' => $message, 'data' => $data],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Reads a JSON request body (fetch with JSON.stringify) as an array
function json_input(): array
{
    $decoded = json_decode(file_get_contents('php://input'), true);
    return is_array($decoded) ? $decoded : [];
}

// Trims text input; returns '' when the value is missing
function clean_str($value): string
{
    return is_string($value) ? trim($value) : '';
}

// ===== 5. SESSIONS (2.4, 2.5, 2.6) =====
function start_role_session(string $role): void
{
    if (!isset(SESSION_NAMES[$role])) {
        throw new InvalidArgumentException('Unknown role');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(SESSION_NAMES[$role]);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Used by entry.php (2.2, 2.3). $userId is the member to act as, or the manager's id.
function login_as(string $role, int $userId): void
{
    if (!DEMO_MODE) {
        json_response(false, 'Demo entry is disabled.', null, 403);
    }
    start_role_session($role);
    session_regenerate_id(true);
    $_SESSION = [
        'role'        => $role,
        'user_id'     => $userId,
        'last_active' => time(),
        'csrf'        => bin2hex(random_bytes(32)),
    ];
}

// Used by logout.php
function logout_role(string $role): void
{
    start_role_session($role);
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}

/**
 * Checks the session belongs to $role and has not timed out.
 *   $isApi = true  -> answers JSON 401 / 403
 *   $isApi = false -> redirects to index.html (for page shells)
 * Returns the logged-in user's id.
 */
function require_role(string $role, bool $isApi = true): int
{
    start_role_session($role);

    $ok = !empty($_SESSION['role']) && $_SESSION['role'] === $role && !empty($_SESSION['user_id']);

    if ($ok && time() - ($_SESSION['last_active'] ?? 0) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        $ok = false;
    }

    if (!$ok) {
        if ($isApi) {
            json_response(false, 'Please log in again. Your session has ended.', null, 401);
        }
        header('Location: ' . BASE_URL . '/index.html');
        exit;
    }

    $_SESSION['last_active'] = time();
    return (int) $_SESSION['user_id'];
}

// Shortcut for every API file: role check + CSRF check. Returns the user's id.
function require_api(string $role): int
{
    $userId = require_role($role, true);
    check_csrf();
    return $userId;
}

// ===== 6. CSRF (9.2) =====
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

// Every request that changes data must send the token in the X-CSRF-Token header
function check_csrf(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        json_response(false, 'Invalid security token. Please refresh the page.', null, 403);
    }
}

// ===== 7. SETTINGS FROM THE DATABASE (9.6) =====
// Expects table settings(setting_key, setting_value). Example keys:
// expiry_warning_days = 7, auto_close_hours = 3, opening_time, closing_time
function get_setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT `key`, `value` FROM settings') as $row) {
    $cache[$row['key']] = $row['value'];
}
    }
    return $cache[$key] ?? $default;
}

// ===== 8. DATES AND TIMES (9.4) =====
function today_ph(): string
{
    return date('Y-m-d');
}

function now_ph(): string
{
    return date('Y-m-d H:i:s');
}

// ===== 9. MEMBERSHIP RULES (section 7, 6.8) =====

// Returns ['status' => ..., 'days_remaining' => ...] from the expiry date.
// Deactivated wins over everything. Active means expiry is today or later.
function membership_status(?string $expiryDate, bool $isDeactivated = false): array
{
    if ($isDeactivated) {
        return ['status' => 'Deactivated', 'days_remaining' => null];
    }
    if (!$expiryDate) {
        return ['status' => 'Expired', 'days_remaining' => 0];
    }

    $today = new DateTimeImmutable('today');
    $days  = (int) $today->diff(new DateTimeImmutable($expiryDate))->format('%r%a');

    if ($days < 0) {
        return ['status' => 'Expired', 'days_remaining' => 0];
    }
    $warnDays = (int) get_setting('expiring_soon_days', 7);
    $status   = $days <= $warnDays ? 'Expiring soon' : 'Active';
    return ['status' => $status, 'days_remaining' => $days];
}

// 5.5: only Active and Expiring soon members may check in
function can_check_in(array $status): bool
{
    return in_array($status['status'], ['Active', 'Expiring soon'], true);
}

// 6.8: extend from the current expiry if still active, otherwise start from today
function renewed_expiry(?string $currentExpiry, int $months): string
{
    if (!in_array($months, [1, 3, 6, 12], true)) {
        throw new InvalidArgumentException('Months must be 1, 3, 6, or 12');
    }
    $today = new DateTimeImmutable('today');
    $start = $today;
    if ($currentExpiry) {
        $current = new DateTimeImmutable($currentExpiry);
        if ($current >= $today) {
            $start = $current;
        }
    }
    return $start->modify("+{$months} months")->format('Y-m-d');
}