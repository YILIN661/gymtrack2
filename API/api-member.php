<?php

require __DIR__ . '/../includes/config.php';

const MUSCLES      = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
const MAX_WEIGHT_KG = 400;
const KG_PER_LB     = 0.45359237;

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

      // --- unit (read first, because the weight limit depends on it) ---
      $unit = strtolower(clean_str($in['unit'] ?? 'kg'));
      if (!in_array($unit, ['kg', 'lb'], true)) {
          $errors['weight'] = 'Choose kg or lb.';
          $unit = 'kg';
      }
      $clean['unit'] = $unit;
  
      // --- weight: above zero, and no more than 400 kg (881.84 lb) ---
      $maxWeight = $unit === 'lb'
          ? floor(MAX_WEIGHT_KG / KG_PER_LB * 100) / 100
          : MAX_WEIGHT_KG;
  
      $weight = $in['weight'] ?? '';
      if (!is_numeric($weight)) {
          $errors['weight'] = $errors['weight'] ?? 'Enter a weight.';
      } elseif ((float) $weight <= 0) {
          $errors['weight'] = 'Weight must be above zero.';
      } elseif ((float) $weight > $maxWeight) {
          $errors['weight'] = "Weight cannot be more than {$maxWeight} {$unit}.";
      }
      $clean['weight'] = is_numeric($weight) ? round((float) $weight, 2) : 0;
  
      // --- reps above zero (whole number) ---
      $reps = filter_var($in['reps'] ?? '', FILTER_VALIDATE_INT);
      if ($reps === false) {
          $errors['reps'] = 'Enter the number of reps.';
      } elseif ($reps < 1) {
          $errors['reps'] = 'Reps must be above zero.';
      } elseif ($reps > 1000) {
          $errors['reps'] = 'Reps is too large.';
      }
      $clean['reps'] = $reps === false ? 0 : $reps;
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
function action_list(int $memberId): void
{
    $where  = ['w.member_id = ?'];
    $params = [$memberId];

    $muscle = strtolower(clean_str($_GET['muscle'] ?? ''));
    if ($muscle !== '') {
        if (!in_array($muscle, MUSCLES, true)) {
            json_response(false, 'Unknown muscle group.', null, 422);
        }
        $where[]  = 'e.muscle_group = ?';
        $params[] = $muscle;
    }

    $from = clean_str($_GET['from'] ?? '');
    $to   = clean_str($_GET['to'] ?? '');
    if (($from !== '' && !is_valid_date($from)) || ($to !== '' && !is_valid_date($to))) {
        json_response(false, 'Enter valid dates.', null, 422);
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        json_response(false, 'The From date must not be after the To date.', null, 422);
    }
    if ($from !== '') { $where[] = 'w.workout_date >= ?'; $params[] = $from; }
    if ($to !== '')   { $where[] = 'w.workout_date <= ?'; $params[] = $to; }

    $search = clean_str($_GET['search'] ?? '');
    if ($search !== '') {
        $where[]  = 'e.name LIKE ?';
        $params[] = '%' . addcslashes($search, '\\%_') . '%';
    }

    // Only these sort orders are allowed (user text never goes into ORDER BY)
    $sorts = [
        'newest'   => 'w.workout_date DESC, w.id DESC',
        'oldest'   => 'w.workout_date ASC, w.id ASC',
        'heaviest' => kg('w') . ' DESC, w.id DESC',
        'exercise' => 'e.name ASC, w.workout_date DESC, w.id DESC',
    ];
    $order = $sorts[(string) ($_GET['sort'] ?? 'newest')] ?? $sorts['newest'];

    // Pages (whole numbers only, so they are safe inside the SQL)
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 10)));
    $offset  = ($page - 1) * $perPage;

    $whereSql = implode(' AND ', $where);

    $total = (int) run(
        "SELECT COUNT(*) FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id WHERE $whereSql",
        $params
    )->fetchColumn();

    $found = run(LOG_SELECT . " WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset", $params)->fetchAll();

    $prIds = array_flip(pr_ids($memberId));
    $rows  = array_map(fn($r) => format_log($r) + ['is_pr' => isset($prIds[(int) $r['id']])], $found);

    json_response(true, 'Workouts loaded.', [
        'rows'        => $rows,
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

// CREATE
function action_create(int $memberId): void
{
    require_post();
    $in = json_input();

    // Duplicate protection: the same client_uuid sent twice is saved only once
    $uuid = clean_str($in['client_uuid'] ?? '');
    if ($uuid !== '') {
        if (!preg_match(UUID_PATTERN, $uuid)) {
            json_response(false, 'Invalid client ID.', null, 422);
        }
        $old = run('SELECT id FROM workout_logs WHERE client_uuid = ?', [$uuid])->fetch();
        if ($old) {
            json_response(true, 'Already saved.', log_with_pr((int) $old['id'], $memberId));
        }
    }

    [$errors, $c] = validate_log($in, true);
    if ($errors) {
        fail_validation($errors);
    }

    // The transaction makes "new exercise + workout" all-or-nothing
    $pdo = db();
    try {
        $pdo->beginTransaction();

        $exerciseId = $c['exercise_id'];
        if ($c['new']) {
            run('INSERT INTO exercises (name, muscle_group, created_by) VALUES (?, ?, ?)',
                [$c['name'], $c['group'], $memberId]);
            $exerciseId = (int) $pdo->lastInsertId();
        }

        // Did the member already have entries for this exercise? (needed for "New PR!")
        $hadPrevious = (int) run(
            'SELECT COUNT(*) FROM workout_logs WHERE member_id = ? AND exercise_id = ?',
            [$memberId, $exerciseId]
        )->fetchColumn() > 0;

        run('INSERT INTO workout_logs (client_uuid, member_id, exercise_id, workout_date, weight, reps, unit)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$uuid !== '' ? $uuid : null, $memberId, $exerciseId, $c['date'], $c['weight'], $c['reps'], $c['unit']]);
        $newId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (($e->errorInfo[1] ?? 0) === 1062) {     // 1062 = duplicate value in a UNIQUE column
            fail_validation(['new_exercise_name' => 'That exercise already exists. Choose it from the list.']);
        }
        throw $e;
    }

    $row           = log_with_pr($newId, $memberId);
    $row['new_pr'] = $row['is_pr'] && $hadPrevious;
    json_response(true, 'Workout saved.', $row, 201);
}

// UPDATE
function action_update(int $memberId): void
{
    require_post();
    $in = json_input();
    $id = get_id($in);

    if (!run('SELECT id FROM workout_logs WHERE id = ? AND member_id = ?', [$id, $memberId])->fetch()) {
        json_response(false, 'Workout not found.', null, 404);
    }

    [$errors, $c] = validate_log($in, false);
    if ($errors) {
        fail_validation($errors);
    }

    run('UPDATE workout_logs SET exercise_id = ?, workout_date = ?, weight = ?, reps = ?, unit = ?
         WHERE id = ? AND member_id = ?',
        [$c['exercise_id'], $c['date'], $c['weight'], $c['reps'], $c['unit'], $id, $memberId]);

    json_response(true, 'Workout updated.', log_with_pr($id, $memberId));
}

// DELETE
function action_delete(int $memberId): void
{
    require_post();
    $id = get_id(json_input());

    $deleted = run('DELETE FROM workout_logs WHERE id = ? AND member_id = ?', [$id, $memberId])->rowCount();
    if ($deleted === 0) {
        json_response(false, 'Workout not found.', null, 404);
    }
    json_response(true, 'Workout deleted.', ['id' => $id]);
}

function action_progress(int $memberId): void
{
    $days = (int) run('SELECT COUNT(DISTINCT workout_date) FROM workout_logs WHERE member_id = ?', [$memberId])->fetchColumn();

    $prs = array_map(fn($r) => [
        'exercise_name' => $r['exercise_name'],
        'weight'        => (float) $r['weight'],
        'unit'          => $r['unit'],
        'reps'          => (int) $r['reps'],
        'date'          => $r['date'],
    ], pr_rows($memberId));

    json_response(true, 'Progress loaded.', [
        'total_workouts' => $days,
        'prs'            => $prs,
    ]);
}