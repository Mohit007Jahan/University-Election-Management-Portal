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
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('settings', 24) ?> Global Configurations</h1>
        <p style="color: var(--text-secondary); font-size: 14px;">Modify overall platform-wide rules, security policies, and default timeouts.</p>
    </div>

    <!-- Alerts -->
    <?php if (!empty($error)): ?>
        <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
            <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error)); ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
            <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success)); ?></span>
        </div>
    <?php endif; ?>

    <div class="settings-card">
        <form action="<?= url('/superadmin/save_settings') ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <!-- Maintenance Module -->
            <div class="settings-section">
                <h3 class="settings-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('alert', 16) ?> System State & Maintenance</h3>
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
                <h3 class="settings-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('lock', 16) ?> Session & Security Policies</h3>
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
                <div class="form-group" style="margin-top: 8px; max-width: 380px;">
                    <label for="require_staff_mfa" class="form-label">Require 2FA (TOTP) for Staff Accounts</label>
                    <select name="config[require_staff_mfa]" id="require_staff_mfa" class="form-input">
                        <option value="off" <?php echo $get_config('require_staff_mfa', 'off') === 'off' ? 'selected' : ''; ?>>Optional (Recommended until staff enroll)</option>
                        <option value="on" <?php echo $get_config('require_staff_mfa', 'off') === 'on' ? 'selected' : ''; ?>>Mandatory (Prompt admins/commissioners to enroll)</option>
                    </select>
                </div>
            </div>

            <!-- Registration Domains -->
            <div class="settings-section">
                <h3 class="settings-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('globe', 16) ?> Trusted Domains and Identity</h3>
                <p class="settings-desc">Define which email domains can register or log in as election administrators/commissioners.</p>
                
                <div class="form-group">
                    <label for="allowed_commissioner_domains" class="form-label">Allowed Commissioner Email Domains (comma-separated)</label>
                    <input type="text" name="config[allowed_commissioner_domains]" id="allowed_commissioner_domains" class="form-input" 
                           value="<?php echo esc($get_config('allowed_commissioner_domains', 'gov.bd,edu.bd,gov,edu')); ?>" placeholder="e.g. gov.bd, edu.bd, gov">
                </div>
            </div>

            <!-- Global Audits -->
            <div class="settings-section">
                <h3 class="settings-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('chart', 16) ?> Analytics & Logs Retention</h3>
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

    <?php
    $mail_cfg = $email_status ?? ['driver' => 'log', 'configured' => false, 'label' => 'Log-Only', 'reason' => '', 'from' => '', 'source' => 'env'];
    $mp = $email_public_cfg ?? ['driver' => 'log', 'smtp_host' => '', 'smtp_port' => 587, 'smtp_user' => '', 'smtp_encryption' => 'tls', 'mail_from' => '', 'mail_from_name' => 'UEMP Electoral Portal', 'has_smtp_pass' => false, 'has_resend_key' => false, 'source' => 'env'];
    $mail_counts = $email_queue_summary['counts'] ?? ['pending' => 0, 'sent' => 0, 'failed' => 0];
    $mail_recent = $email_queue_summary['recent'] ?? [];
    $mail_test_err = $_SESSION['mail_test_error'] ?? '';
    $mail_q_msg = $_SESSION['mail_queue_msg'] ?? '';
    unset($_SESSION['mail_test_error'], $_SESSION['mail_queue_msg']);
    ?>
    <div class="settings-card" style="margin-top: 24px;" id="email-diagnostics">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
            <div>
                <h3 class="settings-title" style="display:flex;align-items:center;gap:8px;margin-bottom:4px;"><?= uemp_icon('inbox', 16) ?> Email Delivery Setup (SMTP / Resend)</h3>
                <p class="settings-desc" style="margin:0;">Configure Gmail, Brevo, Outlook, or Resend directly here — credentials are encrypted with AES-256-GCM before saving.</p>
            </div>
            <span class="badge <?= !empty($mail_cfg['configured']) ? 'badge-success' : 'badge-warning' ?>"><?= esc($mail_cfg['label']) ?></span>
        </div>

        <p style="font-size:13px; color:var(--text-secondary); margin:0 0 16px; line-height:1.55;">
            <?= esc($mail_cfg['reason']) ?>
            <?php if (!empty($mail_cfg['from'])): ?>
                <br>Sender: <code><?= esc($mail_cfg['from']) ?></code> &middot; Source: <code><?= esc($mail_cfg['source'] ?? 'env') ?></code>
            <?php endif; ?>
        </p>

        <?php if ($mail_test_err !== ''): ?>
            <div class="auth-status status-error" style="margin-bottom:14px; padding:10px 14px;"><?= esc($mail_test_err) ?></div>
        <?php endif; ?>
        <?php if ($mail_q_msg !== ''): ?>
            <div class="auth-status status-success" style="margin-bottom:14px; padding:10px 14px;"><?= esc($mail_q_msg) ?></div>
        <?php endif; ?>

        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
            <span style="font-size:12px; color:var(--text-muted); align-self:center; margin-right:4px;">Quick Fill:</span>
            <button type="button" class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="uempMailPreset('gmail')">Gmail (App Password)</button>
            <button type="button" class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="uempMailPreset('brevo')">Brevo SMTP</button>
            <button type="button" class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="uempMailPreset('outlook')">Outlook / M365</button>
            <button type="button" class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="uempMailPreset('resend')">Resend API</button>
        </div>

        <form action="<?= url('/superadmin/save_mail_config') ?>" method="POST" style="margin-bottom:22px; padding-bottom:20px; border-bottom:1px solid var(--border-color);">
            <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
            <div class="settings-row">
                <div class="form-group">
                    <label for="mail_driver" class="form-label">Transport Driver</label>
                    <select name="mail_driver" id="mail_driver" class="form-input" onchange="uempToggleMailFields()">
                        <option value="smtp" <?= $mp['driver'] === 'smtp' ? 'selected' : '' ?>>SMTP (Gmail / Brevo / Outlook / Custom)</option>
                        <option value="resend" <?= $mp['driver'] === 'resend' ? 'selected' : '' ?>>Resend HTTPS API</option>
                        <option value="log" <?= $mp['driver'] === 'log' ? 'selected' : '' ?>>Log-Only (Dev — no real emails)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="mail_from_name" class="form-label">Sender Display Name</label>
                    <input type="text" name="mail_from_name" id="mail_from_name" class="form-input" value="<?= esc($mp['mail_from_name']) ?>" placeholder="UEMP Electoral Portal">
                </div>
            </div>

            <div id="uemp-smtp-fields">
                <div class="settings-row">
                    <div class="form-group">
                        <label for="smtp_host" class="form-label">SMTP Host</label>
                        <input type="text" name="smtp_host" id="smtp_host" class="form-input" value="<?= esc($mp['smtp_host']) ?>" placeholder="smtp.gmail.com">
                    </div>
                    <div class="settings-row" style="margin-bottom:0; gap:12px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="smtp_port" class="form-label">Port</label>
                            <input type="number" name="smtp_port" id="smtp_port" class="form-input" value="<?= (int)$mp['smtp_port'] ?>" min="1" max="65535">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="smtp_encryption" class="form-label">Encryption</label>
                            <select name="smtp_encryption" id="smtp_encryption" class="form-input">
                                <option value="tls" <?= $mp['smtp_encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                                <option value="ssl" <?= $mp['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL/TLS (465)</option>
                                <option value="none" <?= $mp['smtp_encryption'] === 'none' ? 'selected' : '' ?>>None (local)</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="settings-row">
                    <div class="form-group">
                        <label for="smtp_user" class="form-label">SMTP Username / Email</label>
                        <input type="text" name="smtp_user" id="smtp_user" class="form-input" value="<?= esc($mp['smtp_user']) ?>" placeholder="you@gmail.com" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="smtp_pass" class="form-label">SMTP Password / 16-Char App Password <?= !empty($mp['has_smtp_pass']) ? '<span style="color:rgb(var(--color-success-rgb));font-weight:600;">(Saved)</span>' : '' ?></label>
                        <input type="password" name="smtp_pass" id="smtp_pass" class="form-input" placeholder="<?= !empty($mp['has_smtp_pass']) ? 'Leave blank to keep saved password' : 'Paste App Password' ?>" autocomplete="new-password">
                    </div>
                </div>
            </div>

            <div id="uemp-resend-fields" style="display:none;">
                <div class="form-group">
                    <label for="resend_api_key" class="form-label">Resend API Key <?= !empty($mp['has_resend_key']) ? '<span style="color:rgb(var(--color-success-rgb));font-weight:600;">(Saved)</span>' : '' ?></label>
                    <input type="password" name="resend_api_key" id="resend_api_key" class="form-input" placeholder="<?= !empty($mp['has_resend_key']) ? 'Leave blank to keep saved key' : 're_xxxxxxxxx' ?>" autocomplete="new-password">
                </div>
            </div>

            <div class="settings-row">
                <div class="form-group">
                    <label for="mail_from" class="form-label">From Email Address</label>
                    <input type="email" name="mail_from" id="mail_from" class="form-input" value="<?= esc($mp['mail_from']) ?>" placeholder="you@gmail.com">
                </div>
                <div class="form-group">
                    <label for="send_test_to" class="form-label">Optional: Send Test Email After Saving</label>
                    <input type="email" name="send_test_to" id="send_test_to" class="form-input" placeholder="recipient@example.com">
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:8px;">
                <button type="submit" class="btn btn-primary">Save Mail Settings</button>
            </div>
        </form>

        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:18px;">
            <div style="padding:14px; border-radius:14px; box-shadow:var(--neo-inset-sm);">
                <div style="font-size:10.5px; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted);">Pending</div>
                <div class="tabular-nums" style="font-size:22px; font-weight:700; color:var(--text-primary);"><?= (int)($mail_counts['pending'] ?? 0) ?></div>
            </div>
            <div style="padding:14px; border-radius:14px; box-shadow:var(--neo-inset-sm);">
                <div style="font-size:10.5px; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted);">Sent</div>
                <div class="tabular-nums" style="font-size:22px; font-weight:700; color:rgb(var(--color-success-rgb));"><?= (int)($mail_counts['sent'] ?? 0) ?></div>
            </div>
            <div style="padding:14px; border-radius:14px; box-shadow:var(--neo-inset-sm);">
                <div style="font-size:10.5px; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted);">Failed</div>
                <div class="tabular-nums" style="font-size:22px; font-weight:700; color:rgb(var(--color-danger-rgb));"><?= (int)($mail_counts['failed'] ?? 0) ?></div>
            </div>
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:end; margin-bottom:16px;">
            <form action="<?= url('/superadmin/send_test_email') ?>" method="POST" style="display:flex; gap:8px; flex:1; min-width:260px; align-items:end;">
                <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                <div class="form-group" style="margin-bottom:0; flex:1;">
                    <label for="test_email" class="form-label">Send Test Email To</label>
                    <input type="email" name="test_email" id="test_email" class="form-input" placeholder="you@example.com" required>
                </div>
                <button type="submit" class="btn btn-primary" style="white-space:nowrap;">Send Test</button>
            </form>
            <form action="<?= url('/superadmin/process_email_queue') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                <button type="submit" class="btn btn-secondary" style="white-space:nowrap;">Process Queue</button>
            </form>
        </div>

        <?php if (!empty($mail_recent)): ?>
            <div style="overflow-x:auto;">
                <table class="sa-table" style="width:100%; font-size:12.5px;">
                    <thead><tr><th>ID</th><th>Recipient</th><th>Subject</th><th>Status</th><th>Last Error</th></tr></thead>
                    <tbody>
                        <?php foreach ($mail_recent as $mr): ?>
                            <tr>
                                <td><code>#<?= (int)$mr['id'] ?></code></td>
                                <td><?= esc($mr['to_email']) ?></td>
                                <td><?= esc($mr['subject']) ?></td>
                                <td><span class="badge <?= $mr['status'] === 'sent' ? 'badge-success' : ($mr['status'] === 'failed' ? 'badge-danger' : 'badge-warning') ?>"><?= esc($mr['status']) ?></span></td>
                                <td style="color:var(--text-muted);"><?= esc($mr['last_error'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function uempToggleMailFields() {
    const drv = document.getElementById('mail_driver')?.value || 'log';
    const smtp = document.getElementById('uemp-smtp-fields');
    const resend = document.getElementById('uemp-resend-fields');
    if (smtp) smtp.style.display = drv === 'smtp' ? 'block' : 'none';
    if (resend) resend.style.display = drv === 'resend' ? 'block' : 'none';
}
function uempMailPreset(kind) {
    const drv = document.getElementById('mail_driver');
    const host = document.getElementById('smtp_host');
    const port = document.getElementById('smtp_port');
    const enc = document.getElementById('smtp_encryption');
    if (kind === 'gmail') {
        drv.value = 'smtp'; host.value = 'smtp.gmail.com'; port.value = '587'; enc.value = 'tls';
    } else if (kind === 'brevo') {
        drv.value = 'smtp'; host.value = 'smtp-relay.brevo.com'; port.value = '587'; enc.value = 'tls';
    } else if (kind === 'outlook') {
        drv.value = 'smtp'; host.value = 'smtp.office365.com'; port.value = '587'; enc.value = 'tls';
    } else if (kind === 'resend') {
        drv.value = 'resend';
    }
    uempToggleMailFields();
}
window.runWhenReady(uempToggleMailFields);
</script>
