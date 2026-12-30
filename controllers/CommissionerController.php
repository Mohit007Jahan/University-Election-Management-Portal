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
require_once dirname(__DIR__) . '/middleware/Policy.php';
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
        if (!isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'election_commissioner') {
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
        $integrity_audit = ['passed' => false, 'checks' => []];

        try {
            // Get commissioner's scoping details
            $user_details = User::findById((int)$_SESSION['user_id']) ?: [];

            // Get all elections for the commissioner's university
            $all_elections = Election::findAllByUniversity($uni_id);
            $elections = [];

            // Filter elections based on centralized Policy scope check (fail CLOSED)
            foreach ($all_elections as $elec) {
                if (Policy::canAccessElection($user_details, $elec)) {
                    $elections[] = $elec;
                }
            }
            
            // Check if there is an election selected for verification/approval
            $verify_id = (int)($_GET['verify_election_id'] ?? 0);
            if ($verify_id > 0) {
                $candidate_election = Election::findById($verify_id);
                // Ensure context match and commissioner scope
                if ($candidate_election && (int)$candidate_election['university_id'] === $uni_id) {
                    if (Policy::canAccessElection($user_details, $candidate_election)) {
                        $verify_election = $candidate_election;
                        $verify_results = Vote::getResultsByElection($verify_id);
                        $verify_turnout = Result::getTurnoutStats($verify_id, $uni_id);
                        $integrity_audit = Vote::runIntegrityAudit($verify_id);
                    } else {
                        header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
                        exit;
                    }
                }
            }

            // Get recent audit logs for security oversight
            $recent_logs = AuditLog::getPaginatedLogs($uni_id, 15, 0);

            // Live Anomaly Monitor metrics (tenant-scoped)
            $db = Database::getInstance();
            $st_pend = $db->prepare("SELECT COUNT(*) FROM users WHERE university_id = :u AND status = 'pending' AND created_at >= CURRENT_TIMESTAMP - INTERVAL '24 hours'");
            $st_pend->execute(['u' => $uni_id]);
            $st_rl = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE university_id = :u AND (action LIKE '%failed%' OR action LIKE '%blocked%' OR action LIKE '%unauthorized%' OR action LIKE '%rate_limit%') AND created_at >= CURRENT_TIMESTAMP - INTERVAL '24 hours'");
            $st_rl->execute(['u' => $uni_id]);
            $st_ip = $db->prepare("SELECT ip_address, COUNT(*) AS cnt FROM audit_logs WHERE university_id = :u AND ip_address IS NOT NULL AND created_at >= CURRENT_TIMESTAMP - INTERVAL '24 hours' GROUP BY ip_address HAVING COUNT(*) >= 10 ORDER BY cnt DESC LIMIT 5");
            $st_ip->execute(['u' => $uni_id]);

            $anomalies = [
                'pending_24h'     => (int)$st_pend->fetchColumn(),
                'security_events' => (int)$st_rl->fetchColumn(),
                'ip_clusters'     => $st_ip->fetchAll() ?: [],
                'pending_verify'  => count(array_filter($elections, fn($e) => ($e['status'] ?? '') === 'result_verification')),
            ];

            $st_rep = $db->prepare("
                SELECT mr.id, mr.message_id, mr.reason, mr.status, mr.created_at,
                       m.message_text, u.full_name AS reporter_name
                FROM message_reports mr
                JOIN messages m ON mr.message_id = m.id
                JOIN users u ON mr.reporter_id = u.id
                WHERE mr.university_id = :u AND mr.status = 'open'
                ORDER BY mr.created_at DESC
                LIMIT 20
            ");
            $st_rep->execute(['u' => $uni_id]);
            $reported_messages = $st_rep->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch commissioner data: " . $e->getMessage());
            $elections = [];
            $recent_logs = [];
            $anomalies = ['pending_24h' => 0, 'security_events' => 0, 'ip_clusters' => [], 'pending_verify' => 0];
            $reported_messages = [];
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

            // Enforce Commissioner Scoping via shared Policy (fails CLOSED on empty departments)
            $user_details = User::findById((int)$_SESSION['user_id']) ?: [];
            if (!Policy::canAccessElection($user_details, $election)) {
                header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
                exit;
            }

            // Results can only be approved if the election is in 'result_verification' status
            if ($election['status'] !== 'result_verification') {
                header('Location: ' . url('/commissioner/dashboard?error=invalid_election_status'));
                exit;
            }

            // Live SQL integrity audit must PASS before certification/publication
            $audit = Vote::runIntegrityAudit($election_id);
            if (!$audit['passed']) {
                log_audit('result_publication_blocked_integrity', "Blocked publication for election $election_id due to failed integrity audit", $_SESSION['university_id'], $_SESSION['user_id']);
                header('Location: ' . url('/commissioner/dashboard?verify_election_id=' . $election_id . '&error=integrity_check_failed'));
                exit;
            }

            // Update status to 'result_publication'
            if (Election::updateStatus($election_id, 'result_publication', (int)$_SESSION['university_id'])) {
                $merkle_note = '';
                try {
                    require_once dirname(__DIR__) . '/services/MerkleService.php';
                    $mr = MerkleService::publishElectionRoot($election_id);
                    if ($mr && !empty($mr['merkle_root'])) {
                        $merkle_note = " | Merkle root: {$mr['merkle_root']}";
                    }
                } catch (Throwable $me) {
                    error_log("Auto Merkle root publish error for election $election_id: " . $me->getMessage());
                }
                log_audit('election_results_published', "Published results for election: {$election['title']} (ID: $election_id){$merkle_note}", $_SESSION['university_id'], $_SESSION['user_id']);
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

    /**
     * Export a certified CSV result sheet with a canonical SHA-256 verification hash.
     */
    public function export_certified_results(): void {
        $this->checkAccess();
        $uni_id = (int)$_SESSION['university_id'];
        $election_id = (int)($_GET['election_id'] ?? 0);
        if ($election_id <= 0) {
            header('Location: ' . url('/commissioner/dashboard?error=invalid_parameters'));
            exit;
        }

        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== $uni_id) {
            header('Location: ' . url('/commissioner/dashboard?error=access_denied'));
            exit;
        }
        $user_details = User::findById((int)$_SESSION['user_id']) ?: [];
        if (!Policy::canAccessElection($user_details, $election)) {
            header('Location: ' . url('/commissioner/dashboard?error=access_denied_scope'));
            exit;
        }
        if (!in_array($election['status'], ['result_verification', 'result_publication', 'archive'], true)) {
            header('Location: ' . url('/commissioner/dashboard?error=results_not_ready'));
            exit;
        }

        $results = Vote::getResultsByElection($election_id);
        $canonical = [];
        foreach ($results as $r) {
            $canonical[] = [
                'position' => (string)$r['position_name'],
                'candidate' => (string)$r['full_name'],
                'votes' => (int)$r['votes_count'],
            ];
        }
        $hash = hash('sha256', json_encode(['election_id' => $election_id, 'university_id' => $uni_id, 'tallies' => $canonical], JSON_UNESCAPED_UNICODE));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="certified_results_election_' . $election_id . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Election', csv_escape_cell($election['title'])]);
        fputcsv($out, ['Status', csv_escape_cell($election['status'])]);
        fputcsv($out, ['Exported At (UTC)', gmdate('Y-m-d\TH:i:s\Z')]);
        fputcsv($out, ['Verification SHA-256', $hash]);
        fputcsv($out, []);
        fputcsv($out, ['Position', 'Candidate', 'Votes']);
        foreach ($canonical as $row) {
            fputcsv($out, [
                csv_escape_cell($row['position']),
                csv_escape_cell($row['candidate']),
                $row['votes'],
            ]);
        }
        fclose($out);

        log_audit('certified_results_exported', "Exported certified CSV for election ID $election_id (SHA256: $hash)", $uni_id, (int)$_SESSION['user_id']);
        exit;
    }

    /**
     * POST: Mark an open message report as reviewed or dismissed.
     */
    public function resolve_message_report(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/commissioner/dashboard?error=invalid_request'));
            exit;
        }
        $uni_id = (int)$_SESSION['university_id'];
        $id = (int)($_POST['report_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['reviewed', 'dismissed'], true) ? $_POST['status'] : 'reviewed';
        if ($id > 0) {
            $db = Database::getInstance();
            $st = $db->prepare("UPDATE message_reports SET status = :s WHERE id = :id AND university_id = :u");
            $st->execute(['s' => $status, 'id' => $id, 'u' => $uni_id]);
            log_audit('message_report_resolved', "Marked message report ID $id as $status", $uni_id, (int)$_SESSION['user_id']);
        }
        header('Location: ' . url('/commissioner/dashboard?success=report_updated'));
        exit;
    }
}
