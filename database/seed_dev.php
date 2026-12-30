<?php
/**
 * UEMP - Idempotent Development Seed (refuses APP_ENV=production)
 * Usage: php database/seed_dev.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/database.php';

if (defined('APP_ENV') && APP_ENV === 'production') {
    fwrite(STDERR, "Refusing to run dev seed in production environment.\n");
    exit(1);
}

require_once __DIR__ . '/seed_prod.php';

$db = Database::getInstance();
$db->prepare("INSERT INTO universities (name, slug, status) VALUES ('Green University of Bangladesh', 'gub', 'active') ON CONFLICT (slug) DO NOTHING")->execute();
echo "Development university seeded.\n";
