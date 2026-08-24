<?php
define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/database.php';

$db = Database::getInstance();
$stmt = $db->prepare("SELECT id, university_id, email, student_id, role_id, status FROM users WHERE email = :email");
$stmt->execute(['email' => 'commissioner_e2e@test.com']);
$users = $stmt->fetchAll();

echo "Matching users:\n";
print_r($users);

$stmt_all = $db->query("SELECT id, university_id, email, student_id, role_id FROM users WHERE email LIKE '%@test.com'");
echo "\nAll mock users:\n";
print_r($stmt_all->fetchAll());
