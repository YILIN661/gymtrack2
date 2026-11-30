<?php

    require __DIR__ . '/../includes/config.php';

    const PLANS = ['monthly', 'yearly'];     // branches live in the branches table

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

    function is_valid_date(string $d): bool
    {
        $dt = DateTimeImmutable::createFromFormat("Y-m-d", $d);
        return $dt !== false && $dt->format("Y-m-d") === $d;
    }

    // A random password that passes password_error(): upper, lower, digit, 10 characters
    function temp_password(): string
    {
        $sets  = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789'];
        $all   = implode('', $sets);
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        while (count($chars) < 10) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    // SQL expression for a member's status. Dates come from the server clock, never from the user.
    // A suspended member is one with is_active = 0 (the same flag that blocks login).
    function status_sql(): string
    {
        $today = today_ph();
        return "(CASE
                    WHEN u.is_active = 0 THEN 'suspended'
                    WHEN u.expires_on IS NULL THEN 'noplan'
                    WHEN u.expires_on < '$today' THEN 'expired'
                    ELSE 'active'
                 END)";
    }

    const MEMBER_SELECT = "SELECT u.id, u.username AS gym_id, u.name, u.email, u.branch, u.plan, u.expires_on,
                                  (1 - u.is_active) AS is_suspended,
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

    // Members only: admin accounts never show up here and cannot be edited or deleted from this page
    function member_by_id(int $id): ?array
    {
        $rows = fetch_all(MEMBER_SELECT . " WHERE u.id = ? AND u.role = 'member'", "i", [$id]);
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

        $branch   = clean_str($in["branch"] ?? "");
        $branchOk = $branch !== "" && fetch_count("SELECT COUNT(*) FROM branches WHERE name = ? AND is_active = 1", "s", [$branch]) > 0;
        if (!$branchOk && $ignoreId !== null && $branch !== "") {
            // editing: a member may keep a branch that was hidden after they joined
            $branchOk = fetch_count("SELECT COUNT(*) FROM users WHERE id = ? AND branch = ?", "is", [$ignoreId, $branch]) > 0;
        }
        if (!$branchOk) $errors["branch"] = "Choose a branch.";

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
            "name"       => $name,
            "email"      => $email,
            "branch"     => $branch,
            "plan"       => $plan,
            "expires_on" => $expires,
            "is_active"  => !empty($in["is_suspended"]) ? 0 : 1,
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

    // Stops with a 401 / 403 JSON reply unless an admin is logged in (login is on login.html)
    $adminId = require_login('admin');

    switch ($action) {
        case "summary": action_summary(); break;
        case "branches":      action_branches();      break;
        case "branch_add":    action_branch_add();    break;
        case "branch_remove": action_branch_remove(); break;
        case "list":    action_list();    break;
        case "create":  action_create();  break;
        case "update":  action_update();  break;
        case "renew":   action_renew();   break;
        case "suspend": action_suspend(); break;
        case "delete":  action_delete();  break;

        default:
            json_response(false, "Unknown action.", null, 404);
            break;
    }

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    // GET ?action=summary
    function action_summary(): void
    {
        $status = status_sql();
        $today  = today_ph();
        $week   = date("Y-m-d", strtotime("+7 days"));
        $month  = date("Y-m-01");

        $counts = fetch_all("SELECT $status AS s, COUNT(*) AS n FROM users u WHERE u.role = 'member' GROUP BY s");
        $byStatus = ["active" => 0, "expired" => 0, "suspended" => 0, "noplan" => 0];
        foreach ($counts as $c) $byStatus[$c["s"]] = (int) $c["n"];

        $branches = [];
        foreach (fetch_all("SELECT name FROM branches WHERE is_active = 1 ORDER BY name") as $r) {
            $branches[$r["name"]] = 0;
        }
        foreach (fetch_all("SELECT branch, COUNT(*) AS n FROM users WHERE role = 'member' AND branch <> '' GROUP BY branch") as $r) {
            $branches[$r["branch"]] = (int) $r["n"];
        }

        $expiring = fetch_all(
            "SELECT u.id, u.username AS gym_id, u.name, u.branch, u.expires_on
             FROM users u
             WHERE u.role = 'member' AND u.is_active = 1 AND u.expires_on IS NOT NULL AND u.expires_on BETWEEN ? AND ?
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
            "expiring_soon"  => fetch_count(
                "SELECT COUNT(*) FROM users WHERE role = 'member' AND is_active = 1 AND expires_on BETWEEN ? AND ?", "ss", [$today, $week]
            ),
            "new_this_month" => fetch_count("SELECT COUNT(*) FROM users WHERE role = 'member' AND created_at >= ?", "s", [$month]),
            "workouts"       => fetch_count("SELECT COUNT(*) FROM workout_logs"),
            "branches"       => $branches,
            "expiring"       => $expiring,
        ]);
    }

    // GET ?action=list&search=&branch=&status=&sort=&page=&per_page=
    function action_list(): void
    {
        $where  = ["u.role = 'member'"];
        $types  = "";
        $params = [];

        $search = clean_str($_GET["search"] ?? "");
        if ($search !== "") {
            $like     = "%" . addcslashes($search, "\\%_") . "%";
            // the gym ID column is case-sensitive, so compare it case-insensitively for searching
            $where[]  = "(u.name LIKE ? OR u.username COLLATE utf8mb4_unicode_ci LIKE ? OR u.email LIKE ?)";
            $types   .= "sss";
            array_push($params, $like, $like, $like);
        }

        $branch = clean_str($_GET["branch"] ?? "");
        if ($branch !== "") {
            $where[]  = "u.branch = ?";
            $types   .= "s";
            $params[] = $branch;
        }

        $status = clean_str($_GET["status"] ?? "");
        if ($status !== "") {
            if ($status === "expiring") {
                $where[]  = "u.is_active = 1 AND u.expires_on BETWEEN ? AND ?";
                $types   .= "ss";
                array_push($params, today_ph(), date("Y-m-d", strtotime("+7 days")));
            } elseif (in_array($status, ["active", "expired", "suspended", "noplan"], true)) {
                $where[]  = status_sql() . " = ?";
                $types   .= "s";
                $params[] = $status;
            } else {
                json_response(false, "Unknown status.", null, 422);
            }
        }

        // Only these sort orders are allowed (user text never goes into ORDER BY)
        $sorts = [
            "newest"   => "u.created_at DESC, u.id DESC",
            "oldest"   => "u.created_at ASC, u.id ASC",
            "name"     => "u.name ASC, u.id ASC",
            "expires"  => "(u.expires_on IS NULL), u.expires_on ASC, u.id ASC",
            "workouts" => "workouts DESC, u.id ASC",
        ];
        $order = $sorts[(string) ($_GET["sort"] ?? "newest")] ?? $sorts["newest"];

        $page    = max(1, (int) ($_GET["page"] ?? 1));
        $perPage = min(50, max(1, (int) ($_GET["per_page"] ?? 10)));
        $offset  = ($page - 1) * $perPage;
        $whereSql = implode(" AND ", $where);

        $total = fetch_count("SELECT COUNT(*) FROM users u WHERE $whereSql", $types, $params);
        $rows  = fetch_all(MEMBER_SELECT . " WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset", $types, $params);

        json_response(true, "Members loaded.", [
            "rows"        => array_map('shape_member', $rows),
            "page"        => $page,
            "per_page"    => $perPage,
            "total"       => $total,
            "total_pages" => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    // POST ?action=create
    // The new member gets a gym ID and a temporary password. The password is shown to the admin once.
    function action_create(): void
    {
        require_post();
        $in = json_input();

        [$errors, $c] = validate_member($in, null);
        if ($errors) fail_validation($errors);

        $gymId    = new_gym_id();
        $password = temp_password();
        $hash     = password_hash($password, PASSWORD_DEFAULT);

        $stmt = run(
            "INSERT INTO users (username, gym_id, role, name, email, branch, password_hash, plan, expires_on, is_active)
             VALUES (?, ?, 'member', ?, ?, ?, ?, ?, ?, ?)",
            "ssssssssi",
            [$gymId, $gymId, $c["name"], $c["email"], $c["branch"], $hash, $c["plan"], $c["expires_on"], $c["is_active"]]
        );
        $newId = (int) $stmt->insert_id;
        $stmt->close();

        $member = member_by_id($newId);
        $member["temp_password"] = $password;
        json_response(true, "Member added.", $member, 201);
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
            "UPDATE users SET name = ?, email = ?, branch = ?, plan = ?, expires_on = ?, is_active = ?
             WHERE id = ? AND role = 'member'",
            "sssssii",
            [$c["name"], $c["email"], $c["branch"], $c["plan"], $c["expires_on"], $c["is_active"], $id]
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

        $stmt = run("UPDATE users SET plan = ?, expires_on = ? WHERE id = ? AND role = 'member'", "ssi", [$plan, $expires, $id]);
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

        $active = !empty($in["suspend"]) ? 0 : 1;
        $stmt = run("UPDATE users SET is_active = ? WHERE id = ? AND role = 'member'", "ii", [$active, $id]);
        $stmt->close();

        json_response(true, $active ? "Member reactivated." : "Member suspended.", member_by_id($id));
    }

    // POST ?action=delete
    function action_delete(): void
    {
        global $db;

        require_post();
        $id = get_id(json_input());

        if (!member_by_id($id)) json_response(false, "Member not found.", null, 404);

        // the member's logs go with them; exercises they created stay, without an owner
        try {
            $db->begin_transaction();
            run("DELETE FROM workout_logs WHERE member_id = ?", "i", [$id])->close();
            run("UPDATE exercises SET created_by = NULL WHERE created_by = ?", "i", [$id])->close();
            run("DELETE FROM users WHERE id = ? AND role = 'member'", "i", [$id])->close();
            $db->commit();
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            throw $e;
        }

        json_response(true, "Member deleted.", ["id" => $id]);
    }

    // ---------------------------------------------------------------
    // Branches (the list members choose from when they register)
    // ---------------------------------------------------------------

    function branch_rows(): array
    {
        $rows = fetch_all(
            "SELECT b.id, b.name, b.is_active,
                    (SELECT COUNT(*) FROM users u WHERE u.branch = b.name AND u.role = 'member') AS members
             FROM branches b
             ORDER BY b.name"
        );
        return array_map(function ($r) {
            return [
                "id"        => (int) $r["id"],
                "name"      => $r["name"],
                "is_active" => (int) $r["is_active"] === 1,
                "members"   => (int) $r["members"],
            ];
        }, $rows);
    }

    // GET ?action=branches
    function action_branches(): void
    {
        json_response(true, "Branches loaded.", ["branches" => branch_rows()]);
    }

    // POST ?action=branch_add { name }
    function action_branch_add(): void
    {
        require_post();
        $in   = json_input();
        $name = clean_str($in["name"] ?? "");

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            json_response(false, "Branch name must be 2 to 100 characters.", null, 422);
        }

        $found = fetch_all("SELECT id, is_active FROM branches WHERE name = ?", "s", [$name]);
        if ($found) {
            if ((int) $found[0]["is_active"] === 1) {
                json_response(false, "That branch already exists.", null, 422);
            }
            run("UPDATE branches SET is_active = 1 WHERE id = ?", "i", [(int) $found[0]["id"]])->close();
            json_response(true, "Branch restored.", ["branches" => branch_rows()]);
        }

        try {
            run("INSERT INTO branches (name) VALUES (?)", "s", [$name])->close();
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {           // the same name added at the same moment
                json_response(false, "That branch already exists.", null, 422);
            }
            throw $e;
        }
        json_response(true, "Branch added.", ["branches" => branch_rows()], 201);
    }

    // POST ?action=branch_remove { id }
    // A branch with no members is deleted. One that members still belong to is hidden from
    // registration instead, so their records are never changed.
    function action_branch_remove(): void
    {
        require_post();
        $in = json_input();
        $id = filter_var($in["id"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            json_response(false, "Missing branch ID.", null, 422);
        }

        $found = fetch_all("SELECT name, is_active FROM branches WHERE id = ?", "i", [$id]);
        if (!$found) json_response(false, "Branch not found.", null, 404);
        $name = $found[0]["name"];

        $members = fetch_count("SELECT COUNT(*) FROM users WHERE branch = ? AND role = 'member'", "s", [$name]);
        if ($members > 0) {
            if ((int) $found[0]["is_active"] === 0) {
                json_response(false, $name . " is already hidden. Move its members to another branch to delete it.", null, 409);
            }
            run("UPDATE branches SET is_active = 0 WHERE id = ?", "i", [$id])->close();
            $word = $members === 1 ? "1 member still belongs" : $members . " members still belong";
            json_response(true, $word . " to " . $name . ", so it was hidden from registration instead of deleted. Their records are unchanged.", ["branches" => branch_rows()]);
        }

        run("DELETE FROM branches WHERE id = ?", "i", [$id])->close();
        json_response(true, "Branch removed.", ["branches" => branch_rows()]);
    }
