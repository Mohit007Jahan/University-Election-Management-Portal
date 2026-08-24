<?php
/**
 * University Election Management Platform (UEMP)
 * Candidate Campaign Profile Editor View
 *
 * Receives from UserController:
 *   $candidate (the candidate database record)
 *   $campaign (the campaign page database record, or null)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Edit Campaign Page';
$extra_css = ['auth'];

// Process error or success query alerts
$error_msg = $_GET['error'] ?? '';
$success_msg = $_GET['success'] ?? '';
?>

<div style="max-width: 800px; margin: 0 auto; padding: 20px 0;">
    <div style="margin-bottom: 32px; text-align: center;">
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, #FFFFFF, var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Edit Campaign Page</h1>
        <p style="color: var(--text-secondary); font-size: 15px;">Configure your public campaign portfolio to present your goals to voters.</p>
    </div>

    <!-- Alerts -->
    <?php if (!empty($error_msg)): ?>
        <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
            <span>❌ <?php echo esc(str_replace('_', ' ', $error_msg)); ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($success_msg)): ?>
        <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
            <span>✅ <?php echo esc(str_replace('_', ' ', $success_msg)); ?></span>
        </div>
    <?php endif; ?>

    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 32px; box-shadow: var(--shadow-md);">
        
        <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 20px; margin-bottom: 28px; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0;">Campaign Portfolio Fields</h3>
                <p style="color: var(--text-muted); font-size: 13px; margin: 4px 0 0 0;">These values will show on the Candidates comparison page.</p>
            </div>
            <a href="/user/candidates" class="btn btn-secondary" style="font-size: 12px; padding: 6px 12px; border-radius: 6px; text-decoration: none;">View Candidate Directory</a>
        </div>

        <form action="/user/campaign_update" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 24px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <input type="hidden" name="current_banner" value="<?php echo esc($campaign['banner'] ?? ''); ?>">

            <!-- Current Banner display -->
            <div>
                <label style="font-size: 14px; font-weight: 600; color: var(--text-secondary); display: block; margin-bottom: 8px;">Campaign Profile Banner:</label>
                <div id="banner-preview" style="height: 140px; border-radius: 8px; margin-bottom: 12px; border: 1px solid var(--border-color); background: <?php echo !empty($campaign['banner']) ? 'url(/Public/uploads/' . esc($campaign['banner']) . ') center/cover' : 'linear-gradient(135deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)))'; ?>;">
                </div>
                <input type="file" name="banner" id="banner-upload" accept="image/jpeg,image/png" style="font-size: 13px; color: var(--text-secondary);">
                <small style="color: var(--text-muted); display: block; margin-top: 4px;">Recommended size: 800x300px. JPG/PNG, maximum 5MB.</small>
            </div>

            <!-- Biography -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <label for="biography" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Biography Statement / Intro:</label>
                <textarea name="biography" id="biography" rows="4" placeholder="Tell voters about yourself, your background, and your personality..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['biography'] ?? ''); ?></textarea>
            </div>

            <!-- Manifesto -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <label for="manifesto" style="font-size: 14px; font-weight: 600; color: var(--text-secondary); display: flex; justify-content: space-between;">
                    <span>Manifesto & Goals:</span>
                    <span style="color: red; font-size: 12px;">* Required</span>
                </label>
                <textarea name="manifesto" id="manifesto" rows="4" required placeholder="Outline your key promises, manifesto points, and target deliverables if elected..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['manifesto'] ?? $candidate['manifesto'] ?? ''); ?></textarea>
            </div>

            <!-- Vision & Mission -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <label for="vision" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Your Vision:</label>
                    <textarea name="vision" id="vision" rows="3" placeholder="Where do you see the student body in the future..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['vision'] ?? ''); ?></textarea>
                </div>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <label for="mission" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Your Mission:</label>
                    <textarea name="mission" id="mission" rows="3" placeholder="How do you plan to achieve that vision..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['mission'] ?? ''); ?></textarea>
                </div>
            </div>

            <!-- Experience -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <label for="experience" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Relevant Experience:</label>
                <textarea name="experience" id="experience" rows="3" placeholder="Mention previous leadership positions, club memberships, or organization experience..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['experience'] ?? ''); ?></textarea>
            </div>

            <!-- Achievements -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <label for="achievements" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Key Achievements:</label>
                <textarea name="achievements" id="achievements" rows="3" placeholder="List key achievements, projects managed, or events organized..." style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 12px; border-radius: 8px; font-size: 14px; outline: none; width: 100%; font-family: inherit; line-height: 1.5; resize: vertical;"><?php echo esc($campaign['achievements'] ?? ''); ?></textarea>
            </div>

            <!-- Submit trigger -->
            <div style="display: flex; justify-content: flex-end; margin-top: 12px; gap: 12px;">
                <a href="/user/profile" class="btn btn-secondary" style="padding: 12px 24px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">Cancel</a>
                <button type="submit" class="btn btn-primary" style="padding: 12px 36px; border-radius: 8px; font-size: 14px; font-weight: 600;">Save Campaign Portfolio</button>
            </div>
        </form>
    </div>
</div>

<script>
// Live Banner Preview update
const bannerUpload = document.getElementById('banner-upload');
const bannerPreview = document.getElementById('banner-preview');

if (bannerUpload && bannerPreview) {
    bannerUpload.addEventListener('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                bannerPreview.style.backgroundImage = `url('${e.target.result}')`;
            }
            reader.readAsDataURL(file);
        }
    });
}
</script>
