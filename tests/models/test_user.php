<?php
/**
 * UEMP - User Model Test
 */

require_once dirname(dirname(__DIR__)) . '/models/User.php';
require_once dirname(dirname(__DIR__)) . '/middleware/Policy.php';

// 1. Verify finding seeded users / super admin
$super_admin = User::findByEmail('mohitjahan000@gmail.com');
assert_not_null($super_admin, "Find Super Admin user by email");
assert_equals('super_admin', $super_admin['role_name'], "Super Admin user role verification");

$student_role_id = Policy::getRoleIdByName('student');
assert_true($student_role_id > 0, "Resolve student role ID dynamically");

// 2. Create a test student user
$student_data = [
    'university_id' => 1,
    'student_id'    => 'TEST_STUDENT_001',
    'full_name'     => 'Test Mock Student',
    'email'         => 'mock_student@test.com',
    'phone'         => '1234567890',
    'department_id' => 1,
    'batch_id'      => 1,
    'password_hash' => password_hash('TestPass123', PASSWORD_BCRYPT),
    'role_id'       => $student_role_id,
    'status'        => 'pending'
];

$user_id = User::create($student_data);
assert_true($user_id > 0, "Create test student user record");

if ($user_id > 0) {
    // 3. Find created user by ID
    $user = User::findById($user_id);
    assert_not_null($user, "Find created user by ID");
    assert_equals('TEST_STUDENT_001', $user['student_id'], "Verify Student ID matches");
    assert_equals('pending', $user['status'], "Verify default status is pending");

    // 4. Find created user by Student ID
    $user_by_sid = User::findByStudentId('TEST_STUDENT_001');
    assert_not_null($user_by_sid, "Find created user by Student ID");
    assert_equals($user_id, (int)$user_by_sid['id'], "ID matches findByStudentId");

    // 5. Update status
    $status_ok = User::updateStatus($user_id, 'verified');
    assert_true($status_ok, "Update user status to verified");
    $user_updated = User::findById($user_id);
    assert_equals('verified', $user_updated['status'], "Verify status changed to verified");

    // 6. Change password
    $new_hash = password_hash('NewPass123!', PASSWORD_BCRYPT);
    $pwd_ok = User::changePassword($user_id, $new_hash);
    assert_true($pwd_ok, "Change user password");

    // 7. Update profile
    $profile_data = [
        'full_name' => 'Updated Mock Student Name',
        'email'     => 'mock_student_updated@test.com',
        'phone'     => '0987654321',
        'photo'     => 'mock_photo.png'
    ];
    $profile_ok = User::updateProfile($user_id, $profile_data);
    assert_true($profile_ok, "Update user profile");

    $user_profile = User::findById($user_id);
    assert_equals('Updated Mock Student Name', $user_profile['full_name'], "Verify name updated");
    assert_equals('mock_student_updated@test.com', $user_profile['email'], "Verify email updated");
    assert_equals('mock_photo.png', $user_profile['photo'], "Verify photo updated");

    // 8. Search and count users (Super Admin views)
    $search_results = User::searchAllUsers(1, 4, 'Updated Mock Student');
    assert_true(count($search_results) > 0, "Search user by partial name (searchAllUsers)");
    assert_equals($user_id, (int)$search_results[0]['id'], "Search result matches created ID");

    $total_count = User::countAllUsers(1, 4, 'Updated Mock Student');
    assert_true($total_count >= 1, "Count users by partial name (countAllUsers)");

    // 9. Clean up created user
    $deleted = User::deleteUser($user_id);
    assert_true($deleted, "Clean up and delete test student user");
    
    $user_deleted = User::findById($user_id);
    assert_true($user_deleted === null, "Verify user record was deleted from database");
}
