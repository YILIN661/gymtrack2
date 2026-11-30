<?php
// Plans API for signed-in members: join, list, cancel
// Joining saves a plan record and sets users.plan / users.expires_on, which the admin page reads
require __DIR__ . '/../includes/config.php';

// Same prices as the two cards on index.html (the server decides the amount, not the browser)
const PRICES  = ['monthly' => 5000, 'yearly' => 50000];
const METHODS = ['Cash at branch', 'Card', 'Bank transfer'];

$action = $_GET['action'] ?? '';

if (in_array($action, ['join', 'cancel'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Use POST for this action.', null, 405);
}

$memberId = require_login('member');

// "Rs. 5,000 / month", the text shown on the plan cards
function price_label(string $plan): string
{
    return 'Rs. ' . number_format(PRICES[$plan]) . ($plan === 'yearly' ? ' / year' : ' / month');
}

// MySQL datetime (saved in Manila time) to an ISO 8601 string the browser reads the same everywhere
function iso(?string $datetime): ?string
{
    if ($datetime === null) return null;
    return (new DateTimeImmutable($datetime, new DateTimeZone('Asia/Manila')))->format(DATE_ATOM);
}

function shape_record(array $r): array
{
    return [
        'ref'         => $r['ref'],
        'plan'        => ucfirst($r['plan']),
        'amount'      => price_label($r['plan']),
        'method'      => $r['method'],
        'startDate'   => $r['start_date'],
        'expiresOn'   => $r['expires_on'],
        'recordedAt'  => iso($r['created_at']),
        'status'      => $r['cancelled_at'] === null ? 'active' : 'cancelled',
        'cancelledAt' => iso($r['cancelled_at']),
    ];
}

function new_plan_ref(): string
{
    global $db;

    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $ref = 'PL-';
        for ($i = 0; $i < 6; $i++) $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];

        $stmt = $db->prepare('SELECT 1 FROM plan_records WHERE ref = ?');
        $stmt->bind_param('s', $ref);
        $stmt->execute();
        $taken = (bool) $stmt->fetch();
        $stmt->close();
    } while ($taken);
    return $ref;
}

function is_valid_date(string $d): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

switch ($action) {

    // GET: the member's current membership and every plan record, newest first
    case 'list':
        $stmt = $db->prepare('SELECT plan, expires_on FROM users WHERE id = ?');
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->bind_result($plan, $expires);
        $stmt->fetch();
        $stmt->close();

        $stmt = $db->prepare(
            'SELECT ref, plan, method, start_date, expires_on, cancelled_at, created_at
             FROM plan_records WHERE member_id = ? ORDER BY created_at DESC, id DESC'
        );
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        json_response(true, 'Plans loaded.', [
            'membership' => [
                'plan'       => $plan ? ucfirst($plan) : null,
                'amount'     => $plan ? price_label($plan) : null,
                'expires_on' => $expires,
            ],
            'records' => array_map('shape_record', $rows),
        ]);

    // POST { plan: monthly|yearly, method, start_date }
    case 'join':
        $in     = json_input();
        $plan   = strtolower(clean_str($in['plan'] ?? ''));
        $method = clean_str($in['method'] ?? '');
        $start  = clean_str($in['start_date'] ?? '');

        $errors = [];
        if (!isset(PRICES[$plan]))                $errors['plan']       = 'Choose the monthly or yearly plan.';
        if (!in_array($method, METHODS, true))    $errors['method']     = 'Choose how you are paying.';
        if (!is_valid_date($start))               $errors['start_date'] = 'Choose the date you want to start.';
        elseif ($start < today_ph())              $errors['start_date'] = 'The date cannot be in the past.';
        elseif ($start > date('Y-m-d', strtotime('+1 year'))) $errors['start_date'] = 'Choose a date within the next year.';

        if ($errors) {
            json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
        }

        // A member who still has time left does not lose it: the new plan begins when the current one ends
        $stmt = $db->prepare('SELECT expires_on FROM users WHERE id = ?');
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->bind_result($current);
        $stmt->fetch();
        $stmt->close();

        $begin = ($current !== null && $current > $start) ? $current : $start;
        $ends  = (new DateTimeImmutable($begin))->modify($plan === 'yearly' ? '+1 year' : '+1 month')->format('Y-m-d');

        $ref    = new_plan_ref();
        $amount = PRICES[$plan];
        $now    = date('Y-m-d H:i:s');

        // The record and the membership change are saved together, or not at all
        try {
            $db->begin_transaction();

            $stmt = $db->prepare(
                'INSERT INTO plan_records (ref, member_id, plan, amount, method, start_date, expires_on, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('sisdssss', $ref, $memberId, $plan, $amount, $method, $begin, $ends, $now);
            $stmt->execute();
            $stmt->close();

            $stmt = $db->prepare('UPDATE users SET plan = ?, expires_on = ? WHERE id = ?');
            $stmt->bind_param('ssi', $plan, $ends, $memberId);
            $stmt->execute();
            $stmt->close();

            $db->commit();
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            throw $e;
        }

        json_response(true, 'You are all set.', shape_record([
            'ref' => $ref, 'plan' => $plan, 'method' => $method, 'start_date' => $begin,
            'expires_on' => $ends, 'cancelled_at' => null, 'created_at' => $now,
        ]), 201);

    // POST: ends the current membership
    case 'cancel':
        $now = date('Y-m-d H:i:s');

        try {
            $db->begin_transaction();

            $stmt = $db->prepare('UPDATE plan_records SET cancelled_at = ? WHERE member_id = ? AND cancelled_at IS NULL');
            $stmt->bind_param('si', $now, $memberId);
            $stmt->execute();
            $stmt->close();

            $stmt = $db->prepare('UPDATE users SET plan = NULL, expires_on = NULL WHERE id = ?');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $stmt->close();

            $db->commit();
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            throw $e;
        }

        json_response(true, 'Plan cancelled.');

    default:
        json_response(false, 'Unknown action.', null, 404);
}