<?php
// Authentication API: login, logout, me, change_password
require __DIR__ . '/../includes/config.php';


$action = $_GET['action'] ?? '';


if (in_array($action, ['login', 'logout', 'change_password'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}


switch ($action) {


    // POST { username, password }
    case 'login':
        $in       = json_input();
        $username = strtolower(clean_str($in['username'] ?? ''));
        $password = (string) ($in['password'] ?? '');


        if ($username === '' || $password === '') {
            json_response(false, 'Enter your username and password.', null, 422);
        }


        $stmt = $db->prepare(
            'SELECT id, name, role, password_hash, is_active, must_change_password FROM users WHERE username = ?'
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->bind_result($id, $name, $role, $hash, $active, $mustChange);
        $found = $stmt->fetch();
        $stmt->close();


        // One message for every failure, so nobody can tell whether a username exists
        if (!$found || !$active || !password_verify($password, $hash)) {
            json_response(false, 'Invalid username or password.', null, 401);
        }


        login_user((int) $id, $role);
        json_response(true, 'Logged in.', [
            'name'                 => $name,
            'role'                 => $role,
            'must_change_password' => (bool) $mustChange,
        ]);


    // POST
    case 'logout':
        destroy_session();
        json_response(true, 'Logged out.');


    // GET: "who am I?", called by pages when they load
    case 'me':
        $u = session_user();
        if ($u['state'] !== 'ok') {
            json_response(false, 'Please log in.', ['session' => $u['state']], 401);
        }
        json_response(true, 'OK', [
            'name'                 => $u['name'],
            'role'                 => $u['role'],
            'must_change_password' => $u['must_change'],
        ]);


    // POST { current_password, new_password }
    case 'change_password':
        $id  = require_login(null, true);          // any role, allowed even with a temporary password
        $in  = json_input();
        $old = (string) ($in['current_password'] ?? '');
        $new = (string) ($in['new_password'] ?? '');


        $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($hash);
        $stmt->fetch();
        $stmt->close();


        $errors = [];
        if (!password_verify($old, $hash))   $errors['current_password'] = 'Current password is incorrect.';
        if (strlen($new) < 8)                $errors['new_password'] = 'New password must be at least 8 characters.';
        elseif ($new === $old)               $errors['new_password'] = 'Choose a different password.';
        if ($errors) {
            json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
        }


        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
        $stmt->bind_param('si', $newHash, $id);
        $stmt->execute();
        $stmt->close();
        json_response(true, 'Password changed.');


    default:
        json_response(false, 'Unknown action.', null, 404);
}