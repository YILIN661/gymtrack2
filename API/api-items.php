<?php
/**
 * Items API
 *
 *   GET /api/items          -> { "team": "...", "items": [ {record}, ... ] }
 *   GET /api/items/{id}     -> {record}
 *
 * Query parameters for the list:
 *   ?q=          search title, description and category
 *   ?sort=       newest (default), oldest, price_asc, price_desc
 *   ?page=       page number, starting at 1
 *   ?per_page=   items per page (default 10, max 50)
 *
 * Paging details are sent in response headers so the body stays exactly
 * { team, items }: X-Page, X-Per-Page, X-Total-Count, X-Total-Pages.
 *
 * Every request needs the header  X-API-Key: <key>.  A missing or wrong key gets 401.
 * The valid keys are listed in API_KEYS in the .env file, never in this code.
 * Errors are  { "error": "message" }  with the matching HTTP status.
 *
 * A record:
 *   id, title, description, category, price (number), image (full https URL),
 *   created_at, link
 */

const TEAM_NAME             = 'Weslyfe';
const ITEMS_PER_PAGE_DEFAULT = 10;
const ITEMS_PER_PAGE_MAX     = 50;

// Settings come from the .env file (see .env.example); loading it needs no database
require __DIR__ . '/../includes/env.php';

/* ---------- JSON output ---------- */

