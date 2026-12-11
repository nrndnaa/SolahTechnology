<?php
// XAMPP defaults. Change if your MySQL setup differs.
const DB_HOST = "127.0.0.1";
const DB_NAME = "solahtech";
const DB_USER = "root";
const DB_PASS = "";
// URL path of this project in the browser, e.g. http://localhost/SolahTechnology
const BASE = "/SolahTechnology/";

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $ex) {
    die("Database connection failed. Import database/solahtech.sql first.");
}
