<?php
/**
 * entry.php - demo role entry (stands in for login, see 2.8).
 *
 *   entry.php?role=manager          -> logs in as the first manager, goes to manager.php
 *   entry.php?role=member           -> shows a list of test members to pick from (2.3)
 *   entry.php?role=member&id=3      -> logs in as member 3, goes to member.php
 *
 * Works only when DEMO_MODE is true in config.php (2.9).
 */
require __DIR__ . '/includes/config.php';

if (!DEMO_MODE) {
    http_response_code(403);
    exit('Demo entry is disabled.');
}

// Escapes text before printing it into HTML
function h($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

$role = $_GET['role'] ?? '';

// ----- Manager: no choice needed -----
if ($role === 'manager') {
    $stmt = db()->prepare("SELECT id FROM users WHERE role = ? ORDER BY id LIMIT 1");
    $stmt->execute(['manager']);
    $manager = $stmt->fetch();

    if (!$manager) {
        http_response_code(500);
        exit('No manager account found. Run seed.sql first.');
    }

    login_as('manager', (int) $manager['id']);
    header('Location: ' . BASE_URL . '/manager.php');
    exit;
}

// ----- Member: pick a test member -----
if ($role === 'member') {

    // A member was chosen: check it exists, then start the session
    if (isset($_GET['id'])) {
        $stmt = db()->prepare("SELECT id FROM users WHERE id = ? AND role = ?");
        $stmt->execute([(int) $_GET['id'], 'member']);
        $member = $stmt->fetch();

        if (!$member) {
            http_response_code(404);
            exit('Member not found.');
        }

        login_as('member', (int) $member['id']);
        header('Location: ' . BASE_URL . '/member.php');
        exit;
    }

    // No member chosen yet: show the list
    $members = db()->query(
        "SELECT id, name, expiry_date, is_active FROM users WHERE role = 'member' ORDER BY name"
    )->fetchAll();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Choose a test member</title>
        <link rel="stylesheet" href="<?= h(BASE_URL) ?>/style.css">
    </head>
    <body>
        <main>
            <h1>Login as Member</h1>
            <p>Demo mode: choose which test member to act as.</p>

            <?php if (!$members): ?>
                <p>No members found. Run seed.sql first.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($members as $m):
                        $s = membership_status($m['expiry_date'], !$m['is_active']);
                    ?>
                        <li>
                            <a href="entry.php?role=member&amp;id=<?= (int) $m['id'] ?>">
                                <?= h($m['name']) ?>
                            </a>
                            (<?= h($s['status']) ?>)
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <p><a href="<?= h(BASE_URL) ?>/index.html">Back</a></p>
        </main>
    </body>
    </html>
    <?php
    exit;
}

// ----- Anything else: back to the landing page -----
header('Location: ' . BASE_URL . '/index.html');
exit;