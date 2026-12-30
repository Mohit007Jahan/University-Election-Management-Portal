<?php
/**
 * University Election Management Platform (UEMP)
 * Announcement Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Announcement {
    /**
     * Create a new announcement.
     * 
     * @param array $data
     * @return int Inserted ID or 0
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO announcements (university_id, title, content, type, created_by)
                VALUES (:university_id, :title, :content, :type, :created_by)
            ");
            
            $success = $stmt->execute([
                'university_id' => $data['university_id'],
                'title'         => $data['title'],
                'content'       => $data['content'],
                'type'          => $data['type'] ?? 'general',
                'created_by'    => $data['created_by']
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("Announcement::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Retrieve all announcements for a university context.
     * 
     * @param int $university_id
     * @return array
     */
    public static function findAllByUniversity(int $university_id, int $limit = 50, int $offset = 0): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT a.id, a.university_id, a.title, a.content, a.type, a.created_by, a.created_at, a.updated_at, u.full_name as author_name 
                FROM announcements a
                JOIN users u ON a.created_by = u.id
                WHERE a.university_id = :uni_id 
                ORDER BY a.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':uni_id', $university_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Announcement::findAllByUniversity error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Delete an announcement by ID.
     * 
     * @param int $id
     * @return bool
     */
    public static function delete(int $id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "DELETE FROM announcements WHERE id = :id";
            $params = ['id' => $id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Announcement::delete error: " . $e->getMessage());
            return false;
        }
    }
}
