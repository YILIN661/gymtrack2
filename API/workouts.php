<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

const LOG_SELECT = 'SELECT l.id, l.client_uuid, l.exercise_id, e.name AS exercise, e.muscle_group,
        l.workout_date, l.weight, l.reps, l.unit
    FROM workout_logs l JOIN exercises e ON e.id = l.exercise_id';

/** SQL for a log's weight in kilograms, so kg and lb entries compare fairly. */
function kg_expr(): string
{
    return "(l.weight * IF(l.unit = 'lb', " . KG_PER_LB . ', 1))';
}

/**
 * The best lift for each exercise (heaviest weight in kg, then most reps,
 * then earliest date). These rows are the member's personal records.
 *
 * @return list<array<string,mixed>>
 */
function personal_records(PDO $pdo): array
{
    $sql = 'SELECT t.id, t.exercise, t.weight, t.reps, t.unit, t.log_date
        FROM (
            SELECT l.id, e.name AS exercise, l.weight, l.reps, l.unit, l.workout_date AS log_date,
                   ' . kg_expr() . ' AS kg,
                   ROW_NUMBER() OVER (
                       PARTITION BY l.exercise_id
                       ORDER BY ' . kg_expr() . ' DESC, l.reps DESC, l.workout_date ASC, l.id ASC
                   ) AS rn
            FROM workout_logs l JOIN exercises e ON e.id = l.exercise_id
            WHERE l.member_id = :member
        ) t
        WHERE t.rn = 1
        ORDER BY t.kg DESC, t.exercise ASC';
    $st = $pdo->prepare($sql);
    $st->execute([':member' => MEMBER_ID]);
    return $st->fetchAll();
}

/** @param array<string,mixed> $r @param array<int,bool> $prSet */
function to_item(array $r, array $prSet): array
{
    return [
        'id'           => (int) $r['id'],
        'client_uuid'  => $r['client_uuid'],
        'exercise_id'  => (int) $r['exercise_id'],
        'exercise'     => $r['exercise'],
        'muscle_group' => $r['muscle_group'],
        'date'         => $r['workout_date'],
        'weight'       => (float) $r['weight'],
        'reps'         => (int) $r['reps'],
        'unit'         => $r['unit'],
        'is_pr'        => isset($prSet[(int) $r['id']]),
    ];
}

/** @return array<int,bool> */
function pr_id_set(array $records): array
{
    $set = [];
    foreach ($records as $r) {
        $set[(int) $r['id']] = true;
    }
    return $set;
}

