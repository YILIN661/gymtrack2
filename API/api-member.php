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
