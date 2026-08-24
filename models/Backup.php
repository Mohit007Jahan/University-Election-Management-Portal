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
    public static function createBackupLog(string $filename, int $filesize, string $status, int $user_id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO backup_logs (file_name, file_size, status, created_by)
                VALUES (:file_name, :file_size, :status, :created_by)
            ");
            
            return $stmt->execute([
                'file_name' => $filename,
                'file_size' => $filesize,
                'status'    => $status,
                'created_by' => $user_id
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
     * @return array
     */
    public static function getBackupLogs(int $limit = 20): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT bl.*, u.full_name as author_name 
                FROM backup_logs bl
                JOIN users u ON bl.created_by = u.id
                ORDER BY bl.created_at DESC 
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Backup::getBackupLogs error: " . $e->getMessage());
            return [];
        }
    }
}
