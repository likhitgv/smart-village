<?php
/** POST /api/login.php — email + password sign in for all roles. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    fail('Use POST to sign in.', 405);
}

$email = strtolower(clean_string((string) input('email', ''), 150));
$pass  = (string) input('password', '');

if ($email === '' || $pass === '') {
    fail('Enter your email and password.', 422);
}

$stmt = $GLOBALS['db']->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($pass, $user['password_hash'])) {
    fail('Email or password is incorrect.', 401);
}

if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
    $rehash = $GLOBALS['db']->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $rehash->execute([password_hash($pass, PASSWORD_DEFAULT), $user['id']]);
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id'        => (int) $user['id'],
    'name'      => $user['name'],
    'email'     => $user['email'],
    'phone'     => $user['phone'],
    'role'      => $user['role'],
    'ward'      => $user['ward'],
    'team_name' => $user['team_name'],
];

ok([
    'message' => 'Signed in successfully.',
    'user'    => $_SESSION['user'],
]);
