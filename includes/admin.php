<?php
// TEST VERSION of the admin API (check with your partner before using it in the project)

require __DIR__ . '/../includes/config.php';   // same path api-member.php uses

const BRANCHES = ['Galle', 'Kurunduwaththa', 'Kottawa', 'Mathara'];
const PLANS    = ['monthly', 'yearly'];

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();

$action = $_GET['action'] ?? '';

if ($action === 'session') {
    json_response(true, 'OK', ['admin' => isset($_SESSION['admin_id'])]);
}

// every action that changes something must be a JSON POST
if (in_array($action, ['login', 'logout', 'create', 'update', 'renew', 'suspend', 'delete'], true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        json_response(false, 'Use a JSON POST for this action.', null, 405);
    }
}

if ($action === 'login') action_login();

if (!isset($_SESSION['admin_id'])) {
    json_response(false, 'Please log in.', null, 401);
}

switch ($action) {
    case 'logout':
        $_SESSION = [];
        session_destroy();
        json_response(true, 'Logged out.');
    case 'summary': action_summary(); break;
    case 'list':    action_list();    break;
    case 'create':  action_save(false); break;
    case 'update':  action_save(true);  break;
    case 'renew':   action_renew();   break;
    case 'suspend': action_suspend(); break;
    case 'delete':  action_delete();  break;
    default:        json_response(false, 'Unknown action.', null, 404);
}

// ---------- helpers ----------

function run(string $sql, string $types = '', array $params = []): mysqli_stmt
{
    global $db;
    $stmt = $db->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
}

