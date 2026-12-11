<?php
/**
 * Seeds the database with demo users, teams and realistic complaints.
 * Usage: php scripts/seed.php
 */

declare(strict_types=1);

$configFile = __DIR__ . '/../config/config.php';
if (is_file(__DIR__ . '/../config/config.local.php')) {
    $configFile = __DIR__ . '/../config/config.local.php';
}
$config = require $configFile;

$db = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $config['db']['host'], $config['db']['port'], $config['db']['name'], $config['db']['charset']),
    $config['db']['user'],
    $config['db']['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$hash = password_hash('village@123', PASSWORD_DEFAULT);

/**
 * Demo data is anchored to "today" so the SLA, monthly-chart and
 * "resolved this month" panels stay meaningful whenever the demo is run.
 * Each seeded complaint is placed a number of days back and, when resolved,
 * a number of hours after it was reported.
 */
function rel(int $daysAgo, string $time = '09:00:00'): string
{
    $today = new DateTimeImmutable('today');
    $day = $today->modify(sprintf('-%d days', $daysAgo));
    [$h, $i, $s] = array_pad(explode(':', $time), 3, '0');
    return $day->setTime((int) $h, (int) $i, (int) $s)->format('Y-m-d H:i:s');
}

function ticket(string $code): string
{
    return preg_replace('/^SV-\d{4}-/', 'SV-' . date('Y') . '-', $code);
}

/**
 * Draws a polished illustrated card for a complaint photo, so the demo shows
 * real before/after imagery without shipping binary fixtures.
 * The scene is drawn from primitives: a soft gradient sky, a receding road,
 * simple buildings and a large category glyph.
 */
function draw_photo(string $title, string $subtitle, string $kind, bool $resolved = false): string
{
    if (!function_exists('imagecreatetruecolor')) {
        return '';
    }

    $width = 960;
    $height = 600;
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, true);

    $palette = [
        'roads'       => [0x8E, 0x99, 0xA6],
        'water'       => [0x3F, 0x93, 0xBF],
        'drainage'    => [0x5F, 0x8A, 0x7C],
        'garbage'     => [0x77, 0x8B, 0x62],
        'streetlight' => [0xC9, 0x9B, 0x45],
        'other'       => [0x84, 0x7C, 0x9B],
    ];
    [$r, $g, $b] = $palette[$kind] ?? $palette['other'];

    $horizon = (int) ($height * 0.52);

    // --- sky: vertical gradient -------------------------------------------
    for ($y = 0; $y < $horizon; $y++) {
        $t = $y / max(1, $horizon);
        $line = imagecolorallocate(
            $image,
            (int) (232 - 40 * $t),
            (int) (238 - 44 * $t),
            (int) (244 - 40 * $t)
        );
        imageline($image, 0, $y, $width, $y, $line);
    }

    // --- ground -----------------------------------------------------------
    for ($y = $horizon; $y < $height; $y++) {
        $t = ($y - $horizon) / max(1, $height - $horizon);
        $line = imagecolorallocate(
            $image,
            (int) ($r * (0.72 + 0.22 * $t)),
            (int) ($g * (0.72 + 0.22 * $t)),
            (int) ($b * (0.74 + 0.20 * $t))
        );
        imageline($image, 0, $y, $width, $y, $line);
    }

    // --- distant tree line ------------------------------------------------
    $haze = imagecolorallocate($image, (int) ($r * 0.80), (int) ($g * 0.82), (int) ($b * 0.84));
    for ($x = -20; $x < $width + 20; $x += 26) {
        $treeH = 26 + (($x * 7) % 22);
        imagefilledellipse($image, $x, (int) ($horizon - $treeH / 3), 34, $treeH, $haze);
    }

    // --- houses -----------------------------------------------------------
    $wall = imagecolorallocate($image, (int) ($r * 0.92), (int) ($g * 0.92), (int) ($b * 0.94));
    $roof = imagecolorallocate($image, (int) ($r * 0.62), (int) ($g * 0.62), (int) ($b * 0.68));
    $window = imagecolorallocate($image, (int) ($r * 0.55), (int) ($g * 0.58), (int) ($b * 0.62));
    $houses = [[90, 150, 190], [300, 120, 150], [640, 138, 175], [790, 112, 140]];
    foreach ($houses as [$hx, $hw, $hh]) {
        $base = $horizon - 6;
        imagefilledrectangle($image, $hx, $base - $hh, $hx + $hw, $base, $wall);
        imagefilledpolygon($image, [
            $hx - 12, $base - $hh,
            $hx + $hw + 12, $base - $hh,
            $hx + intdiv($hw, 2), $base - $hh - 46,
        ], $roof);
        imagefilledrectangle($image, $hx + 26, $base - $hh + 34, $hx + 64, $base - $hh + 70, $window);
        imagefilledrectangle($image, $hx + 84, $base - $hh + 34, $hx + 122, $base - $hh + 70, $window);
        imagefilledrectangle($image, $hx + intdiv($hw, 2) - 18, $base - 58, $hx + intdiv($hw, 2) + 18, $base, $roof);
    }

    // --- road receding to the horizon -------------------------------------
    $road = imagecolorallocate($image, 0x55, 0x5B, 0x63);
    $roadLight = imagecolorallocate($image, 0x64, 0x6B, 0x74);
    $points = [
        (int) ($width * 0.42), $horizon - 4,
        (int) ($width * 0.58), $horizon - 4,
        (int) ($width * 0.92), $height,
        (int) ($width * 0.08), $height,
    ];
    imagefilledpolygon($image, $points, $road);

    // centre line dashes, widening with perspective
    for ($i = 0; $i < 7; $i++) {
        $t1 = $i / 7;
        $t2 = ($i + 0.45) / 7;
        $y1 = (int) ($horizon + ($height - $horizon) * $t1 * $t1);
        $y2 = (int) ($horizon + ($height - $horizon) * $t2 * $t2);
        $w1 = (int) (3 + 12 * $t1);
        $w2 = (int) (3 + 12 * $t2);
        $cx = (int) ($width / 2);
        $mark = imagecolorallocate($image, 0xE8, 0xE2, 0xC8);
        imagefilledpolygon($image, [
            $cx - $w1, $y1, $cx + $w1, $y1,
            $cx + $w2, $y2, $cx - $w2, $y2,
        ], $mark);
    }

    // --- category glyph ---------------------------------------------------
    $cx = (int) ($width * 0.5);
    $cy = (int) ($height * 0.70);
    $glyph = $resolved
        ? imagecolorallocate($image, 0x2E, 0xA0, 0x60)
        : imagecolorallocate($image, 0xD2, 0x7A, 0x2A);
    $glyphDark = imagecolorallocate($image, (int) ($r * 0.45), (int) ($g * 0.45), (int) ($b * 0.5));
    $glyphLight = imagecolorallocate($image, 0xF4, 0xF7, 0xFA);

    if ($kind === 'water') {
        // a leaking pipe with falling drops
        imagefilledrectangle($image, $cx - 150, $cy - 16, $cx + 60, $cy + 16, $glyphDark);
        imagefilledellipse($image, $cx - 150, $cy, 34, 34, $glyphDark);
        for ($i = 0; $i < 4; $i++) {
            imagefilledellipse($image, $cx + 78 + $i * 24, $cy + 26 + ($i % 2) * 18, 15, 20, $glyph);
        }
    } elseif ($kind === 'roads') {
        // a pothole in the road surface
        imagefilledellipse($image, $cx, $cy, 230, 96, $glyph);
        imagefilledellipse($image, $cx, $cy + 6, 150, 58, $glyphDark);
        imagefilledellipse($image, $cx - 18, $cy + 12, 70, 26, $glyphDark);
    } elseif ($kind === 'garbage') {
        // a waste bin with a lid
        imagefilledrectangle($image, $cx - 62, $cy - 44, $cx + 62, $cy + 52, $glyph);
        imagefilledrectangle($image, $cx - 78, $cy - 62, $cx + 78, $cy - 40, $glyphDark);
        imagefilledrectangle($image, $cx - 22, $cy - 84, $cx + 22, $cy - 62, $glyphDark);
        for ($i = 0; $i < 3; $i++) {
            imagefilledrectangle($image, $cx - 40 + $i * 34, $cy - 20, $cx - 28 + $i * 34, $cy + 34, $glyphDark);
        }
    } elseif ($kind === 'streetlight') {
        // a street light pole and lamp head
        imagefilledrectangle($image, $cx - 11, $cy - 96, $cx + 11, $cy + 56, $glyphDark);
        imagefilledrectangle($image, $cx - 11, $cy - 96, $cx + 74, $cy - 84, $glyphDark);
        imagefilledellipse($image, $cx + 74, $cy - 78, 52, 40, $glyph);
        for ($i = 0; $i < 5; $i++) {
            imagefilledellipse($image, $cx + 74 + ($i - 2) * 12, $cy - 44 + abs($i - 2) * 6, 12, 12, $glyph);
        }
    } elseif ($kind === 'drainage') {
        // a drain grate with blocked water above it
        imagefilledrectangle($image, $cx - 110, $cy + 6, $cx + 110, $cy + 54, $glyphDark);
        for ($i = 0; $i < 5; $i++) {
            imagefilledrectangle($image, $cx - 96 + $i * 40, $cy + 12, $cx - 84 + $i * 40, $cy + 48, $glyphLight);
        }
        imagefilledellipse($image, $cx, $cy - 22, 190, 66, $glyph);
        imagefilledellipse($image, $cx + 30, $cy - 30, 110, 40, $glyphDark);
    } else {
        // an overflowing water tank
        imagefilledrectangle($image, $cx - 92, $cy - 60, $cx + 92, $cy + 48, $glyph);
        imagefilledrectangle($image, $cx - 108, $cy - 78, $cx + 108, $cy - 56, $glyphDark);
        for ($i = 0; $i < 4; $i++) {
            imagefilledellipse($image, $cx - 66 + $i * 44, $cy - 92 - ($i % 2) * 12, 20, 24, $glyph);
        }
    }

    if ($resolved) {
        // a check mark over the repaired scene
        imagesetthickness($image, 14);
        $check = imagecolorallocate($image, 0x2E, 0xA0, 0x60);
        imagearc($image, $cx, $cy - 40, 150, 150, 200, 340, $check);
        imageline($image, $cx - 34, $cy - 6, $cx - 8, $cy + 22, $check);
        imageline($image, $cx - 8, $cy + 22, $cx + 40, $cy - 46, $check);
        imagesetthickness($image, 1);
    }

    // --- overlay: top banner and bottom caption ----------------------------
    $banner = imagecolorallocate($image, 0x1B, 0x22, 0x2C);
    imagefilledrectangle($image, 0, 0, $width, 96, $banner);
    $label = $resolved ? 'AFTER REPAIR' : 'REPORTED BY VILLAGER';
    $labelColor = $resolved
        ? imagecolorallocate($image, 0x6E, 0xE7, 0xA8)
        : imagecolorallocate($image, 0xF5, 0xC1, 0x7A);
    imagestring($image, 5, 28, 18, $label, $labelColor);
    imagestring($image, 4, 28, 48, substr($title, 0, 52), imagecolorallocate($image, 0xF2, 0xF4, 0xF7));

    $caption = imagecolorallocate($image, 0x1B, 0x22, 0x2C);
    imagefilledrectangle($image, 0, $height - 46, $width, $height, $caption);
    imagestring($image, 3, 28, $height - 34, substr($subtitle, 0, 92), imagecolorallocate($image, 0xD8, 0xDE, 0xE6));

    // --- soft vignette ----------------------------------------------------
    for ($i = 0; $i < 60; $i++) {
        $shade = imagecolorallocatealpha($image, 0, 0, 0, 118);
        imagerectangle($image, $i, $i, $width - 1 - $i, $height - 1 - $i, $shade);
    }

    $dir = $GLOBALS['config']['app']['upload_dir'];
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = sprintf('seed-%s-%s.jpg', $kind, bin2hex(random_bytes(4)));
    $path = $dir . '/' . $name;
    imagejpeg($image, $path, 86);
    imagedestroy($image);

    return 'uploads/' . $name;
}

