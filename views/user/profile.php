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
    header('Location: /auth/login');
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
                <img src="/Public/uploads/<?php echo esc($student['photo']); ?>" alt="Profile Photo" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 3px solid rgb(var(--color-secondary-rgb));">
            <?php else: ?>
                <div style="width: 100%; height: 100%; border-radius: 50%; background: rgb(var(--color-secondary-rgb)); color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-size: 48px; font-weight: 800;">
                    <?php echo strtoupper(substr($student['full_name'], 0, 1)); ?>
                </div>
            <?php endif; ?>
            
            <span style="position: absolute; bottom: 0; right: 0; padding: 4px 8px; font-size: 10px; font-weight: 700; border-radius: 20px; background: <?php echo $student['status'] === 'verified' ? 'rgba(var(--color-success-rgb), 0.2)' : 'rgba(var(--color-danger-rgb), 0.2)'; ?>; color: <?php echo $student['status'] === 'verified' ? 'rgb(var(--color-success-rgb))' : 'rgb(var(--color-danger-rgb))'; ?>; border: 1px solid currentColor; text-transform: uppercase;">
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
            <button id="toggle-edit-profile-btn" class="btn btn-secondary" style="display: block; width: 100%; padding: 8px 12px; font-size: 12px; border-radius: 6px; font-weight: 600; text-align: center;">⚙ Edit Profile Card</button>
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
                case 'weak_password': $profile_error = 'Password must be at least 8 characters long, contain an uppercase, a lowercase, a number, and a special character.'; break;
            }
        }
        if (isset($_GET['success'])) {
            switch ($_GET['success']) {
                case 'profile_updated': $profile_success = 'Your profile details have been updated successfully!'; break;
                case 'password_changed': $profile_success = 'Your account password has been updated successfully!'; break;
                case 'vote_recorded': $profile_success = 'Your ballot has been cast anonymously! Check your cryptographic receipt tokens below.'; break;
                case 'notification_dismissed': $profile_success = 'Notification dismissed successfully.'; break;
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
                    🛡️ Your Anonymous Ballot Receipt Token(s)
                </h4>
                <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 12px;">
                    Save these 64-character tokens. You can input them anytime in the <strong>Cryptographic Ballot Verifier</strong> on the home page to confirm your vote is recorded in the database.
                </p>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($_SESSION['latest_vote_receipts'] as $pos_id => $token): ?>
                        <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 8px; font-family: monospace; font-size: 12px; color: #60a5fa; word-break: break-all; border: 1px solid rgba(96,165,250,0.2); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <span><?php echo esc($token); ?></span>
                            <button type="button" onclick="navigator.clipboard.writeText('<?php echo esc($token); ?>'); this.innerText='Copied!';" style="background: rgba(96,165,250,0.15); border: 1px solid rgba(96,165,250,0.3); color: #60a5fa; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer;">📋 Copy</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php unset($_SESSION['latest_vote_receipts']); ?>
        <?php endif; ?>

        <!-- Edit Profile Section (Toggled) -->
        <div id="edit-profile-card" style="display: none; background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px; transition: all 0.3s ease;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                ⚙ Edit Profile Details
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

        <!-- Cryptographic Ballot Receipt Display -->
        <?php if (isset($_SESSION['latest_vote_receipts']) && !empty($_SESSION['latest_vote_receipts'])): ?>
            <div id="latest-receipt-card" style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 12px; padding: 24px; box-shadow: var(--shadow-md); backdrop-filter: blur(var(--glass-blur)); margin-bottom: 24px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;">
                    <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: #10B981; margin: 0; display: flex; align-items: center; gap: 8px;">
                        <span>🛡️ Cryptographic Ballot Receipt</span>
                    </h3>
                    <button onclick="document.getElementById('latest-receipt-card').style.display='none';" style="background: none; border: none; color: var(--text-muted); cursor: pointer; font-size: 18px; line-height: 1;">&times;</button>
                </div>
                <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 16px;">
                    Your vote has been cast anonymously! Below is your unique ballot verification receipt. <strong>Copy and save this receipt</strong> to verify that your ballot is counted in the final results.
                </p>
                <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                    <code id="receipt-token-value" style="background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); padding: 10px 14px; border-radius: 8px; font-size: 13px; color: #34D399; font-family: monospace; word-break: break-all; flex-grow: 1; min-width: 250px;"><?php echo esc($_SESSION['latest_vote_receipts']); ?></code>
                    <button onclick="copyReceiptToken()" class="btn" style="background: #10B981; color: white; border: none; font-size: 12px; font-weight: 600; padding: 10px 16px; border-radius: 8px; cursor: pointer;">Copy Receipt</button>
                </div>
                <script>
                function copyReceiptToken() {
                    const token = document.getElementById('receipt-token-value').innerText;
                    navigator.clipboard.writeText(token).then(() => {
                        alert('Ballot receipt token copied to clipboard!');
                    });
                }
                </script>
            </div>
            <?php 
            // Clear receipt after viewing once so it doesn't persist forever
            unset($_SESSION['latest_vote_receipts']); 
            ?>
        <?php endif; ?>

        <!-- Voting History & Logs -->
        <?php if (has_role('student')): ?>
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
                            <span style="font-size: 12px; color: var(--text-secondary);"><?php echo esc($history['voted_at']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Notifications Inbox -->
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 20px;">🔔</span>
                Notifications Inbox
            </h3>
            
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
                                <a href="/user/mark_notification_read?id=<?php echo $notif['id']; ?>" style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-secondary-rgb)); text-decoration: none; border: 1px solid rgba(var(--color-secondary-rgb), 0.3); padding: 4px 8px; border-radius: 4px; transition: background 0.2s;">Dismiss</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Announcements Board -->
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 28px;">
            <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 20px;">📢</span>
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
                        <span><?php echo esc($activity['action']); ?></span>
                        <div style="text-align: right;">
                            <span style="font-size: 11px; color: var(--text-muted); display: block;">IP: <?php echo esc($activity['ip_address']); ?></span>
                            <span style="font-size: 11px; color: var(--text-muted);"><?php echo esc($activity['created_at']); ?></span>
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
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="new_password" class="form-label">New Password</label>
                        <div class="password-input-container">
                            <input type="password" name="new_password" id="new_password" class="form-input" required placeholder="••••••••">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="confirm_password" class="form-label">Confirm Password</label>
                        <div class="password-input-container">
                            <input type="password" name="confirm_password" id="confirm_password" class="form-input" required placeholder="••••••••">
                            <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                        </div>
                    </div>
                </div>
                
                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary">Update Password</button>
                </div>
            </form>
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
});
</script>
