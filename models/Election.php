<?php
/**
 * University Election Management Platform (UEMP)
 * Election Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Election {
    /**
     * Retrieve election details by ID.
     * 
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT * FROM elections WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            $election = $stmt->fetch();
            return $election ?: null;
        } catch (PDOException $e) {
            error_log("Election::findById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get the currently active election for a specific university.
     * 
     * @param int $university_id
     * @return array|null
     */
    public static function findActiveByUniversity(int $university_id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM elections 
                WHERE university_id = :university_id AND status = 'active' 
                LIMIT 1
            ");
            $stmt->execute(['university_id' => $university_id]);
            $election = $stmt->fetch();
            return $election ?: null;
        } catch (PDOException $e) {
            error_log("Election::findActiveByUniversity error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Create a new election cycle.
     * 
     * @param array $data
     * @return int
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO elections (university_id, title, description, start_time, end_time, status, scope, allowed_departments, allowed_batches, prevent_dummy_votes, created_by)
                VALUES (:university_id, :title, :description, :start_time, :end_time, :status, :scope, :allowed_departments, :allowed_batches, :prevent_dummy_votes, :created_by)
            ");
            
            $success = $stmt->execute([
                'university_id'       => $data['university_id'],
                'title'               => $data['title'],
                'description'         => $data['description'] ?? null,
                'start_time'          => $data['start_time'],
                'end_time'            => $data['end_time'],
                'status'              => $data['status'] ?? 'draft',
                'scope'               => $data['scope'] ?? 'university',
                'allowed_departments' => $data['allowed_departments'] ?? null,
                'allowed_batches'     => $data['allowed_batches'] ?? null,
                'prevent_dummy_votes' => (isset($data['prevent_dummy_votes']) && $data['prevent_dummy_votes']) ? 1 : 0,
                'created_by'          => $data['created_by']
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("Election::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Transition election status.
     * 
     * @param int $id
     * @param string $status ('draft', 'scheduled', 'active', 'closed', 'archived')
     * @return bool
     */
    public static function updateStatus(int $id, string $status): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE elections SET status = :status WHERE id = :id");
            return $stmt->execute(['status' => $status, 'id' => $id]);
        } catch (PDOException $e) {
            error_log("Election::updateStatus error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieve all elections for a university ordered by creation date.
     * 
     * @param int $university_id
     * @return array
     */
    public static function findAllByUniversity(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM elections 
                WHERE university_id = :university_id 
                ORDER BY created_at DESC
            ");
            $stmt->execute(['university_id' => $university_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Election::findAllByUniversity error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Delete an election by ID.
     * 
     * @param int $id
     * @return bool
     */
    public static function delete(int $id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("DELETE FROM elections WHERE id = :id");
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log("Election::delete error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update election details (title, description, start_time, end_time).
     * 
     * @param int $id
     * @param array $data
     * @return bool
     */
    public static function update(int $id, array $data): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE elections 
                SET title = :title, description = :description, 
                    start_time = :start_time, end_time = :end_time,
                    scope = :scope, allowed_departments = :allowed_departments,
                    allowed_batches = :allowed_batches, prevent_dummy_votes = :prevent_dummy_votes
                WHERE id = :id
            ");
            return $stmt->execute([
                'title'               => $data['title'],
                'description'         => $data['description'] ?? null,
                'start_time'          => $data['start_time'],
                'end_time'            => $data['end_time'],
                'scope'               => $data['scope'] ?? 'university',
                'allowed_departments' => $data['allowed_departments'] ?? null,
                'allowed_batches'     => $data['allowed_batches'] ?? null,
                'prevent_dummy_votes' => (isset($data['prevent_dummy_votes']) && $data['prevent_dummy_votes']) ? 1 : 0,
                'id'                  => $id
            ]);
        } catch (PDOException $e) {
            error_log("Election::update error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count elections grouped by status for a university.
     * 
     * @param int $university_id
     * @return array Associative array e.g. ['draft' => 2, 'voting_period' => 1, ...]
     */
    public static function countByStatus(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT status, COUNT(*) as count 
                FROM elections 
                WHERE university_id = :university_id 
                GROUP BY status
            ");
            $stmt->execute(['university_id' => $university_id]);
            $rows = $stmt->fetchAll();
            $counts = [];
            foreach ($rows as $row) {
                $counts[$row['status']] = (int)$row['count'];
            }
            return $counts;
        } catch (PDOException $e) {
            error_log("Election::countByStatus error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Find all elections currently in voting_period status for a university.
     * 
     * @param int $university_id
     * @return array
     */
    public static function findActiveElections(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM elections 
                WHERE university_id = :university_id AND status IN ('voting_period', 'active') 
                ORDER BY start_time ASC
            ");
            $stmt->execute(['university_id' => $university_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Election::findActiveElections error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Auto-transition election statuses based on current time.
     * Elections past start_time transition to 'voting_period'.
     * Elections past end_time transition to 'result_verification'.
     * 
     * @return int Number of elections transitioned
     */
    public static function autoUpdateStatuses(): int {
        try {
            $db = Database::getInstance();
            $transitioned = 0;

            // Transition elections that should start voting (start_time has passed)
            $stmt = $db->prepare("
                UPDATE elections 
                SET status = 'voting_period' 
                WHERE status IN ('draft', 'registration_open', 'candidate_application', 'candidate_verification', 'campaign_period') 
                  AND start_time <= NOW() 
                  AND end_time > NOW()
            ");
            $stmt->execute();
            $transitioned += $stmt->rowCount();

            // Transition elections that should close voting (end_time has passed)
            $stmt2 = $db->prepare("
                UPDATE elections 
                SET status = 'result_verification' 
                WHERE status = 'voting_period' 
                  AND end_time <= NOW()
            ");
            $stmt2->execute();
            $transitioned += $stmt2->rowCount();

            return $transitioned;
        } catch (PDOException $e) {
            error_log("Election::autoUpdateStatuses error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Verify if a user is eligible to vote in a specific election.
     * 
     * @param int $user_id
     * @param int $election_id
     * @return bool
     */
    public static function isUserEligible(int $user_id, int $election_id): bool {
        try {
            $election = self::findById($election_id);
            if (!$election) return false;
            
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, university_id, department_id, batch_id, status FROM users WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();
            
            if (!$user || $user['status'] !== 'verified' || (int)$user['university_id'] !== (int)$election['university_id']) {
                return false;
            }
            
            // Scope check
            if ($election['scope'] === 'department') {
                if (empty($election['allowed_departments'])) return false;
                $allowed_depts = array_map('intval', explode(',', $election['allowed_departments']));
                if (!in_array((int)$user['department_id'], $allowed_depts)) {
                    return false;
                }
            } elseif ($election['scope'] === 'batch') {
                if (empty($election['allowed_batches'])) return false;
                $allowed_batches = array_map('intval', explode(',', $election['allowed_batches']));
                if (!in_array((int)$user['batch_id'], $allowed_batches)) {
                    return false;
                }
            }
            
            return true;
        } catch (PDOException $e) {
            error_log("Election::isUserEligible error: " . $e->getMessage());
            return false;
        }
    }
}
