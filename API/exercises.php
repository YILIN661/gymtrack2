<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    fail('Method not allowed.', 405);
}

// ORDER BY on an ENUM column sorts by the enum's declared order (chest, back, legs, ...).
$rows = db()->query(
    'SELECT id, name, muscle_group FROM exercises WHERE is_active = 1 ORDER BY muscle_group, name'
)->fetchAll();

$exercises = array_map(static fn (array $r): array => [
    'id'           => (int) $r['id'],
    'name'         => $r['name'],
    'muscle_group' => $r['muscle_group'],
], $rows);

json_out(['ok' => true, 'exercises' => $exercises, 'muscle_groups' => MUSCLE_GROUPS]);
