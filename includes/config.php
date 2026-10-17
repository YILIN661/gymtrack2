<?php

date_default_timezone_set('Asia/Manila');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

const DEBUG     = true;     
const MEMBER_ID = 1;        

require_once __DIR__ . '/db.php';   


function json_response(bool $ok, string $message, $data = null, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => $ok, 'message' => $message, 'data' => $data]);
    exit;
}


function json_input(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}


function clean_str($value): string
{
    return is_string($value) ? trim($value) : '';
}


function today_ph(): string
{
    return date('Y-m-d');
}

set_exception_handler(function (Throwable $e) {
    error_log($e);
    json_response(false, 'Server error.', DEBUG ? ['error' => $e->getMessage()] : null, 500);
});