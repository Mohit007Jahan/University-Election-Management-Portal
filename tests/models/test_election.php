<?php
/**
 * UEMP - Election Model Test
 */

require_once dirname(dirname(__DIR__)) . '/models/Election.php';
require_once dirname(dirname(__DIR__)) . '/models/User.php';
require_once dirname(dirname(__DIR__)) . '/middleware/Policy.php';

$student_role_id = Policy::getRoleIdByName('student');

// 1. Create a test student user for eligibility checks
$student_data = [
    'university_id' => 1,
    'student_id'    => 'TEST_VOTER_001',
    'full_name'     => 'Test Voter Student',
    'email'         => 'mock_voter@test.com',
    'department_id' => 1,
    'batch_id'      => 1,
    'password_hash' => 'hash',
    'role_id'       => $student_role_id,
    'status'        => 'verified'
];
$student_id = User::create($student_data);
assert_true($student_id > 0, "Create test voter student");

if ($student_id > 0) {
    // 2. Create a test election
    $election_data = [
        'university_id'       => 1,
        'title'               => 'TEST_MOCK_Election_2026',
        'description'         => 'Test Mock Election description',
        'start_time'          => '2026-06-25 10:00:00',
        'end_time'            => '2026-06-30 18:00:00',
        'status'              => 'draft',
        'scope'               => 'university',
        'allowed_departments' => null,
        'allowed_batches'     => null,
        'prevent_dummy_votes' => true,
        'created_by'          => 1 // Super Admin ID
    ];

    $election_id = Election::create($election_data);
    assert_true($election_id > 0, "Create test election (verify boolean binding support)");

    if ($election_id > 0) {
        // 3. Find created election by ID
        $election = Election::findById($election_id);
        assert_not_null($election, "Find created election by ID");
        assert_equals('TEST_MOCK_Election_2026', $election['title'], "Verify title matches");
        assert_equals(true, (bool)$election['prevent_dummy_votes'], "Verify prevent_dummy_votes is true");

        // 4. Find all elections by university
        $all_elections = Election::findAllByUniversity(1);
        $found = false;
        foreach ($all_elections as $el) {
            if ((int)$el['id'] === $election_id) {
                $found = true;
                break;
            }
        }
        assert_true($found, "Find created election in university election list");

        // 5. Update election details
        $update_data = [
            'title'               => 'TEST_MOCK_Election_2026_Updated',
            'description'         => 'Updated Description',
            'start_time'          => '2026-06-26 10:00:00',
            'end_time'            => '2026-06-29 18:00:00',
            'scope'               => 'department',
            'allowed_departments' => '1,2',
            'allowed_batches'     => null,
            'prevent_dummy_votes' => false
        ];
        $update_ok = Election::update($election_id, $update_data);
        assert_true($update_ok, "Update election details");

        $updated_election = Election::findById($election_id);
        assert_equals('TEST_MOCK_Election_2026_Updated', $updated_election['title'], "Verify updated title");
        assert_equals(false, (bool)$updated_election['prevent_dummy_votes'], "Verify prevent_dummy_votes changed to false");
        assert_equals('department', $updated_election['scope'], "Verify scope updated to department");

        // 6. Update election status
        $status_ok = Election::updateStatus($election_id, 'voting_period');
        assert_true($status_ok, "Update election status to voting_period");

        // 7. Verify eligibility checks
        // User department is 1, allowed_departments is "1,2" -> should be eligible
        $eligible = Election::isUserEligible($student_id, $election_id);
        assert_true($eligible, "Voter eligibility check: student in department 1 matches allowed departments (1,2)");

        // Update election scope to department but department 2 only -> user should not be eligible
        $update_data['allowed_departments'] = '2,3';
        Election::update($election_id, $update_data);
        $eligible2 = Election::isUserEligible($student_id, $election_id);
        assert_equals(false, $eligible2, "Voter eligibility check: student in department 1 does not match allowed departments (2,3)");

        // Update election scope to batch but batch 2 only -> user batch is 1, should not be eligible
        $update_data['scope'] = 'batch';
        $update_data['allowed_batches'] = '2,3';
        Election::update($election_id, $update_data);
        $eligible3 = Election::isUserEligible($student_id, $election_id);
        assert_equals(false, $eligible3, "Voter eligibility check: student in batch 1 does not match allowed batches (2,3)");

        // Update election scope to batch and batch 1 -> should be eligible
        $update_data['allowed_batches'] = '1,4';
        Election::update($election_id, $update_data);
        $eligible4 = Election::isUserEligible($student_id, $election_id);
        assert_true($eligible4, "Voter eligibility check: student in batch 1 matches allowed batches (1,4)");

        // 8. Count by status
        $counts = Election::countByStatus(1);
        assert_true(isset($counts['voting_period']) && $counts['voting_period'] >= 1, "Count elections by status");

        // 9. Clean up
        $deleted = Election::delete($election_id);
        assert_true($deleted, "Clean up and delete test election");
    }

    User::deleteUser($student_id);
    assert_true(User::findById($student_id) === null, "Clean up and delete test student");
}
