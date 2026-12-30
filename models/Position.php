<?php
/**
 * University Election Management Platform (UEMP)
 * Position Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Position {
    /**
     * Retrieve position details by ID.
     * 
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT id, election_id, name, minimum_vote_limit, maximum_vote_limit, created_at
                FROM positions
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute(['id' => $id]);
            $position = $stmt->fetch();
            return $position ?: null;
        } catch (PDOException $e) {
            error_log("Position::findById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch all positions for a specific election.
     * 
     * @param int $election_id
     * @return array
     */
    public static function findByElection(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT id, election_id, name, minimum_vote_limit, maximum_vote_limit, created_at
                FROM positions
                WHERE election_id = :election_id
                ORDER BY id ASC
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Position::findByElection error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create a new position for an election.
     * 
     * @param array $data
     * @return int Inserted ID or 0 on failure
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO positions (election_id, name, minimum_vote_limit, maximum_vote_limit)
                VALUES (:election_id, :name, :minimum_vote_limit, :maximum_vote_limit)
            ");

            $success = $stmt->execute([
                'election_id'        => $data['election_id'],
                'name'               => $data['name'],
                'minimum_vote_limit' => $data['minimum_vote_limit'] ?? 1,
                'maximum_vote_limit' => $data['maximum_vote_limit'] ?? 1
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("Position::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Update a position's details.
     * 
     * @param int $id
     * @param array $data
     * @return bool
     */
    public static function update(int $id, array $data, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "
                UPDATE positions 
                SET name = :name, minimum_vote_limit = :minimum_vote_limit, maximum_vote_limit = :maximum_vote_limit 
                WHERE id = :id
            ";
            $params = [
                'name'               => $data['name'],
                'minimum_vote_limit' => $data['minimum_vote_limit'] ?? 1,
                'maximum_vote_limit' => $data['maximum_vote_limit'] ?? 1,
                'id'                 => $id
            ];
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
            error_log("Position::update error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a position by ID.
     * 
     * @param int $id
     * @return bool
     */
    public static function delete(int $id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "DELETE FROM positions WHERE id = :id";
            $params = ['id' => $id];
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
            error_log("Position::delete error: " . $e->getMessage());
            return false;
        }
    }
}
