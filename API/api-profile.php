<?php
// Profile API: get, set_avatar, remove_avatar
require __DIR__ . '/../includes/config.php';

const AVATAR_MAX_BYTES = 200 * 1024;      // the page sends about 15-30 KB, so this is generous
const AVATAR_MAX_SIDE  = 512;
const AVATAR_PREFIX    = 'data:image/jpeg;base64,';

$action = $_GET['action'] ?? '';

if (in_array($action, ['set_avatar', 'remove_avatar'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}

$id = require_login('member');

switch ($action) {

    // GET: the signed-in member's profile
    case 'get':
        $stmt = $db->prepare('SELECT username, name, email, branch, avatar FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($gymId, $name, $email, $branch, $avatar);
        $stmt->fetch();
        $stmt->close();

        json_response(true, 'Profile loaded.', [
            'gym_id' => $gymId,
            'name'   => $name,
            'email'  => $email,
            'branch' => $branch,
            'avatar' => $avatar,           // a data: URL, or null when there is no photo
        ]);

    // POST { image }   image = the 256px JPEG data URL the page already makes
    case 'set_avatar':
        $in    = json_input();
        $image = (string) ($in['image'] ?? '');

        if (strncmp($image, AVATAR_PREFIX, strlen(AVATAR_PREFIX)) !== 0) {
            json_response(false, 'That image could not be used.', null, 422);
        }
        $bytes = base64_decode(substr($image, strlen(AVATAR_PREFIX)), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > AVATAR_MAX_BYTES) {
            json_response(false, 'That image is too big. Try a smaller one.', null, 422);
        }

        // Check the bytes really are a JPEG of a sensible size, not whatever the browser claimed
        $info = @getimagesizefromstring($bytes);
        if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] > AVATAR_MAX_SIDE || $info[1] > AVATAR_MAX_SIDE) {
            json_response(false, 'That image could not be used.', null, 422);
        }

        $clean = AVATAR_PREFIX . base64_encode($bytes);
        $stmt = $db->prepare('UPDATE users SET avatar = ? WHERE id = ?');
        $stmt->bind_param('si', $clean, $id);
        $stmt->execute();
        $stmt->close();
        json_response(true, 'Photo updated.');

    // POST
    case 'remove_avatar':
        $stmt = $db->prepare('UPDATE users SET avatar = NULL WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        json_response(true, 'Photo removed.');

    default:
        json_response(false, 'Unknown action.', null, 404);
}