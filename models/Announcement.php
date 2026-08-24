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
    public static function findAllByUniversity(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT a.*, u.full_name as author_name 
                FROM announcements a
                JOIN users u ON a.created_by = u.id
                WHERE a.university_id = :uni_id 
                ORDER BY a.created_at DESC
            ");
            $stmt->execute(['uni_id' => $university_id]);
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
    public static function delete(int $id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("DELETE FROM announcements WHERE id = :id");
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log("Announcement::delete error: " . $e->getMessage());
            return false;
        }
    }
}
