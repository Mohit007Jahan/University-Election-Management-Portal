<?php
/**
 * University Election Management Platform (UEMP)
 * DebateEvent Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class DebateEvent {
    /**
     * Create a new debate event.
     * 
     * @param array $data
     * @return int Inserted ID or 0
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO debate_events (election_id, title, description, event_date, location)
                VALUES (:election_id, :title, :description, :event_date, :location)
            ");
            
            $success = $stmt->execute([
                'election_id' => (int)$data['election_id'],
                'title'       => trim($data['title']),
                'description' => trim($data['description'] ?? ''),
                'event_date'  => $data['event_date'],
                'location'    => trim($data['location'])
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("DebateEvent::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Delete a debate event by ID.
     * 
     * @param int $id
     * @return bool
     */
    public static function delete(int $id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "DELETE FROM debate_events WHERE id = :id";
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
            error_log("DebateEvent::delete error: " . $e->getMessage());
            return false;
        }
    }

    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT d.*, e.title as election_title, e.university_id
                FROM debate_events d
                JOIN elections e ON d.election_id = e.id
                WHERE d.id = :id LIMIT 1
            ");
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            error_log("DebateEvent::findById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Update an existing debate event with strict https:// livestream URL validation.
     */
    public static function update(int $id, array $data, ?int $university_id = null): bool {
        $url = trim((string)($data['livestream_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https://#i', $url)) {
            return false;
        }
        try {
            $db = Database::getInstance();
            $sql = "
                UPDATE debate_events
                SET title = :title, description = :description, event_date = :event_date,
                    location = :location, livestream_url = :livestream_url
                WHERE id = :id
            ";
            $params = [
                'title'          => trim((string)$data['title']),
                'description'    => trim((string)($data['description'] ?? '')),
                'event_date'     => $data['event_date'],
                'location'       => trim((string)$data['location']),
                'livestream_url' => $url !== '' ? $url : null,
                'id'             => $id,
            ];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND election_id IN (SELECT id FROM elections WHERE university_id = :uni_id)";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            return $stmt->execute($params) && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("DebateEvent::update error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Find debates by election ID.
     * 
     * @param int $election_id
     * @return array
     */
    public static function findByElection(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT d.*, e.title as election_title
                FROM debate_events d
                JOIN elections e ON d.election_id = e.id
                WHERE d.election_id = :election_id
                ORDER BY d.event_date ASC
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("DebateEvent::findByElection error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Find all debates by university ID.
     * 
     * @param int $uni_id
     * @return array
     */
    public static function findAllByUniversity(int $uni_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT d.*, e.title as election_title, e.status as election_status
                FROM debate_events d
                JOIN elections e ON d.election_id = e.id
                WHERE e.university_id = :uni_id
                ORDER BY d.event_date ASC
            ");
            $stmt->execute(['uni_id' => $uni_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("DebateEvent::findAllByUniversity error: " . $e->getMessage());
            return [];
        }
    }
}
