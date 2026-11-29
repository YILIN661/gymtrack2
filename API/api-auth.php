<?php
// Authentication API: register, login, logout, me, change_password
require __DIR__ . '/../includes/config.php';

// Checked against unknown gym IDs so a wrong ID takes as long to reject as a wrong password
const DUMMY_HASH = '$2y$10$.vGA1O9wmRjrwAVXD98HNOgsNpDczlqm3Jq7KnEd1rVAGv3Fykk1a';

$action = $_GET['action'] ?? '';

if (in_array($action, ['register', 'login', 'logout', 'change_password'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}

switch ($action) {

    // POST { name, email, branch, password, confirm }
    case 'register':
        $in      = json_input();
        $name    = clean_str($in['name'] ?? '');
        $email   = clean_str($in['email'] ?? '');
        $branch  = clean_str($in['branch'] ?? '');
        $pw      = (string) ($in['password'] ?? '');
        $confirm = (string) ($in['confirm'] ?? '');

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter your full name.';
        }
        if (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email) || strlen($email) > 254) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $stmt = $db->prepare('SELECT 1 FROM users WHERE email = ?');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $taken = (bool) $stmt->fetch();
            $stmt->close();
            if ($taken) $errors['email'] = 'An account with this email already exists.';
        }
        if ($branch === '' || mb_strlen($branch) > 100) {
            $errors['branch'] = 'Choose your home branch.';
        }
        if (($msg = password_error($pw)) !== '') {
            $errors['password'] = $msg;
        }
        if ($confirm === '')          $errors['confirm'] = 'Confirm your password.';
        elseif ($confirm !== $pw)     $errors['confirm'] = 'Passwords do not match.';

        if ($errors) {
            json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
        }

        $gymId = new_gym_id();
        $hash  = password_hash($pw, PASSWORD_DEFAULT);

        // Only the hash of the password is stored, never the password itself
        try {
            $stmt = $db->prepare('INSERT INTO users (username, name, email, branch, `Password`) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $gymId, $name, $email, $branch, $hash);
            $stmt->execute();
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {       // two people registered the same email at the same moment
                json_response(false, 'Please fix the highlighted fields.',
                    ['errors' => ['email' => 'An account with this email already exists.']], 422);
            }
            throw $e;
        }

        json_response(true, 'Account created.', ['id' => $gymId, 'name' => $name, 'branch' => $branch], 201);

    // POST { username (gym ID), password, remember }
    case 'login':
        $in       = json_input();
        $username = clean_str($in['username'] ?? '');   // trimmed, never case-folded
        $password = (string) ($in['password'] ?? '');   // used exactly as typed
        $remember = !empty($in['remember']);

        if ($username === '' || $password === '') {
            json_response(false, 'Enter your gym ID and password.', null, 422);
        }

        // Members only: the admin account signs in on admin.html
        $stmt = $db->prepare(
            "SELECT id, username, name, email, branch, role, is_active, `Password`
             FROM users
             WHERE username = ? AND role = 'member'"
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->bind_result($id, $gymId, $name, $email, $branch, $role, $active, $hash);
        $found = $stmt->fetch();
        $stmt->close();

        $valid = password_verify($password, $found ? $hash : DUMMY_HASH);

        // One message for every failure, so nobody can tell whether a gym ID exists
        if (!$found || !$active || !$valid) {
            json_response(false, 'Gym ID or password is incorrect. Both are case-sensitive.', null, 401);
        }

        login_user((int) $id, $role, $remember);
        json_response(true, 'Logged in.', [
            'id'     => $gymId,
            'name'   => $name,
            'email'  => $email,
            'branch' => $branch,
            'role'   => $role,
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
            'name' => $u['name'],
            'role' => $u['role'],
        ]);

    // POST { current_password, new_password }
    case 'change_password':
        $id  = require_login(null);                // any logged-in user
        $in  = json_input();
        $old = (string) ($in['current_password'] ?? '');
        $new = (string) ($in['new_password'] ?? '');

        $stmt = $db->prepare('SELECT `Password` FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($hash);
        $stmt->fetch();
        $stmt->close();

        $errors = [];
        if (!password_verify($old, (string) $hash))   $errors['current_password'] = 'Current password is incorrect.';
        if (($msg = password_error($new)) !== '') $errors['new_password'] = $msg;
        elseif ($new === $old)               $errors['new_password'] = 'Choose a different password.';
        if ($errors) {
            json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
        }

        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE users SET `Password` = ?, must_change_password = 0 WHERE id = ?');
        $stmt->bind_param('si', $newHash, $id);
        $stmt->execute();
        $stmt->close();

        json_response(true, 'Password changed.');

    default:
        json_response(false, 'Unknown action.', null, 404);
}