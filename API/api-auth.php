<?php
// Authentication API: register, login, logout, me, change_password
require __DIR__ . '/../includes/config.php';


$action = $_GET['action'] ?? '';


if (in_array($action, ['register', 'login', 'logout', 'change_password'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}


switch ($action) {


    // GET: the branches a new member can choose from (public, the register form needs it)
    case 'branches':
        $stmt = $db->prepare('SELECT name FROM branches WHERE is_active = 1 ORDER BY name');
        $stmt->execute();
        $stmt->bind_result($branchName);
        $names = [];
        while ($stmt->fetch()) {
            $names[] = $branchName;
        }
        $stmt->close();
        json_response(true, 'Branches loaded.', ['branches' => $names]);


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
        $branchOk = false;
        if ($branch !== '' && mb_strlen($branch) <= 100) {
            $stmt = $db->prepare('SELECT 1 FROM branches WHERE name = ? AND is_active = 1');
            $stmt->bind_param('s', $branch);
            $stmt->execute();
            $branchOk = (bool) $stmt->fetch();
            $stmt->close();
        }
        if (!$branchOk) {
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


        try {
            $stmt = $db->prepare("INSERT INTO users (username, gym_id, role, name, email, branch, password_hash) VALUES (?, ?, 'member', ?, ?, ?, ?)");
            $stmt->bind_param('ssssss', $gymId, $gymId, $name, $email, $branch, $hash);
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


        $stmt = $db->prepare(
            'SELECT id, username, name, email, branch, role, password_hash, is_active
             FROM users WHERE username = ?'
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->bind_result($id, $gymId, $name, $email, $branch, $role, $hash, $active);
        $found = $stmt->fetch();
        $stmt->close();


        // Unknown IDs are checked against a dummy hash so the response time is the same
        $hasPassword = $found && is_string($hash) && $hash !== '';
        $valid = password_verify(
            $password,
            $hasPassword ? $hash : '$2y$10$.vGA1O9wmRjrwAVXD98HNOgsNpDczlqm3Jq7KnEd1rVAGv3Fykk1a'
        );


        // Wrong ID or password: one message, so nobody can tell whether a gym ID exists
        if (!$hasPassword || !$valid) {
            json_response(false, 'Gym ID or password is incorrect. Both are case-sensitive.', null, 401);
        }

        // Correct password, but the admin has suspended the account
        if (!$active) {
            json_response(false, 'This account has been suspended. Please contact your gym.', ['reason' => 'suspended'], 403);
        }


        if (!login_user((int) $id, $role, $remember)) {
            json_response(false, 'The account is already logged in', null, 409);
        }
        json_response(true, 'Logged in.', [
            'id'       => $gymId,
            'name'     => $name,
            'email'    => $email,
            'branch'   => $branch,
            'role'     => $role,
            'redirect' => $role === 'admin' ? 'admin.html' : 'index.html',  // page to open after login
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

        // The header (account.js) shows the photo and name, so send the profile details too
        $uid  = $u['id'];
        $stmt = $db->prepare('SELECT username, email, branch, avatar FROM users WHERE id = ?');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt->bind_result($gymId, $email, $branch, $avatar);
        $stmt->fetch();
        $stmt->close();

        json_response(true, 'OK', [
            'id'       => $gymId,
            'name'     => $u['name'],
            'email'    => $email,
            'branch'   => $branch,
            'role'     => $u['role'],
            'avatar'   => $avatar,             // a data: URL, or null when there is no photo

            'redirect' => $u['role'] === 'admin' ? 'admin.html' : 'index.html',

        ]);


    // POST { current_password, new_password }
    case 'change_password':
        $id  = require_login(null);                // any logged-in user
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
        if (($msg = password_error($new)) !== '') $errors['new_password'] = $msg;
        elseif ($new === $old)               $errors['new_password'] = 'Choose a different password.';
        if ($errors) {
            json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
        }


        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $newHash, $id);
        $stmt->execute();
        $stmt->close();
        json_response(true, 'Password changed.');


    default:
        json_response(false, 'Unknown action.', null, 404);
}