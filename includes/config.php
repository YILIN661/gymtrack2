<?php


date_default_timezone_set('Asia/Manila');


define('DB_HOST', 'localhost');
define('DB_NAME', 'gym_tracker');
define('DB_USER', 'root');
define('DB_PASS', 'root');


define('APP_DEBUG', true);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
