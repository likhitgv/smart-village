<?php
/** GET /api/me.php — who am I, and what am I allowed to do. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_user();

ok([
    'user'  => $user,
    'teams' => $user && $user['role'] === 'panchayat'
        ? $GLOBALS['db']->query('SELECT id, name, speciality, lead_name, phone FROM teams WHERE active = 1 ORDER BY name')->fetchAll()
        : [],
]);
