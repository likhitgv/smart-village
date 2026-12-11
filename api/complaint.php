<?php
/** GET /api/complaint.php?id=… — one complaint with its full timeline. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$db = $GLOBALS['db'];
$user = require_user();

$id = (int) input('id', 0);
if ($id <= 0) {
    fail('Complaint id is required.', 400);
}

$stmt = $db->prepare(
    'SELECT c.*, u.name AS reporter_name, u.ward AS reporter_ward,
            t.name AS team_name, a.name AS assignee_name
     FROM complaints c
     JOIN users u ON u.id = c.user_id
     LEFT JOIN teams t ON t.id = c.assigned_team_id
     LEFT JOIN users a ON a.id = c.assigned_user_id
     WHERE c.id = ?'
);
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row) {
    fail('That complaint does not exist.', 404);
}

$isOwner = (int) $row['user_id'] === (int) $user['id'];
$isStaff = in_array($user['role'], ['panchayat', 'team'], true);
if (!$isOwner && !$isStaff) {
    fail('You cannot view this complaint.', 403);
}

$upd = $db->prepare(
    'SELECT cu.*, u.name AS user_name, u.role AS user_role
     FROM complaint_updates cu
     LEFT JOIN users u ON u.id = cu.user_id
     WHERE cu.complaint_id = ?
     ORDER BY cu.created_at ASC, cu.id ASC'
);
$upd->execute([$id]);

ok([
    'complaint' => complaint_payload($row),
    'timeline'  => array_map(static fn (array $u): array => [
        'id'         => (int) $u['id'],
        'status'     => $u['status'],
        'note'       => $u['note'],
        'photo_path' => $u['photo_path'],
        'created_at' => $u['created_at'],
        'user_name'  => $u['user_name'],
        'user_role'  => $u['user_role'],
    ], $upd->fetchAll()),
]);
