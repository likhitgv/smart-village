<?php
/** GET /api/photo.php?name=... — serves uploaded complaint/repair photos stored in DB. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$name = (string) ($_GET['name'] ?? '');
if (!preg_match('/^[a-zA-Z0-9._-]+$/', $name)) {
    http_response_code(400);
    exit('Invalid image name.');
}

$stmt = $GLOBALS['db']->prepare('SELECT mime_type, data_base64 FROM uploaded_files WHERE name = ?');
$stmt->execute([$name]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('Photo not found.');
}

$bytes = base64_decode((string) $row['data_base64'], true);
if ($bytes === false) {
    http_response_code(500);
    exit('Corrupt image data.');
}

header('Content-Type: ' . $row['mime_type']);
header('Cache-Control: public, max-age=31536000, immutable');
header('Content-Length: ' . strlen($bytes));
echo $bytes;
