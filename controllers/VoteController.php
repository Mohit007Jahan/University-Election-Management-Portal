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
        $votes = $_POST['votes'] ?? []; // Array mapping position_id -> candidate_id

        if ($election_id === 0 || empty($votes)) {
            header('Location: ' . url('/user/voting_booth?error=empty_ballot'));
            exit;
        }

        // Check if election is active
        $election = Election::findById($election_id);
        if (!$election || !in_array($election['status'], ['voting_period', 'active'])) {
            header('Location: ' . url('/user/voting_booth?error=election_inactive'));
            exit;
        }

        // Check if user is eligible to vote in this election
        if (!Election::isUserEligible($_SESSION['user_id'], $election_id)) {
            header('Location: ' . url('/user/voting_booth?error=not_eligible'));
            exit;
        }

        // Loop and cast anonymous votes
        $receipts = [];
        foreach ($votes as $position_id => $candidate_id) {
            $position_id = (int)$position_id;
            $candidate_id = (int)$candidate_id;
            
            // Check double vote prevention
            if (Vote::hasUserVoted($_SESSION['user_id'], $election_id, $position_id)) {
                continue; // Skip already voted position to avoid transaction error
            }

            $receipt_token = Vote::castVote($election_id, $position_id, $candidate_id, $_SESSION['user_id']);
            if ($receipt_token !== null) {
                $receipts[$position_id] = $receipt_token;
            }
        }

        if (!empty($receipts)) {
            // Log audit check (just logs that user voted in the election, no details about choices)
            log_audit('ballot_cast', "User cast anonymous ballot in Election ID $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            
            // Store receipt tokens in session temporarily to display to the user once on the confirmation page
            $_SESSION['latest_vote_receipts'] = $receipts;
            
            // Redirect to confirmation/receipt page
            header('Location: ' . url('/user/profile?success=vote_recorded'));
        } else {
            header('Location: ' . url('/user/voting_booth?error=vote_cast_failed'));
        }
        exit;
    }
}
