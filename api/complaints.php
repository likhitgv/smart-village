<?php
/**
 * GET  /api/complaints.php — list complaints (filters: status, category, ward, q, scope)
 * POST /api/complaints.php — submit a new complaint with an optional photo
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$db = $GLOBALS['db'];
$user = require_user();

if (is_post()) {
    $category    = clean_string((string) input('category', ''), 30);
    $title       = clean_string((string) input('title', ''), 160);
    $description = trim((string) input('description', ''));
    $location    = clean_string((string) input('location_text', ''), 200);
    $ward        = clean_string((string) input('ward', '') ?: (string) $user['ward'], 40);
    $lat         = input('latitude');
    $lng         = input('longitude');

    $validCategories = ['roads', 'water', 'drainage', 'garbage', 'streetlight', 'other'];

    $errors = [];
    if (!in_array($category, $validCategories, true)) {
        $errors['category'] = 'Choose the type of problem.';
    }
    if ($title === '') {
        $errors['title'] = 'Give the problem a short title.';
    }
    if (mb_strlen($description) < 15) {
        $errors['description'] = 'Describe the problem in at least 15 characters.';
    }
    if ($location === '') {
        $errors['location_text'] = 'Add the location so the crew can find it.';
    }
    if ($ward === '') {
        $errors['ward'] = 'Choose the ward.';
    }
    if ($errors) {
        fail('Please correct the highlighted fields.', 422, ['fields' => $errors]);
    }

    $photo = save_uploaded_image('photo', 'complaint');
    $code  = ticket_code($db);

    $stmt = $db->prepare(
        "INSERT INTO complaints
            (ticket_code, user_id, category, title, description, location_text, ward,
             latitude, longitude, photo_path, status, priority, sla_due_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?)"
    );
    $priority = 'medium';
    $sla = date('Y-m-d H:i:s', time() + 3600 * (int) $GLOBALS['config']['app']['sla_hours']);
    $stmt->execute([
        $code,
        $user['id'],
        $category,
        $title,
        $description,
        $location,
        $ward,
        $lat !== null && $lat !== '' ? (float) $lat : null,
        $lng !== null && $lng !== '' ? (float) $lng : null,
        $photo,
        $priority,
        $sla,
    ]);

    $complaintId = db_last_insert_id($db, 'complaints');

    $upd = $db->prepare(
        "INSERT INTO complaint_updates (complaint_id, user_id, status, note)
         VALUES (?, ?, 'submitted', ?)"
    );
    $upd->execute([$complaintId, $user['id'], 'Complaint submitted by ' . $user['name']]);

    ok([
        'message'    => "Complaint submitted. Your ticket is $code.",
        'ticket_code' => $code,
        'id'         => $complaintId,
    ]);
}

// ---------------------------------------------------------------- list
$status   = clean_string((string) input('status', ''), 30);
$category = clean_string((string) input('category', ''), 30);
$ward     = clean_string((string) input('ward', ''), 40);
$scope    = clean_string((string) input('scope', ''), 20);
$q        = clean_string((string) input('q', ''), 80);

$sql = 'SELECT c.*, u.name AS reporter_name, u.ward AS reporter_ward,
               t.name AS team_name, a.name AS assignee_name
        FROM complaints c
        JOIN users u ON u.id = c.user_id
        LEFT JOIN teams t ON t.id = c.assigned_team_id
        LEFT JOIN users a ON a.id = c.assigned_user_id
        WHERE 1 = 1';
$params = [];

if ($user['role'] === 'villager' || $scope === 'mine') {
    $sql .= ' AND c.user_id = ?';
    $params[] = $user['id'];
}
if ($user['role'] === 'team') {
    $sql .= ' AND (c.assigned_user_id = ? OR c.assigned_team_id IN (SELECT id FROM teams WHERE name = ?))';
    $params[] = $user['id'];
    $params[] = $user['team_name'];
}
if ($status !== '' && $status !== 'all') {
    $sql .= ' AND c.status = ?';
    $params[] = $status;
}
if ($category !== '' && $category !== 'all') {
    $sql .= ' AND c.category = ?';
    $params[] = $category;
}
if ($ward !== '' && $ward !== 'all') {
    $sql .= ' AND c.ward = ?';
    $params[] = $ward;
}
if ($q !== '') {
    $sql .= ' AND (LOWER(c.ticket_code) LIKE LOWER(?) OR LOWER(c.title) LIKE LOWER(?) OR LOWER(c.location_text) LIKE LOWER(?))';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$sql .= " ORDER BY CASE c.status
            WHEN 'submitted' THEN 1
            WHEN 'assigned' THEN 2
            WHEN 'in_progress' THEN 3
            WHEN 'rejected' THEN 4
            WHEN 'resolved' THEN 5
            ELSE 6
          END, c.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

ok([
    'complaints' => array_map('complaint_payload', $rows),
    'total'      => count($rows),
]);
