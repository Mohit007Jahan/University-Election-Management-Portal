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
     * Fetch overall voter turnout metrics for a specific election.
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array Turnout count data
     */
    public static function getTurnoutStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            
            // Total verified student voters
            $stmt1 = $db->prepare("
                SELECT COUNT(*) as total_voters 
                FROM users 
                WHERE university_id = :uni_id AND role_id = 4 AND status = 'verified'
            ");
            $stmt1->execute(['uni_id' => $university_id]);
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
                'turnout_rate' => $total_voters > 0 ? round(($voted_count / $total_voters) * 100, 1) : 0
            ];
        } catch (PDOException $e) {
            error_log("Result::getTurnoutStats error: " . $e->getMessage());
            return ['total_voters' => 0, 'voted_count' => 0, 'turnout_rate' => 0];
        }
    }

    /**
     * Fetch turnout stats grouped by Department.
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getDepartmentStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT d.name as department_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN departments d ON u.department_id = d.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND u.role_id = 4 AND u.status = 'verified'
                GROUP BY d.id, d.name
                ORDER BY d.name ASC
            ");
            $stmt->execute(['uni_id' => $university_id, 'election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getDepartmentStats error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch turnout stats grouped by Batch.
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getBatchStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT b.name as batch_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN batches b ON u.batch_id = b.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND u.role_id = 4 AND u.status = 'verified'
                GROUP BY b.id, b.name
                ORDER BY b.name ASC
            ");
            $stmt->execute(['uni_id' => $university_id, 'election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getBatchStats error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch turnout stats grouped by Faculty.
     * 
     * @param int $election_id
     * @param int $university_id
     * @return array
     */
    public static function getFacultyStats(int $election_id, int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT f.name as faculty_name, 
                       COUNT(DISTINCT u.id) as total_students,
                       COUNT(DISTINCT vl.user_id) as voted_students
                FROM users u
                JOIN departments d ON u.department_id = d.id
                JOIN faculties f ON d.faculty_id = f.id
                LEFT JOIN vote_logs vl ON u.id = vl.user_id AND vl.election_id = :election_id
                WHERE u.university_id = :uni_id AND u.role_id = 4 AND u.status = 'verified'
                GROUP BY f.id, f.name
                ORDER BY f.name ASC
            ");
            $stmt->execute(['uni_id' => $university_id, 'election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Result::getFacultyStats error: " . $e->getMessage());
            return [];
        }
    }
}

