<?php
/**
 * UEMP - Message Model Test
 */

require_once dirname(dirname(__DIR__)) . '/models/User.php';
require_once dirname(dirname(__DIR__)) . '/models/Message.php';
require_once dirname(dirname(__DIR__)) . '/middleware/Policy.php';

$student_role_id = Policy::getRoleIdByName('student');

// 1. Create two test users
$user_a_data = [
    'university_id' => 1,
    'student_id'    => 'TEST_CHATTING_A',
    'full_name'     => 'Chatter A',
    'email'         => 'chatter_a@test.com',
    'password_hash' => 'hash',
    'role_id'       => $student_role_id,
    'status'        => 'verified'
];
$user_a_id = User::create($user_a_data);

$user_b_data = [
    'university_id' => 1,
    'student_id'    => 'TEST_CHATTING_B',
    'full_name'     => 'Chatter B',
    'email'         => 'chatter_b@test.com',
    'password_hash' => 'hash',
    'role_id'       => $student_role_id,
    'status'        => 'verified'
];
$user_b_id = User::create($user_b_data);

assert_true($user_a_id > 0 && $user_b_id > 0, "Create two test chatter users");

if ($user_a_id > 0 && $user_b_id > 0) {
    // 2. Send message from A to B
    $msg_id = Message::send([
        'university_id' => 1,
        'sender_id'     => $user_a_id,
        'receiver_id'   => $user_b_id,
        'message_text'  => 'Hello, this is a test message!'
    ]);
    assert_true($msg_id > 0, "Send message from Chatter A to Chatter B");

    if ($msg_id > 0) {
        // 3. Get chat threads for B (should see thread from A)
        $threads = Message::getChatThreads($user_b_id, 1);
        assert_true(count($threads) > 0, "Retrieve chat threads");
        
        $found = false;
        foreach ($threads as $t) {
            if ($t['partner_id'] === $user_a_id) {
                $found = true;
                assert_equals('Hello, this is a test message!', $t['last_message'], "Verify thread last message matches");
                assert_equals(1, $t['unread_count'], "Verify thread unread count is 1");
                break;
            }
        }
        assert_true($found, "Find partner in threads list");

        // 4. Get chat history between A and B
        $history = Message::getChatHistory($user_a_id, $user_b_id, 1);
        assert_true(count($history) > 0, "Retrieve chat history");
        assert_equals('Hello, this is a test message!', $history[0]['message_text'], "Verify chat message matches in history");

        // 5. Mark thread as read for B
        $read_ok = Message::markAsRead($user_a_id, $user_b_id);
        assert_true($read_ok, "Mark messages as read");

        // 6. Verify unread count is now 0
        $threads_after = Message::getChatThreads($user_b_id, 1);
        foreach ($threads_after as $t) {
            if ($t['partner_id'] === $user_a_id) {
                assert_equals(0, $t['unread_count'], "Verify unread count drops to 0 after marking as read");
                break;
            }
        }
    }

    // 7. Clean up - deleting users cascades and deletes messages
    User::deleteUser($user_a_id);
    User::deleteUser($user_b_id);
    assert_true(User::findById($user_a_id) === null && User::findById($user_b_id) === null, "Clean up chatters and cascade delete messages");
}
