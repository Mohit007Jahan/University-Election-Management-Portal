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
     * Strict election lifecycle state machine transitions.
     * Note: result_verification -> result_publication is reserved for Election Commissioners.
     */
    public const ALLOWED_TRANSITIONS = [
        'draft'                  => ['registration_open', 'candidate_application', 'archive'],
        'registration_open'      => ['candidate_application', 'archive'],
        'candidate_application'  => ['candidate_verification', 'archive'],
        'candidate_verification' => ['campaign_period', 'voting_period'],
        'campaign_period'        => ['voting_period'],
        'voting_period'          => ['result_verification'],
        'result_verification'    => ['result_publication'],
        'result_publication'     => ['archive'],
        'archive'                => [],
    ];

    /**
     * Statuses where election rules, positions, and candidate rosters are locked.
     */
    public const LOCKED_STATUSES = [
        'voting_period',
        'result_verification',
        'result_publication',
        'archive',
    ];

    /**
     * Check whether transitioning from $from to $to is permitted by the lifecycle state machine.
     */
    public static function canTransition(string $from, string $to): bool {
        return in_array($to, self::ALLOWED_TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Check whether an election is locked against structural/rule edits.
     */
    public static function isLocked(string $status): bool {
        return in_array($status, self::LOCKED_STATUSES, true);
    }

    /**
     * Validate that start_time and end_time parse cleanly and start_time < end_time.
     */
    public static function hasValidWindow(string $start_time, string $end_time): bool {
        $start = strtotime($start_time);
        $end = strtotime($end_time);
        return $start !== false && $end !== false && $start < $end;
    }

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
                WHERE university_id = :university_id AND status = 'voting_period' 
                ORDER BY start_time ASC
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
                INSERT INTO elections (university_id, title, description, start_time, end_time, status, scope, allowed_faculties, allowed_departments, allowed_batches, prevent_dummy_votes, created_by)
                VALUES (:university_id, :title, :description, :start_time, :end_time, :status, :scope, :allowed_faculties, :allowed_departments, :allowed_batches, :prevent_dummy_votes, :created_by)
            ");
            $stmt->bindValue(':university_id', (int)$data['university_id'], PDO::PARAM_INT);
            $stmt->bindValue(':title', (string)$data['title'], PDO::PARAM_STR);
            $stmt->bindValue(':description', $data['description'] ?? null, isset($data['description']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':start_time', (string)$data['start_time'], PDO::PARAM_STR);
            $stmt->bindValue(':end_time', (string)$data['end_time'], PDO::PARAM_STR);
            $stmt->bindValue(':status', (string)($data['status'] ?? 'draft'), PDO::PARAM_STR);
            $stmt->bindValue(':scope', (string)($data['scope'] ?? 'university'), PDO::PARAM_STR);
            $stmt->bindValue(':allowed_faculties', $data['allowed_faculties'] ?? null, isset($data['allowed_faculties']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':allowed_departments', $data['allowed_departments'] ?? null, isset($data['allowed_departments']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':allowed_batches', $data['allowed_batches'] ?? null, isset($data['allowed_batches']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':prevent_dummy_votes', !empty($data['prevent_dummy_votes']), PDO::PARAM_BOOL);
            $stmt->bindValue(':created_by', (int)$data['created_by'], PDO::PARAM_INT);
            $success = $stmt->execute();
            if (!$success) {
                return 0;
            }
            $new_id = (int)$db->lastInsertId();
            if ($new_id > 0) {
                self::syncAllowedDepartments($new_id, (string)($data['allowed_departments'] ?? ''));
                self::syncAllowedBatches($new_id, (string)($data['allowed_batches'] ?? ''));
            }
            return $new_id;
        } catch (PDOException $e) {
            error_log("Election::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Transition election status.
     * 
     * @param int $id
     * @param string $status Valid election_status enum literal
     * @param int|null $university_id
     * @return bool
     */
    public static function updateStatus(int $id, string $status, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "UPDATE elections SET status = :status WHERE id = :id";
            $params = ['status' => $status, 'id' => $id];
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
    public static function delete(int $id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "DELETE FROM elections WHERE id = :id";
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
    public static function update(int $id, array $data, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "
                UPDATE elections 
                SET title = :title, description = :description, 
                    start_time = :start_time, end_time = :end_time,
                    scope = :scope, allowed_faculties = :allowed_faculties,
                    allowed_departments = :allowed_departments,
                    allowed_batches = :allowed_batches, prevent_dummy_votes = :prevent_dummy_votes
                WHERE id = :id
            ";
            $params = [
                'title'               => $data['title'],
                'description'         => $data['description'] ?? null,
                'start_time'          => $data['start_time'],
                'end_time'            => $data['end_time'],
                'scope'               => $data['scope'] ?? 'university',
                'allowed_faculties'   => $data['allowed_faculties'] ?? null,
                'allowed_departments' => $data['allowed_departments'] ?? null,
                'allowed_batches'     => $data['allowed_batches'] ?? null,
                'prevent_dummy_votes' => (isset($data['prevent_dummy_votes']) && $data['prevent_dummy_votes']) ? 1 : 0,
                'id'                  => $id
            ];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            $stmt->bindValue(':title', (string)$data['title'], PDO::PARAM_STR);
            $stmt->bindValue(':description', $data['description'] ?? null, isset($data['description']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':start_time', (string)$data['start_time'], PDO::PARAM_STR);
            $stmt->bindValue(':end_time', (string)$data['end_time'], PDO::PARAM_STR);
            $stmt->bindValue(':scope', (string)($data['scope'] ?? 'university'), PDO::PARAM_STR);
            $stmt->bindValue(':allowed_faculties', $data['allowed_faculties'] ?? null, isset($data['allowed_faculties']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':allowed_departments', $data['allowed_departments'] ?? null, isset($data['allowed_departments']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':allowed_batches', $data['allowed_batches'] ?? null, isset($data['allowed_batches']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':prevent_dummy_votes', !empty($data['prevent_dummy_votes']), PDO::PARAM_BOOL);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            if ($university_id !== null && $university_id > 0) {
                $stmt->bindValue(':uni_id', $university_id, PDO::PARAM_INT);
            }
            $ok = $stmt->execute();
            if ($ok) {
                self::syncAllowedDepartments($id, (string)($data['allowed_departments'] ?? ''));
                self::syncAllowedBatches($id, (string)($data['allowed_batches'] ?? ''));
            }
            return $ok;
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
                WHERE university_id = :university_id AND status = 'voting_period' 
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
     * Auto-transition election statuses based on current UTC time (intended for CLI cron).
     * ONLY elections in 'campaign_period' auto-open into 'voting_period' (never 'draft').
     * Elections in 'voting_period' past end_time transition to 'result_verification'.
     * 
     * @return int Number of elections transitioned
     */
    public static function autoUpdateStatuses(): int {
        try {
            $db = Database::getInstance();
            $now_utc = gmdate('Y-m-d H:i:sP');
            $transitioned = 0;

            // Only auto-open elections that completed preparation and entered 'campaign_period'
            $stmt = $db->prepare("
                UPDATE elections 
                SET status = 'voting_period' 
                WHERE status = 'campaign_period'
                  AND start_time <= :now_start 
                  AND end_time > :now_end
            ");
            $stmt->execute(['now_start' => $now_utc, 'now_end' => $now_utc]);
            $transitioned += $stmt->rowCount();

            // Close voting once end_time has passed
            $stmt2 = $db->prepare("
                UPDATE elections 
                SET status = 'result_verification' 
                WHERE status = 'voting_period' 
                  AND end_time <= :now_close
            ");
            $stmt2->execute(['now_close' => $now_utc]);
            $transitioned += $stmt2->rowCount();

            return $transitioned;
        } catch (PDOException $e) {
            error_log("Election::autoUpdateStatuses error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Verify if a user is eligible to vote or run in a specific election.
     * Supports 'university', 'faculty', 'department', and 'batch' scopes.
     * Fails CLOSED on any unknown or misconfigured scope.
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
            $stmt = $db->prepare("
                SELECT u.id, u.university_id, u.department_id, u.batch_id, u.status, d.faculty_id
                FROM users u
                LEFT JOIN departments d ON u.department_id = d.id
                WHERE u.id = :id LIMIT 1
            ");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();
            
            if (!$user || $user['status'] !== 'verified' || (int)$user['university_id'] !== (int)$election['university_id']) {
                return false;
            }
            
            $scope = $election['scope'] ?? '';
            if ($scope === 'university') {
                return true;
            }

            if ($scope === 'faculty') {
                if (empty($election['allowed_faculties']) || empty($user['faculty_id'])) {
                    return false;
                }
                $allowed_facs = array_values(array_filter(array_map('intval', explode(',', $election['allowed_faculties'])), fn($id) => $id > 0));
                return !empty($allowed_facs) && in_array((int)$user['faculty_id'], $allowed_facs, true);
            }

            if ($scope === 'department') {
                $allowed_depts = self::getAllowedDepartmentIds((int)$election['id'], (string)($election['allowed_departments'] ?? ''));
                if (empty($allowed_depts) || empty($user['department_id'])) {
                    return false;
                }
                return in_array((int)$user['department_id'], $allowed_depts, true);
            }

            if ($scope === 'batch') {
                $allowed_batches = self::getAllowedBatchIds((int)$election['id'], (string)($election['allowed_batches'] ?? ''));
                if (empty($allowed_batches) || empty($user['batch_id'])) {
                    return false;
                }
                return in_array((int)$user['batch_id'], $allowed_batches, true);
            }
            
            // Fail CLOSED on any unknown scope value
            return false;
        } catch (PDOException $e) {
            error_log("Election::isUserEligible error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Synchronize normalized election_allowed_departments junction rows.
     */
    public static function syncAllowedDepartments(int $election_id, string $csv_ids): void {
        if ($election_id <= 0) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $csv_ids)), fn($v) => $v > 0)));
        try {
            $db = Database::getInstance();
            $db->prepare("DELETE FROM election_allowed_departments WHERE election_id = :eid")->execute(['eid' => $election_id]);
            if (!empty($ids)) {
                $ins = $db->prepare("INSERT INTO election_allowed_departments (election_id, department_id) VALUES (:eid, :did) ON CONFLICT DO NOTHING");
                if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $ins = $db->prepare("INSERT OR IGNORE INTO election_allowed_departments (election_id, department_id) VALUES (:eid, :did)");
                }
                foreach ($ids as $did) {
                    $ins->execute(['eid' => $election_id, 'did' => $did]);
                }
            }
        } catch (Throwable $e) {
            error_log("Election::syncAllowedDepartments error: " . $e->getMessage());
        }
    }

    /**
     * Synchronize normalized election_allowed_batches junction rows.
     */
    public static function syncAllowedBatches(int $election_id, string $csv_ids): void {
        if ($election_id <= 0) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $csv_ids)), fn($v) => $v > 0)));
        try {
            $db = Database::getInstance();
            $db->prepare("DELETE FROM election_allowed_batches WHERE election_id = :eid")->execute(['eid' => $election_id]);
            if (!empty($ids)) {
                $ins = $db->prepare("INSERT INTO election_allowed_batches (election_id, batch_id) VALUES (:eid, :bid) ON CONFLICT DO NOTHING");
                if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $ins = $db->prepare("INSERT OR IGNORE INTO election_allowed_batches (election_id, batch_id) VALUES (:eid, :bid)");
                }
                foreach ($ids as $bid) {
                    $ins->execute(['eid' => $election_id, 'bid' => $bid]);
                }
            }
        } catch (Throwable $e) {
            error_log("Election::syncAllowedBatches error: " . $e->getMessage());
        }
    }

    /**
     * Read allowed department IDs (junction-first, falls back to legacy CSV column).
     */
    public static function getAllowedDepartmentIds(int $election_id, string $fallback_csv = ''): array {
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT department_id FROM election_allowed_departments WHERE election_id = :eid");
            $st->execute(['eid' => $election_id]);
            $rows = array_values(array_filter(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []), fn($v) => $v > 0));
            if (!empty($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            error_log("Election::getAllowedDepartmentIds error: " . $e->getMessage());
        }
        return array_values(array_filter(array_map('intval', explode(',', $fallback_csv)), fn($v) => $v > 0));
    }

    /**
     * Read allowed batch IDs (junction-first, falls back to legacy CSV column).
     */
    public static function getAllowedBatchIds(int $election_id, string $fallback_csv = ''): array {
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT batch_id FROM election_allowed_batches WHERE election_id = :eid");
            $st->execute(['eid' => $election_id]);
            $rows = array_values(array_filter(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []), fn($v) => $v > 0));
            if (!empty($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            error_log("Election::getAllowedBatchIds error: " . $e->getMessage());
        }
        return array_values(array_filter(array_map('intval', explode(',', $fallback_csv)), fn($v) => $v > 0));
    }
}
