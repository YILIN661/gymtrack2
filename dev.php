<?php
// DEV CONSOLE: exercises the real database through PDO. DELETE before deployment.
require_once __DIR__ . '/includes/db.php';
$pdo = db();

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function q($sql, $p = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function setting($k) { return q('SELECT `value` FROM settings WHERE `key`=?', [$k])->fetchColumn(); }
function audit($by, $act, $target, $d) { q('INSERT INTO audit_log (user_id,action,target_user_id,details) VALUES (?,?,?,?)', [$by, $act, $target, $d]); }
function norm_phone($p) {
    $d = preg_replace('/\D/', '', $p);
    if (strlen($d) == 12 && substr($d, 0, 2) == '63') $d = '0' . substr($d, 2);
    if (strlen($d) == 10 && $d[0] == '9') $d = '0' . $d;
    return $d;
}
function status($u) {
    if (!$u['is_active']) return 'Deactivated';
    if (!$u['expiry_date']) return 'No expiry';
    if ($u['expiry_date'] < date('Y-m-d')) return 'Expired';
    if ($u['expiry_date'] <= date('Y-m-d', strtotime('+' . (int)setting('expiring_soon_days') . ' days'))) return 'Expiring soon';
    return 'Active';
}
function get_user($id) { return q('SELECT * FROM users WHERE id=?', [$id])->fetch(); }
function open_session($id) { return q('SELECT * FROM checkins WHERE member_id=? AND check_out IS NULL ORDER BY id DESC LIMIT 1', [$id])->fetch(); }
function checkin_error($u) {
    if (!$u || $u['role'] != 'member') return 'Not a member.';
    $s = status($u);
    if ($s == 'Deactivated') return 'Account is deactivated.';
    if ($s == 'Expired' || $s == 'No expiry') return 'Membership expired. Renew at the front desk.';
    if (open_session($u['id'])) return 'Already checked in.';
    return '';
}
function parse_time($t) { $t = trim($t); return $t ? str_replace('T', ' ', $t) . ':00' : date('Y-m-d H:i:s'); }

$groups = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
$msg = '';
$tab = $_GET['tab'] ?? 'member';
$uid = (int)($_GET['u'] ?? 0);
$mgr = (int)q("SELECT id FROM users WHERE role='manager' ORDER BY id LIMIT 1")->fetchColumn();

// Lazy auto-close of sessions older than the max length
$max = (int)setting('max_session_hours');
$n = q('UPDATE checkins SET check_out=DATE_ADD(check_in, INTERVAL ? HOUR), auto_closed=1 WHERE check_out IS NULL AND check_in <= DATE_SUB(NOW(), INTERVAL ? HOUR)', [$max, $max])->rowCount();
if ($n) audit(null, 'auto_close', null, "$n session(s) closed");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['a'] ?? '';
    try {
        if ($a == 'checkin') {
            $err = checkin_error(get_user($uid));
            if ($err) $msg = $err;
            else { q("INSERT INTO checkins (member_id,check_in) VALUES (?,NOW())", [$uid]); $msg = 'Checked in.'; }
        } elseif ($a == 'checkout') {
            $s = open_session($uid);
            if (!$s) $msg = 'No open session.';
            else { q('UPDATE checkins SET check_out=NOW() WHERE id=?', [$s['id']]); $msg = 'Checked out.'; }
        } elseif ($a == 'm_checkin') {
            $mid = (int)$_POST['mid']; $ts = parse_time($_POST['t'] ?? '');
            $err = checkin_error(get_user($mid));
            if ($err) $msg = $err;
            elseif ($ts > date('Y-m-d H:i:s')) $msg = 'Time cannot be in the future.';
            else {
                q("INSERT INTO checkins (member_id,check_in,source,manual_by) VALUES (?,?,'manager',?)", [$mid, $ts, $mgr]);
                audit($mgr, 'manual_checkin', $mid, $ts); $msg = 'Manual check-in saved.';
            }
        } elseif ($a == 'm_checkout') {
            $mid = (int)$_POST['mid']; $ts = parse_time($_POST['t'] ?? ''); $s = open_session($mid);
            if (!$s) $msg = 'No open session.';
            elseif ($ts < $s['check_in']) $msg = 'Check-out cannot be earlier than check-in.';
            elseif ($ts > date('Y-m-d H:i:s')) $msg = 'Time cannot be in the future.';
            else {
                q('UPDATE checkins SET check_out=?, manual_by=? WHERE id=?', [$ts, $mgr, $s['id']]);
                audit($mgr, 'manual_checkout', $mid, $ts); $msg = 'Manual check-out saved.';
            }
        } elseif ($a == 'add_member') {
            $name = trim($_POST['name']); $phone = norm_phone($_POST['phone']); $m = (int)$_POST['months'];
            if ($name == '' || !preg_match('/^09\d{9}$/', $phone)) $msg = 'Enter a name and an 11-digit phone starting with 09.';
            else {
                q('INSERT INTO users (role,name,phone,password_hash,must_change_password,expiry_date,created_by) VALUES ("member",?,?,?,1,?,?)',
                  [$name, $phone, password_hash('ChangeMe123', PASSWORD_DEFAULT), date('Y-m-d', strtotime("+$m months")), $mgr]);
                audit($mgr, 'add_member', $pdo->lastInsertId(), "$name, $m month(s)"); $msg = "Member added (temp password ChangeMe123).";
            }
        } elseif ($a == 'renew') {
            $mid = (int)$_POST['mid']; $m = (int)$_POST['months']; $u = get_user($mid);
            $base = ($u['expiry_date'] && $u['expiry_date'] >= date('Y-m-d')) ? $u['expiry_date'] : date('Y-m-d');
            $new = date('Y-m-d', strtotime("$base +$m months"));
            q('UPDATE users SET expiry_date=? WHERE id=?', [$new, $mid]);
            audit($mgr, 'renew', $mid, "{$u['expiry_date']} -> $new"); $msg = "Renewed until $new.";
        } elseif ($a == 'toggle') {
            $mid = (int)$_POST['mid'];
            q('UPDATE users SET is_active=1-is_active WHERE id=?', [$mid]);
            audit($mgr, 'toggle_active', $mid, ''); $msg = 'Account updated.';
        } elseif ($a == 'log') {
            $w = (float)$_POST['weight']; $r = (int)$_POST['reps']; $d = $_POST['date'];
            $new = trim($_POST['new_name'] ?? ''); $eid = (int)($_POST['exercise_id'] ?? 0);
            if ($new !== '') {
                $found = q('SELECT id FROM exercises WHERE name=?', [$new])->fetchColumn(); // case-insensitive collation
                if ($found) { $eid = (int)$found; }
                else {
                    q('INSERT INTO exercises (name,muscle_group,created_by) VALUES (?,?,?)', [$new, $_POST['new_group'], $uid]);
                    $eid = (int)$pdo->lastInsertId();
                }
            }
            if (!$eid || $w <= 0 || $r <= 0 || !$d || $d > date('Y-m-d')) $msg = 'Check exercise, weight > 0, reps > 0, and a date that is not in the future.';
            else {
                q('INSERT INTO workout_logs (member_id,exercise_id,workout_date,weight,reps,unit) VALUES (?,?,?,?,?,?)', [$uid, $eid, $d, $w, $r, $_POST['unit']]);
                $msg = 'Workout logged.';
            }
        } elseif ($a == 'del_log') {
            q('DELETE FROM workout_logs WHERE id=? AND member_id=?', [(int)$_POST['id'], $uid]); $msg = 'Log deleted.';
        } elseif ($a == 'reset') {
            foreach (['DELETE FROM workout_logs', 'DELETE FROM checkins', 'DELETE FROM exercises WHERE created_by IS NOT NULL', 'DELETE FROM audit_log', "DELETE FROM users WHERE role='member'"] as $sql) $pdo->exec($sql);
            $uid = 0; $msg = 'Test data cleared.';
        }
    } catch (PDOException $ex) {
        $msg = ($ex->errorInfo[1] ?? 0) == 1062 ? 'Duplicate value (phone or exercise name already exists).' : 'Database error: ' . $ex->getMessage();
    }
}

