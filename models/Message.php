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
     * Fetch all chat threads for a given user in ONE CTE/window-function query.
     */
    public static function getChatThreads(int $user_id, int $uni_id): array {
        try {
            $db = Database::getInstance();

            $stmt = $db->prepare("
                WITH conv AS (
                    SELECT
                        CASE WHEN m.sender_id = :u1 THEN m.receiver_id ELSE m.sender_id END AS partner_id,
                        m.message_text,
                        m.created_at,
                        m.is_read,
                        m.receiver_id,
                        ROW_NUMBER() OVER (
                            PARTITION BY CASE WHEN m.sender_id = :u2 THEN m.receiver_id ELSE m.sender_id END
                            ORDER BY m.created_at DESC, m.id DESC
                        ) AS rn
                    FROM messages m
                    WHERE m.university_id = :uni_id
                      AND (m.sender_id = :u3 OR m.receiver_id = :u4)
                ),
                unread AS (
                    SELECT sender_id AS partner_id, COUNT(*) AS unread_count
                    FROM messages
                    WHERE university_id = :uni_id2 AND receiver_id = :u5 AND is_read = FALSE
                    GROUP BY sender_id
                )
                SELECT
                    c.partner_id,
                    u.full_name,
                    u.student_id,
                    u.photo,
                    r.name AS role_name,
                    c.message_text AS last_message,
                    c.created_at AS last_time,
                    COALESCE(un.unread_count, 0) AS unread_count
                FROM conv c
                JOIN users u ON u.id = c.partner_id AND u.university_id = :uni_id3
                JOIN roles r ON u.role_id = r.id
                LEFT JOIN unread un ON un.partner_id = c.partner_id
                WHERE c.rn = 1
                ORDER BY c.created_at DESC
            ");
            $stmt->execute([
                'u1'      => $user_id,
                'u2'      => $user_id,
                'u3'      => $user_id,
                'u4'      => $user_id,
                'u5'      => $user_id,
                'uni_id'  => $uni_id,
                'uni_id2' => $uni_id,
                'uni_id3' => $uni_id,
            ]);
            $rows = $stmt->fetchAll() ?: [];
            foreach ($rows as &$row) {
                $row['partner_id'] = (int)$row['partner_id'];
                $row['unread_count'] = (int)$row['unread_count'];
            }
            return $rows;
        } catch (Exception $e) {
            error_log("Failed to fetch chat threads: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get paginated chat history between two users (most recent page, chronological order).
     */
    public static function getChatHistory(int $user1_id, int $user2_id, int $uni_id, int $limit = 100, int $offset = 0): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM (
                    SELECT m.*, u_send.full_name as sender_name, u_recv.full_name as receiver_name
                    FROM messages m
                    JOIN users u_send ON m.sender_id = u_send.id
                    JOIN users u_recv ON m.receiver_id = u_recv.id
                    WHERE m.university_id = :uni_id
                      AND ((m.sender_id = :u1 AND m.receiver_id = :u2) OR (m.sender_id = :u2_b AND m.receiver_id = :u1_b))
                    ORDER BY m.created_at DESC
                    LIMIT :limit OFFSET :offset
                ) sub
                ORDER BY sub.created_at ASC
            ");
            $stmt->bindValue(':uni_id', $uni_id, PDO::PARAM_INT);
            $stmt->bindValue(':u1', $user1_id, PDO::PARAM_INT);
            $stmt->bindValue(':u2', $user2_id, PDO::PARAM_INT);
            $stmt->bindValue(':u1_b', $user1_id, PDO::PARAM_INT);
            $stmt->bindValue(':u2_b', $user2_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to get chat history: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Mark messages in a thread as read.
     */
    public static function markAsRead(int $sender_id, int $receiver_id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "
                UPDATE messages
                SET is_read = TRUE
                WHERE sender_id = :sender_id AND receiver_id = :receiver_id AND is_read = FALSE
            ";
            $params = [
                'sender_id'   => $sender_id,
                'receiver_id' => $receiver_id
            ];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (Exception $e) {
            error_log("Failed to mark messages as read: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count total unread messages for a user inside their university tenant.
     */
    public static function countUnreadByUser(int $user_id, int $uni_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM messages
                WHERE university_id = :uni_id AND receiver_id = :user_id AND is_read = FALSE
            ");
            $stmt->execute(['uni_id' => $uni_id, 'user_id' => $user_id]);
            return (int)$stmt->fetchColumn();
        } catch (Exception $e) {
            error_log("Message::countUnreadByUser error: " . $e->getMessage());
            return 0;
        }
    }
}
