<?php
/**
 * POST /api/feedback.php — resident rates the resolution and leaves a comment.
 * Also used to collect feedback during the field visit awareness sessions.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    fail('Use POST to send feedback.', 405);
}

$user        = current_user();
$db          = $GLOBALS['db'];
$complaintId = (int) input('complaint_id', 0);
$rating      = (int) input('rating', 0);
$comment     = trim((string) input('comment', ''));
$source      = clean_string((string) input('source', 'app'), 20);

if ($rating < 1 || $rating > 5) {
    fail('Choose a rating between 1 and 5.', 422, ['fields' => ['rating' => 'Choose a rating.']]);
}
if (!in_array($source, ['app', 'field_visit', 'kiosk'], true)) {
    $source = 'app';
}

// Only the in-app rating needs a signed-in resident. Feedback collected during
// the village awareness sessions may be given by a walk-in visitor.
if (!$user && $source !== 'field_visit') {
    fail('Please sign in to send feedback.', 401);
}

if ($complaintId > 0) {
    $stmt = $db->prepare('SELECT user_id, status FROM complaints WHERE id = ?');
    $stmt->execute([$complaintId]);
    $complaint = $stmt->fetch();
    if (!$complaint) {
        fail('That complaint does not exist.', 404);
    }
    if ($user && (int) $complaint['user_id'] !== (int) $user['id'] && $user['role'] === 'villager') {
        fail('You can only rate your own complaints.', 403);
    }
}

$insert = $db->prepare(
    'INSERT INTO feedback (user_id, complaint_id, rating, comment, source) VALUES (?, ?, ?, ?, ?)'
);
$insert->execute([$user ? (int) $user['id'] : null, $complaintId > 0 ? $complaintId : null, $rating, $comment ?: null, $source]);

ok(['message' => 'Thank you — your feedback has been recorded.']);
