<?php
/**
 * University Election Management Platform (UEMP)
 * User Profile Dashboard
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Redirect if guest
if (!is_authenticated()) {
    header('Location: ' . url('/auth/login'));
    exit;
}

$page_title = 'My Profile';

// Real user information from database
$student = [
    'student_id'  => $user['student_id'] ?? 'N/A',
    'full_name'   => $user['full_name'] ?? 'N/A',
    'email'       => $user['email'] ?? 'N/A',
    'phone'       => $user['phone'] ?? 'N/A',
    'department'  => $user['department_name'] ?? 'Not Specified',
    'batch'       => $user['batch_name'] ?? 'Not Specified',
    'photo'       => $user['photo'] ?? '',
    'status'      => $user['status'] ?? 'pending',
    'created_at'  => $user['created_at'] ?? ''
];

if (!isset($recent_activities)) {
    $recent_activities = [];
}

if (!isset($voting_history)) {
    $voting_history = [];
}
?>

<div style="display: grid; grid-template-columns: 280px 1fr; gap: 32px; align-items: start;">
    <!-- Left Sidebar: Profile Summary Card -->
    <aside style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; text-align: center;">
        <div class="profile-photo-wrapper" style="position: relative; width: 120px; height: 120px; margin: 0 auto 16px auto;">
            <?php if (!empty($student['photo'])): ?>
                <img src="<?= esc(asset_url('/Public/uploads/' . $student['photo'])) ?>" alt="Profile Photo" loading="lazy" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 3px solid rgb(var(--color-secondary-rgb));">
            <?php else: ?>
                <div style="width: 100%; height: 100%; border-radius: 50%; background: rgb(var(--color-secondary-rgb)); color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-size: 48px; font-weight: 800;">
                    <?php echo esc(mb_strtoupper(mb_substr((string)($student['full_name'] ?? '?'), 0, 1))); ?>
                </div>
            <?php endif; ?>
            
            <span style="position: absolute; bottom: 0; right: 0; padding: 3px 8px; font-size: 10px; font-weight: 700; border-radius: 20px; background: <?php echo $student['status'] === 'verified' ? '#065F46' : '#7F1D1D'; ?>; color: <?php echo $student['status'] === 'verified' ? '#A7F3D0' : '#FECACA'; ?>; border: 2px solid var(--bg-surface); text-transform: uppercase;">
                <?php echo esc($student['status']); ?>
            </span>
        </div>
        
        <h2 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px;"><?php echo esc($student['full_name']); ?></h2>
        <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 16px;">ID: <?php echo esc($student['student_id']); ?></p>
        
        <div style="margin-bottom: 16px; display: flex; flex-direction: column; gap: 8px;">
            <?php if ($student['status'] === 'verified' && has_role('student')): ?>
                <?php if (isset($is_candidate) && $is_candidate): ?>
                    <a href="<?= url('/user/campaign_edit') ?>" class="btn btn-primary" style="display: block; width: 100%; padding: 8px 12px; font-size: 12px; text-decoration: none; border-radius: 6px; font-weight: 600; text-align: center; box-shadow: 0 4px 12px rgba(var(--color-primary-rgb), 0.25);">Manage Campaign Profile</a>
                <?php else: ?>
                    <a href="<?= url('/user/apply_candidate') ?>" class="btn btn-primary" style="display: block; width: 100%; padding: 8px 12px; font-size: 12px; text-decoration: none; border-radius: 6px; font-weight: 600; text-align: center; box-shadow: 0 4px 12px rgba(var(--color-primary-rgb), 0.25);">Apply for Candidacy</a>
                <?php endif; ?>
            <?php endif; ?>
            <button id="toggle-edit-profile-btn" class="btn btn-secondary" style="display: inline-flex; align-items: center; justify-content: center; gap: 6px; width: 100%; padding: 8px 12px; font-size: 12px; border-radius: 6px; font-weight: 600; text-align: center;"><?= uemp_icon('settings', 13) ?> Edit Profile Card</button>
        </div>
        
        <hr style="border: 0; border-top: 1px solid var(--border-color); margin-bottom: 16px;">
        
        <div style="text-align: left; font-size: 13px; display: flex; flex-direction: column; gap: 12px; color: var(--text-secondary);">
            <div>
                <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Department</strong>
                <span><?php echo esc($student['department']); ?></span>
            </div>
            <div>
                <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Academic Batch</strong>
                <span><?php echo esc($student['batch']); ?></span>
            </div>
            <div>
                <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Email Address</strong>
                <span><?php echo esc($student['email']); ?></span>
                <?php if (!empty($user['email_verified'])): ?>
                    <span style="display: inline-block; margin-top: 4px; font-size: 10.5px; font-weight: 700; color: #10B981;">✓ Verified</span>
                <?php else: ?>
                    <div style="margin-top: 6px;">
                        <span style="font-size: 10.5px; font-weight: 700; color: #F59E0B;">! Unverified</span>
                        <form action="<?= url('/auth/resend_verification') ?>" method="POST" style="display: inline; margin-left: 6px;">
                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                            <input type="hidden" name="email" value="<?php echo esc($student['email']); ?>">
                            <button type="submit" style="background: none; border: none; color: rgb(var(--color-secondary-rgb)); font-size: 11px; font-weight: 600; cursor: pointer; padding: 0; text-decoration: underline;">Resend link</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Phone Number</strong>
                <span><?php echo esc($student['phone']); ?></span>
            </div>
            <div>
                <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">Language</strong>
                <form action="<?= url('/user/set_locale') ?>" method="POST" style="display: flex; gap: 6px;">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <select name="locale" class="form-input" style="padding: 5px 8px; font-size: 12px;" onchange="this.form.submit()">
                        <option value="en" <?php echo (($_SESSION['locale'] ?? $user['locale'] ?? 'en') === 'en') ? 'selected' : ''; ?>>English</option>
                        <option value="bn" <?php echo (($_SESSION['locale'] ?? $user['locale'] ?? 'en') === 'bn') ? 'selected' : ''; ?>>বাংলা</option>
                    </select>
                </form>
            </div>
        </div>
    </aside>

    <!-- Right Content Area -->
    <section style="display: flex; flex-direction: column; gap: 32px;">
        <!-- Profile Action Alerts -->
        <?php
        $profile_error = '';
        $profile_success = '';
        if (isset($_GET['error'])) {
            switch ($_GET['error']) {
                case 'csrf_failed': $profile_error = 'CSRF validation failed.'; break;
                case 'invalid_request': $profile_error = 'Invalid request details.'; break;
                case 'missing_fields': $profile_error = 'All fields are required.'; break;
                case 'invalid_email': $profile_error = 'Please enter a valid email address.'; break;
                case 'email_exists': $profile_error = 'This email is already registered by another student.'; break;
                case 'invalid_photo_file': $profile_error = 'Only JPEG or PNG photos up to 2MB are allowed.'; break;
                case 'update_failed': $profile_error = 'Failed to update profile information in database.'; break;
                case 'wrong_password': $profile_error = 'Current password entered is incorrect.'; break;
                case 'passwords_mismatch': $profile_error = 'New passwords do not match.'; break;
                case 'weak_password': $profile_error = 'Password must be 8–72 characters with uppercase, lowercase, a number, and a symbol.'; break;
                case 'invalid_phone': $profile_error = 'Please enter a valid phone number.'; break;
                case 'invalid_manifesto_length': $profile_error = 'Manifesto must be between 20 and 5,000 characters.'; break;
                case 'already_applied': $profile_error = 'You have already applied for this election.'; break;
                case 'applications_closed': $profile_error = 'Applications are closed for this election.'; break;
                case 'not_eligible': $profile_error = 'You are not eligible for this election scope.'; break;
                case 'application_failed': $profile_error = 'Failed to submit candidacy application.'; break;
                case 'application_update_failed': $profile_error = 'Could not update application (only pending applications can be edited).'; break;
                case 'application_withdraw_failed': $profile_error = 'Could not withdraw application.'; break;
                case 'request_failed': $profile_error = 'Request failed. Please try again.'; break;
            }
        }
        if (isset($_GET['success'])) {
            switch ($_GET['success']) {
                case 'profile_updated': $profile_success = 'Your profile details have been updated successfully!'; break;
                case 'password_changed': $profile_success = 'Your account password has been updated successfully!'; break;
                case 'vote_recorded': $profile_success = 'Your ballot has been cast anonymously! Check your cryptographic receipt tokens below.'; break;
                case 'notification_dismissed': $profile_success = 'Notification dismissed successfully.'; break;
                case 'application_submitted': $profile_success = 'Candidacy application submitted for review!'; break;
                case 'application_updated': $profile_success = 'Pending candidacy application updated.'; break;
                case 'application_withdrawn': $profile_success = 'Pending candidacy application withdrawn.'; break;
                case 'deactivation_requested': $profile_success = 'Your account deactivation request has been submitted for admin review.'; break;
                case 'verification_sent': $profile_success = 'Verification email link has been queued.'; break;
                case 'locale_updated': $profile_success = 'Language preference saved.'; break;
            }
        }
        ?>
        <?php if (!empty($profile_error)): ?>
            <div class="auth-status status-error" style="margin-bottom: 0;">
                <span>✕ <?php echo esc($profile_error); ?></span>
            </div>
        <?php endif; ?>
        <?php if (!empty($profile_success)): ?>
            <div class="auth-status status-success" style="margin-bottom: 0;">
                <span>✓ <?php echo esc($profile_success); ?></span>
            </div>
        <?php endif; ?>

        <!-- Cryptographic Ballot Receipts Display (shown after voting) -->
        <?php if (isset($_SESSION['latest_vote_receipts']) && !empty($_SESSION['latest_vote_receipts'])): ?>
            <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; padding: 20px;">
                <h4 style="color: #A7F3D0; font-size: 15px; font-weight: 700; margin: 0 0 8px 0; display: flex; align-items: center; gap: 8px;">
                    <?= uemp_icon('shield-check', 16) ?> Your Anonymous Ballot Receipt Token(s)
                </h4>
                <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 12px;">
                    Save these 64-character tokens. You can input them anytime in the <strong>Cryptographic Ballot Verifier</strong> on the home page to confirm your vote is recorded in the database.
                </p>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($_SESSION['latest_vote_receipts'] as $pos_id => $token): ?>
                        <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 8px; font-family: monospace; font-size: 12px; color: #60a5fa; word-break: break-all; border: 1px solid rgba(96,165,250,0.2); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <span><?php echo esc($token); ?></span>
                            <button type="button" class="js-copy-receipt" data-token="<?php echo esc($token); ?>" style="background: rgba(96,165,250,0.15); border: 1px solid rgba(96,165,250,0.3); color: #60a5fa; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer; display:inline-flex; align-items:center; gap:4px;"><?= uemp_icon('copy', 12) ?> Copy</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php unset($_SESSION['latest_vote_receipts']); ?>
        <?php endif; ?>

        <!-- Edit Profile Section (Toggled) -->
        <div id="edit-profile-card" style="display: none; background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px; transition: all 0.3s ease;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <?= uemp_icon('settings', 15) ?> Edit Profile Details
            </h3>
            
            <form action="<?= url('/user/update_profile') ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="full_name" class="form-input" required value="<?php echo esc($student['full_name']); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" name="email" id="email" class="form-input" required value="<?php echo esc($student['email']); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="text" name="phone" id="phone" class="form-input" value="<?php echo esc($student['phone']); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="photo" class="form-label">Profile Avatar (Max 2MB)</label>
                        <input type="file" name="photo" id="photo" class="form-input" accept="image/png, image/jpeg">
                    </div>
                </div>
                
                <div style="display: flex; justify-content: flex-end; gap: 12px;">
                    <button type="button" id="cancel-edit-profile-btn" class="btn btn-secondary">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>

        <!-- Voting History & Logs -->
        <?php if (has_role('student')): ?>
        <!-- My Candidacy Applications Tracker -->
        <div class="surface-card">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin: 0 0 16px; display: flex; align-items: center; gap: 8px;">
                <?= uemp_icon('file-text', 15) ?> My Candidacy Applications
            </h3>
            <?php if (empty($my_applications)): ?>
                <p style="color: var(--text-muted); font-size: 13.5px; margin: 0;">You have not submitted any candidacy applications yet.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($my_applications as $app): ?>
                        <div class="surface-subtle" style="padding: 14px 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <div>
                                    <strong style="color: var(--text-primary); font-size: 14px;"><?php echo esc($app['position_name']); ?></strong>
                                    <span style="display: block; font-size: 12px; color: var(--text-muted);"><?php echo esc($app['election_title']); ?></span>
                                </div>
                                <span style="padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; background: var(--bg-surface); border: 1px solid var(--border-color); color: <?php echo $app['status'] === 'approved' ? '#10B981' : ($app['status'] === 'pending' ? '#F59E0B' : '#EF4444'); ?>;">
                                    <?php echo esc($app['status']); ?>
                                </span>
                            </div>
                            <?php if (!empty($app['rejected_reason']) && in_array($app['status'], ['rejected', 'disqualified'], true)): ?>
                                <p style="font-size: 12px; color: #EF4444; margin: 8px 0 0;">Reason: <?php echo esc($app['rejected_reason']); ?></p>
                            <?php endif; ?>
                            <?php if ($app['status'] === 'pending'): ?>
                                <details style="margin-top: 10px;">
                                    <summary style="cursor: pointer; font-size: 12px; font-weight: 600; color: rgb(var(--color-secondary-rgb));">Edit manifesto or withdraw</summary>
                                    <form action="<?= url('/candidate/update_application') ?>" method="POST" style="margin-top: 8px; display: flex; flex-direction: column; gap: 8px;">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="application_id" value="<?php echo (int)$app['id']; ?>">
                                        <textarea name="manifesto" class="form-input" rows="3" minlength="20" maxlength="5000" required><?php echo esc($app['manifesto']); ?></textarea>
                                        <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                            <button type="submit" class="btn btn-primary" style="padding: 6px 14px; font-size: 12px;">Save Manifesto</button>
                                        </div>
                                    </form>
                                    <form action="<?= url('/candidate/withdraw_application') ?>" method="POST" style="margin-top: 6px; text-align: right;" data-confirm="Withdraw this pending candidacy application?" data-confirm-title="Withdraw Application" data-confirm-type="warning">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="application_id" value="<?php echo (int)$app['id']; ?>">
                                        <button type="submit" class="btn btn-danger" style="padding: 5px 12px; font-size: 12px;">Withdraw Application</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 11l3 3L22 4"></path>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                </svg>
                My Voting Records
            </h3>
            
            <?php if (empty($voting_history)): ?>
                <p style="color: var(--text-muted); font-size: 14px;">You have not cast any votes in this university's elections yet.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($voting_history as $history): ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 8px;">
                            <div>
                                <span style="font-weight: 600; font-size: 14px; display: block;"><?php echo esc($history['election_title']); ?></span>
                                <span style="font-size: 11px; color: var(--text-muted);">Decoupled Anonymous Receipt Verified</span>
                            </div>
                            <span style="font-size: 12px; color: var(--text-secondary);"><?php echo esc(date('M d, Y h:i A', strtotime($history['voted_at']))); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Notifications Inbox -->
        <?php
        $has_unread_notifs = false;
        if (!empty($notifications)) {
            foreach ($notifications as $_n) {
                if (empty($_n['is_read'])) {
                    $has_unread_notifs = true;
                    break;
                }
            }
        }
        ?>
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; flex-wrap: wrap;">
                <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span style="color:#3B82F6;display:inline-flex;align-items:center;"><?= uemp_icon('megaphone', 18) ?></span>
                    Notifications Inbox
                </h3>
                <?php if ($has_unread_notifs): ?>
                    <form action="<?= url('/user/mark_all_notifications_read') ?>" method="POST" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <button type="submit" style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-secondary-rgb)); background: rgba(var(--color-secondary-rgb), 0.08); cursor: pointer; border: 1px solid rgba(var(--color-secondary-rgb), 0.35); padding: 6px 10px; border-radius: 6px; transition: background 0.2s;">Mark All as Read</button>
                    </form>
                <?php endif; ?>
            </div>
            
            <?php if (empty($notifications)): ?>
                <p style="color: var(--text-muted); font-size: 14px;">Your inbox is empty. We will alert you here of system updates.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($notifications as $notif): ?>
                        <div style="padding: 16px; background: <?php echo $notif['is_read'] ? 'rgba(255,255,255,0.01)' : 'rgba(var(--color-secondary-rgb), 0.05)'; ?>; border: 1px solid <?php echo $notif['is_read'] ? 'var(--border-color)' : 'rgba(var(--color-secondary-rgb), 0.2)'; ?>; border-radius: 8px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;">
                            <div style="flex-grow: 1;">
                                <strong style="color: var(--text-primary); display: block; font-size: 14px; margin-bottom: 4px;"><?php echo esc($notif['title']); ?></strong>
                                <p style="color: var(--text-secondary); font-size: 13px; margin: 0 0 8px 0; line-height: 1.4;"><?php echo esc($notif['message']); ?></p>
                                <span style="font-size: 11px; color: var(--text-muted);"><?php echo date('M d, Y - h:i A', strtotime($notif['created_at'])); ?></span>
                            </div>
                            <?php if (!$notif['is_read']): ?>
                                <form action="<?= url('/user/mark_notification_read') ?>" method="POST" style="margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="id" value="<?php echo (int)$notif['id']; ?>">
                                    <button type="submit" style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-secondary-rgb)); background: none; cursor: pointer; border: 1px solid rgba(var(--color-secondary-rgb), 0.3); padding: 4px 8px; border-radius: 4px; transition: background 0.2s;">Dismiss</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Announcements Board -->
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <span style="color:#3B82F6;display:inline-flex;align-items:center;"><?= uemp_icon('megaphone', 18) ?></span>
                University Announcement Board
            </h3>
            
            <?php if (empty($announcements)): ?>
                <p style="color: var(--text-muted); font-size: 14px;">No announcements posted at this time.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 16px;">
                    <?php foreach ($announcements as $ann): ?>
                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: 8px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                <span style="font-size: 9px; font-weight: 700; text-transform: uppercase; border: 1px solid currentColor; border-radius: 4px; padding: 2px 6px;
                                    <?php
                                    if ($ann['type'] === 'election') {
                                        echo 'background: rgba(37, 99, 235, 0.1); color: rgb(37, 99, 235);';
                                    } elseif ($ann['type'] === 'reminder') {
                                        echo 'background: rgba(245, 158, 11, 0.1); color: rgb(245, 158, 11);';
                                    } elseif ($ann['type'] === 'result') {
                                        echo 'background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129);';
                                    } else {
                                        echo 'background: rgba(156, 163, 175, 0.1); color: var(--text-secondary);';
                                    }
                                    ?>
                                ">
                                    <?php echo esc($ann['type']); ?>
                                </span>
                                <span style="font-size: 11px; color: var(--text-muted);"><?php echo date('M d, Y', strtotime($ann['created_at'])); ?></span>
                            </div>
                            <strong style="color: var(--text-primary); display: block; font-size: 15px; margin-bottom: 6px;"><?php echo esc($ann['title']); ?></strong>
                            <p style="color: var(--text-secondary); font-size: 13px; margin: 0; line-height: 1.5; white-space: pre-line;"><?php echo esc($ann['content']); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Activity History -->
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
                Recent Activity History
            </h3>
            
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($recent_activities as $activity): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 8px; font-size: 13px;">
                        <span><?php echo esc(ucwords(str_replace('_', ' ', $activity['action']))); ?></span>
                        <div style="text-align: right;">
                            <span style="font-size: 11px; color: var(--text-muted); display: block;">IP: <?php echo esc($activity['ip_address']); ?></span>
                            <span style="font-size: 11px; color: var(--text-muted);"><?php echo esc(date('M d, Y h:i A', strtotime($activity['created_at']))); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Password Change Form -->
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                Change Account Password
            </h3>
            
            <form action="<?= url('/user/change_password') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="current_password" class="form-label">Current Password</label>
                        <div class="password-input-container">
                            <input type="password" name="current_password" id="current_password" class="form-input" required placeholder="••••••••">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="new_password" class="form-label">New Password</label>
                        <div class="password-input-container">
                            <input type="password" name="new_password" id="new_password" class="form-input" required placeholder="••••••••">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="confirm_password" class="form-label">Confirm Password</label>
                        <div class="password-input-container">
                            <input type="password" name="confirm_password" id="confirm_password" class="form-input" required placeholder="••••••••">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                        </div>
                    </div>
                </div>
                
                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary">Update Password</button>
                </div>
            </form>
        </div>

        <!-- Two-Factor Authentication (TOTP MFA) -->
        <div id="mfa-section" class="surface-card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin: 0; display:flex; align-items:center; gap:8px;">
                    <?= uemp_icon('shield', 18) ?> Two-Factor Authentication (TOTP)
                </h3>
                <?php if (!empty($mfa_enabled)): ?>
                    <span class="badge-status-verified" style="font-size:11px; font-weight:700; padding:3px 10px; border-radius:999px; background:rgba(16,185,129,0.12); color:#10B981;">ENABLED</span>
                <?php else: ?>
                    <span style="font-size:11px; font-weight:700; padding:3px 10px; border-radius:999px; background:var(--bg-subtle); color:var(--text-muted); border:1px solid var(--border-color);">NOT ENABLED</span>
                <?php endif; ?>
            </div>
            <p style="font-size:13px; color:var(--text-secondary); margin:0 0 14px;">Protect your account with a 6-digit code from any RFC 6238 authenticator app (Google Authenticator, Authy, 1Password, Microsoft Authenticator).</p>

            <?php if (!empty($mfa_recovery_codes) && is_array($mfa_recovery_codes)): ?>
                <div style="padding:14px 16px; border-radius:10px; border:1px solid rgba(245,158,11,0.35); background:rgba(245,158,11,0.08); margin-bottom:16px;">
                    <strong style="font-size:13px; color:#F59E0B; display:block; margin-bottom:6px;">Save these single-use recovery codes now — they will not be shown again:</strong>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(120px, 1fr)); gap:8px; font-family:monospace; font-size:13px;">
                        <?php foreach ($mfa_recovery_codes as $rc): ?>
                            <code style="padding:6px 8px; background:var(--bg-surface); border:1px solid var(--border-color); border-radius:6px; text-align:center;"><?= esc($rc) ?></code>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($mfa_enabled)): ?>
                <p style="font-size:12.5px; color:var(--text-muted); margin:0 0 12px;">
                    Active since <?= !empty($mfa_enabled_at) ? esc(date('M d, Y', strtotime($mfa_enabled_at))) : 'earlier' ?>.
                </p>
                <details style="font-size:13px;">
                    <summary style="cursor:pointer; color:#EF4444; font-weight:600;">Disable Two-Factor Authentication</summary>
                    <form action="<?= url('/user/mfa_disable') ?>" method="POST" style="margin-top:10px; display:flex; gap:10px; flex-wrap:wrap; align-items:end;" data-confirm="Disable TOTP two-factor authentication on your account?" data-confirm-title="Disable 2FA" data-confirm-type="danger">
                        <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                        <div class="form-group" style="margin-bottom:0; flex:1; min-width:200px;">
                            <label for="mfa_disable_pw" class="form-label">Confirm Current Password</label>
                            <input type="password" name="current_password" id="mfa_disable_pw" class="form-input" required placeholder="••••••••">
                        </div>
                        <button type="submit" class="btn btn-danger" style="font-size:13px; padding:9px 14px;">Disable 2FA</button>
                    </form>
                </details>
            <?php elseif (!empty($mfa_pending_secret)): ?>
                <div style="padding:14px 16px; border-radius:10px; background:var(--bg-subtle); border:1px solid var(--border-color); margin-bottom:14px;">
                    <div style="font-size:12.5px; color:var(--text-secondary); margin-bottom:6px;">1. Add this setup key manually to your authenticator app:</div>
                    <code style="display:inline-block; font-size:15px; font-weight:700; letter-spacing:0.12em; padding:8px 12px; background:var(--bg-surface); border:1px solid var(--border-color); border-radius:8px; margin-bottom:10px; word-break:break-all;"><?= esc($mfa_pending_secret) ?></code>
                    <?php if (!empty($mfa_pending_uri)): ?>
                        <div style="font-size:11.5px; color:var(--text-muted); word-break:break-all;">URI: <code><?= esc($mfa_pending_uri) ?></code></div>
                    <?php endif; ?>
                </div>
                <form action="<?= url('/user/mfa_enable') ?>" method="POST" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-bottom:10px;">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                    <div class="form-group" style="margin-bottom:0; flex:1; min-width:180px;">
                        <label for="totp_code" class="form-label">2. Enter 6-Digit Verification Code</label>
                        <input type="text" name="totp_code" id="totp_code" class="form-input" inputmode="numeric" pattern="[0-9\s]{6,8}" maxlength="8" placeholder="123456" autocomplete="one-time-code" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="font-size:13px; padding:10px 16px;">Verify &amp; Enable 2FA</button>
                </form>
                <form action="<?= url('/user/mfa_cancel_setup') ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                    <button type="submit" class="btn btn-secondary" style="font-size:12px; padding:6px 12px;">Cancel Setup</button>
                </form>
            <?php else: ?>
                <form action="<?= url('/user/mfa_setup') ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                    <button type="submit" class="btn btn-secondary" style="font-size:13px; padding:9px 16px; display:inline-flex; align-items:center; gap:7px;">
                        <?= uemp_icon('key', 14) ?> Set Up Authenticator App
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Privacy & Data-Subject Rights -->
        <div class="surface-card">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin: 0 0 8px; display:flex; align-items:center; gap:8px;"><?= uemp_icon('lock', 17) ?> Privacy &amp; Your Data</h3>
            <p style="font-size: 13px; color: var(--text-muted); margin: 0 0 16px;">Download a JSON copy of your non-secret account profile, applications, notifications, and participation dates (never includes vote choices or passwords).</p>
            <div style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 16px;">
                <a href="<?= url('/user/export_my_data') ?>" class="btn btn-secondary">⬇ Download My Data (JSON)</a>
            </div>
            <details style="font-size: 13px;">
                <summary style="cursor: pointer; color: #EF4444; font-weight: 600;">Request account deactivation</summary>
                <form action="<?= url('/user/request_deactivation') ?>" method="POST" style="margin-top: 10px; display: flex; flex-direction: column; gap: 10px;" data-confirm="Submit an account deactivation request to your university admin?" data-confirm-title="Request Deactivation" data-confirm-type="danger">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <textarea name="reason" class="form-input" rows="2" maxlength="500" placeholder="Optional reason for deactivation..."></textarea>
                    <div><button type="submit" class="btn btn-danger" style="font-size: 13px; padding: 7px 14px;">Submit Deactivation Request</button></div>
                </form>
            </details>
        </div>
    </section>
</div>

<script>
window.runWhenReady(() => {
    const toggleBtn = document.getElementById('toggle-edit-profile-btn');
    const cancelBtn = document.getElementById('cancel-edit-profile-btn');
    const editCard = document.getElementById('edit-profile-card');

    if (toggleBtn && editCard) {
        toggleBtn.addEventListener('click', () => {
            if (editCard.style.display === 'none') {
                editCard.style.display = 'block';
                editCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                editCard.style.display = 'none';
            }
        });
    }

    if (cancelBtn && editCard) {
        cancelBtn.addEventListener('click', () => {
            editCard.style.display = 'none';
        });
    }

    document.querySelectorAll('.js-copy-receipt').forEach(btn => {
        btn.addEventListener('click', () => {
            const token = btn.dataset.token || '';
            if (navigator.clipboard && token) {
                navigator.clipboard.writeText(token).then(() => {
                    btn.textContent = 'Copied!';
                });
            }
        });
    });
});
</script>