echo PHP_EOL . "Done. Demo accounts are listed in public/login.html" . PHP_EOL;
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['feedback', 'complaint_updates', 'complaints', 'teams', 'users'] as $table) {
    $db->exec("TRUNCATE TABLE $table");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

// Remove photos from previous seeds so the uploads folder does not grow.
$uploadDir = $config['app']['upload_dir'];
if (is_dir($uploadDir)) {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        foreach (glob($uploadDir . '/*.' . $ext) ?: [] as $old) {
            @unlink($old);
        }
    }
}

$users = [
    ['Sunita Devi', 'villager@example.com', '9876500001', 'villager', 'Ward 1', null],
    ['Ramesh Patel', 'ramesh@example.com', '9876500002', 'villager', 'Ward 4', null],
    ['Anita Sharma', 'anita@example.com', '9876500003', 'villager', 'Ward 2', null],
    ['Priya Nair', 'priya@example.com', '9876500004', 'villager', 'Ward 6', null],
    ['Suresh Verma', 'panchayat@example.com', '9876500005', 'panchayat', 'Ward 1', null],
    ['Mohan Lal', 'team@example.com', '9876500006', 'team', 'Ward 3', 'Jal Shakti Crew'],
    ['Prakash Yadav', 'road.crew@example.com', '9876500007', 'team', 'Ward 5', 'Road Maintenance Unit'],
    ['Kavita Rao', 'sanitation@example.com', '9876500008', 'team', 'Ward 2', 'Sanitation Crew'],
    ['Suresh Verma (Lighting)', 'lighting@example.com', '9876500009', 'team', 'Ward 4', 'Gram Lighting Team'],
];

