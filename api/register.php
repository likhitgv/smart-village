<?php
/** POST /api/register.php — create a villager account. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    fail('Use POST to register.', 405);
}

$name    = clean_string((string) input('name', ''), 100);
$email   = strtolower(clean_string((string) input('email', ''), 150));
$phone   = clean_string((string) input('phone', ''), 20);
$ward    = clean_string((string) input('ward', ''), 40);
$pass    = (string) input('password', '');
$confirm = (string) input('password_confirm', '');

$errors = [];
if ($name === '') {
    $errors['name'] = 'Enter your full name.';
}
if (!valid_email($email)) {
    $errors['email'] = 'Enter a valid email address.';
}
if (!valid_phone($phone)) {
    $errors['phone'] = 'Enter a valid 10-digit mobile number.';
}
if (strlen($pass) < 8) {
    $errors['password'] = 'Use at least 8 characters.';
}
if ($pass !== $confirm) {
    $errors['password_confirm'] = 'Both passwords must match.';
}
if ($errors) {
    fail('Please correct the highlighted fields.', 422, ['fields' => $errors]);
}

$db = $GLOBALS['db'];

$check = $db->prepare('SELECT id FROM users WHERE email = ?');
$check->execute([$email]);
if ($check->fetch()) {
    fail('An account already exists with this email.', 409, ['fields' => ['email' => 'This email is already registered.']]);
}

$stmt = $db->prepare(
    "INSERT INTO users (name, email, phone, password_hash, role, ward)
     VALUES (?, ?, ?, ?, 'villager', ?)"
);
$stmt->execute([$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), $ward ?: null]);

$_SESSION['user'] = [
    'id'        => db_last_insert_id($db, 'users'),
    'name'      => $name,
    'email'     => $email,
    'phone'     => $phone,
    'role'      => 'villager',
    'ward'      => $ward ?: null,
    'team_name' => null,
];

ok([
    'message' => 'Account created. Welcome to Smart Village.',
    'user'    => $_SESSION['user'],
]);