function rows(string $sql, string $types = '', array $params = []): array
{
    return run($sql, $types, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

function member_select(): string
{
    return "SELECT u.id, u.gym_id, u.name, u.email, u.branch, u.plan, u.expires_on, u.is_suspended,
                   (SELECT COUNT(*) FROM workout_logs w WHERE w.member_id = u.id) AS workouts,
                   (SELECT MAX(w.workout_date) FROM workout_logs w WHERE w.member_id = u.id) AS last_workout
            FROM users u";
}

// send numbers as numbers and true/false as true/false, as admin.js expects
function format_member(array $m): array
{
    $m['id']           = (int) $m['id'];
    $m['workouts']     = (int) $m['workouts'];
    $m['is_suspended'] = (bool) $m['is_suspended'];
    $m['days_left']    = $m['expires_on'] === null ? null
        : (int) (new DateTime(today_ph()))->diff(new DateTime($m['expires_on']))->format('%r%a');

    if ($m['is_suspended'])                                   $m['status'] = 'suspended';
    elseif ($m['plan'] === null || $m['expires_on'] === null) $m['status'] = 'noplan';
    elseif ($m['days_left'] < 0)                              $m['status'] = 'expired';
    else                                                      $m['status'] = 'active';
    return $m;
}

// SQL condition for each status. The dates come from PHP, so they are safe to insert.
function status_sql(string $status): ?string
{
    $today = today_ph();
    $week  = date('Y-m-d', strtotime("$today +7 days"));
    $paid  = 'u.is_suspended = 0 AND u.plan IS NOT NULL AND u.expires_on IS NOT NULL';
    $map = [
        'active'    => "$paid AND u.expires_on >= '$today'",
        'expiring'  => "$paid AND u.expires_on BETWEEN '$today' AND '$week'",
        'expired'   => "$paid AND u.expires_on < '$today'",
        'suspended' => 'u.is_suspended = 1',
        'noplan'    => 'u.is_suspended = 0 AND (u.plan IS NULL OR u.expires_on IS NULL)',
    ];
    return $map[$status] ?? null;
}

function find_member(array $in): array
{
    $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
    $found = $id ? rows(member_select() . ' WHERE u.id = ?', 'i', [$id]) : [];
    if (!$found) json_response(false, 'Member not found.', null, 404);
    return format_member($found[0]);
}

// Jan 31 + 1 month = last day of February (same rule as admin.js)
function add_period(string $from, string $plan): string
{
    [$y, $m, $d] = array_map('intval', explode('-', $from));
    $target = (new DateTime())->setDate($y, $m + ($plan === 'yearly' ? 12 : 1), 1);
    $target->setDate((int) $target->format('Y'), (int) $target->format('n'), min($d, (int) $target->format('t')));
    return $target->format('Y-m-d');
}

// ---------- actions ----------

function action_login(): void
{
    $in       = json_input();
    $username = clean_str($in['username'] ?? '');
    $password = is_string($in['passcode'] ?? null) ? $in['passcode'] : '';

    $found = rows('SELECT id, password_hash FROM admins WHERE username = ?', 's', [$username]);
    if (!$found || !password_verify($password, $found[0]['password_hash'])) {
        json_response(false, 'Wrong username or password.', null, 401);
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $found[0]['id'];
    json_response(true, 'Logged in.');
}

function action_summary(): void
{
    $count = fn(string $where) => (int) rows("SELECT COUNT(*) AS n FROM users u WHERE $where")[0]['n'];

    $branches = [];
    foreach (rows('SELECT branch, COUNT(*) AS n FROM users WHERE branch IS NOT NULL GROUP BY branch') as $r) {
        $branches[$r['branch']] = (int) $r['n'];
    }
    $expiring = rows(member_select() . ' WHERE ' . status_sql('expiring') . ' ORDER BY u.expires_on, u.name');

    json_response(true, 'Summary loaded.', [
        'total'          => $count('1'),
        'active'         => $count(status_sql('active')),
        'expiring_soon'  => count($expiring),
        'expired'        => $count(status_sql('expired')),
        'new_this_month' => $count("u.created_at >= '" . date('Y-m-01') . "'"),
        'workouts'       => (int) rows('SELECT COUNT(*) AS n FROM workout_logs')[0]['n'],
        'branches'       => (object) $branches,
        'expiring'       => array_map('format_member', $expiring),
    ]);
}

function action_list(): void
{
    $where = ['1']; $types = ''; $params = [];

    $search = clean_str($_GET['search'] ?? '');
    if ($search !== '') {
        $like    = '%' . addcslashes($search, '\\%_') . '%';
        $where[] = '(u.name LIKE ? OR u.gym_id LIKE ? OR u.email LIKE ?)';
        $types  .= 'sss';
        array_push($params, $like, $like, $like);
    }
    $branch = clean_str($_GET['branch'] ?? '');
    if (in_array($branch, BRANCHES, true)) {
        $where[] = 'u.branch = ?'; $types .= 's'; $params[] = $branch;
    }
    $status = status_sql(clean_str($_GET['status'] ?? ''));
    if ($status !== null) $where[] = "($status)";

    $sorts = [
        'newest'   => 'u.created_at DESC, u.id DESC',
        'oldest'   => 'u.created_at ASC, u.id ASC',
        'name'     => 'u.name ASC, u.id ASC',
        'expires'  => 'u.expires_on IS NULL, u.expires_on ASC, u.id ASC',
        'workouts' => 'workouts DESC, u.id ASC',
    ];
    $order   = $sorts[clean_str($_GET['sort'] ?? '')] ?? $sorts['newest'];
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 10)));
    $offset  = ($page - 1) * $perPage;
    $sql     = implode(' AND ', $where);

    $total = (int) rows("SELECT COUNT(*) AS n FROM users u WHERE $sql", $types, $params)[0]['n'];
    $list  = rows(member_select() . " WHERE $sql ORDER BY $order LIMIT $perPage OFFSET $offset", $types, $params);

    json_response(true, 'Members loaded.', [
        'rows'        => array_map('format_member', $list),
        'page'        => $page,
        'total'       => $total,
        'total_pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

function action_save(bool $editing): void
{
    global $db;
    $in = json_input();
    $id = $editing ? find_member($in)['id'] : 0;

    $name      = clean_str($in['name'] ?? '');
    $email     = clean_str($in['email'] ?? '');
    $branch    = clean_str($in['branch'] ?? '');
    $plan      = clean_str($in['plan'] ?? '');
    $expires   = clean_str($in['expires_on'] ?? '');
    $suspended = !empty($in['is_suspended']) ? 1 : 0;
    $errors    = [];

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Enter the member’s full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (rows('SELECT id FROM users WHERE email = ? AND id <> ?', 'si', [$email, $id])) {
        $errors['email'] = 'Another member already uses this email.';
    }
    if (!in_array($branch, BRANCHES, true)) $errors['branch'] = 'Choose a branch.';
    if ($plan !== '' && !in_array($plan, PLANS, true)) $errors['plan'] = 'Choose a valid plan.';
    if ($plan !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $expires);
        if (!$date || $date->format('Y-m-d') !== $expires) $errors['expires_on'] = 'Choose when the membership ends.';
    }
    if ($errors) json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);

    $plan    = $plan === '' ? null : $plan;
    $expires = $plan === null ? null : $expires;

    if ($editing) {
        run('UPDATE users SET name = ?, email = ?, branch = ?, plan = ?, expires_on = ?, is_suspended = ? WHERE id = ?',
            'sssssii', [$name, $email, $branch, $plan, $expires, $suspended, $id]);
        json_response(true, 'Member updated.', ['id' => $id]);
    }

    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $gymId = 'IF-';
        for ($i = 0; $i < 5; $i++) $gymId .= $letters[random_int(0, strlen($letters) - 1)];
    } while (rows('SELECT id FROM users WHERE gym_id = ?', 's', [$gymId]));

    run('INSERT INTO users (gym_id, name, email, branch, plan, expires_on, is_suspended) VALUES (?, ?, ?, ?, ?, ?, ?)',
        'ssssssi', [$gymId, $name, $email, $branch, $plan, $expires, $suspended]);
    json_response(true, 'Member added.', ['id' => (int) $db->insert_id, 'gym_id' => $gymId], 201);
}