function send_json($body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function send_error(string $message, int $status): void
{
    send_json(['error' => $message], $status);
}

/* ---------- CORS ---------- */

// Origins allowed to call this API from a browser: API_ALLOWED_ORIGINS in .env
// (comma separated, for example "https://app.example.com,http://localhost:3000").
// "*" allows any origin. That is safe here because the API uses a key header, never cookies.
// Empty or missing means "*".
function allowed_origins(): array
{
    $value = env('API_ALLOWED_ORIGINS');
    if ($value === null || trim($value) === '') return ['*'];
    return array_values(array_filter(array_map('trim', explode(',', $value))));
}

function handle_cors(): void
{
    $origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = allowed_origins();

    if (in_array('*', $allowed, true)) {
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: X-API-Key, Content-Type');
    header('Access-Control-Expose-Headers: X-Page, X-Per-Page, X-Total-Count, X-Total-Pages');
    header('Access-Control-Max-Age: 86400');

    // Preflight: the browser sends no key here, so answer before the key check
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/* ---------- API key ---------- */

// The keys in API_KEYS (.env), written  key:label,key:label  (the label is optional)
function api_keys(): array
{
    $keys = [];
    foreach (explode(',', (string) env('API_KEYS', '')) as $entry) {
        $entry = trim($entry);
        if ($entry === '') continue;
        $parts = explode(':', $entry, 2);
        $keys[trim($parts[0])] = trim($parts[1] ?? '');
    }
    unset($keys['']);
    return $keys;
}

function require_api_key(): void
{
    $keys = api_keys();
    if (!$keys) {
        error_log('GymTrack: API_KEYS is not set in .env, so every API request is refused.');
        send_error('The API is not configured.', 503);
    }

    $sent = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($sent === '') send_error('Missing X-API-Key header.', 401);

    foreach (array_keys($keys) as $key) {
        if (hash_equals((string) $key, $sent)) return;      // compares without leaking timing
    }
    send_error('Invalid API key.', 401);
}

/* ---------- start: CORS first, so even errors can be read by the calling page ---------- */

handle_cors();

try {
    require __DIR__ . '/../includes/config.php';
} catch (Throwable $e) {
    error_log($e);
    send_error('Server error.', 500);
}

// Anything unexpected after this point: log it, tell the caller nothing about it
set_exception_handler(function (Throwable $e) {
    error_log($e);
    send_error('Server error.', 500);
});

/* ---------- database helpers (prepared statements only) ---------- */

function run(string $sql, string $types = '', array $params = []): mysqli_stmt
{
    global $db;
    $stmt = $db->stmt_init();
    $stmt->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt;
}

function fetch_all(string $sql, string $types = '', array $params = []): array
{
    $stmt = run($sql, $types, $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function fetch_one(string $sql, string $types = '', array $params = []): ?array
{
    $stmt = run($sql, $types, $params);
    $row  = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function fetch_count(string $sql, string $types = '', array $params = []): int
{
    $stmt = run($sql, $types, $params);
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int) $count;
}

/* ---------- records ---------- */

// The address of this site, for image and link URLs.
// On the server set SITE_URL in .env (for example https://gym.example.com) and it is used as it is.
// Otherwise it is built from the request: https://host/folder, or http:// only on this computer.
function base_url(): string
{
    $configured = env('SITE_URL');
    if ($configured !== null && trim($configured) !== '') return rtrim(trim($configured), '/');

    $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $name    = strtolower(preg_replace('/:\d+$/', '', $host));
    $isLocal = in_array($name, ['localhost', '127.0.0.1', '[::1]'], true);

    $proxied = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $direct  = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme  = ($isLocal && !$proxied && !$direct) ? 'http' : 'https';

    // The folder the site runs in, for example /gymtrack at http://localhost/gymtrack/
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $at     = stripos($script, '/API/');
    $folder = $at === false ? '' : substr($script, 0, $at);

    return $scheme . '://' . $host . $folder;
}

// A full URL stays as it is (http is upgraded to https); a file name becomes a URL on this site
function image_url($image): string
{
    $image = trim((string) $image);
    if ($image === '') return base_url() . '/images/logo.png';
    if (preg_match('#^https?://#i', $image)) return preg_replace('#^http://#i', 'https://', $image);
    return base_url() . '/images/' . ltrim($image, '/');
}

function serialize_item(array $row): array
{
    return [
        'id'          => (string) $row['id'],
        'title'       => $row['title'],
        'description' => (string) $row['description'],
        'category'    => (string) $row['category'],
        'price'       => (float) $row['price'],
        'image'       => image_url($row['image']),
        'created_at'  => $row['created_at'],     // "2026-12-01 09:30:00", Manila time
        'link'        => $row['link'] ?: base_url() . '/index.html',
    ];
}

const ITEM_COLUMNS = 'id, title, description, category, price, image, created_at, link';

/* ---------- actions ---------- */

function list_items(): void
{
    $search  = clean_str($_GET['q'] ?? '');
    $sort    = clean_str($_GET['sort'] ?? 'newest');
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(ITEMS_PER_PAGE_MAX, max(1, (int) ($_GET['per_page'] ?? ITEMS_PER_PAGE_DEFAULT)));
    $offset  = ($page - 1) * $perPage;

    $where  = '1 = 1';
    $types  = '';
    $params = [];

    if ($search !== '') {
        $like    = '%' . addcslashes($search, '\\%_') . '%';
        $where  .= ' AND (title LIKE ? OR description LIKE ? OR category LIKE ?)';
        $types  .= 'sss';
        $params  = [$like, $like, $like];
    }

    // The sort is picked from this fixed list, never taken from the request as text
    $orders = [
        'newest'     => 'created_at DESC, id DESC',
        'oldest'     => 'created_at ASC, id ASC',
        'price_asc'  => 'price ASC, id ASC',
        'price_desc' => 'price DESC, id DESC',
    ];
    $orderBy = $orders[$sort] ?? $orders['newest'];

    $total = fetch_count("SELECT COUNT(*) FROM items WHERE $where", $types, $params);
    $rows  = fetch_all(
        'SELECT ' . ITEM_COLUMNS . " FROM items WHERE $where ORDER BY $orderBy LIMIT ? OFFSET ?",
        $types . 'ii',
        array_merge($params, [$perPage, $offset])
    );

    header('X-Page: ' . $page);
    header('X-Per-Page: ' . $perPage);
    header('X-Total-Count: ' . $total);
    header('X-Total-Pages: ' . max(1, (int) ceil($total / $perPage)));

    send_json(['team' => TEAM_NAME, 'items' => array_map('serialize_item', $rows)]);
}

function show_item(int $id): void
{
    $row = fetch_one('SELECT ' . ITEM_COLUMNS . ' FROM items WHERE id = ?', 'i', [$id]);
    if (!$row) send_error('Item not found.', 404);
    send_json(serialize_item($row));
}

/* ---------- route ---------- */

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET, OPTIONS');
    send_error('Use GET for this endpoint.', 405);
}

$parts = array_values(array_filter(explode('/', trim($_SERVER['PATH_INFO'] ?? '', '/')), 'strlen'));

if (count($parts) === 0) {
    list_items();
} elseif (count($parts) === 1 && ctype_digit($parts[0])) {
    show_item((int) $parts[0]);
} else {
    send_error('Not found.', 404);
}