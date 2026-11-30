<?php
/**
 * Router for PHP built-in server
 * Maps /api/* URLs to corresponding API files with PATH_INFO support
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Private folders are never served (the Apache version of this rule is in .htaccess)
if (preg_match('~^/(includes|database|sql)(/|$)~', $uri)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

// API route mappings
$apiRoutes = [
    '/api/items'   => 'API/api-items.php',
    '/api/member'  => 'API/api-member.php',
    '/api/admin'   => 'API/api-admin.php',
    '/api/auth'    => 'API/api-auth.php',
];

// Check API routes first (must be before static file check)
foreach ($apiRoutes as $prefix => $file) {
    if (str_starts_with($uri, $prefix)) {
        // Set PATH_INFO for the API file (e.g., "/api/items/1" -> "/1")
        $_SERVER['PATH_INFO'] = substr($uri, strlen($prefix));
        require __DIR__ . '/' . $file;
        return true;
    }
}

// Serve static files (css, js, images, etc.)
$staticExtensions = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'json', 'txt', 'md'];
$pathInfo = pathinfo($uri);
if (isset($pathInfo['extension']) && in_array(strtolower($pathInfo['extension']), $staticExtensions, true)) {
    $filePath = __DIR__ . $uri;
    if (is_file($filePath)) {
        return false; // Let PHP built-in server handle it
    }
}

// For HTML pages and root, serve index.html or the requested file
$htmlFile = __DIR__ . $uri;
if (is_file($htmlFile)) {
    return false; // Let PHP built-in server handle it
}

// Default to index.html for SPA-like behavior
$indexFile = __DIR__ . '/index.html';
if (is_file($indexFile)) {
    require $indexFile;
    return true;
}

return false;