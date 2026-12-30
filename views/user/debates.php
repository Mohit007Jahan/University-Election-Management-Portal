<?php
/**
 * University Election Management Platform (UEMP)
 * Debates List View for Students
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Redirect if guest
if (!is_authenticated()) {
    header('Location: ' . url('/auth/login'));
    exit;
}

$page_title = 'Debate Schedules';
?>

<div style="max-width: 960px; margin: 0 auto; display: flex; flex-direction: column; gap: 32px;">
    <!-- Page Header -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px;">
        <div>
            <h2 style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; color: var(--text-primary); margin-bottom: 4px;">Debate Schedules & Events</h2>
            <p style="color: var(--text-muted); font-size: 14px; margin: 0;">Stay informed about active election debates, Q&A panels, and town halls across the campus.</p>
        </div>
        <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(var(--color-primary-rgb), 0.1); color: rgb(var(--color-primary-rgb)); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
        </div>
    </div>

    <!-- Debates Content -->
    <?php if (empty($debates)): ?>
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 48px; text-align: center; color: var(--text-muted);">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 16px; opacity: 0.5;">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line>
                <line x1="8" y1="2" x2="8" y2="6"></line>
                <line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
            <h3 style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">No Scheduled Debates</h3>
            <p style="font-size: 14px; margin: 0;">There are currently no debates scheduled for the elections at your university.</p>
        </div>
    <?php else: ?>
        <?php 
        // Group debates by election title
        $grouped_debates = [];
        foreach ($debates as $d) {
            $grouped_debates[$d['election_title']][] = $d;
        }
        ?>
        
        <div style="display: flex; flex-direction: column; gap: 32px;">
            <?php foreach ($grouped_debates as $election_title => $election_events): ?>
                <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);">
                    <!-- Group Header -->
                    <div style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); background: rgba(var(--border-color-rgb), 0.1); display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                        <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 800; color: var(--text-primary); margin: 0;">
                            Election: <?php echo esc($election_title); ?>
                        </h3>
                        <span style="padding: 4px 8px; font-size: 10px; font-weight: 700; border-radius: 20px; text-transform: uppercase; background: rgba(var(--color-primary-rgb), 0.1); color: rgb(var(--color-primary-rgb)); border: 1px solid currentColor;">
                            Status: <?php echo str_replace('_', ' ', esc($election_events[0]['election_status'])); ?>
                        </span>
                    </div>

                    <!-- Events List -->
                    <div style="display: flex; flex-direction: column;">
                        <?php foreach ($election_events as $index => $event): ?>
                            <?php 
                                $is_past = strtotime($event['event_date']) < time();
                            ?>
                            <div style="padding: 24px; display: grid; grid-template-columns: 180px 1fr; gap: 24px; border-bottom: <?php echo $index < count($election_events) - 1 ? '1px solid var(--border-color)' : 'none'; ?>; opacity: <?php echo $is_past ? '0.7' : '1'; ?>;">
                                <!-- Event Date & Time Block -->
                                <div style="display: flex; flex-direction: column; justify-content: center; align-items: flex-start; gap: 8px; border-right: 2px solid <?php echo $is_past ? 'var(--border-color)' : 'rgb(var(--color-secondary-rgb))'; ?>; padding-right: 16px;">
                                    <span style="font-size: 14px; font-weight: 800; color: var(--text-primary);">
                                        <?php echo date('F d, Y', strtotime($event['event_date'])); ?>
                                    </span>
                                    <span style="font-size: 13px; color: var(--text-muted); display: flex; align-items: center; gap: 4px;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <polyline points="12 6 12 12 16 14"></polyline>
                                        </svg>
                                        <?php echo date('h:i A', strtotime($event['event_date'])); ?>
                                    </span>
                                    <?php if ($is_past): ?>
                                        <span style="font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; background: rgba(var(--border-color-rgb), 0.2); color: var(--text-muted); text-transform: uppercase;">Past Event</span>
                                    <?php else: ?>
                                        <span style="font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 999px; box-shadow: var(--neo-inset-sm); color: rgb(var(--color-success-rgb)); text-transform: uppercase;">Upcoming &middot; <span class="tabular-nums" data-countdown-to="<?= esc(gmdate('c', strtotime($event['event_date']))) ?>">...</span></span>
                                    <?php endif; ?>
                                </div>

                                <!-- Event Details Block -->
                                <div style="display: flex; flex-direction: column; gap: 8px;">
                                    <h4 style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0;"><?php echo esc($event['title']); ?></h4>
                                    
                                    <div style="font-size: 13px; color: var(--text-secondary); display: flex; align-items: center; gap: 6px;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: rgb(var(--color-secondary-rgb));">
                                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                            <circle cx="12" cy="10" r="3"></circle>
                                        </svg>
                                        <strong>Location:</strong> <?php echo esc($event['location']); ?>
                                    </div>
                                    
                                    <?php if (!empty($event['description'])): ?>
                                        <p style="font-size: 14px; color: var(--text-secondary); margin: 8px 0 0 0; line-height: 1.5; white-space: pre-wrap;"><?php echo esc($event['description']); ?></p>
                                    <?php endif; ?>

                                    <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 12px;">
                                        <a href="<?= url('/user/export_debate_ics?id=' . (int)$event['id']) ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px; display:inline-flex; align-items:center; gap:6px;"><?= uemp_icon('calendar', 14) ?> Add to Calendar (.ics)</a>
                                        <?php if (!empty($event['livestream_url']) && preg_match('#^https://#i', (string)$event['livestream_url'])): ?>
                                            <a href="<?php echo esc($event['livestream_url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="padding: 6px 12px; font-size: 12px;">▶ Watch Livestream</a>
                                        <?php endif; ?>
                                        <form action="<?= url('/user/rsvp_debate') ?>" method="POST" style="margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="debate_id" value="<?php echo (int)$event['id']; ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">✓ Toggle RSVP</button>
                                        </form>
                                    </div>
                                    <details style="margin-top: 10px; font-size: 12.5px;">
                                        <summary style="cursor: pointer; color: rgb(var(--color-secondary-rgb)); font-weight: 600;">Ask a pre-debate question</summary>
                                        <form action="<?= url('/user/submit_debate_question') ?>" method="POST" style="display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap;">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="debate_id" value="<?php echo (int)$event['id']; ?>">
                                            <input type="text" name="question_text" class="form-input" style="flex: 1; min-width: 220px; padding: 7px 10px; font-size: 12.5px;" minlength="10" maxlength="500" placeholder="Submit a question for moderation..." required>
                                            <button type="submit" class="btn btn-primary" style="padding: 7px 14px; font-size: 12px;">Submit</button>
                                        </form>
                                    </details>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