$stmt = $db->prepare(
    'INSERT INTO users (name, email, phone, password_hash, role, ward, team_name) VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$ids = [];
foreach ($users as [$name, $email, $phone, $role, $ward, $team]) {
    $stmt->execute([$name, $email, $phone, $hash, $role, $ward, $team]);
    $ids[$email] = (int) $db->lastInsertId();
}
echo "  users: " . count($users) . "\n";

$teams = [
    ['Jal Shakti Crew', 'Water supply & handpumps', 'Mohan Lal', '9876500011'],
    ['Road Maintenance Unit', 'Roads, potholes & drainage', 'Prakash Yadav', '9876500012'],
    ['Gram Lighting Team', 'Streetlights & power', 'Suresh Verma', '9876500013'],
    ['Sanitation Crew', 'Garbage & waste', 'Kavita Rao', '9876500014'],
];
$stmt = $db->prepare('INSERT INTO teams (name, speciality, lead_name, phone) VALUES (?, ?, ?, ?)');
$teamIds = [];
foreach ($teams as [$name, $spec, $lead, $phone]) {
    $stmt->execute([$name, $spec, $lead, $phone]);
    $teamIds[$name] = (int) $db->lastInsertId();
}
echo "  teams: " . count($teams) . "\n";

$complaints = [
    // ticket_code, reporter email, category, title, description, location, ward,
    // lat, lng, status, priority, team, resolution note, days ago, time reported,
    // hours taken to resolve (null when still open)
    ['SV-2025-0001', 'villager@example.com', 'water', 'Handpump near the temple is leaking',
        'The handpump has been leaking for four days and the handle is loose. There is no water in the second tube, so people are queuing from early morning.',
        'Near the temple gate, Main Road', 'Ward 1', 12.9712, 77.5946, 'resolved', 'critical',
        'Jal Shakti Crew', 'Replaced the pipe joint and the handle spindle, tested the line for an hour. Water is flowing normally now.',
        132, '08:12:00', 7],
    ['SV-2025-0002', 'ramesh@example.com', 'roads', 'Potholes on the bypass road',
        'Three deep potholes have formed after the last rain. Two-wheelers are swerving into the oncoming lane and there was a near miss this morning.',
        'Bypass road, near the rice mill', 'Ward 4', 12.9801, 77.6012, 'in_progress', 'high',
        'Road Maintenance Unit', 'Machine is being arranged for the patch work.',
        98, '09:05:00', null],
    ['SV-2025-0003', 'anita@example.com', 'garbage', 'Garbage not collected for three days',
        'The collection van has not come to our lane for three days. Waste is piled up at the corner and dogs scatter it across the road.',
        'Lane 3, behind the community hall', 'Ward 2', 12.9655, 77.5881, 'assigned', 'high',
        'Sanitation Crew', 'Extra vehicle sent for this lane. Daily schedule being revised.',
        76, '07:30:00', null],
    ['SV-2025-0004', 'priya@example.com', 'streetlight', 'Streetlight dead at the bus stop',
        'The only streetlight at the bus stop has not worked for two weeks. School children wait for the bus in the dark.',
        'Bus stop, main road junction', 'Ward 6', 12.9903, 77.6102, 'submitted', 'high',
        null, null, 61, '19:20:00', null],
    ['SV-2025-0005', 'villager@example.com', 'drainage', 'Drain blocked, waterlogging near the school',
        'The drain in front of the school is completely blocked with silt and plastic. Half the road is under water whenever it rains.',
        'Government school gate, Ward 2', 'Ward 2', 12.9661, 77.5890, 'resolved', 'high',
        'Road Maintenance Unit', 'Drain desilted and the silt trap was cleared. Six monthly cleaning rounds have been added.',
        114, '10:00:00', 30],
    ['SV-2025-0006', 'ramesh@example.com', 'water', 'Water pipeline leaking beside the field',
        'A continuous leak is running beside the farm field. Half the field is flooded and the pathway to the farm is unusable.',
        'Field 14, ward boundary', 'Ward 4', 12.9822, 77.6044, 'assigned', 'medium',
        'Jal Shakti Crew', 'Leak located. Repair scheduled.',
        47, '11:45:00', null],
    ['SV-2025-0007', 'anita@example.com', 'garbage', 'Open dumping near the pond',
        'People are dumping construction waste near the pond. It is spreading into the water and the smell has become unbearable.',
        'Pankheda pond, south side', 'Ward 2', 12.9601, 77.5820, 'in_progress', 'medium',
        'Sanitation Crew', 'Waste cleared, notice board installed.',
        33, '08:15:00', null],
    ['SV-2025-0008', 'priya@example.com', 'roads', 'Broken road edge at the culvert',
        'The edge of the road has collapsed at the culvert and the hole is getting bigger with every passing truck.',
        'Culvert, ward 6 link road', 'Ward 6', 12.9888, 77.6088, 'resolved', 'medium',
        'Road Maintenance Unit', 'Culvert wall rebuilt in brick and the edge was restored.',
        90, '09:00:00', 30],
    ['SV-2025-0009', 'villager@example.com', 'streetlight', 'Transformer making a loud noise',
        'The transformer near the rice mill road hums loudly and sparks at night. People are afraid to walk past after dark.',
        'Rice mill road, Ward 4', 'Ward 4', 12.9833, 77.6055, 'submitted', 'critical',
        null, null, 4, '08:05:00', null],
    ['SV-2025-0010', 'ramesh@example.com', 'other', 'Drinking water tank overflows without tap',
        'The overhead tank overflows every day but there is no tap for people to fill bottles. The younger men climb the ladder.',
        'Water tank, ward 4 centre', 'Ward 4', 12.9811, 77.6031, 'resolved', 'low',
        'Jal Shakti Crew', 'Two new taps fitted at knee height and a ladder was removed.',
        68, '10:30:00', 25],
];


$stmt = $db->prepare(
    'INSERT INTO complaints
      (ticket_code, user_id, category, title, description, location_text, ward, latitude, longitude,
       photo_path, status, priority, assigned_team_id, assigned_user_id, resolution_note, resolution_photo,
       created_at, assigned_at, resolved_at, sla_due_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$complaintIds = [];
foreach ($complaints as $row) {
    [$code, $email, $category, $title, $description, $location, $ward, $lat, $lng,
     $status, $priority, $teamName, $resolution, $daysAgo, $time, $hoursToResolve] = $row;

    $createdAt = rel($daysAgo, $time);
    $resolvedAt = $hoursToResolve !== null
        ? date('Y-m-d H:i:s', strtotime($createdAt) + $hoursToResolve * 3600)
        : null;

    $teamId = $teamName ? $teamIds[$teamName] : null;
    $assigneeId = null;
    if ($teamName) {
        $lead = $db->prepare('SELECT id FROM users WHERE team_name = ? AND role = "team" LIMIT 1');
        $lead->execute([$teamName]);
        $found = $lead->fetch();
        $assigneeId = $found ? (int) $found['id'] : null;
    }
    $assignedAt = $teamName ? $createdAt : null;
    $sla = date('Y-m-d H:i:s', strtotime($createdAt) + 48 * 3600);

    $photo = draw_photo($title, $location, $category, false);
    $resolutionPhoto = $status === 'resolved'
        ? draw_photo($title, 'Work completed by ' . ($teamName ?: 'the maintenance crew'), $category, true)
        : null;

    $stmt->execute([
        ticket($code), $ids[$email], $category, $title, $description, $location, $ward, $lat, $lng,
        $photo, $status, $priority, $teamId, $assigneeId, $resolution, $resolutionPhoto,
        $createdAt, $assignedAt, $resolvedAt, $sla,
    ]);
    $complaintIds[] = (int) $db->lastInsertId();
}
echo "  complaints: " . count($complaints) . "\n";

$upd = $db->prepare(
    'INSERT INTO complaint_updates (complaint_id, user_id, status, note, photo_path, created_at) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($complaints as $i => $row) {
    [$code, $email, $category, $title, , , , , , $status, , $teamName, $resolution, $daysAgo, $time, $hoursToResolve] = $row;
    $createdAt = rel($daysAgo, $time);
    $resolvedAt = $hoursToResolve !== null
        ? date('Y-m-d H:i:s', strtotime($createdAt) + $hoursToResolve * 3600)
        : null;
    $assignedAt = $teamName ? $createdAt : null;

    $upd->execute([$complaintIds[$i], $ids[$email], 'submitted', 'Complaint submitted by the resident.', null, $createdAt]);
    if ($teamName) {
        $upd->execute([$complaintIds[$i], $ids['panchayat@example.com'], 'assigned', 'Assigned to ' . $teamName . '.', null, $assignedAt]);
    }
    if ($status === 'in_progress') {
        $upd->execute([$complaintIds[$i], $ids['team@example.com'], 'in_progress', 'Work started on site.', null, $createdAt]);
    }
    if ($status === 'resolved') {
        $workPhoto = draw_photo($title, 'Work in progress at the site', $category, false);
        $upd->execute([$complaintIds[$i], $ids['team@example.com'], 'in_progress', 'Team reached the site.', $workPhoto, $createdAt]);
        $upd->execute([$complaintIds[$i], $ids['team@example.com'], 'resolved', $resolution, null, $resolvedAt]);
    }
}
echo "  timeline entries written\n";

$fb = $db->prepare('INSERT INTO feedback (user_id, complaint_id, rating, comment, source, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$feedbackRows = [
    [$ids['villager@example.com'], $complaintIds[0], 5, 'The pump was working the same evening. Very quick response.', 'app', 132, '18:00:00'],
    [$ids['ramesh@example.com'], $complaintIds[4], 4, 'Drain is clear, but the silt came back after two rains.', 'app', 114, '09:00:00'],
    [$ids['anita@example.com'], $complaintIds[7], 5, 'Work was clean and the road edge looks like before.', 'app', 90, '10:00:00'],
    [$ids['priya@example.com'], $complaintIds[9], 4, 'Taps are useful. Please add one more for the queue.', 'app', 68, '09:00:00'],
    [null, null, 5, 'The demo at the panchayat office was clear. We want the same on our phones.', 'field_visit', 55, '12:00:00'],
    [null, null, 4, 'Please keep a printed receipt with the ticket number.', 'field_visit', 55, '12:30:00'],
    [null, null, 3, 'Registration took some time, we need help for older people.', 'field_visit', 22, '11:00:00'],
];
foreach ($feedbackRows as $row) {
    $row[5] = rel($row[5], $row[6]);
    array_pop($row);
    $fb->execute($row);
}
echo "  feedback: " . count($feedbackRows) . "\n";

echo PHP_EOL . "Done. Demo accounts (see public/login.html for the demo credential):" . PHP_EOL;
echo "  villager@example.com   — resident\n";
echo "  panchayat@example.com  — panchayat representative\n";
echo "  team@example.com       — maintenance crew\n";
