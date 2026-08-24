<?php
/**
 * University Election Management Platform (UEMP)
 * Election Commissioner Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/models/Candidate.php';
require_once dirname(__DIR__) . '/models/Position.php';
require_once dirname(__DIR__) . '/models/Vote.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';
require_once dirname(__DIR__) . '/models/Result.php';
require_once dirname(__DIR__) . '/models/AuditLog.php';

class CommissionerController {
    
    /**
     * Check if user is logged in and has Election Commissioner privileges.
     */
    private function checkAccess(): void {
        AuthMiddleware::handle();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if ($_SESSION['role_name'] !== 'election_commissioner') {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Election Commissioner privilege required.</p>";
            exit;
        }

        // Strict Tenant Boundary Lock: Election Commissioners are restricted to their registered university
        $auth_uni_id = $_SESSION['auth_university_id'] ?? null;
        if ($auth_uni_id === null && isset($_SESSION['user_id'])) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT university_id FROM users WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $_SESSION['user_id']]);
                $auth_uni_id = (int)$stmt->fetchColumn();
                $_SESSION['auth_university_id'] = $auth_uni_id;
            } catch (Exception $e) {
                $auth_uni_id = null;
            }
        }

        if ($auth_uni_id === null || (int)$_SESSION['university_id'] !== (int)$auth_uni_id) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. You do not have permission to manage this university portal.</p>";
            exit;
        }
    }

    /**
     * Dashboard page showing all elections in the university, security events, and audit logs.
     */
    public function dashboard(): void {
        $this->checkAccess();
        $page_title = 'Commissioner Portal';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $verify_election = null;
        $verify_results = [];
        $verify_turnout = [];

        try {
            // Get commissioner's scoping details
            $user_details = User::findById($_SESSION['user_id']);
            $scope = $user_details['commissioner_scope'] ?? 'university';
            $assigned_depts = !empty($user_details['commissioner_departments']) ? array_map('intval', explode(',', $user_details['commissioner_departments'])) : [];

            // Get all elections for the commissioner's university
            $all_elections = Election::findAllByUniversity($uni_id);
            $elections = [];

            // Filter elections based on scope
            foreach ($all_elections as $elec) {
                if ($scope === 'university') {
                    $elections[] = $elec;
                } else {
                    if (($elec['scope'] ?? 'university') === 'department') {
                        $elec_depts = !empty($elec['allowed_departments']) ? array_map('intval', explode(',', $elec['allowed_departments'])) : [];
                        if (!empty($elec_depts)) {
                            $diff = array_diff($elec_depts, $assigned_depts);
                            if (empty($diff)) {
                                $elections[] = $elec;
                            }
                        }
                    }
                }
            }
            
            // Check if there is an election selected for verification/approval
            $verify_id = (int)($_GET['verify_election_id'] ?? 0);
            if ($verify_id > 0) {
                $candidate_election = Election::findById($verify_id);
                // Ensure context match
                if ($candidate_election && (int)$candidate_election['university_id'] === $uni_id) {
                    $allowed = true;
                    if ($scope !== 'university') {
                        if (($candidate_election['scope'] ?? 'university') !== 'department') {
                            $allowed = false;
                        } else {
                            $elec_depts = !empty($candidate_election['allowed_departments']) ? array_map('intval', explode(',', $candidate_election['allowed_departments'])) : [];
                            $diff = array_diff($elec_depts, $assigned_depts);
                            if (!empty($diff)) {
                                $allowed = false;
                            }
                        }
                    }

                    if ($allowed) {
                        $verify_election = $candidate_election;
                        $verify_results = Vote::getResultsByElection($verify_id);
                        $verify_turnout = Result::getTurnoutStats($verify_id, $uni_id);
                    } else {
                        header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
                        exit;
                    }
                }
            }

            // Get recent audit logs for security oversight
            $recent_logs = AuditLog::getPaginatedLogs($uni_id, 15, 0);
        } catch (Exception $e) {
            error_log("Failed to fetch commissioner data: " . $e->getMessage());
            $elections = [];
            $recent_logs = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/commissioner/dashboard.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Approve election results and publish them.
     */
    public function approve_results(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/commissioner/dashboard?error=invalid_request'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        if ($election_id <= 0) {
            header('Location: ' . url('/commissioner/dashboard?error=invalid_parameters'));
            exit;
        }

        try {
            $election = Election::findById($election_id);
            if (!$election || (int)$election['university_id'] !== (int)$_SESSION['university_id']) {
                header('Location: ' . url('/commissioner/dashboard?error=access_denied'));
                exit;
            }

            // Enforce Commissioner Scoping
            $user_details = User::findById($_SESSION['user_id']);
            $scope = $user_details['commissioner_scope'] ?? 'university';
            if ($scope !== 'university') {
                $assigned_depts = !empty($user_details['commissioner_departments']) ? array_map('intval', explode(',', $user_details['commissioner_departments'])) : [];
                if (($election['scope'] ?? 'university') !== 'department') {
                    header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
                    exit;
                }
                $elec_depts = !empty($election['allowed_departments']) ? array_map('intval', explode(',', $election['allowed_departments'])) : [];
                $diff = array_diff($elec_depts, $assigned_depts);
                if (!empty($diff)) {
                    header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
                    exit;
                }
            }

            // Results can only be approved if the election is in 'result_verification' status
            if ($election['status'] !== 'result_verification') {
                header('Location: ' . url('/commissioner/dashboard?error=invalid_election_status'));
                exit;
            }

            // Update status to 'result_publication'
            if (Election::updateStatus($election_id, 'result_publication')) {
                log_audit('election_results_published', "Published results for election: {$election['title']} (ID: $election_id)", $_SESSION['university_id'], $_SESSION['user_id']);
                header('Location: ' . url('/commissioner/dashboard?success=results_published'));
            } else {
                header('Location: ' . url('/commissioner/dashboard?error=publish_failed'));
            }
        } catch (Exception $e) {
            error_log("Failed to publish election results: " . $e->getMessage());
            header('Location: ' . url('/commissioner/dashboard?error=error_occurred'));
        }
        exit;
    }
}
