<?php
/** Small helper library shared by the API endpoints. */

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ok(array $data = []): never
{
    json_response(['ok' => true] + $data);
}

function fail(string $message, int $status = 400, array $extra = []): never
{
    json_response(['ok' => false, 'error' => $message] + $extra, $status);
}

function log_error(string $message): void
{
    $line = sprintf("[%s] %s\n", date('c'), $message);
    @file_put_contents(__DIR__ . '/../storage/logs/app.log', $line, FILE_APPEND);
    if (getenv('VERCEL')) {
        error_log($message);
    }
}

function method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function request_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        $cached = [];
        return $cached;
    }
    $decoded = json_decode($raw, true);
    $cached = is_array($decoded) ? $decoded : [];
    return $cached;
}

function input(string $key, $default = null)
{
    if (array_key_exists($key, $_POST)) {
        return $_POST[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    $body = request_body();
    return array_key_exists($key, $body) ? $body[$key] : $default;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_user(): array
{
    $user = current_user();
    if (!$user) {
        fail('Please sign in to continue.', 401);
    }
    return $user;
}

function require_role(string ...$roles): array
{
    $user = require_user();
    if (!in_array($user['role'], $roles, true)) {
        fail('You do not have access to this action.', 403);
    }
    return $user;
}

function is_post(): bool
{
    return method() === 'POST';
}

function clean_string(?string $value, int $max = 255): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return mb_substr($value, 0, $max);
}

function valid_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^[6-9]\d{9}$/', preg_replace('/\s+/', '', $phone));
}

/**
 * Stores an uploaded image safely and returns its public path, or null.
 */
function save_uploaded_image(string $field, string $prefix): ?string
{
    if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        fail('The photo could not be uploaded. Try a smaller image.', 400);
    }
    if ($file['size'] > $GLOBALS['config']['app']['max_upload']) {
        fail('The photo is larger than 5 MB. Please compress it and try again.', 400);
    }

    $info = @getimagesize($file['tmp_name']);
    $allowed = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];
    if (!$info || !isset($allowed[$info[2]])) {
        fail('Only JPG, PNG or WEBP photos are accepted.', 400);
    }

    $name = sprintf('%s-%s.%s', $prefix, bin2hex(random_bytes(8)), $allowed[$info[2]]);

    if (db_driver() === 'pgsql' || getenv('VERCEL')) {
        $bytes = @file_get_contents($file['tmp_name']);
        if ($bytes === false) {
            fail('The photo could not be read. Please try again.', 500);
        }
        $stmt = $GLOBALS['db']->prepare(
            'INSERT INTO uploaded_files (name, mime_type, data_base64) VALUES (?, ?, ?)'
        );
        $stmt->execute([$name, image_type_to_mime_type($info[2]), base64_encode($bytes)]);
        return 'api/photo.php?name=' . $name;
    }

    $dir = $GLOBALS['config']['app']['upload_dir'];
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fail('Photo storage is unavailable. Please contact the panchayat office.', 500);
    }

    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        fail('The photo could not be saved. Please try again.', 500);
    }
    @chmod($dir . '/' . $name, 0644);

    return 'uploads/' . $name;
}

function ticket_code(PDO $db): string
{
    $year = date('Y');
    $stmt = $db->prepare('SELECT COUNT(*) FROM complaints WHERE ticket_code LIKE ?');
    $stmt->execute(["SV-$year-%"]);
    $next = (int) $stmt->fetchColumn() + 1;

    // Skip codes already taken (possible after deletions).
    do {
        $code = sprintf('SV-%s-%04d', $year, $next);
        $stmt = $db->prepare('SELECT COUNT(*) FROM complaints WHERE ticket_code = ?');
        $stmt->execute([$code]);
        $taken = (int) $stmt->fetchColumn();
        $next++;
    } while ($taken > 0);

    return $code;
}

function complaint_payload(array $row): array
{
    return [
        'id'             => (int) $row['id'],
        'ticket_code'    => $row['ticket_code'],
        'category'       => $row['category'],
        'title'          => $row['title'],
        'description'    => $row['description'],
        'location_text'  => $row['location_text'],
        'ward'           => $row['ward'],
        'latitude'       => $row['latitude'] !== null ? (float) $row['latitude'] : null,
        'longitude'      => $row['longitude'] !== null ? (float) $row['longitude'] : null,
        'photo_path'     => $row['photo_path'],
        'status'         => $row['status'],
        'priority'       => $row['priority'],
        'admin_note'     => $row['admin_note'],
        'resolution_note' => $row['resolution_note'],
        'resolution_photo' => $row['resolution_photo'],
        'sla_due_at'     => $row['sla_due_at'],
        'created_at'     => $row['created_at'],
        'assigned_at'    => $row['assigned_at'],
        'resolved_at'    => $row['resolved_at'],
        'reporter'       => $row['reporter_name'] ?? null,
        'reporter_ward'  => $row['reporter_ward'] ?? null,
        'team_name'      => $row['team_name'] ?? null,
        'assignee_name'  => $row['assignee_name'] ?? null,
    ];
}
