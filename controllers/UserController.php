<?php
if (!defined('UEMP_ALLOWED')) { exit('No direct script access allowed'); }

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/models/Candidate.php';
require_once dirname(__DIR__) . '/models/Position.php';
require_once dirname(__DIR__) . '/models/Vote.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';
require_once dirname(__DIR__) . '/models/CampaignPage.php';
require_once dirname(__DIR__) . '/models/Announcement.php';
require_once dirname(__DIR__) . '/models/Notification.php';
require_once dirname(__DIR__) . '/models/Message.php';
require_once dirname(__DIR__) . '/models/DebateEvent.php';
require_once dirname(__DIR__) . '/services/UploadService.php';

class UserController {
    public function profile(): void {
        AuthMiddleware::handle();
        $page_title = 'My Profile';
        $extra_css = ['auth'];

        $user = User::findById($_SESSION['user_id']);
        if (!$user) {
            header('Location: ' . url('/auth/login?error=session_expired'));
            exit;
        }

        // Check if user is an approved candidate
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT COUNT(*) as is_cand FROM candidates WHERE user_id = :user_id");
        $stmt->execute(['user_id' => $_SESSION['user_id']]);
        $is_candidate = ((int)$stmt->fetch()['is_cand'] > 0);

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $active_elections = Election::findAllByUniversity($uni_id);
        $recent_activities = User::getAuditLogs($_SESSION['user_id']);
        $voting_history = User::getVotingHistory($_SESSION['user_id']);
        
        $announcements = Announcement::findAllByUniversity($uni_id);
        $notifications = Notification::findAllByUser($_SESSION['user_id']);
        $my_applications = Candidate::findApplicationsByUser((int)$_SESSION['user_id']);

        // TOTP MFA state for current user
        $mfa_enabled = false;
        $mfa_enabled_at = null;
        $mfa_pending_secret = $_SESSION['mfa_pending_secret'] ?? null;
        $mfa_pending_uri = null;
        $mfa_recovery_codes = $_SESSION['mfa_recovery_codes'] ?? null;
        unset($_SESSION['mfa_recovery_codes']);
        try {
            $st_mfa = $db->prepare("SELECT enabled, enabled_at FROM user_mfa WHERE user_id = :u LIMIT 1");
            $st_mfa->execute(['u' => (int)$_SESSION['user_id']]);
            $mfa_row = $st_mfa->fetch(PDO::FETCH_ASSOC);
            if ($mfa_row && $mfa_row['enabled']) {
                $mfa_enabled = true;
                $mfa_enabled_at = $mfa_row['enabled_at'] ?? null;
            }
            if (!$mfa_enabled && is_string($mfa_pending_secret) && $mfa_pending_secret !== '') {
                require_once dirname(__DIR__) . '/services/TotpService.php';
                $mfa_pending_uri = TotpService::provisioningUri($mfa_pending_secret, (string)$user['email'], 'UEMP');
            }
        } catch (Throwable $e) {
            error_log('UserController::profile MFA fetch error: ' . $e->getMessage());
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/profile.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST: Save user's preferred UI locale ('en' or 'bn').
     */
    public function set_locale(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }
        $locale = ($_POST['locale'] ?? 'en') === 'bn' ? 'bn' : 'en';
        $_SESSION['locale'] = $locale;
        try {
            $db = Database::getInstance();
            $db->prepare("UPDATE users SET locale = :loc WHERE id = :id")
               ->execute(['loc' => $locale, 'id' => (int)$_SESSION['user_id']]);
        } catch (Throwable $e) {
            error_log('UserController::set_locale error: ' . $e->getMessage());
        }
        header('Location: ' . url('/user/profile?success=locale_updated'));
        exit;
    }

    public function voting_booth(): void {
        AuthMiddleware::handle();
        if (!has_role('student')) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. Student account required.</p>";
            exit;
        }
        $page_title = 'Voting Booth';
        $extra_css = ['auth'];
        $uni_id = $_SESSION['university_id'];

        $active_elections_raw = Election::findActiveElections($uni_id);
        $active_elections = [];
        $positions = [];
        $candidates = [];

        if (!empty($active_elections_raw)) {
            foreach ($active_elections_raw as $election) {
                $eid = $election['id'];
                if (Election::isUserEligible($_SESSION['user_id'], $eid)) {
                    $active_elections[] = $election;
                    $positions[$eid] = Position::findByElection($eid);
                    $candidates[$eid] = Candidate::findCandidatesByElection($eid);
                }
            }
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/voting_booth.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function change_password(): void {
        AuthMiddleware::handle();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        // Validate all fields present
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            header('Location: ' . url('/user/profile?error=missing_fields'));
            exit;
        }

        // Verify current password using dedicated hash lookup
        $current_hash = User::getPasswordHashById((int)$_SESSION['user_id']);
        if ($current_hash === null || !password_verify($current_password, $current_hash)) {
            header('Location: ' . url('/user/profile?error=wrong_password'));
            exit;
        }

        // Check new passwords match
        if ($new_password !== $confirm_password) {
            header('Location: ' . url('/user/profile?error=passwords_mismatch'));
            exit;
        }

        // Validate password strength
        if (!is_strong_password($new_password)) {
            header('Location: ' . url('/user/profile?error=weak_password'));
            exit;
        }

        // Update password and revoke all other active sessions for this user
        $new_hash = password_hash($new_password, HASH_ALGORITHM, ['cost' => HASH_COST]);
        if (User::changePassword((int)$_SESSION['user_id'], $new_hash, (int)($_SESSION['university_id'] ?? 0) ?: null)) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("DELETE FROM sessions WHERE user_id = :uid AND id != :sid");
                $stmt->execute(['uid' => (int)$_SESSION['user_id'], 'sid' => session_id()]);
            } catch (Exception $e) {
                error_log("Failed to revoke other sessions on password change: " . $e->getMessage());
            }
            log_audit('password_changed', 'User changed their password (other sessions revoked)', $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=password_changed'));
        } else {
            header('Location: ' . url('/user/profile?error=update_failed'));
        }
        exit;
    }

