<?php
/**
 * UEMP - Academic & Announcement Model/Schema Test
 */

require_once dirname(dirname(__DIR__)) . '/models/Announcement.php';

$db = Database::getInstance();

// 1. Verify announcement creation
$ann_data = [
    'university_id' => 1,
    'title'         => 'TEST_MOCK_Announcement_2026',
    'content'       => 'Hello, this is a test mock announcement content.',
    'type'          => 'general',
    'created_by'    => 1 // Super Admin
];
$ann_id = Announcement::create($ann_data);
assert_true($ann_id > 0, "Create test announcement record");

if ($ann_id > 0) {
    // 2. Find announcements by university
    $list = Announcement::findAllByUniversity(1);
    $found = false;
    foreach ($list as $item) {
        if ((int)$item['id'] === $ann_id) {
            $found = true;
            assert_equals('TEST_MOCK_Announcement_2026', $item['title'], "Verify announcement title matches in list");
            assert_equals('general', $item['type'], "Verify announcement type matches");
            break;
        }
    }
    assert_true($found, "Find created announcement in university list");

    // 3. Delete announcement
    $del_ok = Announcement::delete($ann_id);
    assert_true($del_ok, "Delete test announcement");
}

// 4. Test Academic Structure Schema Constraints (Faculty -> Department -> Batch)
try {
    // Insert Faculty
    $stmt_fac = $db->prepare("INSERT INTO faculties (university_id, name) VALUES (1, 'TEST_MOCK_Faculty') RETURNING id");
    $stmt_fac->execute();
    $fac_id = (int)$stmt_fac->fetchColumn();
    assert_true($fac_id > 0, "Insert test Faculty record");

    if ($fac_id > 0) {
        // Insert Department
        $stmt_dept = $db->prepare("INSERT INTO departments (faculty_id, name) VALUES (:fac_id, 'TEST_MOCK_Dept') RETURNING id");
        $stmt_dept->execute(['fac_id' => $fac_id]);
        $dept_id = (int)$stmt_dept->fetchColumn();
        assert_true($dept_id > 0, "Insert test Department record");

        if ($dept_id > 0) {
            // Insert Batch
            $stmt_batch = $db->prepare("INSERT INTO batches (department_id, name) VALUES (:dept_id, 'TEST_MOCK_Batch') RETURNING id");
            $stmt_batch->execute(['dept_id' => $dept_id]);
            $batch_id = (int)$stmt_batch->fetchColumn();
            assert_true($batch_id > 0, "Insert test Batch record");

            if ($batch_id > 0) {
                // Verify Batch selection
                $stmt_sel = $db->prepare("SELECT name FROM batches WHERE id = :id");
                $stmt_sel->execute(['id' => $batch_id]);
                $b_name = $stmt_sel->fetchColumn();
                assert_equals('TEST_MOCK_Batch', $b_name, "Retrieve and verify inserted Batch name");
            }
        }

        // Delete Faculty should cascade delete Department and Batch
        $stmt_del = $db->prepare("DELETE FROM faculties WHERE id = :id");
        $del_res = $stmt_del->execute(['id' => $fac_id]);
        assert_true($del_res, "Delete test Faculty record (cascade check)");

        // Verify Cascade
        if (isset($dept_id)) {
            $stmt_chk_dept = $db->prepare("SELECT COUNT(*) FROM departments WHERE id = :id");
            $stmt_chk_dept->execute(['id' => $dept_id]);
            $d_count = (int)$stmt_chk_dept->fetchColumn();
            assert_equals(0, $d_count, "Verify Department was cascade deleted");
        }

        if (isset($batch_id)) {
            $stmt_chk_batch = $db->prepare("SELECT COUNT(*) FROM batches WHERE id = :id");
            $stmt_chk_batch->execute(['id' => $batch_id]);
            $b_count = (int)$stmt_chk_batch->fetchColumn();
            assert_equals(0, $b_count, "Verify Batch was cascade deleted");
        }
    }
} catch (Exception $e) {
    echo "  [FAIL] Academic schema constraints test failed: " . $e->getMessage() . "\n";
}