function find_item(PDO $pdo, string $column, string|int $value): ?array
{
    $st = $pdo->prepare(LOG_SELECT . ' WHERE l.member_id = :member AND l.' . $column . ' = :value');
    $st->execute([':member' => MEMBER_ID, ':value' => $value]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    return to_item($row, pr_id_set(personal_records($pdo)));
}

function clean_values(array $body): array
{
    return [
        'date'   => text_value($body, 'date'),
        'weight' => round((float) $body['weight'], 2),
        'reps'   => (int) $body['reps'],
        'unit'   => $body['unit'],
    ];
}

function active_exercise_exists(PDO $pdo, int $id): bool
{
    $st = $pdo->prepare('SELECT 1 FROM exercises WHERE id = :id AND is_active = 1');
    $st->execute([':id' => $id]);
    return (bool) $st->fetchColumn();
}

// ---------------------------------------------------------------- GET: list

function handle_list(PDO $pdo): never
{
    $where  = ['l.member_id = :member'];
    $params = [':member' => MEMBER_ID];

    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $where[] = 'e.name LIKE :q';
        $params[':q'] = '%' . addcslashes(mb_substr($q, 0, 80), '%_\\') . '%';
    }

    $muscle = (string) ($_GET['muscle'] ?? '');
    if ($muscle !== '') {
        if (!in_array($muscle, MUSCLE_GROUPS, true)) {
            fail_validation(['muscle' => 'Unknown muscle group.']);
        }
        $where[] = 'e.muscle_group = :muscle';
        $params[':muscle'] = $muscle;
    }

    $from = (string) ($_GET['from'] ?? '');
    $to   = (string) ($_GET['to'] ?? '');
    if ($from !== '' && !is_real_date($from)) {
        fail_validation(['from' => 'Enter a valid From date.']);
    }
    if ($to !== '' && !is_real_date($to)) {
        fail_validation(['to' => 'Enter a valid To date.']);
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        fail_validation(['from' => 'The From date must be on or before the To date.']);
    }
    if ($from !== '') {
        $where[] = 'l.workout_date >= :from';
        $params[':from'] = $from;
    }
    if ($to !== '') {
        $where[] = 'l.workout_date <= :to';
        $params[':to'] = $to;
    }

    $orders = [
        'newest'   => 'l.workout_date DESC, l.id DESC',
        'oldest'   => 'l.workout_date ASC, l.id ASC',
        'heaviest' => kg_expr() . ' DESC, l.reps DESC, l.id DESC',
        'reps'     => 'l.reps DESC, ' . kg_expr() . ' DESC, l.id DESC',
    ];
    $sort = (string) ($_GET['sort'] ?? 'newest');
    if (!isset($orders[$sort])) {
        fail_validation(['sort' => 'Unknown sort order.']);
    }

    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 10)));
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $whereSql = implode(' AND ', $where);

    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM workout_logs l JOIN exercises e ON e.id = l.exercise_id WHERE ' . $whereSql
    );
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $pages  = max(1, (int) ceil($total / $perPage));
    $page   = min($page, $pages);
    $offset = ($page - 1) * $perPage;   // both values are integers, safe to inline

    $st = $pdo->prepare(
        LOG_SELECT . ' WHERE ' . $whereSql . ' ORDER BY ' . $orders[$sort] .
        ' LIMIT ' . $perPage . ' OFFSET ' . $offset
    );
    $st->execute($params);
    $rows = $st->fetchAll();

    $records = personal_records($pdo);
    $prSet   = pr_id_set($records);

    // Progress panel covers all of the member's logs, not just the filtered ones.
    $st = $pdo->prepare('SELECT COUNT(DISTINCT workout_date) FROM workout_logs WHERE member_id = :member');
    $st->execute([':member' => MEMBER_ID]);
    $daysTrained = (int) $st->fetchColumn();

    $topRecords = array_map(static fn (array $r): array => [
        'exercise' => $r['exercise'],
        'weight'   => (float) $r['weight'],
        'reps'     => (int) $r['reps'],
        'unit'     => $r['unit'],
        'date'     => $r['log_date'],
    ], array_slice($records, 0, 5));

    json_out([
        'ok'       => true,
        'items'    => array_map(static fn (array $r): array => to_item($r, $prSet), $rows),
        'page'     => $page,
        'pages'    => $pages,
        'total'    => $total,
        'per_page' => $perPage,
        'stats'    => ['days_trained' => $daysTrained, 'records' => $topRecords],
    ]);
}

// -------------------------------------------------------------- POST: create

