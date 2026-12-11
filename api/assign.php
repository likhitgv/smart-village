<?php
/**
 * POST /api/assign.php — panchayat assigns a complaint to a maintenance team
 * and sets the priority.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    fail('Use POST to assign a complaint.', 405);
}

$user  = require_role('panchayat');
$db    = $GLOBALS['db'];

$complaintId = (int) input('complaint_id', 0);
$teamId      = (int) input('team_id', 0);
$priority    = clean_string((string) input('priority', 'medium'), 20);
$note        = clean_string((string) input('note', ''), 500);

$validPriority = ['low', 'medium', 'high', 'critical'];
if ($complaintId <= 0) {
    fail('Complaint id is required.', 400);
}
if (!in_array($priority, $validPriority, true)) {
    fail('Invalid priority.', 422);
}

$stmt = $db->prepare('SELECT * FROM complaints WHERE id = ?');
$stmt->execute([$complaintId]);
$complaint = $stmt->fetch();
if (!$complaint) {
    fail('That complaint does not exist.', 404);
}
if ($complaint['status'] === 'resolved') {
    fail('This complaint is already resolved.', 409);
}

$assigneeId = null;
if ($teamId > 0) {
    $teamStmt = $db->prepare('SELECT id, name FROM teams WHERE id = ? AND active = 1');
    $teamStmt->execute([$teamId]);
    $team = $teamStmt->fetch();
    if (!$team) {
        fail('Select a valid maintenance team.', 422);
    }
    $lead = $db->prepare('SELECT id FROM users WHERE team_name = ? AND role = "team" LIMIT 1');
    $lead->execute([$team['name']]);
    $leadRow = $lead->fetch();
    $assigneeId = $leadRow ? (int) $leadRow['id'] : null;
}

$status = $teamId > 0 ? 'assigned' : 'submitted';

$update = $db->prepare(
    'UPDATE complaints
     SET assigned_team_id = ?, assigned_user_id = ?, priority = ?, admin_note = ?,
         status = ?, assigned_at = ?, sla_due_at = ?
     WHERE id = ?'
);
$update->execute([
    $teamId > 0 ? $teamId : null,
    $assigneeId,
    $priority,
    $note ?: null,
    $status,
    date('Y-m-d H:i:s'),
    date('Y-m-d H:i:s', time() + 3600 * (int) $GLOBALS['config']['app']['sla_hours']),
    $complaintId,
]);

$upd = $db->prepare(
    'INSERT INTO complaint_updates (complaint_id, user_id, status, note) VALUES (?, ?, ?, ?)'
);
$upd->execute([
    $complaintId,
    $user['id'],
    $status,
    $note ?: 'Assigned by ' . $user['name'],
]);

ok(['message' => 'Complaint assigned and the team has been notified.']);
