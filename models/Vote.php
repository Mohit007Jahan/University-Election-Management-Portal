<?php
/**
 * University Election Management Platform (UEMP)
 * Anonymous Voting Engine Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers.php';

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
     * Cast an entire multi-position ballot atomically inside ONE DB transaction.
     * Validates election status & time window, voter eligibility, position/candidate
     * ownership, duplicate choices, and min/max vote limits per position.
     *
     * @param int   $election_id
     * @param int   $user_id
     * @param array $raw_selections Map of position_id => candidate_id|candidate_id[]
     * @return array ['ok' => bool, 'error' => string, 'receipts' => array<int, string[]>]
     */
    public static function castBallot(int $election_id, int $user_id, array $raw_selections): array {
        require_once __DIR__ . '/Election.php';

        if ($election_id <= 0 || $user_id <= 0 || empty($raw_selections)) {
            return ['ok' => false, 'error' => 'empty_ballot', 'receipts' => []];
        }

        $db = Database::getInstance();

        try {
            $db->beginTransaction();

            // 1. Validate election exists, is in voting_period, and within UTC window
            $stmt_el = $db->prepare("SELECT * FROM elections WHERE id = :id LIMIT 1");
            $stmt_el->execute(['id' => $election_id]);
            $election = $stmt_el->fetch();

            if (!$election || $election['status'] !== 'voting_period') {
                $db->rollBack();
                return ['ok' => false, 'error' => 'election_inactive', 'receipts' => []];
            }

            $now_ts = time();
            $start_ts = strtotime((string)$election['start_time']);
            $end_ts = strtotime((string)$election['end_time']);
            if ($start_ts === false || $end_ts === false || $now_ts < $start_ts || $now_ts > $end_ts) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'outside_voting_window', 'receipts' => []];
            }

            // 2. Validate voter eligibility (verified, same university, satisfies scope)
            if (!Election::isUserEligible($user_id, $election_id)) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'not_eligible', 'receipts' => []];
            }

            // 3. Load all positions belonging to this election
            $stmt_pos = $db->prepare("
                SELECT id, name, minimum_vote_limit, maximum_vote_limit
                FROM positions
                WHERE election_id = :eid
            ");
            $stmt_pos->execute(['eid' => $election_id]);
            $positions = [];
            foreach ($stmt_pos->fetchAll() as $p) {
                $positions[(int)$p['id']] = $p;
            }

            if (empty($positions)) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'no_positions', 'receipts' => []];
            }

            // 4. Normalize & validate selections (reject foreign positions & duplicates)
            $normalized = [];
            foreach ($raw_selections as $raw_pid => $raw_cids) {
                $pid = (int)$raw_pid;
                if ($pid <= 0 || !isset($positions[$pid])) {
                    $db->rollBack();
                    return ['ok' => false, 'error' => 'invalid_position', 'receipts' => []];
                }

                $cid_list = is_array($raw_cids) ? $raw_cids : [$raw_cids];
                $clean_cids = [];
                foreach ($cid_list as $raw_cid) {
                    if ($raw_cid === '' || $raw_cid === null) {
                        continue;
                    }
                    $cid = (int)$raw_cid;
                    if ($cid <= 0) {
                        $db->rollBack();
                        return ['ok' => false, 'error' => 'invalid_candidate', 'receipts' => []];
                    }
                    $clean_cids[] = $cid;
                }

                // Reject duplicate candidate_id selections in multi-vote races
                if (count($clean_cids) !== count(array_unique($clean_cids))) {
                    $db->rollBack();
                    return ['ok' => false, 'error' => 'duplicate_candidate_selection', 'receipts' => []];
                }

                $normalized[$pid] = $clean_cids;
            }

            // 5. Enforce min/max limits for every unvoted position that has candidates
            $receipts = [];
            $cast_count = 0;

            $stmt_cand_count = $db->prepare("SELECT COUNT(*) FROM candidates WHERE election_id = :eid AND position_id = :pid");
            $stmt_log = $db->prepare("
                INSERT INTO vote_logs (user_id, election_id, position_id, voted_at)
                VALUES (:user_id, :election_id, :position_id, :voted_at)
            ");
            $stmt_receipt = $db->prepare("
                INSERT INTO vote_receipts (election_id, receipt_hash, positions_summary, created_date, created_at)
                VALUES (:election_id, :receipt_hash, :positions_summary, :created_date, :created_at)
            ");
            $stmt_vote = $db->prepare("
                INSERT INTO votes (election_id, position_id, candidate_id, created_date)
                VALUES (:election_id, :position_id, :candidate_id, :created_date)
            ");
            $stmt_cand_inc = $db->prepare("
                UPDATE candidates
                SET votes_count = votes_count + 1
                WHERE id = :cid AND election_id = :eid AND position_id = :pid
            ");

            $today = gmdate('Y-m-d');
            $day_bucket = $today . ' 00:00:00+00';
            $pending_logs = [];
            $pending_receipts = [];
            $pending_votes = [];

            foreach ($positions as $pid => $pos) {
                $stmt_log_chk = $db->prepare("
                    SELECT 1 FROM vote_logs
                    WHERE user_id = :uid AND election_id = :eid AND position_id = :pid
                    LIMIT 1
                ");
                $stmt_log_chk->execute(['uid' => $user_id, 'eid' => $election_id, 'pid' => $pid]);
                if ($stmt_log_chk->fetchColumn()) {
                    continue;
                }

                $stmt_cand_count->execute(['eid' => $election_id, 'pid' => $pid]);
                $available_candidates = (int)$stmt_cand_count->fetchColumn();
                if ($available_candidates === 0) {
                    continue;
                }

                $selected = $normalized[$pid] ?? [];
                $min_votes = max(0, (int)$pos['minimum_vote_limit']);
                $max_votes = max(1, (int)$pos['maximum_vote_limit']);
                $effective_min = min($min_votes, $available_candidates);

                if (count($selected) < $effective_min) {
                    $db->rollBack();
                    return ['ok' => false, 'error' => 'minimum_vote_not_met', 'receipts' => []];
                }
                if (count($selected) > $max_votes) {
                    $db->rollBack();
                    return ['ok' => false, 'error' => 'maximum_vote_exceeded', 'receipts' => []];
                }

                if (empty($selected)) {
                    continue;
                }

                $pending_logs[] = [
                    'user_id'     => $user_id,
                    'election_id' => $election_id,
                    'position_id' => $pid,
                    'voted_at'    => $day_bucket,
                ];

                $receipt_token = bin2hex(random_bytes(32));
                $pending_receipts[] = [
                    'election_id'       => $election_id,
                    'receipt_hash'      => hash_receipt_token($receipt_token),
                    'positions_summary' => (string)$pos['name'],
                    'created_date'      => $today,
                    'created_at'        => $day_bucket,
                ];

                foreach ($selected as $cid) {
                    $stmt_cand_inc->execute([
                        'cid' => $cid,
                        'eid' => $election_id,
                        'pid' => $pid,
                    ]);
                    if ($stmt_cand_inc->rowCount() !== 1) {
                        $db->rollBack();
                        return ['ok' => false, 'error' => 'invalid_candidate', 'receipts' => []];
                    }

                    // Decoupled anonymous ballot row: NO user_id, NO receipt_token
                    $pending_votes[] = [
                        'election_id'  => $election_id,
                        'position_id'  => $pid,
                        'candidate_id' => $cid,
                        'created_date' => $today,
                    ];
                    $cast_count++;
                }

                $receipts[$pid] = $receipt_token;
            }

            if ($cast_count === 0) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'empty_ballot', 'receipts' => []];
            }

            // Shuffle decoupled write sets to break heap insertion-order correlation
            shuffle($pending_logs);
            shuffle($pending_receipts);
            shuffle($pending_votes);

            foreach ($pending_logs as $row) {
                $stmt_log->execute($row);
            }
            foreach ($pending_receipts as $row) {
                $stmt_receipt->execute($row);
            }
            foreach ($pending_votes as $row) {
                $stmt_vote->execute($row);
            }

            $db->commit();
            return ['ok' => true, 'error' => '', 'receipts' => $receipts];
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $sqlState = $e->getCode();
            if ($sqlState === '23505' || $sqlState === '23000') {
                return ['ok' => false, 'error' => 'already_voted', 'receipts' => []];
            }
            error_log("Vote::castBallot transaction rolled back: " . $e->getMessage());
            return ['ok' => false, 'error' => 'vote_cast_failed', 'receipts' => []];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Vote::castBallot error: " . $e->getMessage());
            return ['ok' => false, 'error' => 'vote_cast_failed', 'receipts' => []];
        }
    }

    /**
     * Casts a single-position ballot anonymously (validates candidate belongs to position & election).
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

            // 1. Double check eligibility / duplicate vote
            if (self::hasUserVoted($user_id, $election_id, $position_id)) {
                $db->rollBack();
                return null;
            }

            // 2. Verify candidate belongs to BOTH election_id AND position_id and increment atomically
            $stmt_cand = $db->prepare("
                UPDATE candidates 
                SET votes_count = votes_count + 1 
                WHERE id = :candidate_id AND election_id = :election_id AND position_id = :position_id
            ");
            $stmt_cand->execute([
                'candidate_id' => $candidate_id,
                'election_id'  => $election_id,
                'position_id'  => $position_id,
            ]);
            if ($stmt_cand->rowCount() !== 1) {
                $db->rollBack();
                return null;
            }

            $today = gmdate('Y-m-d');
            $day_bucket = $today . ' 00:00:00+00';

            // Lookup position name for receipt metadata (no candidate choice stored in receipt)
            $stmt_pname = $db->prepare("SELECT name FROM positions WHERE id = :pid LIMIT 1");
            $stmt_pname->execute(['pid' => $position_id]);
            $pos_name = (string)($stmt_pname->fetchColumn() ?: 'Position');

            // 3. Insert into the voter registry log with coarsened UTC day timestamp
            $stmt_log = $db->prepare("
                INSERT INTO vote_logs (user_id, election_id, position_id, voted_at)
                VALUES (:user_id, :election_id, :position_id, :voted_at)
            ");
            $stmt_log->execute([
                'user_id'     => $user_id,
                'election_id' => $election_id,
                'position_id' => $position_id,
                'voted_at'    => $day_bucket,
            ]);

            // 4. Generate a cryptographically random receipt token (stored ONLY as keyed HMAC hash)
            $receipt_token = bin2hex(random_bytes(32));

            // 5. Save the receipt validation reference (no link to user_id OR candidate_id)
            $stmt_receipt = $db->prepare("
                INSERT INTO vote_receipts (election_id, receipt_hash, positions_summary, created_date, created_at)
                VALUES (:election_id, :receipt_hash, :positions_summary, :created_date, :created_at)
            ");
            $stmt_receipt->execute([
                'election_id'       => $election_id,
                'receipt_hash'      => hash_receipt_token($receipt_token),
                'positions_summary' => $pos_name,
                'created_date'      => $today,
                'created_at'        => $day_bucket,
            ]);

            // 6. Save the decoupled anonymous vote choice (NO user_id, NO receipt_token)
            $stmt_vote = $db->prepare("
                INSERT INTO votes (election_id, position_id, candidate_id, created_date)
                VALUES (:election_id, :position_id, :candidate_id, :created_date)
            ");
            $stmt_vote->execute([
                'election_id'  => $election_id,
                'position_id'  => $position_id,
                'candidate_id' => $candidate_id,
                'created_date' => $today,
            ]);

            // Commit all changes atomically
            $db->commit();
            return $receipt_token;

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Vote::castVote transaction rolled back: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Run live SQL integrity checks for an election before certification/publication.
     *
     * @param int $election_id
     * @return array{passed: bool, checks: array<int, array{key: string, label: string, passed: bool, detail: string}>}
     */
    public static function runIntegrityAudit(int $election_id): array {
        $checks = [];
        try {
            $db = Database::getInstance();

            // 1. Zero duplicate (user_id, election_id, position_id) in vote_logs
            $st_dup = $db->prepare("
                SELECT COUNT(*) FROM (
                    SELECT user_id, position_id, COUNT(*) AS cnt
                    FROM vote_logs
                    WHERE election_id = :eid
                    GROUP BY user_id, position_id
                    HAVING COUNT(*) > 1
                ) d
            ");
            $st_dup->execute(['eid' => $election_id]);
            $dup_count = (int)$st_dup->fetchColumn();
            $checks[] = [
                'key'    => 'no_duplicates',
                'label'  => 'Zero duplicate (voter, election, position) entries in vote_logs',
                'passed' => $dup_count === 0,
                'detail' => $dup_count === 0 ? '0 duplicates found' : "$dup_count duplicate group(s) detected",
            ];

            // 2. For single-seat races, COUNT(votes) == COUNT(vote_logs); for multi-seat, vote_logs <= votes <= vote_logs * max_limit
            $st_pos_parity = $db->prepare("
                SELECT p.id, p.name, p.maximum_vote_limit,
                       (SELECT COUNT(*) FROM votes v WHERE v.election_id = :eid1 AND v.position_id = p.id) AS vote_rows,
                       (SELECT COUNT(*) FROM vote_logs vl WHERE vl.election_id = :eid2 AND vl.position_id = p.id) AS log_rows
                FROM positions p
                WHERE p.election_id = :eid3
            ");
            $st_pos_parity->execute(['eid1' => $election_id, 'eid2' => $election_id, 'eid3' => $election_id]);
            $pos_mismatches = [];
            foreach ($st_pos_parity->fetchAll() as $row) {
                $votes = (int)$row['vote_rows'];
                $logs = (int)$row['log_rows'];
                $max_lim = max(1, (int)$row['maximum_vote_limit']);
                if ($max_lim === 1) {
                    if ($votes !== $logs) {
                        $pos_mismatches[] = "{$row['name']} (votes=$votes, logs=$logs)";
                    }
                } else {
                    if ($votes < $logs || $votes > ($logs * $max_lim)) {
                        $pos_mismatches[] = "{$row['name']} (votes=$votes, logs=$logs, max=$max_lim)";
                    }
                }
            }
            $checks[] = [
                'key'    => 'position_parity',
                'label'  => 'Ballot row counts reconcile with voter participation logs per position',
                'passed' => empty($pos_mismatches),
                'detail' => empty($pos_mismatches) ? 'All positions reconciled' : 'Mismatch: ' . implode(', ', $pos_mismatches),
            ];

            // 3. Reconcile denormalized candidates.votes_count against source-of-truth votes table (total + per candidate)
            $st_sum = $db->prepare("SELECT COALESCE(SUM(votes_count), 0) FROM candidates WHERE election_id = :eid");
            $st_sum->execute(['eid' => $election_id]);
            $cand_sum = (int)$st_sum->fetchColumn();

            $st_vcnt = $db->prepare("SELECT COUNT(*) FROM votes WHERE election_id = :eid");
            $st_vcnt->execute(['eid' => $election_id]);
            $vote_cnt = (int)$st_vcnt->fetchColumn();

            $st_drift = $db->prepare("
                SELECT COUNT(*) FROM (
                    SELECT c.id, c.votes_count, COUNT(v.id) AS actual_votes
                    FROM candidates c
                    LEFT JOIN votes v ON v.candidate_id = c.id AND v.election_id = c.election_id
                    WHERE c.election_id = :eid
                    GROUP BY c.id, c.votes_count
                    HAVING c.votes_count <> COUNT(v.id)
                ) d
            ");
            $st_drift->execute(['eid' => $election_id]);
            $drift_rows = (int)$st_drift->fetchColumn();

            $checks[] = [
                'key'    => 'tally_parity',
                'label'  => 'Source-of-truth votes table matches candidate votes_count (global & per candidate)',
                'passed' => ($cand_sum === $vote_cnt && $drift_rows === 0),
                'detail' => "candidates_sum=$cand_sum, votes_rows=$vote_cnt, drifted_candidates=$drift_rows",
            ];

            // 4. Receipt parity: COUNT(vote_receipts) === COUNT(vote_logs) (no receipt_token stored on votes!)
            $st_lcnt = $db->prepare("SELECT COUNT(*) FROM vote_logs WHERE election_id = :eid");
            $st_lcnt->execute(['eid' => $election_id]);
            $log_cnt = (int)$st_lcnt->fetchColumn();

            $st_rcnt = $db->prepare("SELECT COUNT(*) FROM vote_receipts WHERE election_id = :eid");
            $st_rcnt->execute(['eid' => $election_id]);
            $receipt_cnt = (int)$st_rcnt->fetchColumn();

            $checks[] = [
                'key'    => 'receipt_parity',
                'label'  => 'Hashed receipt registry count matches voter participation logs',
                'passed' => $log_cnt === $receipt_cnt,
                'detail' => "vote_log_rows=$log_cnt, receipt_rows=$receipt_cnt",
            ];

            // 5. Zero unexpected rule/role mutations during the voting window
            $st_el = $db->prepare("SELECT university_id, start_time, end_time FROM elections WHERE id = :eid LIMIT 1");
            $st_el->execute(['eid' => $election_id]);
            $el = $st_el->fetch();
            $mutation_cnt = 0;
            if ($el) {
                $eid_str = (string)(int)$election_id;
                $st_mut = $db->prepare("
                    SELECT COUNT(*) FROM audit_logs
                    WHERE university_id = :uni_id
                      AND created_at >= :start_time
                      AND created_at <= :end_time
                      AND (
                          action = 'user_updated_by_superadmin'
                          OR (
                              action IN ('election_rules_updated', 'position_added', 'position_deleted', 'candidate_created_by_admin')
                              AND (
                                  LOWER(details) LIKE :p1
                                  OR LOWER(details) LIKE :p2
                                  OR LOWER(details) LIKE :p3
                              )
                          )
                      )
                ");
                $st_mut->execute([
                    'uni_id'     => (int)$el['university_id'],
                    'start_time' => $el['start_time'],
                    'end_time'   => $el['end_time'],
                    'p1'         => '%election ' . $eid_str . '%',
                    'p2'         => '%election id ' . $eid_str . '%',
                    'p3'         => '%election id: ' . $eid_str . '%',
                ]);
                $mutation_cnt = (int)$st_mut->fetchColumn();
            }
            $checks[] = [
                'key'    => 'no_voting_mutations',
                'label'  => 'Zero rule, position, or role mutations logged during voting window',
                'passed' => $mutation_cnt === 0,
                'detail' => $mutation_cnt === 0 ? '0 unexpected mutations' : "$mutation_cnt mutation event(s) logged during voting window",
            ];
        } catch (Exception $e) {
            error_log("Vote::runIntegrityAudit error: " . $e->getMessage());
            $checks[] = [
                'key'    => 'audit_error',
                'label'  => 'Integrity audit executed cleanly',
                'passed' => false,
                'detail' => 'Database error during audit execution',
            ];
        }

        $all_passed = !empty($checks);
        foreach ($checks as $c) {
            if (!$c['passed']) {
                $all_passed = false;
                break;
            }
        }
        return ['passed' => $all_passed, 'checks' => $checks];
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
            // Compute authoritative tallies directly from source-of-truth `votes` rows
            $stmt = $db->prepare("
                SELECT c.id, u.full_name, p.id as position_id, p.name as position_name, p.maximum_vote_limit,
                       COUNT(v.id) as votes_count,
                       c.votes_count as cached_votes_count
                FROM candidates c 
                JOIN users u ON c.user_id = u.id 
                JOIN positions p ON c.position_id = p.id 
                LEFT JOIN votes v ON v.candidate_id = c.id AND v.election_id = c.election_id
                WHERE c.election_id = :election_id 
                GROUP BY c.id, u.full_name, p.id, p.name, p.maximum_vote_limit, c.votes_count
                ORDER BY p.name, COUNT(v.id) DESC, u.full_name ASC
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
