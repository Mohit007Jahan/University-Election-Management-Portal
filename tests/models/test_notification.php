<?php
/**
 * UEMP - Notification Model Test
 */

require_once dirname(dirname(__DIR__)) . '/models/User.php';
require_once dirname(dirname(__DIR__)) . '/models/Notification.php';
require_once dirname(dirname(__DIR__)) . '/middleware/Policy.php';

$student_role_id = Policy::getRoleIdByName('student');

// 1. Create a test user
$user_data = [
    'university_id' => 1,
    'student_id'    => 'TEST_NOTIFY_USER',
    'full_name'     => 'Notify User',
    'email'         => 'notify_user@test.com',
    'password_hash' => 'hash',
    'role_id'       => $student_role_id,
    'status'        => 'verified'
];
$user_id = User::create($user_data);
assert_true($user_id > 0, "Create test voter user for notifications");

if ($user_id > 0) {
    // 2. Create notification
    $notif_id = Notification::create($user_id, 'Test Alert Title', 'This is a test notification message.');
    assert_true($notif_id > 0, "Create new user notification record");

    if ($notif_id > 0) {
        // 3. Count unread
        $unread_count = Notification::countUnreadByUser($user_id);
        assert_equals(1, $unread_count, "Verify notification unread count is 1");

        // 4. Find all notifications by user
        $notifs = Notification::findAllByUser($user_id);
        assert_true(count($notifs) > 0, "Find all notifications by user");
        assert_equals('Test Alert Title', $notifs[0]['title'], "Verify title matches in retrieved list");
        assert_equals('This is a test notification message.', $notifs[0]['message'], "Verify message content matches");

        // 5. Mark as read
        $read_ok = Notification::markAsRead($notif_id);
        assert_true($read_ok, "Mark specific notification as read");

        // 6. Verify unread count is 0
        $unread_after = Notification::countUnreadByUser($user_id);
        assert_equals(0, $unread_after, "Verify unread count drops to 0 after marking as read");
    }

    // 7. Clean up
    User::deleteUser($user_id);
    assert_true(User::findById($user_id) === null, "Clean up user and cascade delete notifications");
}
