<?php
/**
 * UEMP - CLI Versioned SQL Migration Runner (PostgreSQL)
 * Usage: php scripts/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/database.php';

$db = Database::getInstance();
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
    fwrite(STDERR, "scripts/migrate.php supports PostgreSQL (DB_DRIVER=pgsql). Use scripts/init_sqlite.php for SQLite.\n");
    exit(1);
}

$db->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(255) PRIMARY KEY,
        applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
    )
");

$dir = dirname(__DIR__) . '/database/migrations';
$files = glob($dir . '/*.sql') ?: [];
sort($files);

$applied = $db->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$ran = 0;

foreach ($files as $file) {
    $version = basename($file);
    if (in_array($version, $applied, true)) {
        echo "[SKIP] $version (already applied)\n";
        continue;
    }

    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Failed to read $file\n");
        exit(1);
    }

    $db->beginTransaction();
    try {
        $db->exec($sql);
        $stmt = $db->prepare("INSERT INTO schema_migrations (version) VALUES (:v)");
        $stmt->execute(['v' => $version]);
        $db->commit();
        echo "[OK]   Applied $version\n";
        $ran++;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        fwrite(STDERR, "[FAIL] $version: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Done. Applied $ran migration(s).\n";
