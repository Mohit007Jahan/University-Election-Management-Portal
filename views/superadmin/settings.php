<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Global Settings View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';

// Build key-value map from loaded settings
$settings_map = [];
foreach ($settings as $s) {
    $settings_map[$s['setting_key']] = $s['setting_value'];
}

// Helper to get configuration value with default fallback
$get_config = function($key, $default = '') use ($settings_map) {
    return $settings_map[$key] ?? $default;
};
?>

<style>
.settings-container {
    max-width: 800px; margin: 0 auto;
}
.settings-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 32px; box-shadow: var(--shadow-md);
    backdrop-filter: blur(var(--glass-blur));
}
.settings-section {
    margin-bottom: 32px; padding-bottom: 24px; border-bottom: 1px solid var(--border-color);
}
.settings-section:last-child {
    margin-bottom: 0; padding-bottom: 0; border-bottom: none;
}
.settings-title {
    font-family: var(--font-heading); font-size: 18px; font-weight: 700;
    margin-bottom: 8px; color: var(--text-primary);
}
.settings-desc {
    color: var(--text-secondary); font-size: 13px; margin-bottom: 20px;
}
.settings-row {
    display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 16px;
}
@media (max-width: 600px) {
    .settings-row { grid-template-columns: 1fr; gap: 12px; }
}
</style>

<div class="settings-container">
    <div style="margin-bottom: 32px;">
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px;">⚙️ Global Configurations</h1>
        <p style="color: var(--text-secondary); font-size: 14px;">Modify overall platform-wide rules, security policies, and default timeouts.</p>
    </div>

    <!-- Alerts -->
    <?php if (!empty($error)): ?>
        <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
            <span>✕ <?php echo esc(str_replace('_', ' ', $error)); ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
            <span>✓ <?php echo esc(str_replace('_', ' ', $success)); ?></span>
        </div>
    <?php endif; ?>

    <div class="settings-card">
        <form action="<?= url('/superadmin/save_settings') ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <!-- Maintenance Module -->
            <div class="settings-section">
                <h3 class="settings-title">🚨 System State & Maintenance</h3>
                <p class="settings-desc">Force all tenant interfaces to display a maintenance warning or lock out logins temporarily.</p>
                
                <div class="settings-row">
                    <div class="form-group">
                        <label for="maintenance_mode" class="form-label">Global Maintenance Mode</label>
                        <select name="config[maintenance_mode]" id="maintenance_mode" class="form-input" style="background: var(--bg-surface-opaque); color: var(--text-primary);">
                            <option value="off" <?php echo $get_config('maintenance_mode', 'off') === 'off' ? 'selected' : ''; ?>>Active (Maintenance Off)</option>
                            <option value="on" <?php echo $get_config('maintenance_mode', 'off') === 'on' ? 'selected' : ''; ?>>Under Maintenance (Maintenance On)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="maintenance_message" class="form-label">Custom Warning Message</label>
                        <input type="text" name="config[maintenance_message]" id="maintenance_message" class="form-input" 
                               value="<?php echo esc($get_config('maintenance_message', 'The system is undergoing scheduled maintenance. Please check back later.')); ?>" placeholder="Scheduled upgrades...">
                    </div>
                </div>
            </div>

            <!-- Security & Sessions -->
            <div class="settings-section">
                <h3 class="settings-title">🔒 Session & Security Policies</h3>
                <p class="settings-desc">Configure security strictness, session life-times, and verification controls.</p>
                
                <div class="settings-row">
                    <div class="form-group">
                        <label for="session_lifetime" class="form-label">Inactivity Session Timeout (Seconds)</label>
                        <input type="number" name="config[session_lifetime]" id="session_lifetime" class="form-input" 
                               value="<?php echo esc($get_config('session_lifetime', '1800')); ?>" min="60" max="86400" required>
                    </div>
                    <div class="form-group">
                        <label for="email_verification" class="form-label">Strict Email Verification</label>
                        <select name="config[email_verification]" id="email_verification" class="form-input" style="background: var(--bg-surface-opaque); color: var(--text-primary);">
                            <option value="on" <?php echo $get_config('email_verification', 'on') === 'on' ? 'selected' : ''; ?>>Enabled (Require Verification Link)</option>
                            <option value="off" <?php echo $get_config('email_verification', 'on') === 'off' ? 'selected' : ''; ?>>Disabled (Auto-verify registrations)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Registration Domains -->
            <div class="settings-section">
                <h3 class="settings-title">📧 Trusted Domains and Identity</h3>
                <p class="settings-desc">Define which email domains can register or log in as election administrators/commissioners.</p>
                
                <div class="form-group">
                    <label for="allowed_commissioner_domains" class="form-label">Allowed Commissioner Email Domains (comma-separated)</label>
                    <input type="text" name="config[allowed_commissioner_domains]" id="allowed_commissioner_domains" class="form-input" 
                           value="<?php echo esc($get_config('allowed_commissioner_domains', 'gov.bd,edu.bd,gov,edu')); ?>" placeholder="e.g. gov.bd, edu.bd, gov">
                </div>
            </div>

            <!-- Global Audits -->
            <div class="settings-section">
                <h3 class="settings-title">📊 Analytics & Logs Retention</h3>
                <p class="settings-desc">System logging thresholds and global analytical visibility.</p>
                
                <div class="settings-row">
                    <div class="form-group">
                        <label for="audit_log_retention" class="form-label">Audit Log Retention (Days)</label>
                        <input type="number" name="config[audit_log_retention]" id="audit_log_retention" class="form-input" 
                               value="<?php echo esc($get_config('audit_log_retention', '90')); ?>" min="7" max="365" required>
                    </div>
                    <div class="form-group">
                        <label for="public_turnout_metrics" class="form-label">Public Analytics Access</label>
                        <select name="config[public_turnout_metrics]" id="public_turnout_metrics" class="form-input" style="background: var(--bg-surface-opaque); color: var(--text-primary);">
                            <option value="on" <?php echo $get_config('public_turnout_metrics', 'on') === 'on' ? 'selected' : ''; ?>>Visible (Allow public voter participation viewing)</option>
                            <option value="off" <?php echo $get_config('public_turnout_metrics', 'on') === 'off' ? 'selected' : ''; ?>>Restricted (Only authenticated members)</option>
                        </select>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 16px; margin-top: 32px;">
                <button type="submit" class="btn btn-primary" style="padding: 12px 28px;">Save Configurations</button>
            </div>
        </form>
    </div>
</div>
