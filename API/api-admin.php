<?php

    require __DIR__ . '/../includes/config.php';
    require __DIR__ . '/../includes/admin-config.php';

    const BRANCHES = ['Galle', 'Kurunduwaththa', 'Kottawa', 'Mathara'];
    const PLANS    = ['monthly', 'yearly'];
    const ID_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();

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

    function fetch_all(string $sql, string $types = "", array $params = []): array
    {
        $stmt = run($sql, $types, $params);
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    function fetch_count(string $sql, string $types = "", array $params = []): int
    {
        $rows = fetch_all($sql, $types, $params);
        return (int) array_values($rows[0] ?? [0])[0];
    }

    function require_post(): void
    {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            json_response(false, "Use POST for this action.", null, 405);
        }
    }

    function require_admin(): void
    {
        if (empty($_SESSION["admin"])) {
            json_response(false, "Please log in as admin.", null, 401);
        }
    }

    function is_valid_date(string $d): bool
    {
        $dt = DateTimeImmutable::createFromFormat("Y-m-d", $d);
        return $dt !== false && $dt->format("Y-m-d") === $d;
    }

    function new_gym_id(): string
    {
        do {
            $id = "IF-";
            for ($i = 0; $i < 5; $i++) {
                $id .= ID_ALPHABET[random_int(0, strlen(ID_ALPHABET) - 1)];
            }
        } while (fetch_count("SELECT COUNT(*) FROM users WHERE gym_id = ?", "s", [$id]) > 0);
        return $id;
    }

    // SQL expression for a member's status. The date is bound as a parameter.
    function status_sql(): string
    {
        return "(CASE
                    WHEN u.is_suspended = 1 THEN 'suspended'
                    WHEN u.expires_on IS NULL THEN 'noplan'
                    WHEN u.expires_on < ? THEN 'expired'
                    ELSE 'active'
                 END)";
    }

    const MEMBER_SELECT = "SELECT u.id, u.gym_id, u.name, u.email, u.branch, u.plan, u.expires_on, u.is_suspended,
                                  u.created_at,
                                  (SELECT COUNT(*) FROM workout_logs w WHERE w.member_id = u.id) AS workouts,
                                  (SELECT MAX(w.workout_date) FROM workout_logs w WHERE w.member_id = u.id) AS last_workout
                           FROM users u";

    function shape_member(array $r): array
    {
        $today  = today_ph();
        $status = 'active';
        if ((int) $r["is_suspended"] === 1)      $status = 'suspended';
        elseif ($r["expires_on"] === null)       $status = 'noplan';
        elseif ($r["expires_on"] < $today)       $status = 'expired';

        $daysLeft = null;
        if ($r["expires_on"] !== null) {
            $daysLeft = (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($r["expires_on"]))->format("%r%a");
        }

        return [
            "id"           => (int) $r["id"],
            "gym_id"       => $r["gym_id"],
            "name"         => $r["name"],
            "email"        => $r["email"],
            "branch"       => $r["branch"],
            "plan"         => $r["plan"],
            "expires_on"   => $r["expires_on"],
            "days_left"    => $daysLeft,
            "is_suspended" => (int) $r["is_suspended"] === 1,
            "status"       => $status,
            "joined"       => substr((string) $r["created_at"], 0, 10),
            "workouts"     => (int) $r["workouts"],
            "last_workout" => $r["last_workout"],
        ];
    }

    function member_by_id(int $id): ?array
    {
        $rows = fetch_all(MEMBER_SELECT . " WHERE u.id = ?", "i", [$id]);
        return $rows ? shape_member($rows[0]) : null;
    }

    function get_id(array $in): int
    {
        $id = filter_var($in["id"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            json_response(false, "Missing member ID.", null, 422);
        }
        return $id;
    }

    function add_period(string $from, string $plan): string
    {
        $d = new DateTimeImmutable($from);
        return $d->modify($plan === "yearly" ? "+1 year" : "+1 month")->format("Y-m-d");
    }

    // ---------------------------------------------------------------
    // Validation (returns [errors, cleanValues])
    // ---------------------------------------------------------------
    function validate_member(array $in, ?int $ignoreId): array
    {
        $errors = [];

        $name = clean_str($in["name"] ?? "");
        if (mb_strlen($name) < 2)        $errors["name"] = "Enter the member's full name.";
        elseif (mb_strlen($name) > 100)  $errors["name"] = "Name must be 100 characters or fewer.";

        $email = clean_str($in["email"] ?? "");
        if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $errors["email"] = "Enter a valid email address.";
        } elseif (fetch_count("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?", "si", [$email, $ignoreId ?? 0]) > 0) {
            $errors["email"] = "Another member already uses this email.";
        }

        $branch = clean_str($in["branch"] ?? "");
        if (!in_array($branch, BRANCHES, true)) $errors["branch"] = "Choose a branch.";

        $plan = clean_str($in["plan"] ?? "");
        if ($plan === "") {
            $plan = null;
        } elseif (!in_array($plan, PLANS, true)) {
            $errors["plan"] = "Choose monthly, yearly or no plan.";
        }

        $expires = clean_str($in["expires_on"] ?? "");
        if ($plan === null) {
            $expires = null;                    // no plan, no expiry
        } elseif ($expires === "") {
            $errors["expires_on"] = "Choose when the membership ends.";
        } elseif (!is_valid_date($expires)) {
            $errors["expires_on"] = "Enter a valid date.";
        } elseif ($expires > date("Y-m-d", strtotime("+3 years"))) {
            $errors["expires_on"] = "Choose a date within the next 3 years.";
        }

        $clean = [
            "name"         => $name,
            "email"        => $email,
            "branch"       => $branch,
            "plan"         => $plan,
            "expires_on"   => $expires,
            "is_suspended" => !empty($in["is_suspended"]) ? 1 : 0,
        ];
        return [$errors, $clean];
    }

    function fail_validation(array $errors): void
    {
        json_response(false, "Please fix the highlighted fields.", ["errors" => $errors], 422);
    }

    // ---------------------------------------------------------------
    // Router
    // ---------------------------------------------------------------
    $action = $_GET["action"] ?? "";

    switch ($action) {
        case "login":   action_login();   break;
        case "logout":  action_logout();  break;
        case "session": json_response(true, "Session checked.", ["admin" => !empty($_SESSION["admin"])]); break;

        case "summary": require_admin(); action_summary(); break;
        case "list":    require_admin(); action_list();    break;
        case "create":  require_admin(); action_create();  break;
        case "update":  require_admin(); action_update();  break;
        case "renew":   require_admin(); action_renew();   break;
        case "suspend": require_admin(); action_suspend(); break;
        case "delete":  require_admin(); action_delete();  break;

        default:
            json_response(false, "Unknown action.", null, 404);
            break;
    }

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    // POST ?action=login
    function action_login(): void
    {
        require_post();
        $in = json_input();

        // slow down guessing: 5 wrong tries, then a 60 second wait
        $now = time();
        if (($_SESSION["lock_until"] ?? 0) > $now) {
            json_response(false, "Too many attempts. Try again in a minute.", null, 429);
        }

        $given = (string) ($in["passcode"] ?? "");
        if (!hash_equals(ADMIN_PASSCODE, $given)) {
            $_SESSION["tries"] = ($_SESSION["tries"] ?? 0) + 1;
            if ($_SESSION["tries"] >= 5) {
                $_SESSION["tries"] = 0;
                $_SESSION["lock_until"] = $now + 60;
            }
            json_response(false, "Incorrect passcode.", null, 401);
        }

        session_regenerate_id(true);
        $_SESSION["admin"] = true;
        $_SESSION["tries"] = 0;
        json_response(true, "Welcome, admin.", ["admin" => true]);
    }

    // POST ?action=logout
    function action_logout(): void
    {
        require_post();
        $_SESSION = [];
        session_destroy();
        json_response(true, "Logged out.", ["admin" => false]);
    }

    // GET ?action=summary
    function action_summary(): void
    {
        $status = status_sql();
        $today  = today_ph();
        $week   = date("Y-m-d", strtotime("+7 days"));
        $month  = date("Y-m-01");

        $counts = fetch_all("SELECT $status AS s, COUNT(*) AS n FROM users u GROUP BY s", "s", [$today]);
        $byStatus = ["active" => 0, "expired" => 0, "suspended" => 0, "noplan" => 0];
        foreach ($counts as $c) $byStatus[$c["s"]] = (int) $c["n"];

        $branches = [];
        foreach (BRANCHES as $b) $branches[$b] = 0;
        foreach (fetch_all("SELECT branch, COUNT(*) AS n FROM users WHERE branch IS NOT NULL GROUP BY branch") as $r) {
            $branches[$r["branch"]] = (int) $r["n"];
        }

        $expiring = fetch_all(
            "SELECT u.id, u.gym_id, u.name, u.branch, u.expires_on
             FROM users u
             WHERE u.is_suspended = 0 AND u.expires_on IS NOT NULL AND u.expires_on BETWEEN ? AND ?
             ORDER BY u.expires_on ASC LIMIT 6",
            "ss",
            [$today, $week]
        );

        json_response(true, "Summary loaded.", [
            "total"          => array_sum($byStatus),
            "active"         => $byStatus["active"],
            "expired"        => $byStatus["expired"],
            "suspended"      => $byStatus["suspended"],
            "noplan"         => $byStatus["noplan"],
            "expiring_soon"  => count($expiring) ? fetch_count(
                "SELECT COUNT(*) FROM users WHERE is_suspended = 0 AND expires_on BETWEEN ? AND ?", "ss", [$today, $week]
            ) : 0,
            "new_this_month" => fetch_count("SELECT COUNT(*) FROM users WHERE created_at >= ?", "s", [$month]),
            "workouts"       => fetch_count("SELECT COUNT(*) FROM workout_logs"),
            "branches"       => $branches,
            "expiring"       => $expiring,
        ]);
    }

    // GET ?action=list&search=&branch=&status=&sort=&page=&per_page=
    function action_list(): void
    {
        $where  = ["1 = 1"];
        $types  = "";
        $params = [];

        $search = clean_str($_GET["search"] ?? "");
        if ($search !== "") {
            $like     = "%" . addcslashes($search, "\\%_") . "%";
            $where[]  = "(u.name LIKE ? OR u.gym_id LIKE ? OR u.email LIKE ?)";
            $types   .= "sss";
            array_push($params, $like, $like, $like);
        }

        $branch = clean_str($_GET["branch"] ?? "");
        if ($branch !== "") {
            if (!in_array($branch, BRANCHES, true)) json_response(false, "Unknown branch.", null, 422);
            $where[]  = "u.branch = ?";
            $types   .= "s";
            $params[] = $branch;
        }

        $status = clean_str($_GET["status"] ?? "");
        if ($status !== "") {
            if ($status === "expiring") {
                $where[]  = "u.is_suspended = 0 AND u.expires_on BETWEEN ? AND ?";
                $types   .= "ss";
                array_push($params, today_ph(), date("Y-m-d", strtotime("+7 days")));
            } elseif (in_array($status, ["active", "expired", "suspended", "noplan"], true)) {
                $where[]  = status_sql() . " = ?";
                $types   .= "ss";
                array_unshift($params, today_ph());
                $params[] = $status;
            } else {
                json_response(false, "Unknown status.", null, 422);
            }
        }

        // Only these sort orders are allowed (user text never goes into ORDER BY)
        $sorts = [
            "newest"  => "u.created_at DESC, u.id DESC",
            "oldest"  => "u.created_at ASC, u.id ASC",
            "name"    => "u.name ASC, u.id ASC",
            "expires" => "(u.expires_on IS NULL), u.expires_on ASC, u.id ASC",
            "workouts" => "workouts DESC, u.id ASC",
        ];
        $order = $sorts[(string) ($_GET["sort"] ?? "newest")] ?? $sorts["newest"];

        $page    = max(1, (int) ($_GET["page"] ?? 1));
        $perPage = min(50, max(1, (int) ($_GET["per_page"] ?? 10)));
        $offset  = ($page - 1) * $perPage;
        $whereSql = implode(" AND ", $where);

        $total = fetch_count("SELECT COUNT(*) FROM users u WHERE $whereSql", $types, $params);
        $rows  = fetch_all(
            MEMBER_SELECT . " WHERE $whereSql ORDER BY $order LIMIT ? OFFSET ?",
            $types . "ii",
            array_merge($params, [$perPage, $offset])
        );

        json_response(true, "Members loaded.", [
            "rows"        => array_map('shape_member', $rows),
            "page"        => $page,
            "per_page"    => $perPage,
            "total"       => $total,
            "total_pages" => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    // POST ?action=create
    function action_create(): void
    {
        require_post();
        $in = json_input();

        [$errors, $c] = validate_member($in, null);
        if ($errors) fail_validation($errors);

        $gymId = new_gym_id();
        $stmt = run(
            "INSERT INTO users (gym_id, name, email, branch, plan, expires_on, is_suspended) VALUES (?, ?, ?, ?, ?, ?, ?)",
            "ssssssi",
            [$gymId, $c["name"], $c["email"], $c["branch"], $c["plan"], $c["expires_on"], $c["is_suspended"]]
        );
        $newId = (int) $stmt->insert_id;
        $stmt->close();

        json_response(true, "Member added.", member_by_id($newId), 201);
    }

    // POST ?action=update
    function action_update(): void
    {
        require_post();
        $in = json_input();
        $id = get_id($in);

        if (!member_by_id($id)) json_response(false, "Member not found.", null, 404);

        [$errors, $c] = validate_member($in, $id);
        if ($errors) fail_validation($errors);

        $stmt = run(
            "UPDATE users SET name = ?, email = ?, branch = ?, plan = ?, expires_on = ?, is_suspended = ? WHERE id = ?",
            "sssssii",
            [$c["name"], $c["email"], $c["branch"], $c["plan"], $c["expires_on"], $c["is_suspended"], $id]
        );
        $stmt->close();

        json_response(true, "Member updated.", member_by_id($id));
    }

    // POST ?action=renew  (extends from the later of today or the current end date)
    function action_renew(): void
    {
        require_post();
        $in = json_input();
        $id = get_id($in);

        $member = member_by_id($id);
        if (!$member) json_response(false, "Member not found.", null, 404);

        $plan = clean_str($in["plan"] ?? "") ?: ($member["plan"] ?? "monthly");
        if (!in_array($plan, PLANS, true)) json_response(false, "Choose monthly or yearly.", null, 422);

        $from    = max(today_ph(), (string) ($member["expires_on"] ?? ""));
        $expires = add_period($from, $plan);

        $stmt = run("UPDATE users SET plan = ?, expires_on = ? WHERE id = ?", "ssi", [$plan, $expires, $id]);
        $stmt->close();

        json_response(true, "Membership renewed until " . $expires . ".", member_by_id($id));
    }

    // POST ?action=suspend  (suspend or reactivate)
    function action_suspend(): void
    {
        require_post();
        $in = json_input();
        $id = get_id($in);

        if (!member_by_id($id)) json_response(false, "Member not found.", null, 404);

        $flag = !empty($in["suspend"]) ? 1 : 0;
        $stmt = run("UPDATE users SET is_suspended = ? WHERE id = ?", "ii", [$flag, $id]);
        $stmt->close();

        json_response(true, $flag ? "Member suspended." : "Member reactivated.", member_by_id($id));
    }

    // POST ?action=delete
    function action_delete(): void
    {
        global $db;

        require_post();
        $id = get_id(json_input());

        if ($id === MEMBER_ID) {
            json_response(false, "This is the member the workout log is signed in as. Suspend it instead of deleting it.", null, 409);
        }
        if (!member_by_id($id)) json_response(false, "Member not found.", null, 404);

        // the member's logs go with them; exercises they created stay, without an owner
        try {
            $db->begin_transaction();
            run("DELETE FROM workout_logs WHERE member_id = ?", "i", [$id])->close();
            run("UPDATE exercises SET created_by = NULL WHERE created_by = ?", "i", [$id])->close();
            run("DELETE FROM users WHERE id = ?", "i", [$id])->close();
            $db->commit();
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            throw $e;
        }

        json_response(true, "Member deleted.", ["id" => $id]);
    }