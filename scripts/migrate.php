<?php
/**
 * Creates the database and tables described in database/schema.sql.
 * Safe to run more than once — existing tables are left untouched.
 */

declare(strict_types=1);

$configFile = __DIR__ . '/../config/config.php';
if (is_file(__DIR__ . '/../config/config.local.php')) {
    $configFile = __DIR__ . '/../config/config.local.php';
}
$config = require $configFile;

$dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $config['db']['host'], $config['db']['port'], $config['db']['charset']);
$pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$name = $config['db']['name'];
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$name`");

$sql = file_get_contents(__DIR__ . '/../database/schema.sql');
if ($sql === false) {
    fwrite(STDERR, "Could not read database/schema.sql\n");
    exit(1);
}

// Split on semicolons that are not inside quotes.
$statements = [];
$buffer = '';
$inString = false;
$inComment = false;
$length = strlen($sql);

for ($i = 0; $i < $length; $i++) {
    $char = $sql[$i];
    $next = $i + 1 < $length ? $sql[$i + 1] : '';

    if ($inComment) {
        if ($char === "\n") {
            $inComment = false;
        }
        continue;
    }
    if (!$inString && $char === '-' && $next === '-') {
        $inComment = true;
        $i++;
        continue;
    }
    if ($char === "'" && ($i === 0 || $sql[$i - 1] !== '\\')) {
        $inString = !$inString;
    }
    if ($char === ';' && !$inString) {
        $statements[] = trim($buffer);
        $buffer = '';
        continue;
    }
    $buffer .= $char;
}
if (trim($buffer) !== '') {
    $statements[] = trim($buffer);
}

$applied = 0;
foreach ($statements as $statement) {
    if ($statement === '' || str_starts_with($statement, 'USE ') || str_starts_with($statement, 'CREATE DATABASE')) {
        continue;
    }
    if (str_starts_with($statement, 'DROP TABLE')) {
        continue; // never drop on migrate; seed.php truncates instead
    }
    $pdo->exec($statement);
    $applied++;
}

echo "Schema ready: $applied statements applied to `$name`.\n";
