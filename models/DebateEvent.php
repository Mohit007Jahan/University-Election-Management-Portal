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
    public static function delete(int $id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("DELETE FROM debate_events WHERE id = :id");
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log("DebateEvent::delete error: " . $e->getMessage());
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
