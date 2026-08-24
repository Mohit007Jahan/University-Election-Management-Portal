<?php
/**
 * University Election Management Platform (UEMP)
 * Anonymous Voting Engine Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class Vote {
    /**
     * Checks if a voter has already cast their ballot for a specific position in an election.
     * Prevents double voting by querying the decoupled voter registration log.
     * 
     * @param int $user_id
     * @param int $election_id
     * @param int $position_id
     * @return bool
     */
    public static function hasUserVoted(int $user_id, int $election_id, int $position_id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT id FROM vote_logs 
                WHERE user_id = :user_id AND election_id = :election_id AND position_id = :position_id 
                LIMIT 1
            ");
            $stmt->execute([
                'user_id'     => $user_id,
                'election_id' => $election_id,
                'position_id' => $position_id
            ]);
            return (bool)$stmt->fetch();
        } catch (PDOException $e) {
            error_log("Vote::hasUserVoted error: " . $e->getMessage());
            return true; // Safe fallback: block vote if checking fails
        }
    }

    /**
     * Casts a ballot anonymously.
     * Implements transaction isolation to separate voter identity from vote data.
     * 
     * @param int $election_id
     * @param int $position_id
     * @param int $candidate_id
     * @param int $user_id
     * @return string|null The cryptographic receipt token, or null on failure
     */
    public static function castVote(int $election_id, int $position_id, int $candidate_id, int $user_id): ?string {
        $db = Database::getInstance();

        try {
            // Begin transactional isolation block
            $db->beginTransaction();

            // 1. Double check eligibility
            if (self::hasUserVoted($user_id, $election_id, $position_id)) {
                $db->rollBack();
                return null;
            }

            // 2. Insert into the voter registry log to block double voting
            $stmt_log = $db->prepare("
                INSERT INTO vote_logs (user_id, election_id, position_id)
                VALUES (:user_id, :election_id, :position_id)
            ");
            $stmt_log->execute([
                'user_id'     => $user_id,
                'election_id' => $election_id,
                'position_id' => $position_id
            ]);

            // 3. Generate a cryptographically random receipt token
            $receipt_token = bin2hex(random_bytes(32));

            // 4. Save the receipt validation reference (no link to user_id)
            $stmt_receipt = $db->prepare("
                INSERT INTO vote_receipts (election_id, receipt_token)
                VALUES (:election_id, :receipt_token)
            ");
            $stmt_receipt->execute([
                'election_id'   => $election_id,
                'receipt_token' => $receipt_token
            ]);

            // 5. Save the vote choice itself (completely decoupled - only logs date to block timing attacks)
            $stmt_vote = $db->prepare("
                INSERT INTO votes (election_id, position_id, candidate_id, receipt_token, created_date)
                VALUES (:election_id, :position_id, :candidate_id, :receipt_token, :created_date)
            ");
            $stmt_vote->execute([
                'election_id'   => $election_id,
                'position_id'   => $position_id,
                'candidate_id'  => $candidate_id,
                'receipt_token' => $receipt_token,
                'created_date'  => date('Y-m-d')
            ]);

            // 6. Increment the candidate's votes_count
            $stmt_cand = $db->prepare("
                UPDATE candidates 
                SET votes_count = votes_count + 1 
                WHERE id = :candidate_id
            ");
            $stmt_cand->execute(['candidate_id' => $candidate_id]);

            // Commit all changes atomically
            $db->commit();
            return $receipt_token;

        } catch (Exception $e) {
            // Roll back database state on any failure/error
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Vote::castVote transaction rolled back: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Count total votes cast for an election.
     * 
     * @param int $election_id
     * @return int
     */
    public static function countByElection(int $election_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT COUNT(*) as total FROM votes WHERE election_id = :election_id");
            $stmt->execute(['election_id' => $election_id]);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("Vote::countByElection error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get vote results grouped by position and sorted by vote count.
     * 
     * @param int $election_id
     * @return array
     */
    public static function getResultsByElection(int $election_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT c.id, u.full_name, p.name as position_name, c.votes_count 
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                WHERE c.election_id = :election_id 
                ORDER BY p.name, c.votes_count DESC
            ");
            $stmt->execute(['election_id' => $election_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("Vote::getResultsByElection error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Count total votes cast across all elections in a university.
     * 
     * @param int $university_id
     * @return int
     */
    public static function countAllByUniversity(int $university_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT COUNT(*) as total 
                FROM votes v
                JOIN elections e ON v.election_id = e.id
                WHERE e.university_id = :uni_id
            ");
            $stmt->execute(['uni_id' => $university_id]);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("Vote::countAllByUniversity error: " . $e->getMessage());
            return 0;
        }
    }
}
