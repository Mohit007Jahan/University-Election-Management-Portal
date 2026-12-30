<?php
/**
 * University Election Management Platform (UEMP)
 * Append-Only Anonymized Ballot Commitment Merkle Tree Service
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

class MerkleService {
    /**
     * Compute SHA-256 Merkle root from an array of hex leaf hashes (sorted for canonical ordering).
     */
    public static function computeRoot(array $leaf_hashes): string {
        if (empty($leaf_hashes)) {
            return hash('sha256', 'EMPTY_TREE');
        }
        $level = array_values($leaf_hashes);
        sort($level, SORT_STRING);

        while (count($level) > 1) {
            $next = [];
            $count = count($level);
            for ($i = 0; $i < $count; $i += 2) {
                $left = $level[$i];
                $right = $level[$i + 1] ?? $left;
                $next[] = hash('sha256', $left . '|' . $right);
            }
            $level = $next;
        }
        return $level[0];
    }

    /**
     * Build a Merkle inclusion proof for a given leaf hash.
     *
     * @return array<int, array{position: string, hash: string}>|null
     */
    public static function buildProof(array $leaf_hashes, string $target_hash): ?array {
        $level = array_values($leaf_hashes);
        sort($level, SORT_STRING);
        $index = array_search($target_hash, $level, true);
        if ($index === false) {
            return null;
        }

        $proof = [];
        while (count($level) > 1) {
            $is_right = ($index % 2 === 1);
            $sibling_index = $is_right ? $index - 1 : $index + 1;
            $sibling_hash = $level[$sibling_index] ?? $level[$index];
            $proof[] = [
                'position' => $is_right ? 'left' : 'right',
                'hash'     => $sibling_hash,
            ];

            $next = [];
            $count = count($level);
            for ($i = 0; $i < $count; $i += 2) {
                $left = $level[$i];
                $right = $level[$i + 1] ?? $left;
                $next[] = hash('sha256', $left . '|' . $right);
            }
            $level = $next;
            $index = intdiv($index, 2);
        }
        return $proof;
    }

    /**
     * Verify a Merkle inclusion proof against the expected root.
     */
    public static function verifyProof(string $target_hash, array $proof, string $expected_root): bool {
        $computed = $target_hash;
        foreach ($proof as $step) {
            if (!isset($step['position'], $step['hash'])) {
                return false;
            }
            if ($step['position'] === 'left') {
                $computed = hash('sha256', $step['hash'] . '|' . $computed);
            } else {
                $computed = hash('sha256', $computed . '|' . $step['hash']);
            }
        }
        return hash_equals($expected_root, $computed);
    }

    /**
     * Sign and persist the anonymized Merkle root for a closed/published election.
     *
     * @return array{election_id: int, merkle_root: string, leaf_count: int, signature_hmac: string}|null
     */
    public static function publishElectionRoot(int $election_id): ?array {
        try {
            $db = Database::getInstance();
            // Commitments derive strictly from anonymous vote UUID + position/candidate IDs (NO user_id)
            $st = $db->prepare("SELECT id, position_id, candidate_id FROM votes WHERE election_id = :eid");
            $st->execute(['eid' => $election_id]);
            $rows = $st->fetchAll() ?: [];

            $leaves = [];
            foreach ($rows as $r) {
                $leaves[] = hash('sha256', $r['id'] . ':' . (int)$r['position_id'] . ':' . (int)$r['candidate_id']);
            }
            $root = self::computeRoot($leaves);
            $count = count($leaves);
            $sig_key = hash('sha256', (defined('APP_KEY') ? APP_KEY : 'uemp-fallback') . ':merkle', true);
            $sig = hash_hmac('sha256', $election_id . '|' . $count . '|' . $root, $sig_key);

            $chk = $db->prepare("SELECT election_id FROM election_merkle_roots WHERE election_id = :eid");
            $chk->execute(['eid' => $election_id]);
            if ($chk->fetchColumn()) {
                $up = $db->prepare("
                    UPDATE election_merkle_roots
                    SET merkle_root = :r, leaf_count = :c, signature_hmac = :s, published_at = CURRENT_TIMESTAMP
                    WHERE election_id = :eid
                ");
                $up->execute(['r' => $root, 'c' => $count, 's' => $sig, 'eid' => $election_id]);
            } else {
                $ins = $db->prepare("
                    INSERT INTO election_merkle_roots (election_id, merkle_root, leaf_count, signature_hmac)
                    VALUES (:eid, :r, :c, :s)
                ");
                $ins->execute(['eid' => $election_id, 'r' => $root, 'c' => $count, 's' => $sig]);
            }

            return [
                'election_id'    => $election_id,
                'merkle_root'    => $root,
                'leaf_count'     => $count,
                'signature_hmac' => $sig,
            ];
        } catch (Throwable $e) {
            error_log('MerkleService::publishElectionRoot error: ' . $e->getMessage());
            return null;
        }
    }
}
