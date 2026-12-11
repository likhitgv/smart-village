<?php
/** GET /api/stats.php — dashboard figures for the panchayat and the public home page. */

declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$db   = $GLOBALS['db'];
$user = current_user();

$counts = [];
foreach ($db->query('SELECT status, COUNT(*) AS n FROM complaints GROUP BY status') as $row) {
    $counts[$row['status']] = (int) $row['n'];
}

$byCategory = $db->query(
    'SELECT category, COUNT(*) AS n FROM complaints GROUP BY category ORDER BY n DESC'
)->fetchAll();

$byWard = $db->query(
    'SELECT ward, COUNT(*) AS n FROM complaints GROUP BY ward ORDER BY ward'
)->fetchAll();

$isPg = db_driver() === 'pgsql';

$monthlySql = $isPg
    ? "SELECT TO_CHAR(created_at, 'YYYY-MM') AS month, COUNT(*) AS opened
       FROM complaints WHERE created_at >= CURRENT_DATE - INTERVAL '5 months'
       GROUP BY month ORDER BY month"
    : "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS opened
       FROM complaints WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
       GROUP BY month ORDER BY month";
$monthly = $db->query($monthlySql)->fetchAll();

$resolvedMonthlySql = $isPg
    ? "SELECT TO_CHAR(resolved_at, 'YYYY-MM') AS month, COUNT(*) AS resolved
       FROM complaints WHERE resolved_at >= CURRENT_DATE - INTERVAL '5 months'
       GROUP BY month ORDER BY month"
    : "SELECT DATE_FORMAT(resolved_at, '%Y-%m') AS month, COUNT(*) AS resolved
       FROM complaints WHERE resolved_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
       GROUP BY month ORDER BY month";
$resolvedMonthly = $db->query($resolvedMonthlySql)->fetchAll();

$resolvedCount = $counts['resolved'] ?? 0;
$totalCount    = array_sum($counts);

$slaMet = (int) $db->query(
    "SELECT COUNT(*) FROM complaints
     WHERE status = 'resolved' AND resolved_at <= sla_due_at"
)->fetchColumn();

$slaBreached = (int) $db->query(
    "SELECT COUNT(*) FROM complaints
     WHERE status = 'resolved' AND resolved_at > sla_due_at"
)->fetchColumn();

$avgSql = $isPg
    ? 'SELECT AVG(EXTRACT(EPOCH FROM (resolved_at - created_at)) / 60.0) FROM complaints WHERE resolved_at IS NOT NULL'
    : 'SELECT AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) FROM complaints WHERE resolved_at IS NOT NULL';
$avgHours = $db->query($avgSql)->fetchColumn();
$avgHours = $avgHours !== null ? round(((float) $avgHours) / 60, 1) : 0;

$rating = $db->query('SELECT AVG(rating) AS avg_rating, COUNT(*) AS n FROM feedback')->fetch();
$feedbackCount = (int) $rating['n'];
$avgRating = $rating['avg_rating'] !== null ? round((float) $rating['avg_rating'], 1) : 0;

$teams = $db->query(
    "SELECT t.id, t.name, t.speciality, t.lead_name, t.phone,
            COUNT(c.id) AS assigned,
            SUM(CASE WHEN c.status = 'resolved' THEN 1 ELSE 0 END) AS resolved
     FROM teams t
     LEFT JOIN complaints c ON c.assigned_team_id = t.id
     WHERE t.active = 1
     GROUP BY t.id, t.name, t.speciality, t.lead_name, t.phone
     ORDER BY t.name"
)->fetchAll();

ok([
    'stats' => [
        'total'          => $totalCount,
        'submitted'      => $counts['submitted'] ?? 0,
        'assigned'       => $counts['assigned'] ?? 0,
        'in_progress'    => $counts['in_progress'] ?? 0,
        'resolved'       => $resolvedCount,
        'rejected'       => $counts['rejected'] ?? 0,
        'open_total'     => $totalCount - $resolvedCount - ($counts['rejected'] ?? 0),
        'resolution_rate' => $totalCount > 0 ? round($resolvedCount / $totalCount * 100) : 0,
        'sla_met'        => $slaMet,
        'sla_breached'   => $slaBreached,
        'avg_hours'      => $avgHours,
        'avg_rating'     => $avgRating,
        'feedback_count' => $feedbackCount,
    ],
    'by_category' => array_map(static fn ($r) => [
        'category' => $r['category'],
        'count'    => (int) $r['n'],
    ], $byCategory),
    'by_ward' => array_map(static fn ($r) => [
        'ward'  => $r['ward'],
        'count' => (int) $r['n'],
    ], $byWard),
    'monthly' => array_map(static fn ($r) => [
        'month' => $r['month'],
        'opened' => (int) $r['opened'],
        'resolved' => 0,
    ], $monthly),
    'resolved_monthly' => array_map(static fn ($r) => [
        'month' => $r['month'],
        'resolved' => (int) $r['resolved'],
    ], $resolvedMonthly),
    'teams' => array_map(static fn ($r) => [
        'id'         => (int) $r['id'],
        'name'       => $r['name'],
        'speciality' => $r['speciality'],
        'lead_name'  => $r['lead_name'],
        'phone'      => $r['phone'],
        'assigned'   => (int) $r['assigned'],
        'resolved'   => (int) $r['resolved'],
    ], $teams),
    'recent' => $user && in_array($user['role'], ['panchayat', 'team'], true)
        ? array_map('complaint_payload', $db->query(
            'SELECT c.*, u.name AS reporter_name, u.ward AS reporter_ward, t.name AS team_name, a.name AS assignee_name
             FROM complaints c
             JOIN users u ON u.id = c.user_id
             LEFT JOIN teams t ON t.id = c.assigned_team_id
             LEFT JOIN users a ON a.id = c.assigned_user_id
             ORDER BY c.created_at DESC LIMIT 5'
        )->fetchAll())
        : [],
]);
