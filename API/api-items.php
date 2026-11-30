<?php
/**
 * Items API: the shared API from the activity Appendix
 *
 * GET /api/items         { "team": "...", "items": [ ... ] }
 * GET /api/items/{id}    one record
 *
 * Query parameters for the list:
 *   ?q=         search in title, description and category
 *   ?sort=      newest (default), oldest, price_asc, price_desc
 *   ?page=      page number, starting at 1
 *   ?per_page=  records per page (default 10, at most 50)
 *
 * Every record: id, title, description, category, price (number),
 *               image (full link), created_at, link (the record's page on this site)
 *
 * Every request needs the X-API-Key header, and a wrong or missing key gets 401.
 * CORS: any website may call it, which is safe because the API key is still required.
 */

require __DIR__ . '/../includes/config.php';

const TEAM_NAME = 'Weslyfe';

// Valid API keys (these move to the .env file in the next step)
const VALID_API_KEYS = [
    'gymtrack-api-key-2026' => 'default',
    'external-app-key-123'  => 'external-app',
];

const ITEMS_PER_PAGE_DEFAULT = 10;
const ITEMS_PER_PAGE_MAX     = 50;

// Replies

// Sends the body as plain JSON, exactly as the Appendix shows it (no wrapper around it)
function api_response(array $body, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function api_error(string $message, int $code): void
{
    api_response(['error' => $message], $code);
}

// CORS

function handle_cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: X-API-Key, Content-Type');
    header('Access-Control-Max-Age: 86400');

    // The browser asks first (without the key) whether the real request is allowed
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

// API key

function require_api_key(): string
{
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

    if ($apiKey === '') {
        api_error('Missing X-API-Key header.', 401);
    }
    if (!isset(VALID_API_KEYS[$apiKey])) {
        api_error('Invalid API key.', 401);
    }
    return VALID_API_KEYS[$apiKey];
}

// Database helpers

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

function fetch_one(string $sql, string $types = "", array $params = []): ?array
{
    $stmt = run($sql, $types, $params);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function fetch_count(string $sql, string $types = "", array $params = []): int
{
    $stmt = run($sql, $types, $params);
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int) $count;
}

// Records

// The address of this site, e.g. "https://example.com" or "http://localhost/gymtrack" while testing on WAMP
function site_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path  = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

    // the folder the site lives in: "/gymtrack" on WAMP, nothing on a server's web root
    $folder = preg_match('~^(.*?)/api(?:/|-items\.php)~i', $path, $m) ? $m[1] : '';

    return ($https ? 'https' : 'http') . '://' . $host . $folder;
}

function serialize_item(array $row): array
{
    $base  = site_base_url();
    $image = trim((string) $row['image']);

    // A full link is used as it is; a file name from the images folder becomes a full link
    if (!preg_match('~^https?://~i', $image)) {
        $image = $base . '/images/' . ($image !== '' ? ltrim($image, '/') : 'logo.png');
    }

    return [
        'id'          => (string) $row['id'],              // a string, as in the Appendix example
        'title'       => $row['title'],
        'description' => $row['description'],
        'category'    => $row['category'],
        'price'       => (float) $row['price'],            // a number
        'image'       => $image,
        'created_at'  => $row['created_at'],               // "2026-12-01 09:30:00"
        'link'        => $base . '/item.php?id=' . $row['id'],
    ];
}

// Actions

// GET /api/items
function action_list_items(): void
{
    $search  = clean_str($_GET['q'] ?? '');
    $sort    = clean_str($_GET['sort'] ?? 'newest');
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(ITEMS_PER_PAGE_MAX, max(1, (int) ($_GET['per_page'] ?? ITEMS_PER_PAGE_DEFAULT)));
    $offset  = ($page - 1) * $perPage;

    $where  = ['1 = 1'];
    $types  = '';
    $params = [];

    if ($search !== '') {
        $like     = '%' . addcslashes($search, '\\%_') . '%';
        $where[]  = '(title LIKE ? OR description LIKE ? OR category LIKE ?)';
        $types   .= 'sss';
        array_push($params, $like, $like, $like);
    }

    // Only these sort orders are allowed (the text from the URL never goes into the query)
    $sortOptions = [
        'newest'    => 'created_at DESC, id DESC',
        'oldest'    => 'created_at ASC, id ASC',
        'price_asc' => 'price ASC, id ASC',
        'price_desc' => 'price DESC, id DESC',
    ];
    $orderBy  = $sortOptions[$sort] ?? $sortOptions['newest'];
    $whereSql = implode(' AND ', $where);

    $total = fetch_count("SELECT COUNT(*) FROM items WHERE $whereSql", $types, $params);
    $rows  = fetch_all(
        "SELECT id, title, description, category, price, image, created_at
         FROM items WHERE $whereSql ORDER BY $orderBy LIMIT ? OFFSET ?",
        $types . 'ii',
        array_merge($params, [$perPage, $offset])
    );

    // "team" and "items" are the Appendix fields; the rest tells a page how to build its page buttons
    api_response([
        'team'        => TEAM_NAME,
        'items'       => array_map('serialize_item', $rows),
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

// GET /api/items/{id}
function action_get_item(int $id): void
{
    $row = fetch_one(
        'SELECT id, title, description, category, price, image, created_at FROM items WHERE id = ?',
        'i',
        [$id]
    );

    if (!$row) {
        api_error('Item not found.', 404);
    }
    api_response(serialize_item($row));
}

// Whatever follows /api/items in the address: "" for the list, "17" for one record
function path_after_items(): string
{
    $rest = $_SERVER['PATH_INFO'] ?? '';

    if ($rest === '') {      // a server that does not fill in PATH_INFO: read it from the address
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (preg_match('~/(?:api/items|api-items\.php)/(.*)$~i', $path, $m)) {
            $rest = $m[1];
        }
    }
    return trim($rest, '/');
}

// Router

handle_cors();                       // answers the browser's preflight question and stops there
require_api_key();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_error('Use GET for this endpoint.', 405);
}

$rest = path_after_items();

if ($rest === '') {
    action_list_items();
} elseif (ctype_digit($rest)) {
    action_get_item((int) $rest);
} else {
    api_error('Not found.', 404);
}