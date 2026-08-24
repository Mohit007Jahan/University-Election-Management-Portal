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

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/user/profile.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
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

        // Verify current password
        $user = User::findById($_SESSION['user_id']);
        if (!$user || !password_verify($current_password, $user['password_hash'])) {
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

        // Update password
        $new_hash = password_hash($new_password, HASH_ALGORITHM, ['cost' => HASH_COST]);
        if (User::changePassword($_SESSION['user_id'], $new_hash)) {
            log_audit('password_changed', 'User changed their password', $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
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
                if (in_array($e['status'], ['campaign_period', 'voting_period', 'active'])) {
                    $selected_election_id = $e['id'];
                    break;
                }
            }
            if ($selected_election_id === 0) {
                $selected_election_id = $elections[0]['id'];
            }
        }

        $page = (int)($_GET['page'] ?? 1);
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
            $total_candidates = Candidate::countByElection($selected_election_id);
            $total_pages = ceil($total_candidates / $limit);
            if ($total_pages < 1) $total_pages = 1;

            $raw_candidates = Candidate::findCandidatesByElectionPaginated($selected_election_id, $limit, $offset);
            foreach ($raw_candidates as $cand) {
                $camp = CampaignPage::findByCandidateId($cand['id']);
                $cand['campaign'] = $camp;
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

        $banner_filename = $_POST['current_banner'] ?? null;
        if (isset($_FILES['banner']) && $_FILES['banner']['error'] === UPLOAD_ERR_OK) {
            $file_tmp  = $_FILES['banner']['tmp_name'];
            $file_name = $_FILES['banner']['name'];
            $file_size = $_FILES['banner']['size'];
            
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file_tmp);
            finfo_close($finfo);

            $allowed_mimes = ['image/jpeg', 'image/png'];
            if (in_array($mime_type, $allowed_mimes) && $file_size <= 5 * 1024 * 1024) {
                $extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $banner_filename = 'banner_' . bin2hex(random_bytes(16)) . '.' . $extension;

                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }
                move_uploaded_file($file_tmp, UPLOAD_DIR . '/' . $banner_filename);
            }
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

        $existing = CampaignPage::findByCandidateId($candidate_id);
        $success = false;
        if ($existing) {
            $success = CampaignPage::update($candidate_id, $campaign_data);
        } else {
            $success = (CampaignPage::create($campaign_data) > 0);
        }

        if ($success) {
            log_audit('campaign_updated', "Candidate updated campaign page (Candidate ID: $candidate_id)", $_SESSION['university_id'], $user_id);
            header('Location: ' . url('/user/campaign_edit?success=campaign_updated'));
        } else {
            header('Location: ' . url('/user/campaign_edit?error=update_failed'));
        }
        exit;
    }

    public function mark_notification_read(): void {
        AuthMiddleware::handle();
        $notification_id = (int)($_GET['id'] ?? 0);
        if ($notification_id > 0) {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT user_id FROM notifications WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $notification_id]);
            $notif = $stmt->fetch();
            
            if ($notif && (int)$notif['user_id'] === (int)$_SESSION['user_id']) {
                Notification::markAsRead($notification_id);
            }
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

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . url('/user/profile?error=invalid_email'));
            exit;
        }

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

        // Handle profile photo upload
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['photo']['tmp_name'];
            $file_name = $_FILES['photo']['name'];
            $file_size = $_FILES['photo']['size'];
            
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file_tmp);
            finfo_close($finfo);

            $allowed_mimes = ['image/jpeg', 'image/png'];
            if (in_array($mime_type, $allowed_mimes) && $file_size <= 2 * 1024 * 1024) {
                $extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $photo_filename = 'avatar_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $extension;

                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }
                
                if (move_uploaded_file($file_tmp, UPLOAD_DIR . '/' . $photo_filename)) {
                    $data['photo'] = $photo_filename;
                }
            } else {
                header('Location: ' . url('/user/profile?error=invalid_photo_file'));
                exit;
            }
        }

        if (User::updateProfile($_SESSION['user_id'], $data)) {
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
            if (isset($data['photo'])) {
                $_SESSION['photo'] = $data['photo'];
            }
            log_audit('profile_updated', "User updated profile information", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/user/profile?success=profile_updated'));
        } else {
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
        $chat_history = [];
        $active_partner = null;

        if ($active_partner_id > 0) {
            $active_partner = User::findById($active_partner_id);
            if ($active_partner && (int)$active_partner['university_id'] === $uni_id) {
                Message::markAsRead($active_partner_id, $user_id);
                $chat_history = Message::getChatHistory($user_id, $active_partner_id, $uni_id);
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

        if ($receiver_id <= 0 || empty($message_text)) {
            header('Location: ' . url('/user/messages?error=invalid_message'));
            exit;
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
}
