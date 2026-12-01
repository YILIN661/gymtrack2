<?php

require_once __DIR__ . '/env.php';

// Login details come from the .env file (outside the web root), never from this code
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'gym_tracker'));
define('DB_USER', env_required('DB_USER'));
define('DB_PASS', env_required('DB_PASS'));


mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$db = new mysqli("p:" . DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset("utf8mb4");