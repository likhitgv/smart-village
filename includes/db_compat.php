<?php
/**
 * Database compatibility helpers: PostgreSQL (Vercel/Neon) + MySQL (local),
 * automatic schema bootstrap on PostgreSQL, and DB-backed PHP sessions.
 */

declare(strict_types=1);

function db_driver(): string
{
    return $GLOBALS['db_driver'] ?? 'mysql';
}

function db_last_insert_id(PDO $db, string $table): int
{
    if (db_driver() === 'pgsql') {
        return (int) $db->lastInsertId($table . '_id_seq');
    }
    return (int) $db->lastInsertId();
}

function db_connect(array $config): PDO
{
    $pgUrl = getenv('POSTGRES_URL') ?: getenv('DATABASE_URL') ?: getenv('POSTGRES_URL_NON_POOLING') ?: '';

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($pgUrl !== '') {
        $parts = parse_url($pgUrl);
        if (!$parts || empty($parts['host']) || empty($parts['path'])) {
            throw new PDOException('Invalid PostgreSQL connection URL.');
        }
        $host = $parts['host'];
        $port = (string) ($parts['port'] ?? 5432);
        $name = ltrim($parts['path'], '/');
        $user = isset($parts['user']) ? rawurldecode($parts['user']) : '';
        $pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';
        parse_str($parts['query'] ?? '', $query);
        $sslMode = $query['sslmode'] ?? 'require';

        $GLOBALS['db_driver'] = 'pgsql';
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', $host, $port, $name, $sslMode);
        $pdo = new PDO($dsn, $user, $pass, $options);
        ensure_postgres_schema($pdo);
        return $pdo;
    }

    if (getenv('PGHOST') && getenv('PGDATABASE')) {
        $GLOBALS['db_driver'] = 'pgsql';
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=require',
            getenv('PGHOST'),
            getenv('PGPORT') ?: '5432',
            getenv('PGDATABASE')
        );
        $pdo = new PDO($dsn, (string) getenv('PGUSER'), (string) getenv('PGPASSWORD'), $options);
        ensure_postgres_schema($pdo);
        return $pdo;
    }

    $GLOBALS['db_driver'] = 'mysql';
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['db']['host'],
        $config['db']['port'],
        $config['db']['name'],
        $config['db']['charset']
    );
    return new PDO($dsn, $config['db']['user'], $config['db']['pass'], $options);
}

