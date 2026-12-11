<?php
/**
 * Smart Village — application configuration.
 *
 * Copy this file to config.local.php on the target server and edit the
 * credentials there; never commit real passwords to version control.
 */

return [
    'db' => [
        'host'    => getenv('SV_DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('SV_DB_PORT') ?: '3307',
        'name'    => getenv('SV_DB_NAME') ?: 'smart_village',
        'user'    => getenv('SV_DB_USER') ?: 'smartvillage',
        'pass'    => getenv('SV_DB_PASS') !== false ? getenv('SV_DB_PASS') : 'smartvillage',
        'charset' => 'utf8mb4',
    ],

    'app' => [
        'name'        => 'Smart Village',
        'tagline'     => 'Digital Maintenance and Management System',
        'sla_hours'   => 48,      // resolution SLA in hours
        'upload_dir'  => __DIR__ . '/../public/uploads',
        'max_upload'  => 5 * 1024 * 1024, // 5 MB
    ],
];
