<?php
// One item's page: the "link" field of the API points here (item.php?id=17)
require __DIR__ . '/includes/config.php';

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$id   = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$item = null;

if ($id !== false && $id > 0) {
    $stmt = $db->prepare('SELECT id, title, description, category, price, image, created_at FROM items WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$item) {
    http_response_code(404);
}

// A file name from the images folder, or a full link
$image = '';
if ($item) {
    $image = trim((string) $item['image']);
    if (!preg_match('~^https?://~i', $image)) {
        $image = 'images/' . ($image !== '' ? ltrim($image, '/') : 'logo.png');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $item ? h($item['title']) : 'Item not found' ?> | INVINCIBLE FITNESS</title>
    <style>
        :root { --bg: #000; --card: #0e0e0e; --line: #222; --text: #fff; --muted: #a8a8a8; --accent: #e8ff5a; --ink: #0a0a0a; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { background: var(--bg); color: var(--text); font-family: Barlow, system-ui, sans-serif; line-height: 1.5; }
        main { max-width: 760px; margin: 0 auto; padding: 48px 20px; }
        .back { display: inline-block; color: var(--muted); text-decoration: none; margin-bottom: 24px; }
        .back:hover { color: var(--accent); }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; overflow: hidden; }
        .card img { display: block; width: 100%; max-height: 360px; object-fit: cover; }
        .body { padding: 28px; }
        .chip { display: inline-block; background: var(--accent); color: var(--ink); font-weight: 700; font-size: .8rem; padding: 4px 12px; border-radius: 999px; }
        h1 { font-size: clamp(1.75rem, 1.2rem + 2vw, 2.5rem); margin: 14px 0 8px; }
        .price { color: var(--accent); font-size: 1.5rem; font-weight: 700; margin-bottom: 16px; }
        p { color: var(--muted); }
        .added { margin-top: 20px; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    <a class="back" href="index.html">&larr; Back to the website</a>
    <?php if ($item): ?>
        <article class="card">
            <img src="<?= h($image) ?>" alt="<?= h($item['title']) ?>">
            <div class="body">
                <span class="chip"><?= h($item['category']) ?></span>
                <h1><?= h($item['title']) ?></h1>
                <div class="price">Rs. <?= number_format((float) $item['price'], 2) ?></div>
                <p><?= h($item['description']) ?></p>
                <p class="added">Added <?= h(substr((string) $item['created_at'], 0, 10)) ?></p>
            </div>
        </article>
    <?php else: ?>
        <article class="card"><div class="body">
            <h1>Item not found</h1>
            <p>We couldn't find that item.</p>
        </div></article>
    <?php endif; ?>
</main>
</body>
</html>