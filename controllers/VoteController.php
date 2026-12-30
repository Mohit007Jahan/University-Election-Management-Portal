<?php
/**
 * University Election Management Platform (UEMP)
 * Vote Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/Vote.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';

class VoteController {
    /**
     * Load digital voting booth page.
     */
    public function booth(): void {
        AuthMiddleware::handle();
        if (!has_role('student')) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. Student account required.</p>";
            exit;
        }
        header('Location: ' . url('/user/voting_booth'));
        exit;
    }

    /**
     * Submit cast ballot.
     */
    public function cast(): void {
        AuthMiddleware::handle();
        if (!has_role('student')) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. Student account required.</p>";
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/user/voting_booth?error=invalid_request'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/user/voting_booth?error=csrf_failed'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $votes = $_POST['votes'] ?? null;

        if ($election_id <= 0 || !is_array($votes) || empty($votes)) {
            header('Location: ' . url('/user/voting_booth?error=empty_ballot'));
            exit;
        }

        // Cast entire multi-position ballot atomically inside ONE DB transaction
        $result = Vote::castBallot($election_id, (int)$_SESSION['user_id'], $votes);

        if ($result['ok'] && !empty($result['receipts'])) {
            // Do NOT log per-vote user_id + exact timestamp into audit_logs (breaks timing correlation)
            $_SESSION['latest_vote_receipts'] = $result['receipts'];
            
            header('Location: ' . url('/user/profile?success=vote_recorded'));
        } else {
            $err = $result['error'] !== '' ? $result['error'] : 'vote_cast_failed';
            header('Location: ' . url('/user/voting_booth?error=' . urlencode($err)));
        }
        exit;
    }
}