function ensure_postgres_schema(PDO $db): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS app_sessions (
            id VARCHAR(128) PRIMARY KEY,
            data TEXT NOT NULL,
            updated_at BIGINT NOT NULL
        )'
    );

    $db->exec(
        'CREATE TABLE IF NOT EXISTS uploaded_files (
            name VARCHAR(120) PRIMARY KEY,
            mime_type VARCHAR(60) NOT NULL,
            data_base64 TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $exists = $db->query("SELECT to_regclass('public.users')")->fetchColumn();
    if ($exists !== null && $exists !== false) {
        return;
    }

    $statements = [
        "CREATE TABLE IF NOT EXISTS users (
            id SERIAL PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            phone VARCHAR(20) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'villager' CHECK (role IN ('villager', 'panchayat', 'team')),
            ward VARCHAR(40) DEFAULT NULL,
            team_name VARCHAR(100) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_users_role ON users (role)",
        "CREATE TABLE IF NOT EXISTS teams (
            id SERIAL PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            speciality VARCHAR(80) NOT NULL,
            lead_name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            active SMALLINT NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS complaints (
            id SERIAL PRIMARY KEY,
            ticket_code VARCHAR(20) NOT NULL UNIQUE,
            user_id INT NOT NULL REFERENCES users(id),
            category VARCHAR(20) NOT NULL CHECK (category IN ('roads','water','drainage','garbage','streetlight','other')),
            title VARCHAR(160) NOT NULL,
            description TEXT NOT NULL,
            location_text VARCHAR(200) NOT NULL,
            ward VARCHAR(40) NOT NULL,
            latitude NUMERIC(10,7) DEFAULT NULL,
            longitude NUMERIC(10,7) DEFAULT NULL,
            photo_path VARCHAR(255) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'submitted' CHECK (status IN ('submitted','assigned','in_progress','resolved','rejected')),
            priority VARCHAR(20) NOT NULL DEFAULT 'medium' CHECK (priority IN ('low','medium','high','critical')),
            assigned_team_id INT DEFAULT NULL REFERENCES teams(id) ON DELETE SET NULL,
            assigned_user_id INT DEFAULT NULL,
            admin_note TEXT DEFAULT NULL,
            resolution_note TEXT DEFAULT NULL,
            resolution_photo VARCHAR(255) DEFAULT NULL,
            sla_due_at TIMESTAMP DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            assigned_at TIMESTAMP DEFAULT NULL,
            resolved_at TIMESTAMP DEFAULT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_complaints_status ON complaints (status)",
        "CREATE INDEX IF NOT EXISTS idx_complaints_category ON complaints (category)",
        "CREATE INDEX IF NOT EXISTS idx_complaints_user ON complaints (user_id)",
        "CREATE INDEX IF NOT EXISTS idx_complaints_team ON complaints (assigned_team_id)",
        "CREATE TABLE IF NOT EXISTS complaint_updates (
            id SERIAL PRIMARY KEY,
            complaint_id INT NOT NULL REFERENCES complaints(id) ON DELETE CASCADE,
            user_id INT DEFAULT NULL REFERENCES users(id) ON DELETE SET NULL,
            status VARCHAR(30) NOT NULL,
            note TEXT DEFAULT NULL,
            photo_path VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_updates_complaint ON complaint_updates (complaint_id)",
        "CREATE TABLE IF NOT EXISTS feedback (
            id SERIAL PRIMARY KEY,
            user_id INT DEFAULT NULL REFERENCES users(id) ON DELETE SET NULL,
            complaint_id INT DEFAULT NULL REFERENCES complaints(id) ON DELETE CASCADE,
            rating SMALLINT NOT NULL,
            comment TEXT DEFAULT NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'app' CHECK (source IN ('app','field_visit','kiosk')),
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_feedback_complaint ON feedback (complaint_id)",
        "INSERT INTO users (name, email, phone, password_hash, role, ward, team_name) VALUES
            ('Sunita Devi',  'villager@example.com',  '9876500001', '\$2y\$10\$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 1', NULL),
            ('Ramesh Patel', 'ramesh@example.com',    '9876500002', '\$2y\$10\$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 4', NULL),
            ('Anita Sharma', 'anita@example.com',     '9876500003', '\$2y\$10\$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 2', NULL),
            ('Suresh Verma', 'panchayat@example.com', '9876500004', '\$2y\$10\$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'panchayat', 'Ward 1', NULL),
            ('Mohan Lal',    'team@example.com',      '9876500005', '\$2y\$10\$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'team',      'Ward 3', 'Jal Shakti Crew')
         ON CONFLICT (email) DO NOTHING",
        "INSERT INTO teams (name, speciality, lead_name, phone) VALUES
            ('Jal Shakti Crew',       'Water supply & handpumps',   'Mohan Lal',     '9876500011'),
            ('Road Maintenance Unit', 'Roads, potholes & drainage', 'Prakash Yadav', '9876500012'),
            ('Gram Lighting Team',    'Streetlights & power',       'Suresh Verma',  '9876500013'),
            ('Sanitation Crew',       'Garbage & waste',            'Kavita Rao',    '9876500014')
         ON CONFLICT (name) DO NOTHING",
        "INSERT INTO complaints (ticket_code, user_id, category, title, description, location_text, ward, status, priority, assigned_team_id, assigned_user_id, resolution_note, sla_due_at, created_at, assigned_at, resolved_at) VALUES
            ('SV-2026-0001', 1, 'water', 'Handpump near the temple is leaking', 'The handpump has been leaking for four days and the handle is loose.', 'Near the temple gate, Main Road', 'Ward 1', 'resolved', 'critical', 1, 5, 'Replaced the pipe joint and handle spindle.', CURRENT_TIMESTAMP - INTERVAL '10 days', CURRENT_TIMESTAMP - INTERVAL '12 days', CURRENT_TIMESTAMP - INTERVAL '12 days', CURRENT_TIMESTAMP - INTERVAL '11 days'),
            ('SV-2026-0002', 2, 'roads', 'Potholes on the bypass road', 'Three deep potholes have formed after the last rain near the rice mill.', 'Bypass road, near the rice mill', 'Ward 4', 'in_progress', 'high', 2, NULL, 'Machine arranged for patch work.', CURRENT_TIMESTAMP + INTERVAL '1 day', CURRENT_TIMESTAMP - INTERVAL '2 days', CURRENT_TIMESTAMP - INTERVAL '1 day', NULL),
            ('SV-2026-0003', 3, 'garbage', 'Garbage not collected for three days', 'The collection van has not visited Lane 3 for three days.', 'Lane 3, behind the community hall', 'Ward 2', 'assigned', 'high', 4, NULL, NULL, CURRENT_TIMESTAMP + INTERVAL '2 days', CURRENT_TIMESTAMP - INTERVAL '1 day', CURRENT_TIMESTAMP - INTERVAL '12 hours', NULL),
            ('SV-2026-0004', 1, 'streetlight', 'Streetlight dead at the bus stop', 'The main junction streetlight has not worked for two weeks.', 'Bus stop, main road junction', 'Ward 6', 'submitted', 'medium', NULL, NULL, NULL, CURRENT_TIMESTAMP + INTERVAL '2 days', CURRENT_TIMESTAMP - INTERVAL '4 hours', NULL, NULL)
         ON CONFLICT (ticket_code) DO NOTHING",
        "INSERT INTO feedback (user_id, complaint_id, rating, comment, source, created_at) VALUES
            (1, 1, 5, 'The pump was working the same evening. Very quick response.', 'app', CURRENT_TIMESTAMP - INTERVAL '11 days'),
            (NULL, NULL, 5, 'The demo at the panchayat office was clear and easy to follow.', 'field_visit', CURRENT_TIMESTAMP - INTERVAL '5 days')",
    ];

    foreach ($statements as $sql) {
        $db->exec($sql);
    }
}

final class DbSessionHandler implements SessionHandlerInterface
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $stmt = $this->db->prepare('SELECT data FROM app_sessions WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? (string) $row['data'] : '';
    }

    public function write(string $id, string $data): bool
    {
        $now = time();
        if (db_driver() === 'pgsql') {
            $stmt = $this->db->prepare(
                'INSERT INTO app_sessions (id, data, updated_at) VALUES (?, ?, ?)
                 ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, updated_at = EXCLUDED.updated_at'
            );
            return $stmt->execute([$id, $data, $now]);
        }

        $stmt = $this->db->prepare('REPLACE INTO app_sessions (id, data, updated_at) VALUES (?, ?, ?)');
        return $stmt->execute([$id, $data, $now]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM app_sessions WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $cutoff = time() - $max_lifetime;
        $stmt = $this->db->prepare('DELETE FROM app_sessions WHERE updated_at < ?');
        $stmt->execute([$cutoff]);
        return $stmt->rowCount();
    }
}
