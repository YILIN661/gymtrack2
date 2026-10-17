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