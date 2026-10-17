<?php

const DB_HOST = 'localhost';
const DB_NAME = 'gym_tracker';    
const DB_USER = 'root';
const DB_PASS = 'root';         

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors throw exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows use column names as keys
            ]
        );
    }
    return $pdo;
}