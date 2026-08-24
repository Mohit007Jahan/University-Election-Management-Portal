<?php
/**
 * University Election Management Platform (UEMP)
 * Candidate & Application Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Candidate {
    /**
     * Retrieve candidate registry card details by ID.
     * 
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT c.*, u.full_name, u.student_id, u.photo as user_photo, p.name as position_name 
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                WHERE c.id = :id 
                LIMIT 1
            ");
            $stmt->execute(['id' => $id]);
            $candidate = $stmt->fetch();
            return $candidate ?: null;
        } catch (PDOException $e) {
            error_log("Candidate::findById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch list of approved candidates running in a specific election.
     * 
     * @param int $election_id
     * @return array
     */
    public static function findCandidatesByElection(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT c.*, u.full_name, u.photo as user_photo, u.photo as photo, p.name as position_name, d.name as dept_name, b.name as batch_name, ca.manifesto 
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                JOIN candidate_applications ca ON c.application_id = ca.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                LEFT JOIN batches b ON u.batch_id = b.id 
                WHERE c.election_id = :election_id
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Candidate::findCandidatesByElection error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Submit candidate application form.
     * 
     * @param array $data
     * @return int Inserted ID or 0 on failure
     */
    public static function createApplication(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO candidate_applications (user_id, election_id, position_id, manifesto, photo, status)
                VALUES (:user_id, :election_id, :position_id, :manifesto, :photo, :status)
            ");
            
            $success = $stmt->execute([
                'user_id'     => $data['user_id'],
                'election_id' => $data['election_id'],
                'position_id' => $data['position_id'],
                'manifesto'   => $data['manifesto'],
                'photo'       => $data['photo'] ?? null,
                'status'      => $data['status'] ?? 'pending'
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("Candidate::createApplication error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Retrieve all candidate applications for an election with user info joined.
     * 
     * @param int $election_id
     * @return array
     */
    public static function findApplicationsByElection(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT ca.*, u.full_name, u.student_id, u.email, u.photo as user_photo, 
                       u.phone, p.name as position_name, d.name as dept_name, b.name as batch_name 
                FROM candidate_applications ca 
                JOIN users u ON ca.user_id = u.id 
                JOIN positions p ON ca.position_id = p.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                LEFT JOIN batches b ON u.batch_id = b.id 
                WHERE ca.election_id = :election_id 
                ORDER BY ca.created_at DESC
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Candidate::findApplicationsByElection error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Retrieve pending candidate applications for an election.
     * 
     * @param int $election_id
     * @return array
     */
    public static function findPendingApplications(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT ca.*, u.full_name, u.student_id, u.email, u.photo as user_photo, 
                       p.name as position_name 
                FROM candidate_applications ca 
                JOIN users u ON ca.user_id = u.id 
                JOIN positions p ON ca.position_id = p.id 
                WHERE ca.election_id = :election_id AND ca.status = 'pending' 
                ORDER BY ca.created_at ASC
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Candidate::findPendingApplications error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Approve a candidate application and create entry in candidates table.
     * Uses a transaction to ensure both operations succeed or fail together.
     * 
     * @param int $application_id
     * @return bool
     */
    public static function approveApplication(int $application_id): bool {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            // Update application status
            $stmt = $db->prepare("
                UPDATE candidate_applications 
                SET status = 'approved' 
                WHERE id = :id
            ");
            $stmt->execute(['id' => $application_id]);

            // Fetch application details to create candidate record
            $stmt2 = $db->prepare("
                SELECT user_id, election_id, position_id, manifesto, photo 
                FROM candidate_applications 
                WHERE id = :id
            ");
            $stmt2->execute(['id' => $application_id]);
            $app = $stmt2->fetch();

            if (!$app) {
                $db->rollBack();
                return false;
            }

            // Insert into candidates table
            $stmt3 = $db->prepare("
                INSERT INTO candidates (application_id, user_id, election_id, position_id) 
                VALUES (:application_id, :user_id, :election_id, :position_id)
            ");
            $stmt3->execute([
                'application_id' => $application_id,
                'user_id'        => $app['user_id'],
                'election_id'    => $app['election_id'],
                'position_id'    => $app['position_id']
            ]);

            $db->commit();
            return true;
        } catch (PDOException $e) {
            if (isset($db)) {
                $db->rollBack();
            }
            error_log("Candidate::approveApplication error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Reject a candidate application with a reason.
     * 
     * @param int $application_id
     * @param string $reason
     * @return bool
     */
    public static function rejectApplication(int $application_id, string $reason): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE candidate_applications 
                SET status = 'rejected', rejected_reason = :reason 
                WHERE id = :id
            ");
            return $stmt->execute(['reason' => $reason, 'id' => $application_id]);
        } catch (PDOException $e) {
            error_log("Candidate::rejectApplication error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if a user has already applied for a specific election.
     * 
     * @param int $user_id
     * @param int $election_id
     * @return array|null The application record or null
     */
    public static function findApplicationByUser(int $user_id, int $election_id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM candidate_applications 
                WHERE user_id = :user_id AND election_id = :election_id 
                LIMIT 1
            ");
            $stmt->execute(['user_id' => $user_id, 'election_id' => $election_id]);
            $app = $stmt->fetch();
            return $app ?: null;
        } catch (PDOException $e) {
            error_log("Candidate::findApplicationByUser error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Count approved candidates for an election.
     * 
     * @param int $election_id
     * @return int
     */
    public static function countByElection(int $election_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT COUNT(*) as total 
                FROM candidates 
                WHERE election_id = :election_id
            ");
            $stmt->execute(['election_id' => $election_id]);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("Candidate::countByElection error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Fetch paginated list of approved candidates running in a specific election.
     * 
     * @param int $election_id
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public static function findCandidatesByElectionPaginated(int $election_id, int $limit, int $offset): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT c.*, u.full_name, u.photo as user_photo, u.photo as photo, p.name as position_name, d.name as dept_name, b.name as batch_name, ca.manifesto 
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                JOIN candidate_applications ca ON c.application_id = ca.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                LEFT JOIN batches b ON u.batch_id = b.id 
                WHERE c.election_id = :election_id
                ORDER BY p.name ASC, u.full_name ASC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':election_id', $election_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Candidate::findCandidatesByElectionPaginated error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create a candidate directly by administrator (bypassing student submission workflow).
     * 
     * @param array $data ['user_id', 'election_id', 'position_id', 'manifesto', 'photo']
     * @return bool
     */
    public static function createDirectCandidate(array $data): bool {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            // 1. Insert approved application
            $stmt = $db->prepare("
                INSERT INTO candidate_applications (user_id, election_id, position_id, manifesto, photo, status)
                VALUES (:user_id, :election_id, :position_id, :manifesto, :photo, 'approved')
            ");
            
            $stmt->execute([
                'user_id'     => (int)$data['user_id'],
                'election_id' => (int)$data['election_id'],
                'position_id' => (int)$data['position_id'],
                'manifesto'   => trim($data['manifesto']),
                'photo'       => $data['photo'] ?? null
            ]);

            $application_id = (int)$db->lastInsertId();

            if ($application_id <= 0) {
                $db->rollBack();
                return false;
            }

            // 2. Insert candidate
            $stmt2 = $db->prepare("
                INSERT INTO candidates (application_id, user_id, election_id, position_id) 
                VALUES (:application_id, :user_id, :election_id, :position_id)
            ");
            
            $stmt2->execute([
                'application_id' => $application_id,
                'user_id'        => (int)$data['user_id'],
                'election_id'    => (int)$data['election_id'],
                'position_id'    => (int)$data['position_id']
            ]);

            $db->commit();
            return true;
        } catch (PDOException $e) {
            if (isset($db)) {
                $db->rollBack();
            }
            error_log("Candidate::createDirectCandidate error: " . $e->getMessage());
            return false;
        }
    }
}

