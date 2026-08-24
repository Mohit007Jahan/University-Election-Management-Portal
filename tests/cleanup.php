<?php
/**
 * UEMP - Database Test Cleanup Utility
 * Deletes all created mock/test data to prevent DB pollution.
 */

define('UEMP_ALLOWED', true);

require_once dirname(__DIR__) . '/config/database.php';

try {
    $db = Database::getInstance();
    echo "Starting test database cleanup...\n";

    // 1. Delete backup logs created by mock users to prevent foreign key violations
    $stmt_backup = $db->prepare("
        DELETE FROM backup_logs 
        WHERE created_by IN (
            SELECT id FROM users 
            WHERE email LIKE '%@test.com' 
               OR email LIKE 'mock_student%' 
               OR student_id LIKE 'TEST_%' 
               OR student_id LIKE 'E2E_%'
        )
    ");
    $stmt_backup->execute();
    $backup_deleted = $stmt_backup->rowCount();
    echo "  Deleted $backup_deleted mock backup log records.\n";

    // 2. Delete E2E/Mock Universities (this cascades and deletes all related users, elections, etc.)
    $stmt_uni = $db->prepare("DELETE FROM universities WHERE slug = 'test-e2e-univ' OR name LIKE 'TEST_E2E_%'");
    $stmt_uni->execute();
    $uni_deleted = $stmt_uni->rowCount();
    echo "  Deleted $uni_deleted mock university records (and cascaded children).\n";

    // 2. Delete leftovers in users table (just in case)
    $stmt_users = $db->prepare("
        DELETE FROM users 
        WHERE email LIKE '%@test.com' 
           OR email LIKE 'mock_student%' 
           OR student_id LIKE 'TEST_%' 
           OR student_id LIKE 'E2E_%'
    ");
    $stmt_users->execute();
    $users_deleted = $stmt_users->rowCount();
    echo "  Deleted $users_deleted leftover mock user records.\n";

    // 3. Delete leftovers in elections
    $stmt_el = $db->prepare("DELETE FROM elections WHERE title LIKE 'TEST_MOCK_%' OR title LIKE 'E2E Mock%'");
    $stmt_el->execute();
    $el_deleted = $stmt_el->rowCount();
    echo "  Deleted $el_deleted leftover mock election records.\n";

    // 4. Delete leftovers in announcements
    $stmt_ann = $db->prepare("DELETE FROM announcements WHERE title LIKE 'TEST_MOCK_%' OR title LIKE 'E2E Welcome%'");
    $stmt_ann->execute();
    $ann_deleted = $stmt_ann->rowCount();
    echo "  Deleted $ann_deleted leftover mock announcement records.\n";

    echo "Database cleanup completed successfully.\n";
    exit(0);
} catch (Exception $e) {
    echo "Error during database cleanup: " . $e->getMessage() . "\n";
    exit(1);
}
