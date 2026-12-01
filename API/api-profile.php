<?php
// Profile API: get, set_avatar, remove_avatar, join_plan, cancel_plan
require __DIR__ . '/../includes/config.php';

const AVATAR_MAX_BYTES = 200 * 1024;      // the page sends about 15-30 KB, so this is generous
const AVATAR_MAX_SIDE  = 512;
const AVATAR_PREFIX    = 'data:image/jpeg;base64,';
const PLANS            = ['monthly', 'yearly'];

// 'none' (no plan), 'expired' (end date passed) or 'active'
function plan_status(?string $plan, ?string $expires): string
{
    if ($plan === null || $expires === null) return 'none';
    return $expires < today_ph() ? 'expired' : 'active';
}

// The date a plan paid from $from runs until
function add_period(string $from, string $plan): string
{
    $d = new DateTimeImmutable($from);
    return $d->modify($plan === 'yearly' ? '+1 year' : '+1 month')->format('Y-m-d');
}

$action = $_GET['action'] ?? '';

if (in_array($action, ['set_avatar', 'remove_avatar', 'join_plan', 'cancel_plan'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}

$id = require_login('member');

switch ($action) {

    // GET: the signed-in member's profile
    case 'get':
        $stmt = $db->prepare('SELECT username, name, email, branch, avatar, plan, expires_on FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($gymId, $name, $email, $branch, $avatar, $plan, $expires);
        $stmt->fetch();
        $stmt->close();

        json_response(true, 'Profile loaded.', [
            'gym_id' => $gymId,
            'name'   => $name,
            'email'  => $email,
            'branch' => $branch,
            'avatar' => $avatar,           // a data: URL, or null when there is no photo
            'plan'        => $plan,        // 'monthly', 'yearly' or null
            'expires_on'  => $expires,     // Y-m-d or null
            'plan_status' => plan_status($plan, $expires),
        ]);

    // POST { plan }   plan = 'monthly' or 'yearly'
    // The end date counts from today, or from the current end date if the plan is still running.
    case 'join_plan':
        $in   = json_input();
        $plan = clean_str($in['plan'] ?? '');
        if (!in_array($plan, PLANS, true)) {
            json_response(false, 'Choose the monthly or yearly plan.', null, 422);
        }

        $stmt = $db->prepare("SELECT expires_on FROM users WHERE id = ? AND role = 'member'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($currentEnd);
        $stmt->fetch();
        $stmt->close();

        $expires = add_period(max(today_ph(), (string) $currentEnd), $plan);

        $stmt = $db->prepare("UPDATE users SET plan = ?, expires_on = ? WHERE id = ? AND role = 'member'");
        $stmt->bind_param('ssi', $plan, $expires, $id);
        $stmt->execute();
        $stmt->close();

        json_response(true, 'Plan confirmed.', [
            'plan'        => $plan,
            'expires_on'  => $expires,
            'plan_status' => 'active',
        ]);

    // POST   removes the member's plan, so the admin side shows "No plan"
    case 'cancel_plan':
        $stmt = $db->prepare("UPDATE users SET plan = NULL, expires_on = NULL WHERE id = ? AND role = 'member' AND plan IS NOT NULL");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();

        if ($changed === 0) {
            json_response(false, 'You do not have a plan to cancel.', null, 409);
        }
        json_response(true, 'Plan cancelled.');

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