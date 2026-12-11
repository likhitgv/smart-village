<?php
/**
 * POST /api/status.php — the maintenance team updates progress on a complaint
 * and uploads a photo of the finished work.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    fail('Use POST to update a complaint.', 405);
}

$user = require_role('team', 'panchayat');
$db   = $GLOBALS['db'];

$complaintId = (int) input('complaint_id', 0);
$status      = clean_string((string) input('status', ''), 20);
$note        = trim((string) input('note', ''));

$allowed = ['in_progress', 'resolved', 'rejected'];
if ($complaintId <= 0) {
    fail('Complaint id is required.', 400);
}
if (!in_array($status, $allowed, true)) {
    fail('Invalid status.', 422);
}

$stmt = $db->prepare(
    'SELECT c.*, t.name AS team_name FROM complaints c
     LEFT JOIN teams t ON t.id = c.assigned_team_id
     WHERE c.id = ?'
);
$stmt->execute([$complaintId]);
$complaint = $stmt->fetch();
if (!$complaint) {
    fail('That complaint does not exist.', 404);
}
if ($complaint['status'] === 'resolved') {
    fail('This complaint is already closed.', 409);
}

if ($user['role'] === 'team') {
    $belongs = (int) ($complaint['assigned_user_id'] ?? 0) === (int) $user['id']
        || $complaint['team_name'] === $user['team_name'];
    if (!$belongs) {
        fail('This complaint is assigned to another team.', 403);
    }
    if ($status === 'rejected') {
        fail('Only the panchayat can reject a complaint.', 403);
    }
}

$photo = save_uploaded_image('photo', 'work');

if ($status === 'resolved' && $note === '') {
    fail('Describe the work done before closing the complaint.', 422, ['fields' => ['note' => 'Add a short completion note.']]);
}
if ($status === 'resolved' && $photo === null) {
    fail('Attach a photo of the finished work before closing.', 422, ['fields' => ['photo' => 'Upload a completion photo.']]);
}

$sql = 'UPDATE complaints SET status = ?, resolution_note = ?';
$params = [$status, $status === 'resolved' ? $note : ($complaint['resolution_note'] ?: null)];
if ($photo) {
    $sql .= ', resolution_photo = ?';
    $params[] = $photo;
}
if ($status === 'resolved') {
    $sql .= ', resolved_at = ?';
    $params[] = date('Y-m-d H:i:s');
}
$sql .= ' WHERE id = ?';
$params[] = $complaintId;

$update = $db->prepare($sql);
$update->execute($params);

$upd = $db->prepare(
    'INSERT INTO complaint_updates (complaint_id, user_id, status, note, photo_path)
     VALUES (?, ?, ?, ?, ?)'
);
$upd->execute([$complaintId, $user['id'], $status, $note ?: null, $photo]);

ok(['message' => $status === 'resolved'
    ? 'Complaint closed. The resident has been notified.'
    : 'Status updated to ' . str_replace('_', ' ', $status) . '.']);
