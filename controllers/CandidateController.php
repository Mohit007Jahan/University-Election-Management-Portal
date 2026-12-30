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
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/models/Position.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/middleware/AdminMiddleware.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';

class CandidateController {
    /**
     * Display list of candidates.
     */
    public function index(): void {
        AuthMiddleware::handle();
        header('Location: ' . url('/user/candidates'));
        exit;
    }

    /**
     * AJAX endpoint to fetch positions filtered by election ID (auth + tenant scoped).
     */
    public function get_positions(): void {
        if (!is_authenticated()) {
            json_response(false, 'Authentication required.', [], 401);
        }

        $election_id = (int)($_GET['election_id'] ?? 0);
        if ($election_id <= 0) {
            json_response(false, 'Invalid election ID.');
        }

        try {
            $election = Election::findById($election_id);
            if (!$election) {
                json_response(false, 'Election not found.', [], 404);
            }
            if (!has_role('super_admin') && (int)$election['university_id'] !== (int)($_SESSION['university_id'] ?? 0)) {
                json_response(false, 'Access denied.', [], 403);
            }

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

        if ($election_id <= 0 || $position_id <= 0 || empty($manifesto)) {
            header('Location: ' . url('/user/profile?error=missing_application_fields'));
            exit;
        }

        // Enforce manifesto length bounds
        $manifesto_len = mb_strlen($manifesto, 'UTF-8');
        if ($manifesto_len < 20 || $manifesto_len > 5000) {
            header('Location: ' . url('/user/profile?error=invalid_manifesto_length'));
            exit;
        }

        // Verify applicant is a verified user
        $applicant = User::findById((int)$_SESSION['user_id']);
        if (!$applicant || $applicant['status'] !== 'verified') {
            header('Location: ' . url('/user/profile?error=account_not_verified'));
            exit;
        }

        // Verify election exists, belongs to applicant's university, and accepts applications
        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== (int)$applicant['university_id']) {
            header('Location: ' . url('/user/profile?error=invalid_election'));
            exit;
        }
        if ($election['status'] !== 'candidate_application') {
            header('Location: ' . url('/user/profile?error=applications_closed'));
            exit;
        }

        // Verify applicant meets election scope eligibility
        if (!Election::isUserEligible((int)$applicant['id'], $election_id)) {
            header('Location: ' . url('/user/profile?error=not_eligible'));
            exit;
        }

        // Verify position belongs to the specified election
        $position = Position::findById($position_id);
        if (!$position || (int)$position['election_id'] !== $election_id) {
            header('Location: ' . url('/user/profile?error=invalid_position'));
            exit;
        }

        // Prevent duplicate applications in the same election
        if (Candidate::findApplicationByUser((int)$applicant['id'], $election_id)) {
            header('Location: ' . url('/user/profile?error=already_applied'));
            exit;
        }

        $application_data = [
            'user_id'     => (int)$applicant['id'],
            'election_id' => $election_id,
            'position_id' => $position_id,
            'manifesto'   => $manifesto,
            'photo'       => $applicant['photo'] ?? null,
            'status'      => 'pending'
        ];

        $application_id = Candidate::createApplication($application_data);

        if ($application_id > 0) {
            log_audit('candidate_applied', "Student applied for Position ID $position_id in Election ID $election_id", (int)$applicant['university_id'], (int)$applicant['id']);
            header('Location: ' . url('/user/profile?success=application_submitted'));
        } else {
            header('Location: ' . url('/user/profile?error=application_failed'));
        }
        exit;
    }

    /**
     * Update a student's own pending candidacy application manifesto.
     */
    public function update_application(): void {
        AuthMiddleware::handle();
        if (!has_role('student') || $_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $app_id = (int)($_POST['application_id'] ?? 0);
        $manifesto = trim((string)($_POST['manifesto'] ?? ''));
        $len = mb_strlen($manifesto, 'UTF-8');
        if ($app_id <= 0 || $len < 20 || $len > 5000) {
            header('Location: ' . url('/user/profile?error=invalid_manifesto_length'));
            exit;
        }

        if (Candidate::updatePendingApplication($app_id, (int)$_SESSION['user_id'], $manifesto)) {
            log_audit('candidate_application_updated', "Updated pending application ID $app_id", (int)$_SESSION['university_id'], (int)$_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=application_updated'));
        } else {
            header('Location: ' . url('/user/profile?error=application_update_failed'));
        }
        exit;
    }

    /**
     * Withdraw a student's own pending candidacy application.
     */
    public function withdraw_application(): void {
        AuthMiddleware::handle();
        if (!has_role('student') || $_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $app_id = (int)($_POST['application_id'] ?? 0);
        if ($app_id <= 0) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        if (Candidate::withdrawApplication($app_id, (int)$_SESSION['user_id'])) {
            log_audit('candidate_application_withdrawn', "Withdrew pending application ID $app_id", (int)$_SESSION['university_id'], (int)$_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=application_withdrawn'));
        } else {
            header('Location: ' . url('/user/profile?error=application_withdraw_failed'));
        }
        exit;
    }
}
