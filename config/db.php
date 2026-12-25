<?php
// config/db.php

require_once __DIR__ . '/env.php';
loadEnvFile();

// 1. Force PHP timezone unconditionally to Asia/Kolkata (IST, UTC+05:30)
date_default_timezone_set(envValue('APP_TIMEZONE', 'Asia/Kolkata') ?: 'Asia/Kolkata');

// Define database constants from environment
define('DB_HOST', envValue('DB_HOST', 'localhost'));
define('DB_USER', envValue('DB_USER', ''));
define('DB_PASS', envValue('DB_PASS', ''));
define('DB_NAME', envValue('DB_NAME', ''));

try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
        $pdoOptions[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
    }

    $conn = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        $pdoOptions
    );

    // 2. Force MySQL session timezone to IST (+05:30)
    try {
        $conn->exec("SET time_zone = '+05:30'");
    } catch (Throwable $tzEx) {
        error_log('Notice: MySQL session time_zone could not be set: ' . $tzEx->getMessage());
    }

    // 3. Automated migration check (auto-creates tables & seeds if DB is fresh)
    require_once dirname(__DIR__) . '/includes/db_migrator.php';
    ensureDatabaseMigrated($conn);
} catch (PDOException $exception) {
    if (defined('TEST_MODE') && TEST_MODE === true) {
        // In unit test runner mode, allow tests not requiring live DB connection to proceed
        $conn = null;
        return;
    }
    error_log('Database Connection Failed: ' . $exception->getMessage());
    http_response_code(500);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
    }
    die(json_encode([
        'status' => 'error',
        'message' => 'Database service is temporarily unavailable.'
    ]));
}
