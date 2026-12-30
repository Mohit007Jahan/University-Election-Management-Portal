<?php
/**
 * University Election Management Platform (UEMP)
 * Campaign Page Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class CampaignPage {
    /**
     * Find campaign page by candidate ID.
     * 
     * @param int $candidate_id
     * @return array|null
     */
    public static function findByCandidateId(int $candidate_id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT id, candidate_id, banner, biography, experience, manifesto, achievements, vision, mission, created_at, updated_at
                FROM campaign_pages
                WHERE candidate_id = :candidate_id
                LIMIT 1
            ");
            $stmt->execute(['candidate_id' => $candidate_id]);
            $page = $stmt->fetch();
            return $page ?: null;
        } catch (PDOException $e) {
            error_log("CampaignPage::findByCandidateId error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Create a campaign page record.
     * 
     * @param array $data
     * @return int Inserted ID or 0
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO campaign_pages (candidate_id, banner, biography, experience, manifesto, achievements, vision, mission)
                VALUES (:candidate_id, :banner, :biography, :experience, :manifesto, :achievements, :vision, :mission)
            ");
            
            $success = $stmt->execute([
                'candidate_id' => $data['candidate_id'],
                'banner'       => $data['banner'] ?? null,
                'biography'    => $data['biography'] ?? null,
                'experience'   => $data['experience'] ?? null,
                'manifesto'    => $data['manifesto'] ?? null,
                'achievements' => $data['achievements'] ?? null,
                'vision'       => $data['vision'] ?? null,
                'mission'      => $data['mission'] ?? null
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("CampaignPage::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Update an existing candidate's campaign page.
     * 
     * @param int $candidate_id
     * @param array $data
     * @return bool
     */
    public static function update(int $candidate_id, array $data): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                UPDATE campaign_pages 
                SET banner = :banner, 
                    biography = :biography, 
                    experience = :experience, 
                    manifesto = :manifesto, 
                    achievements = :achievements, 
                    vision = :vision, 
                    mission = :mission,
                    updated_at = CURRENT_TIMESTAMP
                WHERE candidate_id = :candidate_id
            ");
            
            return $stmt->execute([
                'candidate_id' => $candidate_id,
                'banner'       => $data['banner'] ?? null,
                'biography'    => $data['biography'] ?? null,
                'experience'   => $data['experience'] ?? null,
                'manifesto'    => $data['manifesto'] ?? null,
                'achievements' => $data['achievements'] ?? null,
                'vision'       => $data['vision'] ?? null,
                'mission'      => $data['mission'] ?? null
            ]);
        } catch (PDOException $e) {
            error_log("CampaignPage::update error: " . $e->getMessage());
            return false;
        }
    }
}