$members = q("SELECT * FROM users WHERE role='member' ORDER BY name")->fetchAll();
$self = '?tab=' . e($tab) . '&u=' . $uid;
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gym Tracker Dev Console</title>
<style>
 body{font-family:system-ui,sans-serif;margin:0;background:#f4f5f7;color:#222}
 main{max-width:960px;margin:auto;padding:12px}
 h1{font-size:20px} h2{font-size:16px;margin:0 0 8px}
 nav a{display:inline-block;padding:10px 14px;margin-right:4px;background:#ddd;color:#222;text-decoration:none;border-radius:6px}
 nav a.on{background:#1f6feb;color:#fff}
 .card{background:#fff;border-radius:8px;padding:12px;margin:12px 0;box-shadow:0 1px 3px #0002;overflow-x:auto}
 .msg{background:#fff3cd;padding:10px;border-radius:6px;margin:12px 0}
 table{border-collapse:collapse;width:100%;font-size:14px} th,td{padding:6px 8px;border-bottom:1px solid #eee;text-align:left}
 input,select,button{padding:8px;margin:2px;font-size:14px;min-height:36px} button{background:#1f6feb;color:#fff;border:0;border-radius:6px;cursor:pointer}
 button.alt{background:#666} .pill{padding:2px 8px;border-radius:10px;background:#eee;font-size:12px}
 .Active{background:#c8f7c5}.Expired{background:#f7c5c5}.Expiring{background:#ffe9a8}.Deactivated{background:#ccc}
 .stats span{display:inline-block;margin-right:16px}
</style></head><body><main>
<h1>Gym Tracker Dev Console</h1>
<nav><a class="<?= $tab == 'member' ? 'on' : '' ?>" href="?tab=member&u=<?= $uid ?>">Member view</a>
<a class="<?= $tab == 'manager' ? 'on' : '' ?>" href="?tab=manager&u=<?= $uid ?>">Manager view</a></nav>
<?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>

<?php if ($tab == 'member'): ?>
<div class="card"><form method="get"><input type="hidden" name="tab" value="member">
 Act as member: <select name="u" onchange="this.form.submit()"><option value="0">-- choose --</option>
 <?php foreach ($members as $m): ?><option value="<?= $m['id'] ?>" <?= $m['id'] == $uid ? 'selected' : '' ?>><?= e($m['name']) ?> (<?= status($m) ?>)</option><?php endforeach; ?>
 </select></form></div>
<?php $u = $uid ? get_user($uid) : null; if ($u && $u['role'] == 'member'):
  $st = status($u); $open = open_session($uid);
  $days = $u['expiry_date'] ? (int)((strtotime($u['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null; ?>
<div class="card"><h2><?= e($u['name']) ?> <span class="pill <?= explode(' ', $st)[0] ?>"><?= $st ?></span></h2>
 Expiry: <?= e($u['expiry_date']) ?> (<?= $days ?> days)
 <?php if ($st == 'Expiring soon'): ?><p><b>Banner:</b> your membership expires in <?= $days ?> day(s).</p><?php endif; ?>
 <form method="post" action="<?= $self ?>"><input type="hidden" name="a" value="<?= $open ? 'checkout' : 'checkin' ?>">
 <button><?= $open ? 'Check out' : 'Check in' ?></button> <?= $open ? 'Inside since ' . e($open['check_in']) : '' ?></form></div>

<div class="card"><h2>Log workout</h2>
 <form method="post" action="<?= $self ?>"><input type="hidden" name="a" value="log">
 <select name="exercise_id"><option value="">-- exercise --</option>
 <?php foreach (q('SELECT * FROM exercises WHERE is_active=1 ORDER BY name')->fetchAll() as $x): ?><option value="<?= $x['id'] ?>"><?= e($x['name']) ?> (<?= $x['muscle_group'] ?>)</option><?php endforeach; ?></select>
 or new: <input name="new_name" placeholder="New exercise name"> <select name="new_group"><?php foreach ($groups as $g) echo "<option>$g</option>"; ?></select><br>
 <input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
 <input type="number" name="weight" step="0.5" min="0" placeholder="Weight">
 <input type="number" name="reps" min="1" placeholder="Reps">
 <select name="unit"><option>kg</option><option>lb</option></select> <button>Save</button></form></div>

<?php
 $visits = q('SELECT COUNT(*) FROM checkins WHERE member_id=?', [$uid])->fetchColumn();
 $wk = q('SELECT COUNT(DISTINCT workout_date) FROM workout_logs WHERE member_id=?', [$uid])->fetchColumn();
 $prs = q('SELECT e.name, w.unit, MAX(w.weight) pr FROM workout_logs w JOIN exercises e ON e.id=w.exercise_id WHERE w.member_id=? GROUP BY e.id, e.name, w.unit ORDER BY e.name', [$uid])->fetchAll();
?>
<div class="card"><h2>Progress</h2><div class="stats"><span>Total visits: <b><?= $visits ?></b></span><span>Total workouts (days): <b><?= $wk ?></b></span></div>
 <table><tr><th>Exercise</th><th>PR</th></tr><?php foreach ($prs as $p): ?><tr><td><?= e($p['name']) ?></td><td><?= e($p['pr'] + 0) . ' ' . $p['unit'] ?></td></tr><?php endforeach; ?></table></div>

<?php
 $mg = $_GET['m'] ?? ''; $s = $_GET['s'] ?? 'new';
 $ord = ['new' => 'w.workout_date DESC, w.id DESC', 'old' => 'w.workout_date ASC, w.id ASC', 'heavy' => 'w.weight DESC', 'az' => 'e.name ASC, w.workout_date DESC'][$s] ?? 'w.workout_date DESC';
 $p = [$uid]; $sql = 'SELECT w.*, e.name, e.muscle_group FROM workout_logs w JOIN exercises e ON e.id=w.exercise_id WHERE w.member_id=?';
 if ($mg) { $sql .= ' AND e.muscle_group=?'; $p[] = $mg; }
 $logs = q("$sql ORDER BY $ord", $p)->fetchAll();
?>
<div class="card"><h2>Workout history</h2>
 <form method="get"><input type="hidden" name="tab" value="member"><input type="hidden" name="u" value="<?= $uid ?>">
 <select name="m"><option value="">All muscle groups</option><?php foreach ($groups as $g) echo "<option " . ($mg == $g ? 'selected' : '') . ">$g</option>"; ?></select>
 <select name="s"><?php foreach (['new' => 'Newest first', 'old' => 'Oldest first', 'heavy' => 'Heaviest first', 'az' => 'Exercise A-Z'] as $k => $v) echo "<option value='$k' " . ($s == $k ? 'selected' : '') . ">$v</option>"; ?></select>
 <button>Apply</button></form>
 <table><tr><th>Date</th><th>Exercise</th><th>Group</th><th>Weight x Reps</th><th></th></tr>
 <?php foreach ($logs as $l): ?><tr><td><?= $l['workout_date'] ?></td><td><?= e($l['name']) ?></td><td><?= $l['muscle_group'] ?></td><td><?= e($l['weight'] + 0) . ' ' . $l['unit'] . ' x ' . $l['reps'] ?></td>
 <td><form method="post" action="<?= $self ?>"><input type="hidden" name="a" value="del_log"><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="alt">Delete</button></form></td></tr><?php endforeach; ?></table></div>

<?php $d = $_GET['d'] ?? ''; $ci = q('SELECT * FROM checkins WHERE member_id=?' . ($d ? ' AND DATE(check_in)=?' : '') . ' ORDER BY check_in DESC', $d ? [$uid, $d] : [$uid])->fetchAll(); ?>
<div class="card"><h2>My check-in history</h2>
 <form method="get"><input type="hidden" name="tab" value="member"><input type="hidden" name="u" value="<?= $uid ?>"><input type="date" name="d" value="<?= e($d) ?>"><button>Filter by date</button></form>
 <table><tr><th>In</th><th>Out</th><th>Notes</th></tr><?php foreach ($ci as $c): ?><tr><td><?= $c['check_in'] ?></td><td><?= $c['check_out'] ?: 'inside' ?></td><td><?= $c['auto_closed'] ? 'auto-closed' : '' ?> <?= $c['source'] == 'manager' ? 'manager' : '' ?></td></tr><?php endforeach; ?></table></div>
<?php endif; ?>

<?php else:
 $act = 0; $soon = 0; $inact = 0;
 foreach ($members as $m) { $s = status($m); if ($s == 'Active') $act++; elseif ($s == 'Expiring soon') { $act++; $soon++; } else $inact++; }
 $inside = q('SELECT COUNT(*) FROM checkins WHERE check_out IS NULL')->fetchColumn(); ?>
<div class="card stats"><span>Active: <b><?= $act ?></b></span><span>Inactive: <b><?= $inact ?></b></span><span>Expiring soon: <b><?= $soon ?></b></span><span>Inside now: <b><?= $inside ?></b></span></div>

<div class="card"><h2>Add member</h2><form method="post" action="<?= $self ?>"><input type="hidden" name="a" value="add_member">
 <input name="name" placeholder="Name"> <input name="phone" placeholder="09171234567">
 <select name="months"><?php foreach ([1, 3, 6, 12] as $m) echo "<option value='$m'>$m month(s)</option>"; ?></select> <button>Add</button></form></div>

<div class="card"><h2>Members</h2>
 <p>Manual time (optional, leave blank for now): <input type="datetime-local" id="mt"></p>
 <table><tr><th>Name</th><th>Phone</th><th>Status</th><th>Expiry</th><th>Actions</th></tr>
 <?php foreach ($members as $m): $st = status($m); ?><tr><td><?= e($m['name']) ?></td><td><?= e($m['phone']) ?></td>
 <td><span class="pill <?= explode(' ', $st)[0] ?>"><?= $st ?></span></td><td><?= $m['expiry_date'] ?></td><td>
 <form method="post" action="<?= $self ?>" style="display:inline"><input type="hidden" name="mid" value="<?= $m['id'] ?>">
 <select name="months"><?php foreach ([1, 3, 6, 12] as $x) echo "<option value='$x'>$x mo</option>"; ?></select><button name="a" value="renew">Renew</button>
 <button name="a" value="m_checkin" class="alt" onclick="this.form.t.value=document.getElementById('mt').value">Check in</button>
 <button name="a" value="m_checkout" class="alt" onclick="this.form.t.value=document.getElementById('mt').value">Check out</button>
 <button name="a" value="toggle" class="alt"><?= $m['is_active'] ? 'Deactivate' : 'Activate' ?></button><input type="hidden" name="t"></form></td></tr><?php endforeach; ?></table></div>

<?php
 $d = $_GET['d'] ?? ''; $tf = $_GET['tf'] ?? ''; $tt = $_GET['tt'] ?? '';
 $w = []; $p = [];
 if ($d) { $w[] = 'DATE(c.check_in)=?'; $p[] = $d; }
 if ($tf) { $w[] = 'TIME(c.check_in)>=?'; $p[] = $tf; }
 if ($tt) { $w[] = 'TIME(c.check_in)<=?'; $p[] = $tt; }
 $rows = q('SELECT c.*, u.name FROM checkins c JOIN users u ON u.id=c.member_id' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.check_in DESC LIMIT 50', $p)->fetchAll();
?>
<div class="card"><h2>Check-in monitor</h2>
 <form method="get"><input type="hidden" name="tab" value="manager"><input type="date" name="d" value="<?= e($d) ?>"> from <input type="time" name="tf" value="<?= e($tf) ?>"> to <input type="time" name="tt" value="<?= e($tt) ?>"><button>Filter</button></form>
 <table><tr><th>Member</th><th>In</th><th>Out</th><th>Notes</th></tr>
 <?php foreach ($rows as $c): ?><tr><td><?= e($c['name']) ?></td><td><?= $c['check_in'] ?></td><td><?= $c['check_out'] ?: 'inside' ?></td><td><?= $c['auto_closed'] ? 'auto-closed ' : '' ?><?= $c['source'] == 'manager' ? 'manual' : '' ?></td></tr><?php endforeach; ?></table></div>

<div class="card"><h2>Audit log (latest 15)</h2><table><tr><th>When</th><th>Action</th><th>Details</th></tr>
 <?php foreach (q('SELECT * FROM audit_log ORDER BY id DESC LIMIT 15')->fetchAll() as $l): ?><tr><td><?= $l['created_at'] ?></td><td><?= e($l['action']) ?></td><td><?= e($l['details']) ?></td></tr><?php endforeach; ?></table></div>

<form method="post" action="<?= $self ?>" onsubmit="return confirm('Delete all members, check-ins, logs and custom exercises?')"><input type="hidden" name="a" value="reset"><button class="alt">Reset test data</button></form>
<?php endif; ?>
</main></body></html>