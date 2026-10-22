<?php
declare(strict_types=1);

/*
 * GymTrack API - shared settings and helpers.
 *
 * Database settings below are the MAMP defaults (MySQL on port 8889,
 * user root / password root). For XAMPP use port 3306 and an empty password.
 * 127.0.0.1 (not "localhost") forces a TCP connection so the port is honoured.
 */
const DB_HOST = '127.0.0.1';
const DB_PORT = 8889;
const DB_NAME = 'gym_tracker';
const DB_USER = 'root';
const DB_PASS = 'root;

const MEMBER_ID     = 1;          // the single "Member" row in the users table
const MAX_WEIGHT_KG = 500;        // keep in step with MAX_WEIGHT_KG in js/Workouts.js
const KG_PER_LB     = 0.45359237;
const MUSCLE_GROUPS = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
const TIMEZONE      = 'Asia/Manila';

date_default_timezone_set(TIMEZONE);
ini_set('display_errors', '0');   // never let PHP warnings corrupt the JSON reply
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

set_exception_handler(function (Throwable $e): void {
    error_log('[GymTrack] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_out([
        'ok'    => false,
        'error' => 'Server error. Check that MySQL is running and that api/config.php matches your database.',
    ], 500);
});

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $message, int $status = 400): never
{
    json_out(['ok' => false, 'error' => $message], $status);
}

/** @param array<string,string> $errors field => message */
function fail_validation(array $errors): never
{
    json_out([
        'ok'     => false,
        'error'  => (string) reset($errors),
        'errors' => $errors,
    ], 422);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/** @return array<string,mixed> */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = ($raw === false || $raw === '') ? null : json_decode($raw, true);
    if (!is_array($data)) {
        fail('Invalid request body.');
    }
    return $data;
}

function today_manila(): string
{
    return date('Y-m-d');
}

function is_real_date(string $value): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function max_weight_for(string $unit): float
{
    return $unit === 'lb'
        ? floor((MAX_WEIGHT_KG / KG_PER_LB) * 100) / 100
        : (float) MAX_WEIGHT_KG;
}

function text_value(array $values, string $key): string
{
    $v = $values[$key] ?? '';
    return is_scalar($v) ? trim((string) $v) : '';
}

/**
 * Same rules as GymWorkouts.validateWorkout in js/Workouts.js.
 * Returns [field => message]; an empty array means the values are valid.
 *
 * @param array<string,mixed> $v
 * @return array<string,string>
 */
function validate_workout(array $v, bool $allowNew): array
{
    $errors = [];

    $exercise = $v['exercise'] ?? '';
    if ($allowNew && $exercise === 'new') {
        $name = text_value($v, 'new_exercise_name');
        if ($name === '') {
            $errors['new_exercise_name'] = 'Enter an exercise name.';
        } elseif (mb_strlen($name) > 80) {
            $errors['new_exercise_name'] = 'Name must be 80 characters or fewer.';
        }
        if (!in_array($v['new_muscle_group'] ?? null, MUSCLE_GROUPS, true)) {
            $errors['new_muscle_group'] = 'Choose a muscle group.';
        }
    } else {
        $id = (is_int($exercise) || is_string($exercise)) ? filter_var($exercise, FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1) {
            $errors['exercise'] = 'Choose an exercise.';
        }
    }

    $date = text_value($v, 'date');
    if ($date === '') {
        $errors['date'] = 'Choose a date.';
    } elseif (!is_real_date($date)) {
        $errors['date'] = 'Enter a valid date.';
    } elseif ($date > today_manila()) {
        $errors['date'] = 'The date cannot be in the future.';
    }

    $unit = $v['unit'] ?? '';
    if ($unit !== 'kg' && $unit !== 'lb') {
        $errors['unit'] = 'Choose kg or lb.';
        $unit = 'kg';
    }

    $weight = $v['weight'] ?? '';
    if ((!is_int($weight) && !is_float($weight) && !is_string($weight)) || $weight === '' || !is_numeric($weight)) {
        $errors['weight'] = 'Enter a weight.';
    } else {
        $w = (float) $weight;
        if ($w <= 0 || round($w, 2) <= 0) {
            $errors['weight'] = 'Weight must be above zero.';
        } elseif ($w > max_weight_for($unit)) {
            $errors['weight'] = 'Weight cannot be more than ' . max_weight_for($unit) . ' ' . $unit . '.';
        }
    }

    $reps = $v['reps'] ?? '';
    $r = (is_int($reps) || is_string($reps)) && $reps !== '' ? filter_var($reps, FILTER_VALIDATE_INT) : false;
    if ($r === false) {
        $errors['reps'] = 'Enter the number of reps.';
    } elseif ($r < 1) {
        $errors['reps'] = 'Reps must be above zero.';
    } elseif ($r > 1000) {
        $errors['reps'] = 'Reps is too large.';
    }

    return $errors;
}
