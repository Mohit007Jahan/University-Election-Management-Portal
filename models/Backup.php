<?php
/**
 * University Election Management Platform (UEMP)
 * Backup Log Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Backup {
    /**
     * Create a new backup log entry.
     * 
     * @param string $filename
     * @param int $filesize
     * @param string $status ('success', 'failed')
     * @param int $user_id
     * @return bool
     */
    public static function createBackupLog(string $filename, int $filesize, string $status, int $user_id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO backup_logs (university_id, file_name, file_size, status, created_by)
                VALUES (:university_id, :file_name, :file_size, :status, :created_by)
            ");
            
            return $stmt->execute([
                'university_id' => ($university_id !== null && $university_id > 0) ? $university_id : null,
                'file_name'     => $filename,
                'file_size'     => $filesize,
                'status'        => $status,
                'created_by'    => $user_id
            ]);
        } catch (PDOException $e) {
            error_log("Backup::createBackupLog error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch recent backup logs with author joined.
     * 
     * @param int $limit
     * @param int|null $university_id
     * @return array
     */
    public static function getBackupLogs(int $limit = 20, ?int $university_id = null): array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT bl.id, bl.university_id, bl.file_name, bl.file_size, bl.status, bl.created_by, bl.created_at, u.full_name as author_name 
                FROM backup_logs bl
                JOIN users u ON bl.created_by = u.id
            ";
            if ($university_id !== null && $university_id > 0) {
                $sql .= " WHERE bl.university_id = :uni_id";
            }
            $sql .= " ORDER BY bl.created_at DESC LIMIT :limit";
            $stmt = $db->prepare($sql);
            if ($university_id !== null && $university_id > 0) {
                $stmt->bindValue(':uni_id', $university_id, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Backup::getBackupLogs error: " . $e->getMessage());
            return [];
        }
    }
}