function handle_create(PDO $pdo): never
{
    $body   = read_json_body();
    $errors = validate_workout($body, true);

    $uuid = $body['client_uuid'] ?? null;
    if ($uuid !== null && (!is_string($uuid) || !preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid
    ))) {
        $errors['client_uuid'] = 'Invalid workout id.';
    }
    if ($errors) {
        fail_validation($errors);
    }

    // The same workout sent twice (a retry after a dropped connection) is saved once.
    if ($uuid !== null) {
        $existing = find_item($pdo, 'client_uuid', $uuid);
        if ($existing) {
            json_out(['ok' => true, 'duplicate' => true, 'item' => $existing]);
        }
    }

    $isNew = ($body['exercise'] ?? '') === 'new';
    if (!$isNew && !active_exercise_exists($pdo, (int) $body['exercise'])) {
        fail_validation(['exercise' => 'Choose a valid exercise.']);
    }

    $values = clean_values($body);

    try {
        $pdo->beginTransaction();

        if ($isNew) {
            $name = text_value($body, 'new_exercise_name');
            // The name column is unique and case-insensitive, so reuse a match instead of failing.
            $st = $pdo->prepare('SELECT id FROM exercises WHERE name = :name');
            $st->execute([':name' => $name]);
            $exerciseId = $st->fetchColumn();
            if ($exerciseId === false) {
                $st = $pdo->prepare(
                    'INSERT INTO exercises (name, muscle_group, created_by, is_active) VALUES (:name, :muscle, :user, 1)'
                );
                $st->execute([':name' => $name, ':muscle' => $body['new_muscle_group'], ':user' => MEMBER_ID]);
                $exerciseId = (int) $pdo->lastInsertId();
            } else {
                $exerciseId = (int) $exerciseId;
                $pdo->prepare('UPDATE exercises SET is_active = 1 WHERE id = :id')->execute([':id' => $exerciseId]);
            }
        } else {
            $exerciseId = (int) $body['exercise'];
        }

        $st = $pdo->prepare(
            'INSERT INTO workout_logs (client_uuid, member_id, exercise_id, workout_date, weight, reps, unit)
             VALUES (:uuid, :member, :exercise, :date, :weight, :reps, :unit)'
        );
        $st->execute([
            ':uuid'     => $uuid,
            ':member'   => MEMBER_ID,
            ':exercise' => $exerciseId,
            ':date'     => $values['date'],
            ':weight'   => $values['weight'],
            ':reps'     => $values['reps'],
            ':unit'     => $values['unit'],
        ]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Two identical requests raced each other: the other one won, so return its row.
        if ($uuid !== null && ($e->errorInfo[1] ?? 0) === 1062) {
            $existing = find_item($pdo, 'client_uuid', $uuid);
            if ($existing) {
                json_out(['ok' => true, 'duplicate' => true, 'item' => $existing]);
            }
        }
        throw $e;
    }

    json_out(['ok' => true, 'item' => find_item($pdo, 'id', $newId)], 201);
}

// ---------------------------------------------------------------- PUT: edit

function handle_update(PDO $pdo): never
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id < 1) {
        fail('Missing workout id.');
    }
    if (!find_item($pdo, 'id', $id)) {
        fail('Workout not found.', 404);
    }

    $body   = read_json_body();
    $errors = validate_workout($body, false);
    if (!$errors && !active_exercise_exists($pdo, (int) $body['exercise'])) {
        $errors['exercise'] = 'Choose a valid exercise.';
    }
    if ($errors) {
        fail_validation($errors);
    }

    $values = clean_values($body);
    $st = $pdo->prepare(
        'UPDATE workout_logs
         SET exercise_id = :exercise, workout_date = :date, weight = :weight, reps = :reps, unit = :unit
         WHERE id = :id AND member_id = :member'
    );
    $st->execute([
        ':exercise' => (int) $body['exercise'],
        ':date'     => $values['date'],
        ':weight'   => $values['weight'],
        ':reps'     => $values['reps'],
        ':unit'     => $values['unit'],
        ':id'       => $id,
        ':member'   => MEMBER_ID,
    ]);

    json_out(['ok' => true, 'item' => find_item($pdo, 'id', $id)]);
}

// ------------------------------------------------------------- DELETE: remove

function handle_delete(PDO $pdo): never
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id < 1) {
        fail('Missing workout id.');
    }
    $st = $pdo->prepare('DELETE FROM workout_logs WHERE id = :id AND member_id = :member');
    $st->execute([':id' => $id, ':member' => MEMBER_ID]);
    if ($st->rowCount() === 0) {
        fail('Workout not found.', 404);
    }
    json_out(['ok' => true]);
}

// ------------------------------------------------------------------- router

$pdo = db();
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':    handle_list($pdo);
    case 'POST':   handle_create($pdo);
    case 'PUT':    handle_update($pdo);
    case 'DELETE': handle_delete($pdo);
    default:       fail('Method not allowed.', 405);
}
