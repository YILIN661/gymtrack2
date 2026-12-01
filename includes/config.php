<?php
 
date_default_timezone_set('Asia/Manila');
 
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
 
require_once __DIR__ . '/env.php';
define('DEBUG', env_bool('DEBUG', false));   // true shows error details in API replies: keep it false on the server
 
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
// Validation and gym IDs
// ---------------------------------------------------------------
function password_error(string $v): string
{
    if (strlen($v) < 8)               return 'Use at least 8 characters.';
    if (!preg_match('/[a-z]/', $v))   return 'Add a lowercase letter.';
    if (!preg_match('/[A-Z]/', $v))   return 'Add an uppercase letter.';
    if (!preg_match('/\d/', $v))      return 'Add a number.';
    return '';
}
 
// Gym ID like IF-7K2QX, no look-alike characters (0/O, 1/I)
function new_gym_id(): string
{
    global $db;
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $id = 'IF-';
        for ($i = 0; $i < 5; $i++) {
            $id .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $stmt = $db->prepare('SELECT 1 FROM users WHERE username = ?');
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $exists = (bool) $stmt->fetch();
        $stmt->close();
    } while ($exists);
    return $id;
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
    global $db;
    if (!empty($_SESSION['user_id']) && is_string($_SESSION['account_session_token'] ?? null)) {
        $stmt = $db->prepare(
            'UPDATE users
             SET active_session_token = NULL, active_session_login_at = NULL, active_session_last_activity = NULL
             WHERE id = ? AND active_session_token = ?'
        );
        $userId = (int) $_SESSION['user_id'];
        $token = $_SESSION['account_session_token'];
        $stmt->bind_param('is', $userId, $token);
        $stmt->execute();
        $stmt->close();
    }
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}
 
// Called once, right after the password is verified
function login_user(int $id, string $role, bool $remember = false): bool
{
    global $db;
    start_session();

    $currentToken = $_SESSION['account_session_token'] ?? null;
    $newToken = bin2hex(random_bytes(32));
    $now = time();

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT active_session_token, active_session_login_at, active_session_last_activity
             FROM users WHERE id = ? FOR UPDATE'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($activeToken, $loginAt, $lastActivity);
        $found = $stmt->fetch();
        $stmt->close();

        if (!$found) {
            $db->rollback();
            return false;
        }

        $hasActiveSession = is_string($activeToken)
            && $activeToken !== ''
            && $loginAt !== null
            && $lastActivity !== null
            && $now - (int) $loginAt <= SESSION_MAX_SECONDS
            && $now - (int) $lastActivity <= SESSION_IDLE_SECONDS;
        $ownsActiveSession = $hasActiveSession
            && is_string($currentToken)
            && hash_equals($activeToken, $currentToken);

        if ($hasActiveSession && !$ownsActiveSession) {
            $db->rollback();
            return false;
        }

        $token = $ownsActiveSession ? $currentToken : $newToken;
        $stmt = $db->prepare(
            'UPDATE users
             SET active_session_token = ?, active_session_login_at = ?, active_session_last_activity = ?
             WHERE id = ?'
        );
        $stmt->bind_param('siii', $token, $now, $now, $id);
        $stmt->execute();
        $stmt->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    session_regenerate_id(true);                  // new session ID at login blocks session fixation
    $_SESSION = [
        'user_id' => $id,
        'role' => $role,
        'account_session_token' => $token,
        'login_at' => $now,
        'last_activity' => $now,
    ];
 
    if ($remember) {                              // "Keep me logged in": cookie survives closing the browser
        $p = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'expires'  => time() + SESSION_MAX_SECONDS,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
    }
    return true;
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
    $token = $_SESSION['account_session_token'] ?? '';
    $now = time();

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'SELECT name, role, is_active, active_session_token, active_session_login_at, active_session_last_activity
             FROM users WHERE id = ? FOR UPDATE'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($name, $role, $active, $activeToken, $loginAt, $lastActivity);
        $found = $stmt->fetch();
        $stmt->close();

        if (!$found) {
            $db->commit();
            destroy_session();
            return ['state' => 'none'];
        }

        $ownsSession = is_string($token)
            && $token !== ''
            && is_string($activeToken)
            && hash_equals($activeToken, $token)
            && $loginAt !== null
            && $lastActivity !== null
            && $now - (int) $loginAt <= SESSION_MAX_SECONDS
            && $now - (int) $lastActivity <= SESSION_IDLE_SECONDS;

        if (!$ownsSession) {
            $db->commit();
            destroy_session();
            return ['state' => 'none'];
        }

        $stmt = $db->prepare(
            'UPDATE users SET active_session_last_activity = ?
             WHERE id = ? AND active_session_token = ?'
        );
        $stmt->bind_param('iis', $now, $id, $token);
        $stmt->execute();
        $stmt->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    if (!$active) {                               // suspended after login: every request says so until reactivated
        session_write_close();
        return ['state' => 'disabled'];
    }
    session_write_close();                        // release the session lock so parallel requests do not wait
    return ['state' => 'ok', 'id' => $id, 'name' => $name, 'role' => $role];
}
 
// For API files: returns the user's ID, or stops with a 401 / 403 JSON reply.
//   $role = 'member' | 'admin' | null (any role)
function require_login(?string $role = 'member'): int
{
    $u = session_user();
    if ($u['state'] !== 'ok') {
        $msg = [
            'expired'  => 'Your session expired. Please log in again.',
            'disabled' => 'This account has been suspended. Please contact your gym.',
        ][$u['state']] ?? 'Please log in.';
        json_response(false, $msg, ['session' => $u['state']], 401);
    }
    if ($role !== null && $u['role'] !== $role) {
        json_response(false, 'You do not have access to this.', null, 403);
    }
    return $u['id'];
}
 
// For PHP pages: redirects to the login page instead of returning JSON
function guard_page(string $role): array
{
    $u = session_user();
    if ($u['state'] !== 'ok' || $u['role'] !== $role) {
        $why = $u['state'] === 'expired' ? '?expired=1' : ($u['state'] === 'disabled' ? '?disabled=1' : '');
        header('Location: login.html' . $why);
        exit;
    }
    return $u;
}
