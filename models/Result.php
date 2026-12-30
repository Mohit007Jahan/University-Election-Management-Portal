<?php
/**
 * University Election Management Platform (UEMP)
 * Analytics & Reporting Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Result {
    /**
     * Build a SQL WHERE snippet restricting eligible student rows to the election's scope.
     * Fails CLOSED when scope is unknown or required IDs are empty.
     */
    private static function buildScopeFilter(array $election, array &$params, string $alias = 'u'): string {
        $scope = $election['scope'] ?? 'university';
        if ($scope === 'university') {
            return '';
        }
        if ($scope === 'faculty') {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string)($election['allowed_faculties'] ?? ''))), fn($id) => $id > 0));
            if (empty($ids)) return ' AND 1=0';
            $ph = [];
            foreach ($ids as $i => $id) {
                $k = "scope_fac_$i";
                $ph[] = ":$k";
                $params[$k] = $id;
            }
            return " AND {$alias}.department_id IN (SELECT id FROM departments WHERE faculty_id IN (" . implode(',', $ph) . "))";
        }
        if ($scope === 'department') {
            require_once __DIR__ . '/Election.php';
            $ids = !empty($election['id'])
                ? Election::getAllowedDepartmentIds((int)$election['id'], (string)($election['allowed_departments'] ?? ''))
                : array_values(array_filter(array_map('intval', explode(',', (string)($election['allowed_departments'] ?? ''))), fn($id) => $id > 0));
            if (empty($ids)) return ' AND 1=0';
            $ph = [];
            foreach ($ids as $i => $id) {
                $k = "scope_dept_$i";
                $ph[] = ":$k";
                $params[$k] = $id;
            }
            return " AND {$alias}.department_id IN (" . implode(',', $ph) . ")";
        }
        if ($scope === 'batch') {
            require_once __DIR__ . '/Election.php';
            $ids = !empty($election['id'])
                ? Election::getAllowedBatchIds((int)$election['id'], (string)($election['allowed_batches'] ?? ''))
                : array_values(array_filter(array_map('intval', explode(',', (string)($election['allowed_batches'] ?? ''))), fn($id) => $id > 0));
            if (empty($ids)) return ' AND 1=0';
            $ph = [];
            foreach ($ids as $i => $id) {
                $k = "scope_batch_$i";
                $ph[] = ":$k";
                $params[$k] = $id;
            }
            return " AND {$alias}.batch_id IN (" . implode(',', $ph) . ")";
        }
        return ' AND 1=0';
    }

    /**
     * Fetch overall voter turnout metrics for a specific election (scope-aware).
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array Turnout count data
     */
    public static function getTurnoutStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();

            $stmt_el = $db->prepare("SELECT id, scope, allowed_faculties, allowed_departments, allowed_batches FROM elections WHERE id = :eid AND university_id = :uni_id LIMIT 1");
            $stmt_el->execute(['eid' => $election_id, 'uni_id' => $university_id]);
            $election = $stmt_el->fetch() ?: ['scope' => 'university'];

            $params = ['uni_id' => $university_id];
            $scope_sql = self::buildScopeFilter($election, $params, 'u');

            // Total eligible verified student voters within election scope
            $stmt1 = $db->prepare("
                SELECT COUNT(*) as total_voters 
                FROM users u
                JOIN roles r ON u.role_id = r.id
                WHERE u.university_id = :uni_id AND r.name = 'student' AND u.status = 'verified' $scope_sql
            ");
            $stmt1->execute($params);
            $total_voters = (int)$stmt1->fetch()['total_voters'];

            // Total votes cast (number of distinct students in vote_logs)
            $stmt2 = $db->prepare("
                SELECT COUNT(DISTINCT user_id) as voted_count 
                FROM vote_logs 
                WHERE election_id = :election_id
            ");
            $stmt2->execute(['election_id' => $election_id]);
            $voted_count = (int)$stmt2->fetch()['voted_count'];

            return [
                'total_voters' => $total_voters,
                'voted_count'  => $voted_count,
                'turnout_rate' => $total_voters > 0 ? min(100.0, round(($voted_count / $total_voters) * 100, 1)) : 0
            ];
        } catch (PDOException $e) {
            error_log("Result::getTurnoutStats error: " . $e->getMessage());
            return ['total_voters' => 0, 'voted_count' => 0, 'turnout_rate' => 0];
        }
    }

    /**
     * Fetch turnout stats grouped by Department (scope-aware).
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getDepartmentStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt_el = $db->prepare("SELECT id, scope, allowed_faculties, allowed_departments, allowed_batches FROM elections WHERE id = :eid AND university_id = :uni_id LIMIT 1");
            $stmt_el->execute(['eid' => $election_id, 'uni_id' => $university_id]);
            $election = $stmt_el->fetch() ?: ['scope' => 'university'];

            $params = ['uni_id' => $university_id, 'election_id' => $election_id];
            $scope_sql = self::buildScopeFilter($election, $params, 'u');

            $stmt = $db->prepare("
                SELECT d.name as department_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN roles r ON u.role_id = r.id
                JOIN departments d ON u.department_id = d.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND r.name = 'student' AND u.status = 'verified' $scope_sql
                GROUP BY d.id, d.name
                ORDER BY d.name ASC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getDepartmentStats error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch turnout stats grouped by Batch (scope-aware).
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getBatchStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt_el = $db->prepare("SELECT id, scope, allowed_faculties, allowed_departments, allowed_batches FROM elections WHERE id = :eid AND university_id = :uni_id LIMIT 1");
            $stmt_el->execute(['eid' => $election_id, 'uni_id' => $university_id]);
            $election = $stmt_el->fetch() ?: ['scope' => 'university'];

            $params = ['uni_id' => $university_id, 'election_id' => $election_id];
            $scope_sql = self::buildScopeFilter($election, $params, 'u');

            $stmt = $db->prepare("
                SELECT b.name as batch_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN roles r ON u.role_id = r.id
                JOIN batches b ON u.batch_id = b.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND r.name = 'student' AND u.status = 'verified' $scope_sql
                GROUP BY b.id, b.name
                ORDER BY b.name ASC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getBatchStats error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch turnout stats grouped by Faculty (scope-aware).
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getFacultyStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt_el = $db->prepare("SELECT id, scope, allowed_faculties, allowed_departments, allowed_batches FROM elections WHERE id = :eid AND university_id = :uni_id LIMIT 1");
            $stmt_el->execute(['eid' => $election_id, 'uni_id' => $university_id]);
            $election = $stmt_el->fetch() ?: ['scope' => 'university'];

            $params = ['uni_id' => $university_id, 'election_id' => $election_id];
            $scope_sql = self::buildScopeFilter($election, $params, 'u');

            $stmt = $db->prepare("
                SELECT f.name as faculty_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN roles r ON u.role_id = r.id
                JOIN departments d ON u.department_id = d.id
                JOIN faculties f ON d.faculty_id = f.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND r.name = 'student' AND u.status = 'verified' $scope_sql
                GROUP BY f.id, f.name
                ORDER BY f.name ASC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getFacultyStats error: " . $e->getMessage());
            return [];
        }
    }
}

