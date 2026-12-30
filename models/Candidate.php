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
                SELECT c.*, u.full_name, u.photo as user_photo, COALESCE(ca.photo, u.photo) as photo, p.name as position_name, d.name as dept_name, b.name as batch_name, ca.manifesto 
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
    public static function approveApplication(int $application_id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            // Verify application exists (and belongs to tenant when specified)
            $sql_fetch = "
                SELECT ca.user_id, ca.election_id, ca.position_id, ca.manifesto, ca.photo
                FROM candidate_applications ca
                JOIN elections e ON ca.election_id = e.id
                WHERE ca.id = :id
            ";
            $params_fetch = ['id' => $application_id];
            if ($university_id !== null && $university_id > 0) {
                $sql_fetch .= " AND e.university_id = :uni_id";
                $params_fetch['uni_id'] = $university_id;
            }
            $stmt_fetch = $db->prepare($sql_fetch);
            $stmt_fetch->execute($params_fetch);
            $app = $stmt_fetch->fetch();

            if (!$app) {
                $db->rollBack();
                return false;
            }

            // Atomically claim ONLY a 'pending' application (prevents race/re-approval of rejected apps)
            $stmt = $db->prepare("
                UPDATE candidate_applications 
                SET status = 'approved' 
                WHERE id = :id AND status = 'pending'
            ");
            $stmt->execute(['id' => $application_id]);
            if ($stmt->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }

            // Prevent same user from holding 2 approved candidacies in the same election
            $stmt_dup = $db->prepare("
                SELECT 1 FROM candidates
                WHERE user_id = :uid AND election_id = :eid
                LIMIT 1
            ");
            $stmt_dup->execute(['uid' => $app['user_id'], 'eid' => $app['election_id']]);
            if ($stmt_dup->fetchColumn()) {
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
            if (isset($db) && $db->inTransaction()) {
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
    public static function rejectApplication(int $application_id, string $reason, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "
                UPDATE candidate_applications 
                SET status = 'rejected', rejected_reason = :reason 
                WHERE id = :id AND status = 'pending'
            ";
            $params = ['reason' => $reason, 'id' => $application_id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND election_id IN (SELECT id FROM elections WHERE university_id = :uni_id)";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Candidate::rejectApplication error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Disqualify an approved candidate (keeps row for audit/referential integrity).
     */
    public static function disqualify(int $candidate_id, string $reason, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            $sql = "
                SELECT c.id, c.application_id, c.user_id, c.election_id, e.university_id, e.title AS election_title
                FROM candidates c
                JOIN elections e ON c.election_id = e.id
                WHERE c.id = :id AND c.disqualified = FALSE
            ";
            $params = ['id' => $candidate_id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND e.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $st = $db->prepare($sql);
            $st->execute($params);
            $row = $st->fetch();
            if (!$row) {
                $db->rollBack();
                return false;
            }

            $u1 = $db->prepare("UPDATE candidates SET disqualified = TRUE, disqualification_reason = :reason WHERE id = :id");
            $u1->execute(['reason' => mb_substr(trim($reason), 0, 500, 'UTF-8'), 'id' => $candidate_id]);

            $u2 = $db->prepare("UPDATE candidate_applications SET status = 'disqualified', rejected_reason = :reason WHERE id = :app_id");
            $u2->execute(['reason' => mb_substr(trim($reason), 0, 500, 'UTF-8'), 'app_id' => $row['application_id']]);

            $db->commit();
            return true;
        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Candidate::disqualify error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch all candidacy applications submitted by a specific student.
     */
    public static function findApplicationsByUser(int $user_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT ca.*, e.title AS election_title, e.status AS election_status, p.name AS position_name
                FROM candidate_applications ca
                JOIN elections e ON ca.election_id = e.id
                JOIN positions p ON ca.position_id = p.id
                WHERE ca.user_id = :user_id
                ORDER BY ca.created_at DESC
            ");
            $stmt->execute(['user_id' => $user_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Candidate::findApplicationsByUser error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Update a student's own pending candidacy application manifesto.
     */
    public static function updatePendingApplication(int $application_id, int $user_id, string $manifesto): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE candidate_applications
                SET manifesto = :manifesto
                WHERE id = :id AND user_id = :user_id AND status = 'pending'
            ");
            return $stmt->execute([
                'manifesto' => trim($manifesto),
                'id'        => $application_id,
                'user_id'   => $user_id,
            ]) && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Candidate::updatePendingApplication error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Withdraw a student's own pending candidacy application.
     */
    public static function withdrawApplication(int $application_id, int $user_id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE candidate_applications
                SET status = 'withdrawn'
                WHERE id = :id AND user_id = :user_id AND status = 'pending'
            ");
            return $stmt->execute([
                'id'      => $application_id,
                'user_id' => $user_id,
            ]) && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Candidate::withdrawApplication error: " . $e->getMessage());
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
    public static function countByElection(int $election_id, string $search = ''): int {
        try {
            $db = Database::getInstance();
            $search = trim($search);
            if ($search !== '') {
                $stmt = $db->prepare("
                    SELECT COUNT(*) as total
                    FROM candidates c
                    JOIN users u ON c.user_id = u.id
                    JOIN positions p ON c.position_id = p.id
                    LEFT JOIN departments d ON u.department_id = d.id
                    WHERE c.election_id = :election_id
                      AND (
                          LOWER(u.full_name) LIKE LOWER(:q)
                          OR LOWER(p.name) LIKE LOWER(:q)
                          OR LOWER(COALESCE(d.name, '')) LIKE LOWER(:q)
                      )
                ");
                $stmt->execute(['election_id' => $election_id, 'q' => '%' . $search . '%']);
            } else {
                $stmt = $db->prepare("
                    SELECT COUNT(*) as total 
                    FROM candidates 
                    WHERE election_id = :election_id
                ");
                $stmt->execute(['election_id' => $election_id]);
            }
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
     * @param string $search Optional search term matching name, position, or department
     * @return array
     */
    public static function findCandidatesByElectionPaginated(int $election_id, int $limit, int $offset, string $search = ''): array {
        try {
            $db = Database::getInstance();
            $search = trim($search);
            $where = "c.election_id = :election_id";
            if ($search !== '') {
                $where .= " AND (LOWER(u.full_name) LIKE LOWER(:q) OR LOWER(p.name) LIKE LOWER(:q) OR LOWER(COALESCE(d.name, '')) LIKE LOWER(:q))";
            }
            $stmt = $db->prepare("
                SELECT c.*, u.full_name, u.photo as user_photo, COALESCE(ca.photo, u.photo) as photo,
                       p.name as position_name, d.name as dept_name, b.name as batch_name, ca.manifesto,
                       cp.id as cp_id, cp.banner as cp_banner, cp.biography as cp_biography,
                       cp.experience as cp_experience, cp.manifesto as cp_manifesto,
                       cp.achievements as cp_achievements, cp.vision as cp_vision, cp.mission as cp_mission
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                JOIN candidate_applications ca ON c.application_id = ca.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                LEFT JOIN batches b ON u.batch_id = b.id 
                LEFT JOIN campaign_pages cp ON cp.candidate_id = c.id
                WHERE $where
                ORDER BY p.name ASC, u.full_name ASC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':election_id', $election_id, PDO::PARAM_INT);
            if ($search !== '') {
                $stmt->bindValue(':q', '%' . $search . '%', PDO::PARAM_STR);
            }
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

