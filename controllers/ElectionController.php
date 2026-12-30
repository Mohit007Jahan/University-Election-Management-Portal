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
        if (has_role('student')) {
            header('Location: ' . url('/user/voting_booth'));
        } else {
            header('Location: ' . url('/admin/election_management'));
        }
        exit;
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
        if (!Election::hasValidWindow($start_time, $end_time)) {
            header('Location: ' . url('/admin/election_management?error=invalid_time_window'));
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
     * Transition election lifecycle status (POST + CSRF required).
     */
    public function transition(): void {
        AdminMiddleware::handle('elections.transition');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? ''));

        if ($election_id <= 0 || $status === 'result_publication' || !array_key_exists($status, Election::ALLOWED_TRANSITIONS)) {
            header('Location: ' . url('/admin/election_management?error=invalid_status'));
            exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $election = Election::findById($election_id);
        if (!$election || $uni_id <= 0 || (int)$election['university_id'] !== $uni_id) {
            header('Location: ' . url('/admin/election_management?error=election_not_found'));
            exit;
        }
        if (!Election::canTransition((string)$election['status'], $status)) {
            header('Location: ' . url('/admin/election_management?error=invalid_transition'));
            exit;
        }

        $updated = Election::updateStatus($election_id, $status, $uni_id);

        if ($updated) {
            log_audit('election_status_changed', "Transitioned Election ID $election_id to '$status'", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=status_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=transition_failed'));
        }
        exit;
    }
}
