<?php
/**
 * Items API Endpoint
 *
 * GET /api/items           - List items with search, sort, pagination
 * GET /api/items/{id}      - Get single item by ID
 *
 * Query Parameters:
 *   ?q=                    - Search in title, description, category
 *   ?sort=                 - newest, oldest, price_asc, price_desc
 *   ?page=                 - Page number (default: 1)
 *   ?per_page=             - Items per page (default: 10, max: 50)
 *
 * Authentication: X-API-Key header required
 * CORS: Allows external app origin, handles preflight
 */

require __DIR__ . '/../includes/config.php';

// Valid API keys (in production, store these securely in database)
const VALID_API_KEYS = [
    'gymtrack-api-key-2026' => 'default',
    'external-app-key-123'  => 'external-app',
];

const ITEMS_PER_PAGE_DEFAULT = 10;
const ITEMS_PER_PAGE_MAX = 50;
const EXTERNAL_APP_ORIGIN = 'https://external-app.example.com'; // Replace with actual external app origin

// ---------------------------------------------------------------
// CORS Handling
// ---------------------------------------------------------------
function handle_cors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = [
        EXTERNAL_APP_ORIGIN,
        'http://localhost',
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        'http://localhost:8080',
    ];

    // Check if origin is allowed
    $isAllowed = in_array($origin, $allowedOrigins, true);

    if ($isAllowed) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
    }

    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: X-API-Key, Content-Type, Authorization');
    header('Access-Control-Max-Age: 86400'); // 24 hours

    // Handle preflight request
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

// ---------------------------------------------------------------
// API Key Authentication
// ---------------------------------------------------------------
function require_api_key(): string
{
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

    if ($apiKey === '') {
        json_response(false, 'Missing X-API-Key header.', null, 401);
    }

    if (!isset(VALID_API_KEYS[$apiKey])) {
        json_response(false, 'Invalid API key.', null, 401);
    }

    return VALID_API_KEYS[$apiKey];
}

// ---------------------------------------------------------------
// Database Helpers
// ---------------------------------------------------------------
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

// ---------------------------------------------------------------
// Item Serialization
// ---------------------------------------------------------------
function serialize_item(array $row): array
{
    // Get the base URL for the link field (record's page on our site)
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseUrl = "$protocol://$host";

    return [
        'id' => (string) $row['id'],  // Must be string per Appendix example
        'title' => $row['title'],
        'description' => $row['description'],
        'category' => $row['category'],
        'price' => (float) $row['price'],
        'image' => $baseUrl . '/images/' . $row['image'],
        'created_at' => $row['created_at'],  // MySQL DATETIME format: "2026-12-01 09:30:00"
        'link' => $row['link'] ?: "$baseUrl/item.php?id=" . $row['id'],
    ];
}

// ---------------------------------------------------------------
// Actions
// ---------------------------------------------------------------

// GET /api/items or GET /api/items/{id}
function action_get_items(): void
{
    global $db;

    $pathInfo = $_SERVER['PATH_INFO'] ?? '';
    $pathParts = array_filter(explode('/', trim($pathInfo, '/')));

    // Check if requesting a single item by ID
    if (count($pathParts) === 1 && is_numeric($pathParts[0])) {
        action_get_item((int) $pathParts[0]);
        return;
    }

    // List items with query parameters
    $search = clean_str($_GET['q'] ?? '');
    $sort = clean_str($_GET['sort'] ?? 'newest');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(ITEMS_PER_PAGE_MAX, max(1, (int) ($_GET['per_page'] ?? ITEMS_PER_PAGE_DEFAULT)));
    $offset = ($page - 1) * $perPage;

    // Build WHERE clause
    $where = ['1 = 1'];
    $types = '';
    $params = [];

    if ($search !== '') {
        $like = '%' . addcslashes($search, '\\%_') . '%';
        $where[] = '(title LIKE ? OR description LIKE ? OR category LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }

    // Validate sort parameter
    $sortOptions = [
        'newest'      => 'created_at DESC, id DESC',
        'oldest'      => 'created_at ASC, id ASC',
        'price_asc'   => 'price ASC, id ASC',
        'price_desc'  => 'price DESC, id DESC',
    ];
    $orderBy = $sortOptions[$sort] ?? $sortOptions['newest'];

    $whereSql = implode(' AND ', $where);

    // Get total count
    $total = fetch_count(
        "SELECT COUNT(*) FROM items WHERE $whereSql",
        $types,
        $params
    );

    // Get items
    $items = fetch_all(
        "SELECT id, title, description, category, price, image, created_at, link
         FROM items WHERE $whereSql ORDER BY $orderBy LIMIT ? OFFSET ?",
        $types . "ii",
        array_merge($params, [$perPage, $offset])
    );

    $itemsData = array_map('serialize_item', $items);

    json_response(true, 'Items loaded.', [
        'team' => 'Weslyfe', // Team name from project
        'items' => $itemsData,
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => max(1, (int) ceil($total / $perPage)),
    ]);
}

function action_get_item(int $id): void
{
    $item = fetch_one(
        "SELECT id, title, description, category, price, image, created_at, link
         FROM items WHERE id = ?",
        "i",
        [$id]
    );

    if (!$item) {
        json_response(false, 'Item not found.', null, 404);
    }

    json_response(true, 'Item loaded.', ['item' => serialize_item($item)]);
}

// ---------------------------------------------------------------
// Main Router
// ---------------------------------------------------------------

// Handle CORS first (includes preflight)
handle_cors();

// Require API key for all requests
require_api_key();

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(false, 'Use GET for this endpoint.', null, 405);
}

// Route to appropriate action
action_get_items();