<?php
/**
 * University Election Management Platform (UEMP)
 * Message Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

class Message {

    /**
     * Send a new message.
     * 
     * @param array $data ['university_id', 'sender_id', 'receiver_id', 'message_text']
     * @return int Inserted message ID
     */
    public static function send(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO messages (university_id, sender_id, receiver_id, message_text, is_read)
                VALUES (:university_id, :sender_id, :receiver_id, :message_text, FALSE)
            ");
            
            $stmt->execute([
                'university_id' => (int)$data['university_id'],
                'sender_id'     => (int)$data['sender_id'],
                'receiver_id'   => (int)$data['receiver_id'],
                'message_text'  => trim($data['message_text'])
            ]);
            
            return (int)$db->lastInsertId();
        } catch (Exception $e) {
            error_log("Failed to send message: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Fetch all chat threads for a given user.
     * 
     * @param int $user_id
     * @param int $uni_id
     * @return array
     */
    public static function getChatThreads(int $user_id, int $uni_id): array {
        try {
            $db = Database::getInstance();
            
            // Step 1: Find all partner IDs
            $stmt = $db->prepare("
                SELECT DISTINCT partner_id FROM (
                    SELECT receiver_id as partner_id FROM messages WHERE sender_id = :user_id AND university_id = :uni_id
                    UNION
                    SELECT sender_id as partner_id FROM messages WHERE receiver_id = :user_id AND university_id = :uni_id
                ) chats
            ");
            $stmt->execute(['user_id' => $user_id, 'uni_id' => $uni_id]);
            $partners = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            
            $threads = [];
            
            // Step 2: Get user info and latest message for each partner
            foreach ($partners as $partner_id) {
                // Get user info
                $stmt_user = $db->prepare("
                    SELECT u.id, u.full_name, u.student_id, u.photo, r.name as role_name 
                    FROM users u
                    JOIN roles r ON u.role_id = r.id
                    WHERE u.id = :partner_id LIMIT 1
                ");
                $stmt_user->execute(['partner_id' => $partner_id]);
                $user = $stmt_user->fetch();
                
                if (!$user) continue;
                
                // Get latest message details
                $stmt_msg = $db->prepare("
                    SELECT message_text, created_at, sender_id 
                    FROM messages 
                    WHERE (sender_id = :user_id AND receiver_id = :partner_id)
                       OR (sender_id = :partner_id AND receiver_id = :user_id)
                    ORDER BY created_at DESC LIMIT 1
                ");
                $stmt_msg->execute(['user_id' => $user_id, 'partner_id' => $partner_id]);
                $msg = $stmt_msg->fetch();
                
                // Get unread count
                $stmt_unread = $db->prepare("
                    SELECT COUNT(*) 
                    FROM messages 
                    WHERE sender_id = :partner_id AND receiver_id = :user_id AND is_read = FALSE
                ");
                $stmt_unread->execute(['user_id' => $user_id, 'partner_id' => $partner_id]);
                $unread_count = (int)$stmt_unread->fetchColumn();
                
                $threads[] = [
                    'partner_id'    => (int)$partner_id,
                    'full_name'     => $user['full_name'],
                    'student_id'    => $user['student_id'],
                    'photo'         => $user['photo'],
                    'role_name'     => $user['role_name'],
                    'last_message'  => $msg['message_text'] ?? '',
                    'last_time'     => $msg['created_at'] ?? '',
                    'unread_count'  => $unread_count
                ];
            }
            
            // Sort threads by last message time descending
            usort($threads, function($a, $b) {
                return strcmp($b['last_time'], $a['last_time']);
            });
            
            return $threads;
            
        } catch (Exception $e) {
            error_log("Failed to fetch chat threads: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get chat history between two users.
     * 
     * @param int $user1_id
     * @param int $user2_id
     * @param int $uni_id
     * @return array
     */
    public static function getChatHistory(int $user1_id, int $user2_id, int $uni_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT m.*, u_send.full_name as sender_name, u_recv.full_name as receiver_name
                FROM messages m
                JOIN users u_send ON m.sender_id = u_send.id
                JOIN users u_recv ON m.receiver_id = u_recv.id
                WHERE m.university_id = :uni_id
                  AND ((m.sender_id = :u1 AND m.receiver_id = :u2) OR (m.sender_id = :u2 AND m.receiver_id = :u1))
                ORDER BY m.created_at ASC
            ");
            
            $stmt->execute([
                'uni_id' => $uni_id,
                'u1'     => $user1_id,
                'u2'     => $user2_id
            ]);
            
            return $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to get chat history: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Mark messages in a thread as read.
     * 
     * @param int $sender_id The other user (who sent the messages)
     * @param int $receiver_id Current user (who is viewing/reading them)
     * @return bool
     */
    public static function markAsRead(int $sender_id, int $receiver_id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE messages 
                SET is_read = TRUE 
                WHERE sender_id = :sender_id AND receiver_id = :receiver_id AND is_read = FALSE
            ");
            return $stmt->execute([
                'sender_id'   => $sender_id,
                'receiver_id' => $receiver_id
            ]);
        } catch (Exception $e) {
            error_log("Failed to mark messages as read: " . $e->getMessage());
            return false;
        }
    }
}
