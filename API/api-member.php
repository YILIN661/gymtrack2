<?php

    require __DIR__ . '/../includes/config.php';

    const MUSCLES      = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core'];
    const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    // Base query for one workout row (joined with its exercise)
    const LOG_SELECT = "SELECT w.id, w.exercise_id, e.name AS exercise_name, e.muscle_group,
                               w.workout_date AS `date`, w.weight, w.reps, w.unit
                        FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id";

    class WorkoutLog implements JsonSerializable {
        private $id;
        private $exerciseId;
        private $exerciseName;
        private $muscleGroup;
        private $date;
        private $weight;
        private $reps;
        private $unit;
        private $isPr = false;
        private $newPr = null;      // only set when a workout was just created

        public function __construct($id, $exerciseId, $exerciseName, $muscleGroup, $date, $weight, $reps, $unit) {
            $this->id           = (int) $id;
            $this->exerciseId   = (int) $exerciseId;
            $this->exerciseName = $exerciseName;
            $this->muscleGroup  = $muscleGroup;
            $this->date         = $date;
            $this->weight       = (float) $weight;
            $this->reps         = (int) $reps;
            $this->unit         = $unit;
        }

        public function get_id() {
            return $this->id;
        }

        public function get_is_pr() {
            return $this->isPr;
        }

        public function set_is_pr($isPr) {
            $this->isPr = $isPr;
        }

        public function set_new_pr($newPr) {
            $this->newPr = $newPr;
        }

        public function jsonSerialize(): array {
            $data = [
                'id'            => $this->id,
                'exercise_id'   => $this->exerciseId,
                'exercise_name' => $this->exerciseName,
                'muscle_group'  => $this->muscleGroup,
                'date'          => $this->date,
                'weight'        => $this->weight,
                'reps'          => $this->reps,
                'unit'          => $this->unit,
                'is_pr'         => $this->isPr,
            ];
            if ($this->newPr !== null) {
                $data['new_pr'] = $this->newPr;
            }
            return $data;
        }
    }

    // ---------------------------------------------------------------
    // Router
    // ---------------------------------------------------------------
    $action = $_GET["action"] ?? "";

    // Stops with a 401 / 403 JSON reply unless a member is logged in
    $memberId = require_login('member');

    switch ($action) {
        case "exercises":
            action_exercises();
            break;

        case "list":
            action_list($memberId);
            break;

        case "create":
            action_create($memberId);
            break;

        case "update":
            action_update($memberId);
            break;

        case "delete":
            action_delete($memberId);
            break;

        case "progress":
            action_progress($memberId);
            break;

        default:
            json_response(false, "Unknown action.", null, 404);
            break;
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    // Prepared statement: stmt_init -> prepare -> bind_param -> execute
    function run(string $sql, string $types = "", array $params = []): mysqli_stmt
    {
        global $db;

        $stmt = $db->stmt_init();
        $stmt->prepare($sql);
        if ($types !== "") {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }

    // true if the query returns at least one row
    function row_exists(string $sql, string $types, array $params): bool
    {
        $stmt = run($sql, $types, $params);
        $stmt->store_result();
        $found = $stmt->num_rows > 0;
        $stmt->close();
        return $found;
    }

    // single number from a query such as SELECT COUNT(*)
    function fetch_count(string $sql, string $types, array $params): int
    {
        $stmt = run($sql, $types, $params);
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();
        return (int) $count;
    }

    function require_post(): void
    {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            json_response(false, "Use POST for this action.", null, 405);
        }
    }

    function is_valid_date(string $d): bool
    {
        $dt = DateTimeImmutable::createFromFormat("Y-m-d", $d);
        return $dt !== false && $dt->format("Y-m-d") === $d;
    }

    // SQL that converts a weight to kg, so lb and kg rows compare fairly
    function kg(string $alias): string
    {
        return "(CASE $alias.unit WHEN 'lb' THEN $alias.weight * 0.45359237 ELSE $alias.weight END)";
    }

    // Run a LOG_SELECT-style query and return an array of WorkoutLog objects
    function fetch_logs(string $sql, string $types, array $params): array
    {
        $stmt = run($sql, $types, $params);
        $stmt->bind_result($id, $exerciseId, $exerciseName, $muscleGroup, $date, $weight, $reps, $unit);

        $logs = [];
        while ($stmt->fetch()) {
            $logs[] = new WorkoutLog($id, $exerciseId, $exerciseName, $muscleGroup, $date, $weight, $reps, $unit);
        }
        $stmt->close();
        return $logs;
    }

    // The best set per exercise for this member (heaviest in kg, earliest date wins ties)
    function pr_rows(int $memberId): array
    {
        $kg2 = kg("w2");
        $query = "SELECT w.id, w.exercise_id, e.name AS exercise_name, w.weight, w.unit, w.reps,
                         w.workout_date AS `date`
                  FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id
                  WHERE w.member_id = ?
                    AND w.id = (SELECT w2.id FROM workout_logs w2
                                WHERE w2.member_id = w.member_id AND w2.exercise_id = w.exercise_id
                                ORDER BY $kg2 DESC, w2.workout_date ASC, w2.id ASC
                                LIMIT 1)
                  ORDER BY e.name";

        $stmt = run($query, "i", [$memberId]);
        $stmt->bind_result($id, $exerciseId, $exerciseName, $weight, $unit, $reps, $date);

        $rows = [];
        while ($stmt->fetch()) {
            $rows[] = [
                "id"            => (int) $id,
                "exercise_id"   => (int) $exerciseId,
                "exercise_name" => $exerciseName,
                "weight"        => (float) $weight,
                "unit"          => $unit,
                "reps"          => (int) $reps,
                "date"          => $date,
            ];
        }
        $stmt->close();
        return $rows;
    }

    function pr_ids(int $memberId): array
    {
        return array_column(pr_rows($memberId), "id");
    }

    // One workout as a WorkoutLog, with its is_pr flag set
    function log_with_pr(int $id, int $memberId): WorkoutLog
    {
        $logs = fetch_logs(LOG_SELECT . " WHERE w.id = ? AND w.member_id = ?", "ii", [$id, $memberId]);
        $log  = $logs[0];
        $log->set_is_pr(in_array($id, pr_ids($memberId), true));
        return $log;
    }

    function get_id(array $in): int
    {
        $id = filter_var($in["id"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            json_response(false, "Missing workout ID.", null, 422);
        }
        return $id;
    }

    function fail_validation(array $errors): void
    {
        json_response(false, "Please fix the highlighted fields.", ["errors" => $errors], 422);
    }

    // ---------------------------------------------------------------
    // Server-side validation (returns [errors, cleanValues])
    // ---------------------------------------------------------------
    function validate_log(array $in, bool $allowNew): array
    {
        $errors = [];
        $clean  = ["new" => false, "exercise_id" => null];

        // --- exercise: an existing one, or a brand-new one (create only) ---
        $ex = $in["exercise"] ?? "";
        if ($allowNew && $ex === "new") {
            $clean["new"]   = true;
            $clean["name"]  = clean_str($in["new_exercise_name"] ?? "");
            $clean["group"] = strtolower(clean_str($in["new_muscle_group"] ?? ""));

            if ($clean["name"] === "") {
                $errors["new_exercise_name"] = "Enter an exercise name.";
            } elseif (mb_strlen($clean["name"]) > 80) {
                $errors["new_exercise_name"] = "Name must be 80 characters or fewer.";
            } elseif (row_exists("SELECT id FROM exercises WHERE name = ?", "s", [$clean["name"]])) {
                $errors["new_exercise_name"] = "That exercise already exists. Choose it from the list.";
            }
            if (!in_array($clean["group"], MUSCLES, true)) {
                $errors["new_muscle_group"] = "Choose a muscle group.";
            }
        } else {
            $id = filter_var($ex, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                $errors["exercise"] = "Choose an exercise.";
            } elseif (!row_exists("SELECT id FROM exercises WHERE id = ? AND is_active = 1", "i", [$id])) {
                $errors["exercise"] = "That exercise does not exist.";
            } else {
                $clean["exercise_id"] = $id;
            }
        }

        // --- date ---
        $date = clean_str($in["date"] ?? "");
        if ($date === "") {
            $errors["date"] = "Choose a date.";
        } elseif (!is_valid_date($date)) {
            $errors["date"] = "Enter a valid date.";
        } elseif ($date > today_ph()) {
            $errors["date"] = "The date cannot be in the future.";
        }

        // --- unit (read first, because the weight limit depends on it) ---
        $unit = strtolower(clean_str($in["unit"] ?? "kg"));
        if (!in_array($unit, ["kg", "lb"], true)) {
            $errors["weight"] = "Choose kg or lb.";
            $unit = "kg";
        }

        // --- weight: above zero, and no more than 400 kg (881.84 lb) ---
        $weight   = $in["weight"] ?? "";
        $maxLimit = ($unit === "lb") ? 881.84 : 400;
        if (!is_numeric($weight)) {
            $errors["weight"] = $errors["weight"] ?? "Enter a weight.";
        } elseif ((float) $weight <= 0) {
            $errors["weight"] = "Weight must be above zero.";
        } elseif ((float) $weight > $maxLimit) {
            $errors["weight"] = "Weight is too large.";
        }

        // --- reps ---
        $reps = filter_var($in["reps"] ?? "", FILTER_VALIDATE_INT);
        if ($reps === false) {
            $errors["reps"] = "Enter the number of reps.";
        } elseif ($reps < 1) {
            $errors["reps"] = "Reps must be above zero.";
        } elseif ($reps > 1000) {
            $errors["reps"] = "Reps is too large.";
        }

        $clean["date"]   = $date;
        $clean["weight"] = round((float) $weight, 2);
        $clean["reps"]   = (int) $reps;
        $clean["unit"]   = $unit;

        return [$errors, $clean];
    }

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    // GET ?action=exercises
    function action_exercises(): void
    {
        $stmt = run("SELECT id, name, muscle_group FROM exercises WHERE is_active = 1 ORDER BY name");
        $stmt->bind_result($id, $name, $muscleGroup);

        $rows = [];
        while ($stmt->fetch()) {
            $rows[] = ["id" => (int) $id, "name" => $name, "muscle_group" => $muscleGroup];
        }
        $stmt->close();

        json_response(true, "Exercises loaded.", ["exercises" => $rows, "muscle_groups" => MUSCLES]);
    }

    // GET ?action=list&muscle=&from=&to=&search=&sort=&page=&per_page=
    function action_list(int $memberId): void
    {
        $where  = ["w.member_id = ?"];
        $types  = "i";
        $params = [$memberId];

        $muscle = strtolower(clean_str($_GET["muscle"] ?? ""));
        if ($muscle !== "") {
            if (!in_array($muscle, MUSCLES, true)) {
                json_response(false, "Unknown muscle group.", null, 422);
            }
            $where[]  = "e.muscle_group = ?";
            $types   .= "s";
            $params[] = $muscle;
        }

        $from = clean_str($_GET["from"] ?? "");
        $to   = clean_str($_GET["to"] ?? "");
        if (($from !== "" && !is_valid_date($from)) || ($to !== "" && !is_valid_date($to))) {
            json_response(false, "Enter valid dates.", null, 422);
        }
        if ($from !== "" && $to !== "" && $from > $to) {
            json_response(false, "The From date must not be after the To date.", null, 422);
        }
        if ($from !== "") {
            $where[]  = "w.workout_date >= ?";
            $types   .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[]  = "w.workout_date <= ?";
            $types   .= "s";
            $params[] = $to;
        }

        $search = clean_str($_GET["search"] ?? "");
        if ($search !== "") {
            $where[]  = "e.name LIKE ?";
            $types   .= "s";
            $params[] = "%" . addcslashes($search, "\\%_") . "%";
        }

        // Only these sort orders are allowed (user text never goes into ORDER BY)
        $sorts = [
            "newest"   => "w.workout_date DESC, w.id DESC",
            "oldest"   => "w.workout_date ASC, w.id ASC",
            "heaviest" => kg("w") . " DESC, w.id DESC",
            "exercise" => "e.name ASC, w.workout_date DESC, w.id DESC",
        ];
        $order = $sorts[(string) ($_GET["sort"] ?? "newest")] ?? $sorts["newest"];

        // Pages (whole numbers only, so they are safe inside the SQL)
        $page    = max(1, (int) ($_GET["page"] ?? 1));
        $perPage = min(50, max(1, (int) ($_GET["per_page"] ?? 10)));
        $offset  = ($page - 1) * $perPage;

        $whereSql = implode(" AND ", $where);

        $total = fetch_count(
            "SELECT COUNT(*) FROM workout_logs w JOIN exercises e ON e.id = w.exercise_id WHERE $whereSql",
            $types,
            $params
        );

        $logs = fetch_logs(
            LOG_SELECT . " WHERE $whereSql ORDER BY $order LIMIT ? OFFSET ?",
            $types . "ii",
            array_merge($params, [$perPage, $offset])
        );

        $prIds = pr_ids($memberId);
        foreach ($logs as $log) {
            $log->set_is_pr(in_array($log->get_id(), $prIds, true));
        }

        json_response(true, "Workouts loaded.", [
            "rows"        => $logs,         // WorkoutLog implements JsonSerializable
            "page"        => $page,
            "per_page"    => $perPage,
            "total"       => $total,
            "total_pages" => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    // POST ?action=create
    function action_create(int $memberId): void
    {
        global $db;

        require_post();
        $in = json_input();

        // Duplicate protection: the same client_uuid sent twice is saved only once
        $uuid = clean_str($in["client_uuid"] ?? "");
        if ($uuid !== "") {
            if (!preg_match(UUID_PATTERN, $uuid)) {
                json_response(false, "Invalid client ID.", null, 422);
            }

            $stmt = run("SELECT id FROM workout_logs WHERE client_uuid = ? AND member_id = ?", "si", [$uuid, $memberId]);
            $stmt->bind_result($oldId);
            $already = $stmt->fetch();
            $stmt->close();

            if ($already) {
                json_response(true, "Already saved.", log_with_pr((int) $oldId, $memberId));
            }
        }

        [$errors, $c] = validate_log($in, true);
        if ($errors) {
            fail_validation($errors);
        }

        // The transaction makes "new exercise + workout" all-or-nothing
        try {
            $db->begin_transaction();

            $exerciseId = $c["exercise_id"];
            if ($c["new"]) {
                $stmt = run(
                    "INSERT INTO exercises (name, muscle_group, created_by) VALUES (?, ?, ?)",
                    "ssi",
                    [$c["name"], $c["group"], $memberId]
                );
                $stmt->close();
                $exerciseId = (int) $db->insert_id;
            }

            // Did the member already have entries for this exercise? (needed for "New PR!")
            $hadPrevious = fetch_count(
                "SELECT COUNT(*) FROM workout_logs WHERE member_id = ? AND exercise_id = ?",
                "ii",
                [$memberId, $exerciseId]
            ) > 0;

            $clientUuid = ($uuid !== "") ? $uuid : null;
            $stmt = run(
                "INSERT INTO workout_logs (client_uuid, member_id, exercise_id, workout_date, weight, reps, unit)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                "siisdis",
                [$clientUuid, $memberId, $exerciseId, $c["date"], $c["weight"], $c["reps"], $c["unit"]]
            );
            $stmt->close();
            $newId = (int) $db->insert_id;

            $db->commit();
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            if ($e->getCode() === 1062) {       // 1062 = duplicate value in a UNIQUE column
                fail_validation(["new_exercise_name" => "That exercise already exists. Choose it from the list."]);
            }
            throw $e;
        }

        $log = log_with_pr($newId, $memberId);
        $log->set_new_pr($log->get_is_pr() && $hadPrevious);
        json_response(true, "Workout saved.", $log, 201);
    }

    // POST ?action=update
    function action_update(int $memberId): void
    {
        require_post();
        $in = json_input();
        $id = get_id($in);

        if (!row_exists("SELECT id FROM workout_logs WHERE id = ? AND member_id = ?", "ii", [$id, $memberId])) {
            json_response(false, "Workout not found.", null, 404);
        }

        [$errors, $c] = validate_log($in, false);
        if ($errors) {
            fail_validation($errors);
        }

        $stmt = run(
            "UPDATE workout_logs SET exercise_id = ?, workout_date = ?, weight = ?, reps = ?, unit = ?
             WHERE id = ? AND member_id = ?",
            "isdisii",
            [$c["exercise_id"], $c["date"], $c["weight"], $c["reps"], $c["unit"], $id, $memberId]
        );
        $stmt->close();

        json_response(true, "Workout updated.", log_with_pr($id, $memberId));
    }

    // POST ?action=delete
    function action_delete(int $memberId): void
    {
        require_post();
        $id = get_id(json_input());

        $stmt = run("DELETE FROM workout_logs WHERE id = ? AND member_id = ?", "ii", [$id, $memberId]);
        $deleted = $stmt->affected_rows;
        $stmt->close();

        if ($deleted === 0) {
            json_response(false, "Workout not found.", null, 404);
        }
        json_response(true, "Workout deleted.", ["id" => $id]);
    }

    // GET ?action=progress
    function action_progress(int $memberId): void
    {
        $days = fetch_count(
            "SELECT COUNT(DISTINCT workout_date) FROM workout_logs WHERE member_id = ?",
            "i",
            [$memberId]
        );

        $prs = [];
        foreach (pr_rows($memberId) as $r) {
            $prs[] = [
                "exercise_name" => $r["exercise_name"],
                "weight"        => $r["weight"],
                "unit"          => $r["unit"],
                "reps"          => $r["reps"],
                "date"          => $r["date"],
            ];
        }

        json_response(true, "Progress loaded.", [
            "total_workouts" => $days,
            "prs"            => $prs,
        ]);
    }