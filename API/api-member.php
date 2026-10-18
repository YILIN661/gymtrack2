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
