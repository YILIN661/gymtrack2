<?php

require __DIR__ . '/../includes/config.php';

const MUSCLES      = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

// Base query for one workout row (joined with its exercise)
const LOG_SELECT = "SELECT w.id, w.exercise_id, e.name AS exercise_name, e.muscle_group,
                           w.workout_date AS `date`, w.weight, w.reps, w.unit
                    FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id";


$handlers = [
    'exercises' => 'action_exercises',
    'list'      => 'action_list',
    'create'    => 'action_create',
    'update'    => 'action_update',
    'delete'    => 'action_delete',
    'progress'  => 'action_progress',
];

$action = $_GET['action'] ?? '';
if (!isset($handlers[$action])) {
    json_response(false, 'Unknown action.', null, 404);
}
$handlers[$action](MEMBER_ID); 

function run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(false, 'Use POST for this action.', null, 405);
    }
}

function is_valid_date(string $d): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}


function kg(string $alias): string
{
    return "(CASE $alias.unit WHEN 'lb' THEN $alias.weight * 0.45359237 ELSE $alias.weight END)";
}


function format_log(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'exercise_id' => (int) $r['exercise_id'],
        'weight'      => (float) $r['weight'],
        'reps'        => (int) $r['reps'],
    ] + $r;     
}
function pr_rows(int $memberId): array
{
    $kg2 = kg('w2');
    return run(
        "SELECT w.id, w.exercise_id, e.name AS exercise_name, w.weight, w.unit, w.reps,
                w.workout_date AS `date`
         FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id
         WHERE w.member_id = ?
           AND w.id = (SELECT w2.id FROM workout_logs w2
                       WHERE w2.member_id = w.member_id AND w2.exercise_id = w.exercise_id
                       ORDER BY $kg2 DESC, w2.workout_date ASC, w2.id ASC
                       LIMIT 1)
         ORDER BY e.name",
        [$memberId]
    )->fetchAll();
}

function pr_ids(int $memberId): array
{
    return array_map('intval', array_column(pr_rows($memberId), 'id'));
}

function log_with_pr(int $id, int $memberId): array
{
    $row = format_log(run(LOG_SELECT . ' WHERE w.id = ? AND w.member_id = ?', [$id, $memberId])->fetch());
    $row['is_pr'] = in_array($id, pr_ids($memberId), true);
    return $row;
}

function validate_log(array $in, bool $allowNew): array
{
    $e = [];
    $c = ['new' => false, 'exercise_id' => null];

    $ex = $in['exercise'] ?? '';
    if ($allowNew && $ex === 'new') {
        $c['new']   = true;
        $c['name']  = clean_str($in['new_exercise_name'] ?? '');
        $c['group'] = strtolower(clean_str($in['new_muscle_group'] ?? ''));

        if ($c['name'] === '') {
            $e['new_exercise_name'] = 'Enter an exercise name.';
        } elseif (mb_strlen($c['name']) > 80) {
            $e['new_exercise_name'] = 'Name must be 80 characters or fewer.';
        } elseif (run('SELECT id FROM exercises WHERE name = ?', [$c['name']])->fetch()) {
            $e['new_exercise_name'] = 'That exercise already exists. Choose it from the list.';
        }
        if (!in_array($c['group'], MUSCLES, true)) {
            $e['new_muscle_group'] = 'Choose a muscle group.';
        }
    } else {
        $id = filter_var($ex, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            $e['exercise'] = 'Choose an exercise.';
        } elseif (!run('SELECT id FROM exercises WHERE id = ? AND is_active = 1', [$id])->fetch()) {
            $e['exercise'] = 'That exercise does not exist.';
        } else {
            $c['exercise_id'] = $id;
        }
    }
    $date = clean_str($in['date'] ?? '');
    if ($date === '')                 $e['date'] = 'Choose a date.';
    elseif (!is_valid_date($date))    $e['date'] = 'Enter a valid date.';
    elseif ($date > today_ph())       $e['date'] = 'The date cannot be in the future.';

  
    $weight = $in['weight'] ?? '';
    if (!is_numeric($weight))          $e['weight'] = 'Enter a weight.';
    elseif ((float) $weight <= 0)      $e['weight'] = 'Weight must be above zero.';
    elseif ((float) $weight > 9999.99) $e['weight'] = 'Weight is too large.';


    $reps = filter_var($in['reps'] ?? '', FILTER_VALIDATE_INT);
    if ($reps === false)   $e['reps'] = 'Enter the number of reps.';
    elseif ($reps < 1)     $e['reps'] = 'Reps must be above zero.';
    elseif ($reps > 1000)  $e['reps'] = 'Reps is too large.';

    // --- unit ---
    $unit = strtolower(clean_str($in['unit'] ?? 'kg'));
    if (!in_array($unit, ['kg', 'lb'], true)) {
        $e['weight'] = $e['weight'] ?? 'Choose kg or lb.';
    }

    $clean = [
        'date'   => $date,
        'weight' => round((float) $weight, 2),
        'reps'   => (int) $reps,
        'unit'   => $unit,
    ] + $c;
    return [$e, $clean];
}

function fail_validation(array $errors): void
{
    json_response(false, 'Please fix the highlighted fields.', ['errors' => $errors], 422);
}


function get_id(array $in): int
{
    $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        json_response(false, 'Missing workout ID.', null, 422);
    }
    return $id;
}
function action_exercises(int $memberId): void
{
    $rows = run('SELECT id, name, muscle_group FROM exercises WHERE is_active = 1 ORDER BY name')->fetchAll();
    $rows = array_map(fn($r) => ['id' => (int) $r['id']] + $r, $rows);
    json_response(true, 'Exercises loaded.', ['exercises' => $rows, 'muscle_groups' => MUSCLES]);
}