    public function results(): void {
        AuthMiddleware::handle();
        $page_title = 'Election Results';
        $extra_css = ['auth'];
        $uni_id = $_SESSION['university_id'];

        // Load elections that have published results or are archived
        $all_elections = Election::findAllByUniversity($uni_id);
        $result_elections = [];
        $vote_results = [];

        foreach ($all_elections as $election) {
            if (in_array($election['status'], ['result_publication', 'archive'])) {
                $result_elections[] = $election;
                $vote_results[$election['id']] = Vote::getResultsByElection($election['id']);
            }
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/results.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function candidates(): void {
        AuthMiddleware::handle();
        $page_title = 'Candidates Registry';
        $extra_css = ['auth'];
        $uni_id = $_SESSION['university_id'];

        $elections = Election::findAllByUniversity($uni_id);
        
        $selected_election_id = (int)($_GET['election_id'] ?? 0);
        if ($selected_election_id === 0 && !empty($elections)) {
            foreach ($elections as $e) {
                if (in_array($e['status'], ['campaign_period', 'voting_period'], true)) {
                    $selected_election_id = $e['id'];
                    break;
                }
            }
            if ($selected_election_id === 0) {
                $selected_election_id = $elections[0]['id'];
            }
        }

        $page = (int)($_GET['page'] ?? 1);
        $search_query = trim(mb_substr((string)($_GET['search'] ?? ''), 0, 100));
        if ($page < 1) $page = 1;
        $limit = 6;
        $offset = ($page - 1) * $limit;

        $candidates_list = [];
        $selected_election = null;
        $total_candidates = 0;
        $total_pages = 1;

        if ($selected_election_id > 0) {
            foreach ($elections as $e) {
                if ((int)$e['id'] === $selected_election_id) {
                    $selected_election = $e;
                    break;
                }
            }
            $total_candidates = Candidate::countByElection($selected_election_id, $search_query);
            $total_pages = ceil($total_candidates / $limit);
            if ($total_pages < 1) $total_pages = 1;

            $raw_candidates = Candidate::findCandidatesByElectionPaginated($selected_election_id, $limit, $offset, $search_query);
            foreach ($raw_candidates as $cand) {
                $cand['campaign'] = !empty($cand['cp_id']) ? [
                    'id'           => $cand['cp_id'],
                    'candidate_id' => $cand['id'],
                    'banner'       => $cand['cp_banner'],
                    'biography'    => $cand['cp_biography'],
                    'experience'   => $cand['cp_experience'],
                    'manifesto'    => $cand['cp_manifesto'],
                    'achievements' => $cand['cp_achievements'],
                    'vision'       => $cand['cp_vision'],
                    'mission'      => $cand['cp_mission'],
                ] : null;
                $candidates_list[] = $cand;
            }
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/candidates.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function campaign_edit(): void {
        AuthMiddleware::handle();
        $page_title = 'Edit Campaign Page';
        $extra_css = ['auth'];
        $user_id = $_SESSION['user_id'];

        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT c.*, ca.manifesto 
            FROM candidates c 
            JOIN candidate_applications ca ON c.application_id = ca.id 
            WHERE c.user_id = :user_id 
            LIMIT 1
        ");
        $stmt->execute(['user_id' => $user_id]);
        $candidate = $stmt->fetch();

        if (!$candidate) {
            header('Location: ' . url('/user/profile?error=not_candidate'));
            exit;
        }

        $campaign = CampaignPage::findByCandidateId($candidate['id']);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/campaign_edit.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function campaign_update(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/user/profile?error=csrf_failed'));
            exit;
        }

        $user_id = $_SESSION['user_id'];
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM candidates WHERE user_id = :user_id LIMIT 1");
        $stmt->execute(['user_id' => $user_id]);
        $candidate = $stmt->fetch();

        if (!$candidate) {
            header('Location: ' . url('/user/profile?error=not_candidate'));
            exit;
        }

        $candidate_id = (int)$candidate['id'];
        $biography = trim($_POST['biography'] ?? '');
        $experience = trim($_POST['experience'] ?? '');
        $manifesto = trim($_POST['manifesto'] ?? '');
        $achievements = trim($_POST['achievements'] ?? '');
        $vision = trim($_POST['vision'] ?? '');
        $mission = trim($_POST['mission'] ?? '');

        // Never trust client-supplied banner filename — load existing from DB
        $existing = CampaignPage::findByCandidateId($candidate_id);
        $old_banner = $existing['banner'] ?? null;
        $banner_filename = $old_banner;
        $new_banner_uploaded = false;

        if (isset($_FILES['banner']) && $_FILES['banner']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadService::storeImage($_FILES['banner'], 5 * 1024 * 1024, 'banner_');
            if (!$upload['ok']) {
                header('Location: ' . url('/user/campaign_edit?error=' . urlencode($upload['error'])));
                exit;
            }
            $banner_filename = $upload['filename'];
            $new_banner_uploaded = true;
        }

        $campaign_data = [
            'candidate_id' => $candidate_id,
            'banner'       => $banner_filename,
            'biography'    => $biography,
            'experience'   => $experience,
            'manifesto'    => $manifesto,
            'achievements' => $achievements,
            'vision'       => $vision,
            'mission'      => $mission
        ];

        $success = false;
        if ($existing) {
            $success = CampaignPage::update($candidate_id, $campaign_data);
        } else {
            $success = (CampaignPage::create($campaign_data) > 0);
        }

        if ($success) {
            if ($new_banner_uploaded && $old_banner && $old_banner !== $banner_filename) {
                UploadService::delete($old_banner);
            }
            log_audit('campaign_updated', "Candidate updated campaign page (Candidate ID: $candidate_id)", $_SESSION['university_id'], $user_id);
            header('Location: ' . url('/user/campaign_edit?success=campaign_updated'));
        } else {
            if ($new_banner_uploaded) {
                UploadService::delete($banner_filename);
            }
            header('Location: ' . url('/user/campaign_edit?error=update_failed'));
        }
        exit;
    }

    public function mark_notification_read(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }
        $notification_id = (int)($_POST['id'] ?? 0);
        if ($notification_id > 0) {
            Notification::markAsRead($notification_id, (int)$_SESSION['user_id']);
        }
        header('Location: ' . url('/user/profile?success=notification_dismissed'));
        exit;
    }

    public function update_profile(): void {
        AuthMiddleware::handle();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/user/profile?error=csrf_failed'));
            exit;
        }

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (empty($full_name) || empty($email)) {
            header('Location: ' . url('/user/profile?error=missing_fields'));
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || mb_strlen($full_name, 'UTF-8') > 150 || !validate_phone($phone)) {
            header('Location: ' . url('/user/profile?error=invalid_email'));
            exit;
        }
        $email_changed = (strtolower($email) !== strtolower((string)($_SESSION['email'] ?? '')));

        // Validate unique email in university context
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND email = :email AND id != :id LIMIT 1");
            $stmt->execute([
                'uni_id' => $_SESSION['university_id'],
                'email'  => $email,
                'id'     => $_SESSION['user_id']
            ]);
            if ($stmt->fetch()) {
                header('Location: ' . url('/user/profile?error=email_exists'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Email uniqueness validation check failed: " . $e->getMessage());
        }

        $data = [
            'full_name' => $full_name,
            'email' => $email,
            'phone' => $phone
        ];

        // Handle profile photo upload securely via UploadService
        $old_photo = $_SESSION['photo'] ?? null;
        $new_photo_uploaded = false;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadService::storeImage($_FILES['photo'], 2 * 1024 * 1024, 'avatar_' . (int)$_SESSION['user_id'] . '_');
            if (!$upload['ok']) {
                header('Location: ' . url('/user/profile?error=invalid_photo_file'));
                exit;
            }
            $data['photo'] = $upload['filename'];
            $new_photo_uploaded = true;
        }

        if (User::updateProfile((int)$_SESSION['user_id'], $data, (int)($_SESSION['university_id'] ?? 0) ?: null)) {
            if ($email_changed) {
                try {
                    Database::getInstance()->prepare("UPDATE users SET email_verified = FALSE WHERE id = :id")->execute(['id' => (int)$_SESSION['user_id']]);
                } catch (Exception $e) {
                    error_log("Failed to reset email_verified on email change: " . $e->getMessage());
                }
            }
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
            if ($new_photo_uploaded) {
                if ($old_photo && $old_photo !== $data['photo']) {
                    UploadService::delete($old_photo);
                }
                $_SESSION['photo'] = $data['photo'];
            }
            log_audit('profile_updated', "User updated profile information", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=profile_updated'));
        } else {
            if ($new_photo_uploaded) {
                UploadService::delete($data['photo']);
            }
            header('Location: ' . url('/user/profile?error=update_failed'));
        }
        exit;
    }

    /**
     * Renders candidacy application form.
     */
    public function apply_candidate(): void {
        AuthMiddleware::handle();
        if (!has_role('student')) {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Access denied. Student account required.</p>";
            exit;
        }
        $page_title = 'Apply for Candidacy';
        $extra_css = ['auth'];
        $uni_id = $_SESSION['university_id'];

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT * FROM elections 
                WHERE university_id = :uni_id AND status = 'candidate_application' 
                ORDER BY start_time ASC
            ");
            $stmt->execute(['uni_id' => $uni_id]);
            $application_elections = $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch application elections: " . $e->getMessage());
            $application_elections = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/apply_candidate.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function messages(): void {
        AuthMiddleware::handle();
        $page_title = 'Internal Messaging';
        $extra_css = ['auth'];
        $user_id = $_SESSION['user_id'];
        $uni_id = $_SESSION['university_id'];

        $threads = Message::getChatThreads($user_id, $uni_id);

        $active_partner_id = (int)($_GET['partner_id'] ?? 0);
        $msg_limit = max(30, min(200, (int)($_GET['msg_limit'] ?? 50)));
        $has_older_messages = false;
        $chat_history = [];
        $active_partner = null;

        if ($active_partner_id > 0) {
            $active_partner = User::findById($active_partner_id);
            if ($active_partner && (int)$active_partner['university_id'] === $uni_id) {
                Message::markAsRead($active_partner_id, $user_id, $uni_id);
                $fetched = Message::getChatHistory($user_id, $active_partner_id, $uni_id, $msg_limit + 1, 0);
                if (count($fetched) > $msg_limit) {
                    $has_older_messages = true;
                    $chat_history = array_slice($fetched, count($fetched) - $msg_limit);
                } else {
                    $chat_history = $fetched;
                }
            } else {
                $active_partner = null;
            }
        }

        $db = Database::getInstance();
        $stmt_contacts = $db->prepare("
            SELECT u.id, u.full_name, u.student_id, u.photo, r.name as role_name 
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE u.university_id = :uni_id AND u.id != :user_id AND u.status = 'verified'
            ORDER BY u.full_name ASC
            LIMIT 100
        ");
        $stmt_contacts->execute(['uni_id' => $uni_id, 'user_id' => $user_id]);
        $contacts = $stmt_contacts->fetchAll() ?: [];

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/messages.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function send_message(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/user/messages'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/user/messages?error=csrf_failed'));
            exit;
        }

        $receiver_id = (int)($_POST['receiver_id'] ?? 0);
        $message_text = trim($_POST['message_text'] ?? '');

        if ($receiver_id <= 0 || $receiver_id === (int)$_SESSION['user_id'] || empty($message_text) || mb_strlen($message_text, 'UTF-8') > 2000) {
            header('Location: ' . url('/user/messages?error=invalid_message'));
            exit;
        }

        // Basic spam rate limit: max 20 messages per 5 minutes per sender
        try {
            $cutoff = gmdate('Y-m-d H:i:sP', time() - 300);
            $st_msg_rate = Database::getInstance()->prepare("SELECT COUNT(*) FROM messages WHERE sender_id = :uid AND created_at >= :cutoff");
            $st_msg_rate->execute(['uid' => (int)$_SESSION['user_id'], 'cutoff' => $cutoff]);
            if ((int)$st_msg_rate->fetchColumn() >= 20) {
                header('Location: ' . url('/user/messages?partner_id=' . $receiver_id . '&error=too_many_messages'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Message rate limit check failed: " . $e->getMessage());
        }

        $receiver = User::findById($receiver_id);
        if (!$receiver || (int)$receiver['university_id'] !== (int)$_SESSION['university_id']) {
            header('Location: ' . url('/user/messages?error=invalid_receiver'));
            exit;
        }

        $message_id = Message::send([
            'university_id' => $_SESSION['university_id'],
            'sender_id'     => $_SESSION['user_id'],
            'receiver_id'   => $receiver_id,
            'message_text'  => $message_text
        ]);

        if ($message_id > 0) {
            header('Location: ' . url('/user/messages?partner_id=' . $receiver_id));
        } else {
            header('Location: ' . url('/user/messages?partner_id=' . $receiver_id . '&error=failed_to_send'));
        }
        exit;
    }

    public function debates(): void {
        AuthMiddleware::handle();
        $page_title = 'Debate Schedules';
        $extra_css = ['auth'];
        $uni_id = $_SESSION['university_id'];

        $debates = DebateEvent::findAllByUniversity($uni_id);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/debates.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST: Mark all unread notifications for the current user as read.
     */
    public function mark_all_notifications_read(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }
        Notification::markAllAsRead((int)$_SESSION['user_id']);
        header('Location: ' . url('/user/profile?success=notifications_cleared'));
        exit;
    }

    /**
     * POST: Report an abusive message for Election Commissioner review.
     */
    public function report_message(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/messages?error=invalid_request'));
            exit;
        }
        $message_id = (int)($_POST['message_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? 'Inappropriate campaign content'));
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $user_id = (int)$_SESSION['user_id'];

        if ($message_id <= 0 || $uni_id <= 0 || mb_strlen($reason, 'UTF-8') > 500) {
            header('Location: ' . url('/user/messages?error=invalid_report'));
            exit;
        }

        try {
            $db = Database::getInstance();
            $st_chk = $db->prepare("SELECT id FROM messages WHERE id = :id AND university_id = :uni_id AND receiver_id = :uid LIMIT 1");
            $st_chk->execute(['id' => $message_id, 'uni_id' => $uni_id, 'uid' => $user_id]);
            if (!$st_chk->fetchColumn()) {
                header('Location: ' . url('/user/messages?error=invalid_report'));
                exit;
            }
            $st = $db->prepare("
                INSERT INTO message_reports (university_id, message_id, reporter_id, reason, status)
                VALUES (:uni_id, :mid, :rid, :reason, 'open')
                ON CONFLICT (message_id, reporter_id) DO NOTHING
            ");
            $st->execute(['uni_id' => $uni_id, 'mid' => $message_id, 'rid' => $user_id, 'reason' => $reason]);
            log_audit('message_reported', "Reported message ID $message_id for review", $uni_id, $user_id);
            header('Location: ' . url('/user/messages?success=message_reported'));
        } catch (Exception $e) {
            error_log("UserController::report_message error: " . $e->getMessage());
            header('Location: ' . url('/user/messages?error=report_failed'));
        }
        exit;
    }

    /**
     * GET: Download an RFC 5545 .ics calendar invite for a debate event in the user's university.
     */
    public function export_debate_ics(): void {
        AuthMiddleware::handle();
        $debate_id = (int)($_GET['id'] ?? 0);
        $debate = $debate_id > 0 ? DebateEvent::findById($debate_id) : null;
        if (!$debate || (int)$debate['university_id'] !== (int)($_SESSION['university_id'] ?? 0)) {
            http_response_code(404);
            exit('Debate event not found.');
        }

        $start_ts = strtotime((string)$debate['event_date']) ?: time();
        $end_ts = $start_ts + 3600;
        $escape_ics = fn(string $s): string => str_replace(["\\", ";", ",", "\r\n", "\n", "\r"], ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"], $s);
        $uid = 'uemp-debate-' . (int)$debate['id'] . '@uemp.local';

        $ics = "BEGIN:VCALENDAR\r\n"
             . "VERSION:2.0\r\n"
             . "PRODID:-//UEMP//Election Calendar//EN\r\n"
             . "BEGIN:VEVENT\r\n"
             . "UID:{$uid}\r\n"
             . "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n"
             . "DTSTART:" . gmdate('Ymd\THis\Z', $start_ts) . "\r\n"
             . "DTEND:" . gmdate('Ymd\THis\Z', $end_ts) . "\r\n"
             . "SUMMARY:" . $escape_ics((string)$debate['title']) . "\r\n"
             . "DESCRIPTION:" . $escape_ics((string)($debate['description'] ?? '')) . "\r\n"
             . "LOCATION:" . $escape_ics((string)$debate['location']) . "\r\n";
        if (!empty($debate['livestream_url']) && preg_match('#^https://#i', (string)$debate['livestream_url'])) {
            $ics .= "URL:" . $escape_ics((string)$debate['livestream_url']) . "\r\n";
        }
        $ics .= "END:VEVENT\r\nEND:VCALENDAR\r\n";

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="uemp-debate-' . (int)$debate['id'] . '.ics"');
        header('X-Content-Type-Options: nosniff');
        echo $ics;
        exit;
    }

    /**
     * GET: Privacy self-service JSON export of the user's own non-secret profile & history.
     * Explicitly excludes password_hash, receipt_hash, and ballot selections.
     */
    public function export_my_data(): void {
        AuthMiddleware::handle();
        $user_id = (int)$_SESSION['user_id'];
        $user = User::findById($user_id);
        if (!$user) {
            http_response_code(404);
            exit('User not found.');
        }

        require_once dirname(__DIR__) . '/models/Candidate.php';
        $db = Database::getInstance();

        $stVotes = $db->prepare("
            SELECT e.title AS election_title, vl.voted_at
            FROM vote_logs vl
            JOIN elections e ON vl.election_id = e.id
            WHERE vl.user_id = :uid
            ORDER BY vl.voted_at DESC
        ");
        $stVotes->execute(['uid' => $user_id]);

        $payload = [
            'exported_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'profile'         => [
                'id'             => (int)$user['id'],
                'student_id'     => $user['student_id'],
                'full_name'      => $user['full_name'],
                'email'          => $user['email'],
                'phone'          => $user['phone'] ?? null,
                'status'         => $user['status'],
                'email_verified' => (bool)$user['email_verified'],
                'created_at'     => $user['created_at'] ?? null,
            ],
            'applications'           => Candidate::findApplicationsByUser($user_id),
            'participation_dates'    => $stVotes->fetchAll() ?: [],
            'notifications'          => Notification::findAllByUser($user_id, 200, 0),
        ];

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="uemp_my_data_' . $user_id . '.json"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        log_audit('user_data_exported', 'User exported own non-secret profile data', (int)$_SESSION['university_id'], $user_id);
        exit;
    }

    /**
     * POST: Submit an account deactivation request for admin review.
     */
    public function request_deactivation(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request'));
            exit;
        }
        $user_id = (int)$_SESSION['user_id'];
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 500, 'UTF-8');

        try {
            $db = Database::getInstance();
            $st = $db->prepare("
                INSERT INTO account_deactivation_requests (user_id, university_id, reason, status)
                VALUES (:uid, :uni, :reason, 'pending')
            ");
            $st->execute(['uid' => $user_id, 'uni' => $uni_id, 'reason' => $reason]);
            log_audit('deactivation_requested', "User ID $user_id requested account deactivation", $uni_id, $user_id);
            header('Location: ' . url('/user/profile?success=deactivation_requested'));
        } catch (Throwable $e) {
            error_log('UserController::request_deactivation error: ' . $e->getMessage());
            header('Location: ' . url('/user/profile?error=request_failed'));
        }
        exit;
    }

    /**
     * POST: Toggle student RSVP for a debate event within their university.
     */
    public function rsvp_debate(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/debates?error=invalid_request'));
            exit;
        }
        $debate_id = (int)($_POST['debate_id'] ?? 0);
        $user_id = (int)$_SESSION['user_id'];
        $debate = $debate_id > 0 ? DebateEvent::findById($debate_id) : null;
        if (!$debate || (int)$debate['university_id'] !== (int)($_SESSION['university_id'] ?? 0)) {
            header('Location: ' . url('/user/debates?error=not_found'));
            exit;
        }
        try {
            $db = Database::getInstance();
            $chk = $db->prepare("SELECT 1 FROM debate_rsvps WHERE debate_id = :d AND user_id = :u");
            $chk->execute(['d' => $debate_id, 'u' => $user_id]);
            if ($chk->fetchColumn()) {
                $db->prepare("DELETE FROM debate_rsvps WHERE debate_id = :d AND user_id = :u")->execute(['d' => $debate_id, 'u' => $user_id]);
            } else {
                $db->prepare("INSERT INTO debate_rsvps (debate_id, user_id) VALUES (:d, :u)")->execute(['d' => $debate_id, 'u' => $user_id]);
            }
            header('Location: ' . url('/user/debates?success=rsvp_updated'));
        } catch (Throwable $e) {
            error_log('UserController::rsvp_debate error: ' . $e->getMessage());
            header('Location: ' . url('/user/debates?error=rsvp_failed'));
        }
        exit;
    }

    /**
     * POST: Begin TOTP MFA setup (stores secret in session until confirmed).
     */
    public function mfa_setup(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request#mfa-section'));
            exit;
        }
        require_once dirname(__DIR__) . '/services/TotpService.php';
        $_SESSION['mfa_pending_secret'] = TotpService::generateSecret(20);
        header('Location: ' . url('/user/profile#mfa-section'));
        exit;
    }

    /**
     * POST: Cancel in-progress TOTP MFA setup.
     */
    public function mfa_cancel_setup(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request#mfa-section'));
            exit;
        }
        unset($_SESSION['mfa_pending_secret']);
        header('Location: ' . url('/user/profile#mfa-section'));
        exit;
    }

    /**
     * POST: Verify 6-digit TOTP code and enable MFA with AES-256-GCM encryption + recovery codes.
     */
    public function mfa_enable(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request#mfa-section'));
            exit;
        }
        $secret = $_SESSION['mfa_pending_secret'] ?? '';
        $code = trim((string)($_POST['totp_code'] ?? ''));
        if (!is_string($secret) || $secret === '') {
            header('Location: ' . url('/user/profile?error=mfa_setup_expired#mfa-section'));
            exit;
        }
        require_once dirname(__DIR__) . '/services/TotpService.php';
        if (!TotpService::verifyCode($secret, $code, 1)) {
            header('Location: ' . url('/user/profile?error=invalid_code#mfa-section'));
            exit;
        }
        try {
            $enc = TotpService::encryptSecret($secret);
            $rec = TotpService::generateRecoveryCodes(8);
            $uid = (int)$_SESSION['user_id'];
            $db = Database::getInstance();
            $st = $db->prepare("
                INSERT INTO user_mfa (user_id, secret_enc, recovery_hashes, enabled, enabled_at, updated_at)
                VALUES (:u, :s, :r, TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT (user_id) DO UPDATE SET
                    secret_enc = EXCLUDED.secret_enc,
                    recovery_hashes = EXCLUDED.recovery_hashes,
                    enabled = TRUE,
                    enabled_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
            ");
            $st->execute([
                'u' => $uid,
                's' => $enc,
                'r' => json_encode($rec['hashes']),
            ]);
            unset($_SESSION['mfa_pending_secret']);
            $_SESSION['mfa_recovery_codes'] = $rec['plain'];
            log_audit('mfa_enabled', 'User enabled TOTP two-factor authentication', (int)($_SESSION['university_id'] ?? 0), $uid);
            header('Location: ' . url('/user/profile?success=mfa_enabled#mfa-section'));
        } catch (Throwable $e) {
            error_log('UserController::mfa_enable error: ' . $e->getMessage());
            header('Location: ' . url('/user/profile?error=mfa_enable_failed#mfa-section'));
        }
        exit;
    }

    /**
     * POST: Disable TOTP MFA after verifying current password.
     */
    public function mfa_disable(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/profile?error=invalid_request#mfa-section'));
            exit;
        }
        $uid = (int)$_SESSION['user_id'];
        $pw = (string)($_POST['current_password'] ?? '');
        try {
            $db = Database::getInstance();
            $st_u = $db->prepare("SELECT password_hash FROM users WHERE id = :u LIMIT 1");
            $st_u->execute(['u' => $uid]);
            $hash = (string)$st_u->fetchColumn();
            if ($hash === '' || !password_verify($pw, $hash)) {
                log_audit('mfa_disable_failed_pw', 'Failed password confirmation when disabling MFA', (int)($_SESSION['university_id'] ?? 0), $uid);
                header('Location: ' . url('/user/profile?error=invalid_password#mfa-section'));
                exit;
            }
            $db->prepare("UPDATE user_mfa SET enabled = FALSE, secret_enc = '', recovery_hashes = '[]', enabled_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE user_id = :u")
               ->execute(['u' => $uid]);
            log_audit('mfa_disabled', 'User disabled TOTP two-factor authentication', (int)($_SESSION['university_id'] ?? 0), $uid);
            header('Location: ' . url('/user/profile?success=mfa_disabled#mfa-section'));
        } catch (Throwable $e) {
            error_log('UserController::mfa_disable error: ' . $e->getMessage());
            header('Location: ' . url('/user/profile?error=mfa_disable_failed#mfa-section'));
        }
        exit;
    }

    /**
     * POST: Submit a pre-debate question for moderation.
     */
    public function submit_debate_question(): void {
        AuthMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/user/debates?error=invalid_request'));
            exit;
        }
        $debate_id = (int)($_POST['debate_id'] ?? 0);
        $question = mb_substr(trim((string)($_POST['question_text'] ?? '')), 0, 500, 'UTF-8');
        $debate = $debate_id > 0 ? DebateEvent::findById($debate_id) : null;
        if (!$debate || (int)$debate['university_id'] !== (int)($_SESSION['university_id'] ?? 0) || mb_strlen($question, 'UTF-8') < 10) {
            header('Location: ' . url('/user/debates?error=invalid_question'));
            exit;
        }
        try {
            $db = Database::getInstance();
            $db->prepare("INSERT INTO debate_questions (debate_id, user_id, question_text, status) VALUES (:d, :u, :q, 'pending')")
               ->execute(['d' => $debate_id, 'u' => (int)$_SESSION['user_id'], 'q' => $question]);
            header('Location: ' . url('/user/debates?success=question_submitted'));
        } catch (Throwable $e) {
            error_log('UserController::submit_debate_question error: ' . $e->getMessage());
            header('Location: ' . url('/user/debates?error=question_failed'));
        }
        exit;
    }
}
