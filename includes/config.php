<?php
 
date_default_timezone_set('Asia/Manila');
 
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
 
const DEBUG = true;                     // set to false before submission
 
const SESSION_IDLE_SECONDS = 3600;      // log out after 1 hour with no requests
const SESSION_MAX_SECONDS  = 43200;     // log out 12 hours after login, whatever the activity
 
// Registered before db.php loads, so a failed database connection also returns JSON
set_exception_handler(function (Throwable $e) {
    error_log($e);
    json_response(false, 'Server error.', DEBUG ? ['error' => $e->getMessage()] : null, 500);
});
 
require_once __DIR__ . '/db.php';       // creates $db (MySQLi)
 
 
// ---------------------------------------------------------------
// JSON helpers
// ---------------------------------------------------------------
function json_response(bool $ok, string $message, $data = null, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => $ok, 'message' => $message, 'data' => $data]);
    exit;
}
 
function json_input(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}
 
function clean_str($value): string
{
    return is_string($value) ? trim($value) : '';
}
 
function today_ph(): string
{
    return date('Y-m-d');
}
 
 
// ---------------------------------------------------------------
// Session handling
// ---------------------------------------------------------------
 
function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) return;
 
    ini_set('session.use_strict_mode', '1');      // reject session IDs the server did not create
    ini_set('session.use_only_cookies', '1');     // never accept the ID from the URL
    session_name('gymtrack_sid');
    session_set_cookie_params([
        'lifetime' => 0,                          // cookie dies when the browser closes
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),  // HTTPS only, when the site uses HTTPS
        'httponly' => true,                       // JavaScript cannot read the cookie
        'samesite' => 'Lax',                      // not sent on cross-site POST requests
    ]);
    session_start();
}
 
function destroy_session(): void
{
    start_session();
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}
 
// Called once, right after the password is verified
function login_user(int $id, string $role): void
{
    start_session();
    session_regenerate_id(true);                  // new session ID at login blocks session fixation
    $_SESSION = ['user_id' => $id, 'role' => $role, 'login_at' => time(), 'last_activity' => time()];
}
 
// 'none' (not logged in), 'expired' (timed out) or 'ok'
function session_state(): string
{
    start_session();
    if (empty($_SESSION['user_id'])) return 'none';
 
    $now = time();
    if ($now - ($_SESSION['last_activity'] ?? 0) > SESSION_IDLE_SECONDS
        || $now - ($_SESSION['login_at'] ?? 0) > SESSION_MAX_SECONDS) {
        destroy_session();
        return 'expired';
    }
    $_SESSION['last_activity'] = $now;            // every request restarts the idle timer
    return 'ok';
}
 
// The signed-in user, checked against the database on every request
function session_user(): array
{
    global $db;
 
    $state = session_state();
    if ($state !== 'ok') return ['state' => $state];
 
    $id = (int) $_SESSION['user_id'];
    $stmt = $db->prepare('SELECT name, role, is_active, must_change_password FROM users WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->bind_result($name, $role, $active, $mustChange);
    $found = $stmt->fetch();
    $stmt->close();
 
    if (!$found || !$active) {                    // deleted or deactivated after login
        destroy_session();
        return ['state' => 'none'];
    }
    session_write_close();                        // release the session lock so parallel requests do not wait
    return ['state' => 'ok', 'id' => $id, 'name' => $name, 'role' => $role, 'must_change' => (bool) $mustChange];
}
 
// For API files: returns the user's ID, or stops with a 401 / 403 JSON reply.
//   $role = 'member' | 'admin' | null (any role)
//   $allowPasswordChange = true only for the endpoints a user needs before replacing a temporary password
function require_login(?string $role = 'member', bool $allowPasswordChange = false): int
{
    $u = session_user();
    if ($u['state'] !== 'ok') {
        $msg = $u['state'] === 'expired' ? 'Your session expired. Please log in again.' : 'Please log in.';
        json_response(false, $msg, ['session' => $u['state']], 401);
    }
    if ($role !== null && $u['role'] !== $role) {
        json_response(false, 'You do not have access to this.', null, 403);
    }
    if ($u['must_change'] && !$allowPasswordChange) {
        json_response(false, 'Please change your temporary password first.', ['must_change_password' => true], 403);
    }
    return $u['id'];
}
 
// For PHP pages: redirects to the login page instead of returning JSON
function guard_page(string $role): array
{
    $u = session_user();
    if ($u['state'] !== 'ok' || $u['role'] !== $role) {
        header('Location: login.html' . ($u['state'] === 'expired' ? '?expired=1' : ''));
        exit;
    }
    return $u;
}
 










