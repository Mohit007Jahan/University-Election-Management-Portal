<?php
/**
 * UEMP - Idempotent Production Seed (Roles Only)
 * Usage: php database/seed_prod.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/database.php';

$db = Database::getInstance();
$roles = ['super_admin', 'election_commissioner', 'university_admin', 'student'];
$stmt = $db->prepare("INSERT INTO roles (name) VALUES (:name) ON CONFLICT (name) DO NOTHING");
foreach ($roles as $role) {
    $stmt->execute(['name' => $role]);
}
echo "Production roles seeded.\n";
