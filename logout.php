<?php
/**
 * logout.php - ends the session (2.5).
 *
 *   logout.php?role=member   -> ends only the member session
 *   logout.php?role=manager  -> ends only the manager session
 *   logout.php               -> ends both
 *
 * Then sends the user back to the landing page.
 */
require __DIR__ . '/includes/config.php';

$role = $_GET['role'] ?? '';

if (isset(SESSION_NAMES[$role])) {
    logout_role($role);
} else {
    foreach (array_keys(SESSION_NAMES) as $r) {
        logout_role($r);
    }
}

header('Location: ' . BASE_URL . '/index.html');
exit;