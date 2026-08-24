<?php
/**
 * University Election Management Platform (UEMP)
 * Candidate Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/Candidate.php';
require_once dirname(__DIR__) . '/middleware/AdminMiddleware.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';

class CandidateController {
    /**
     * Display list of candidates.
     */
    public function index(): void {
        AuthMiddleware::handle();
        
        $page_title = 'Candidates Registry';
        require_once dirname(__DIR__) . '/views/index.php';
    }

    /**
     * AJAX endpoint to fetch positions filtered by election ID.
     */
    public function get_positions(): void {
        $election_id = (int)($_GET['election_id'] ?? 0);
        if ($election_id <= 0) {
            json_response(false, 'Invalid election ID.');
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM positions WHERE election_id = :elec_id ORDER BY name ASC");
            $stmt->execute(['elec_id' => $election_id]);
            $positions = $stmt->fetchAll();
            json_response(true, 'Positions retrieved successfully.', $positions ?: []);
        } catch (Exception $e) {
            error_log("Failed to fetch positions: " . $e->getMessage());
            json_response(false, 'A database error occurred.');
        }
    }

    /**
     * Submit candidate application form.
     */
    public function apply(): void {
        AuthMiddleware::handle();
        if (!has_role('student')) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. Student account required.</p>";
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/user/profile?error=csrf_failed'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $position_id = (int)($_POST['position_id'] ?? 0);
        $manifesto = trim($_POST['manifesto'] ?? '');

        if ($election_id === 0 || $position_id === 0 || empty($manifesto)) {
            header('Location: ' . url('/user/profile?error=missing_application_fields'));
            exit;
        }

        $application_data = [
            'user_id'     => $_SESSION['user_id'],
            'election_id' => $election_id,
            'position_id' => $position_id,
            'manifesto'   => $manifesto,
            'photo'       => $_SESSION['photo'] ?? null,
            'status'      => 'pending'
        ];

        $application_id = Candidate::createApplication($application_data);

        if ($application_id > 0) {
            log_audit('candidate_applied', "Student applied for Position ID $position_id in Election ID $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=application_submitted'));
        } else {
            header('Location: ' . url('/user/profile?error=application_failed'));
        }
        exit;
    }
}
