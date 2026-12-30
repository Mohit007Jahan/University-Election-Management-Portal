<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Announcement Management View
 *
 * Receives from AdminController:
 *   $announcements_list (array of announcements with author info)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Announcements Manager';
$extra_css = ['admin'];

// Process error or success query alerts
$error_msg = $_GET['error'] ?? '';
$success_msg = $_GET['success'] ?? '';
?>

<div style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
    <div>
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin: 0; color: var(--text-primary);">Announcements Manager</h1>
        <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Compose global announcements and notify verified students instantly.</p>
    </div>
</div>

<!-- Alerts -->
<?php if (!empty($error_msg)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error_msg)); ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($success_msg)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success_msg)); ?></span>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 32px; align-items: start;">
    <!-- Publish Form Card -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md);">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 20px 0; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">New Announcement</h3>
        
        <form action="<?= url('/admin/create_announcement') ?>" method="POST" style="display: flex; flex-direction: column; gap: 20px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group" style="margin-bottom: 0;">
                <label for="title" class="form-label">Title / Heading</label>
                <input type="text" name="title" id="title" class="form-input" required placeholder="e.g. Voting Booth is Now Live!">
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="type" class="form-label">Type / Category</label>
                <select name="type" id="type" class="form-input">
                    <option value="general">General News</option>
                    <option value="election">Election Update</option>
                    <option value="reminder">Poll Reminder</option>
                    <option value="result">Result Declaration</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="content" class="form-label">Content Message</label>
                <textarea name="content" id="content" rows="6" class="form-input" required placeholder="Write the announcement body details here..." style="font-family: inherit; line-height: 1.5; resize: vertical;"></textarea>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; font-weight: 600; padding: 12px;">Publish Announcement</button>
        </form>
    </div>

    <!-- Active List Card -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md);">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 20px 0; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">Published Announcements</h3>
        
        <?php if (empty($announcements_list)): ?>
            <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 32px 0;">No active announcements published yet.</p>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <?php foreach ($announcements_list as $ann): ?>
                    <div style="background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; position: relative;">
                        <!-- Category Badge -->
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;">
                            <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 3px 8px; border-radius: 4px; border: 1px solid currentColor;
                                <?php
                                if ($ann['type'] === 'election') {
                                    echo 'background: rgba(37, 99, 235, 0.15); color: rgb(37, 99, 235);';
                                } elseif ($ann['type'] === 'reminder') {
                                    echo 'background: rgba(245, 158, 11, 0.15); color: rgb(245, 158, 11);';
                                } elseif ($ann['type'] === 'result') {
                                    echo 'background: rgba(16, 185, 129, 0.15); color: rgb(16, 185, 129);';
                                } else {
                                    echo 'background: rgba(156, 163, 175, 0.15); color: var(--text-secondary);';
                                }
                                ?>
                            ">
                                <?php echo esc($ann['type']); ?>
                            </span>
                            
                            <form action="<?= url('/admin/delete_announcement') ?>" method="POST" data-confirm="Are you sure you want to permanently delete this announcement?" data-confirm-title="Delete Announcement" data-confirm-type="danger">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <input type="hidden" name="announcement_id" value="<?php echo $ann['id']; ?>">
                                <button type="submit" style="background: none; border: none; color: rgb(239, 68, 68); font-size: 18px; cursor: pointer; padding: 0 4px; line-height: 1;">&times;</button>
                            </form>
                        </div>

                        <h4 style="font-size: 16px; font-weight: 700; color: var(--text-primary); margin: 0 0 8px 0;"><?php echo esc($ann['title']); ?></h4>
                        <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.6; margin: 0 0 16px 0; white-space: pre-line;"><?php echo esc($ann['content']); ?></p>
                        
                        <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted); border-top: 1px dashed rgba(255,255,255,0.05); padding-top: 10px;">
                            <span>By: <?php echo esc($ann['author_name']); ?></span>
                            <span>Published: <?php echo date('M d, Y - h:i A', strtotime($ann['created_at'])); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
