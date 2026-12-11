<?php
/**
 * Shared bootstrap: configuration, database connection, session, helpers.
 * Every API entry point includes this file first.
 */

declare(strict_types=1);

$configFile = __DIR__ . '/../config/config.php';
if (is_file(__DIR__ . '/../config/config.local.php')) {
    $configFile = __DIR__ . '/../config/config.local.php';
}
$config = require $configFile;

$GLOBALS['config'] = $config;

date_default_timezone_set('Asia/Kolkata');

// JSON endpoints must never emit PHP notices into the response body.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/helpers.php';

try {
    $db = new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['db']['host'],
            $config['db']['port'],
            $config['db']['name'],
            $config['db']['charset']
        ),
        $config['db']['user'],
        $config['db']['pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    log_error('DB connection failed: ' . $e->getMessage());
    json_response([
        'ok'    => false,
        'error' => 'Cannot reach the database. Please try again in a moment.',
    ], 500);
}

$GLOBALS['db'] = $db;
