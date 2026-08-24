<?php
/**
 * University Election Management Platform (UEMP)
 * Election Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/middleware/AdminMiddleware.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';

class ElectionController {
    /**
     * Display list of elections.
     */
    public function index(): void {
        AuthMiddleware::handle();
        
        $page_title = 'Elections List';
        require_once dirname(__DIR__) . '/views/index.php';
    }

    /**
     * Process election creation.
     */
    public function create(): void {
        AdminMiddleware::handle();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/admin/election_management?error=csrf_failed'));
            exit;
        }

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';

        if (empty($title) || empty($start_time) || empty($end_time)) {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }

        $election_data = [
            'university_id' => $_SESSION['university_id'],
            'title'         => $title,
            'description'   => $description,
            'start_time'    => $start_time,
            'end_time'      => $end_time,
            'status'        => 'draft',
            'created_by'    => $_SESSION['user_id']
        ];

        $inserted_id = Election::create($election_data);

        if ($inserted_id > 0) {
            log_audit('election_created', "Created Election '$title' (ID: $inserted_id)", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=election_created'));
        } else {
            header('Location: ' . url('/admin/election_management?error=creation_failed'));
        }
        exit;
    }

    /**
     * Transition election lifecycle status.
     * 
     * @param int $election_id
     * @param string $status
     */
    public function transition(int $election_id, string $status): void {
        AdminMiddleware::handle();

        $allowed_statuses = ['draft', 'registration_open', 'candidate_application', 'candidate_verification', 'campaign_period', 'voting_period', 'result_verification', 'result_publication', 'archive'];
        if (!in_array($status, $allowed_statuses)) {
            header('Location: ' . url('/admin/election_management?error=invalid_status'));
            exit;
        }

        $election = Election::findById($election_id);
        if (!$election || $election['university_id'] !== $_SESSION['university_id']) {
            header('Location: ' . url('/admin/election_management?error=election_not_found'));
            exit;
        }

        $updated = Election::updateStatus($election_id, $status);

        if ($updated) {
            log_audit('election_status_changed', "Transitioned Election ID $election_id to '$status'", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=status_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=transition_failed'));
        }
        exit;
    }
}
