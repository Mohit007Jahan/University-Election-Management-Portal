<?php
/**
 * University Election Management Platform (UEMP)
 * Audit Log Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class AuditLog {
    /**
     * Fetch paginated audit logs for a university, optionally filtered by search query or action.
     * 
     * @param int $uni_id
     * @param int $limit
     * @param int $offset
     * @param string|null $search
     * @param string|null $action
     * @return array
     */
    public static function getPaginatedLogs(int $uni_id, int $limit, int $offset, ?string $search = null, ?string $action = null): array {
        try {
            $db = Database::getInstance();
            
            $sql = "
                SELECT al.*, u.full_name, u.student_id, u.email 
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.university_id = :uni_id
            ";
            
            $params = ['uni_id' => $uni_id];

            if (!empty($search)) {
                $sql .= " AND (LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(u.student_id) LIKE LOWER(:search) OR LOWER(al.action) LIKE LOWER(:search) OR LOWER(al.details) LIKE LOWER(:search))";
                $params['search'] = '%' . $search . '%';
            }

            if (!empty($action)) {
                $sql .= " AND al.action = :action";
                $params['action'] = $action;
            }

            $sql .= " ORDER BY al.created_at DESC LIMIT :limit OFFSET :offset";

            $stmt = $db->prepare($sql);
            
            // Bind value for PDO pagination limits
            $stmt->bindValue(':uni_id', $uni_id, PDO::PARAM_INT);
            if (!empty($search)) {
                $stmt->bindValue(':search', $params['search'], PDO::PARAM_STR);
            }
            if (!empty($action)) {
                $stmt->bindValue(':action', $params['action'], PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("AuditLog::getPaginatedLogs error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Count all audit logs matching the filters.
     * 
     * @param int $uni_id
     * @param string|null $search
     * @param string|null $action
     * @return int
     */
    public static function countAllLogs(int $uni_id, ?string $search = null, ?string $action = null): int {
        try {
            $db = Database::getInstance();
            
            $sql = "
                SELECT COUNT(*) as total 
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.university_id = :uni_id
            ";
            
            $params = ['uni_id' => $uni_id];

            if (!empty($search)) {
                $sql .= " AND (LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(u.student_id) LIKE LOWER(:search) OR LOWER(al.action) LIKE LOWER(:search) OR LOWER(al.details) LIKE LOWER(:search))";
                $params['search'] = '%' . $search . '%';
            }

            if (!empty($action)) {
                $sql .= " AND al.action = :action";
                $params['action'] = $action;
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("AuditLog::countAllLogs error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get distinct action types in the log for filtering.
     * 
     * @param int $uni_id
     * @return array
     */
    public static function getDistinctActions(int $uni_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT DISTINCT action 
                FROM audit_logs 
                WHERE university_id = :uni_id 
                ORDER BY action ASC
            ");
            $stmt->execute(['uni_id' => $uni_id]);
            return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (PDOException $e) {
            error_log("AuditLog::getDistinctActions error: " . $e->getMessage());
            return [];
        }
    }
}