function action_renew(): void
{
    $in     = json_input();
    $member = find_member($in);
    $plan   = clean_str($in['plan'] ?? '');
    if (!in_array($plan, PLANS, true)) json_response(false, 'Choose a plan.', null, 422);

    $today   = today_ph();
    $base    = ($member['expires_on'] !== null && $member['expires_on'] >= $today) ? $member['expires_on'] : $today;
    $expires = add_period($base, $plan);

    run('UPDATE users SET plan = ?, expires_on = ? WHERE id = ?', 'ssi', [$plan, $expires, $member['id']]);
    json_response(true, 'Membership renewed until ' . date('M j, Y', strtotime($expires)) . '.');
}

function action_suspend(): void
{
    $in      = json_input();
    $member  = find_member($in);
    $suspend = !empty($in['suspend']) ? 1 : 0;
    run('UPDATE users SET is_suspended = ? WHERE id = ?', 'ii', [$suspend, $member['id']]);
    json_response(true, $member['name'] . ($suspend ? ' is suspended.' : ' is reactivated.'));
}

function action_delete(): void
{
    global $db;
    $member = find_member(json_input());
    if ($member['id'] === MEMBER_ID) {
        json_response(false, 'The member side of the app uses this demo account, so it cannot be deleted.', null, 409);
    }
    $db->begin_transaction();      // delete everything or nothing
    run('DELETE FROM workout_logs WHERE member_id = ?', 'i', [$member['id']]);
    run('UPDATE exercises SET created_by = NULL WHERE created_by = ?', 'i', [$member['id']]);
    run('DELETE FROM users WHERE id = ?', 'i', [$member['id']]);
    $db->commit();
    json_response(true, 'Member deleted.');
}