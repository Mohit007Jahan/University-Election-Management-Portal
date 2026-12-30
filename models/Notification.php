<?php
/**
 * University Election Management Platform (UEMP)
 * Notification Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Notification {
    /**
     * Create a new notification for a specific user.
     * 
     * @param int $user_id
     * @param string $title
     * @param string $message
     * @return int Inserted ID or 0
     */
    public static function create(int $user_id, string $title, string $message): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, title, message, is_read)
                VALUES (:user_id, :title, :message, FALSE)
            ");
            
            $success = $stmt->execute([
                'user_id' => $user_id,
                'title'   => $title,
                'message' => $message
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("Notification::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Retrieve all notifications for a specific user.
     * 
     * @param int $user_id
     * @return array
     */
    public static function findAllByUser(int $user_id, int $limit = 50, int $offset = 0): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT id, user_id, title, message, is_read, created_at
                FROM notifications 
                WHERE user_id = :user_id 
                ORDER BY created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Notification::findAllByUser error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Mark a specific notification as read.
     * 
     * @param int $id
     * @return bool
     */
    public static function markAsRead(int $id, ?int $user_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "UPDATE notifications SET is_read = TRUE WHERE id = :id";
            $params = ['id' => $id];
            if ($user_id !== null && $user_id > 0) {
                $sql .= " AND user_id = :user_id";
                $params['user_id'] = $user_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Notification::markAsRead error: " . $e->getMessage());
            return false;
        }
    }

    public static function markAllAsRead(int $user_id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = :user_id AND is_read = FALSE");
            return $stmt->execute(['user_id' => $user_id]);
        } catch (PDOException $e) {
            error_log("Notification::markAllAsRead error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count unread notifications for a specific user.
     * 
     * @param int $user_id
     * @return int
     */
    public static function countUnreadByUser(int $user_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = :user_id AND is_read = FALSE");
            $stmt->execute(['user_id' => $user_id]);
            $row = $stmt->fetch();
            return $row ? (int)$row['unread_count'] : 0;
        } catch (PDOException $e) {
            error_log("Notification::countUnreadByUser error: " . $e->getMessage());
            return 0;
        }
    }
}
