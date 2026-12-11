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

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db_compat.php';

try {
    $db = db_connect($config);
} catch (PDOException $e) {
    log_error('DB connection failed: ' . $e->getMessage());
    json_response([
        'ok'    => false,
        'error' => 'Cannot reach the database. Please try again in a moment.',
    ], 500);
}

$GLOBALS['db'] = $db;

if (session_status() === PHP_SESSION_NONE) {
    if (db_driver() === 'pgsql' || getenv('VERCEL')) {
        session_set_save_handler(new DbSessionHandler($db), true);
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
