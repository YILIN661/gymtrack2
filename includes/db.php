<?php

const DB_HOST = 'localhost';
const DB_NAME = 'gym_tracker';
const DB_USER = 'root';
const DB_PASS = 'root';


mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$db = new mysqli("p:" . DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset("utf8mb4");