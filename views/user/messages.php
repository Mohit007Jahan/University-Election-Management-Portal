<?php
/**
 * University Election Management Platform (UEMP)
 * Internal Messaging View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Redirect if guest
if (!is_authenticated()) {
    header('Location: ' . url('/auth/login'));
    exit;
}

$page_title = 'Internal Messaging';
?>

<div class="messages-container <?= $active_partner ? 'has-active-chat' : '' ?>" style="display: grid; grid-template-columns: 320px 1fr; gap: 24px; height: calc(100vh - 160px); min-height: 550px; align-items: stretch;">
    <!-- Left Sidebar: Conversations & Contacts -->
    <aside style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; display: flex; flex-direction: column; overflow: hidden;">
        
        <!-- Search & Start New Conversation -->
        <div style="padding: 16px; border-bottom: 1px solid var(--border-color); display: flex; flex-direction: column; gap: 12px;">
            <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin: 0;">Conversations</h3>
            
            <form action="<?= url('/user/messages') ?>" method="GET" style="display: flex; gap: 8px;">
                <select name="partner_id" onchange="this.form.submit()" style="flex: 1; padding: 8px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--bg-body); color: var(--text-primary); font-size: 13px;">
                    <option value="">+ Start new chat...</option>
                    <?php foreach ($contacts as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo (isset($active_partner) && (int)$active_partner['id'] === (int)$c['id']) ? 'selected' : ''; ?>>
                            <?php echo esc($c['full_name']) . ' (' . esc(ucwords(str_replace('_', ' ', $c['role_name']))) . ')'; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <!-- Chat Threads List -->
        <div style="flex: 1; overflow-y: auto; padding: 8px 0;">
            <?php if (empty($threads)): ?>
                <div style="text-align: center; color: var(--text-muted); padding: 32px 16px; font-size: 13px;">
                    No active conversations. Start one by choosing a contact above.
                </div>
            <?php else: ?>
                <?php foreach ($threads as $thread): ?>
                    <?php 
                        $isActive = isset($active_partner) && (int)$active_partner['id'] === (int)$thread['partner_id'];
                        $threadUrl = url('/user/messages?partner_id=' . $thread['partner_id']);
                    ?>
                    <a href="<?php echo $threadUrl; ?>" style="display: flex; align-items: center; gap: 12px; padding: 12px 16px; text-decoration: none; border-bottom: 1px solid rgba(var(--border-color-rgb), 0.5); background: <?php echo $isActive ? 'rgba(var(--color-primary-rgb), 0.1)' : 'transparent'; ?>; transition: background 0.2s;" onmouseover="this.style.background='rgba(var(--color-primary-rgb), 0.05)'" onmouseout="this.style.background='<?php echo $isActive ? 'rgba(var(--color-primary-rgb), 0.1)' : 'transparent'; ?>'">
                        <div style="width: 40px; height: 40px; border-radius: 50%; background: rgb(var(--color-secondary-rgb)); color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; overflow: hidden;">
                            <?php if (!empty($thread['photo'])): ?>
                                <img src="<?= esc(asset_url('/Public/uploads/' . $thread['photo'])) ?>" alt="<?= esc($thread['full_name'] ?? 'User avatar') ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            <?php else: ?>
                                <?php echo esc(mb_strtoupper(mb_substr((string)($thread['full_name'] ?? '?'), 0, 1))); ?>
                            <?php endif; ?>
                        </div>
                        <div style="flex: 1; min-width: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 2px;">
                                <h4 style="font-size: 14px; font-weight: 700; color: var(--text-primary); margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    <?php echo esc($thread['full_name']); ?>
                                </h4>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">
                                    <?php echo !empty($thread['last_time']) ? date('H:i', strtotime($thread['last_time'])) : ''; ?>
                                </span>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <p style="font-size: 12px; color: var(--text-muted); margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1;">
                                    <?php echo esc($thread['last_message']); ?>
                                </p>
                                <?php if ($thread['unread_count'] > 0): ?>
                                    <span style="background: rgb(var(--color-danger-rgb)); color: #FFFFFF; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 10px; flex-shrink: 0;">
                                        <?php echo $thread['unread_count']; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <span style="font-size: 10px; color: rgb(var(--color-secondary-rgb)); font-weight: 600; text-transform: uppercase;">
                                <?php echo esc($thread['role_name']); ?>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </aside>

    <!-- Right Pane: Active Chat Window -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; display: flex; flex-direction: column; overflow: hidden;">
        <?php if (!$active_partner): ?>
            <!-- No active chat -->
            <div style="flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--text-muted); padding: 48px; text-align: center;">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom: 16px; opacity: 0.5;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.625.625 0 11-1.25 0 .625.625 0 011.25 0zm4.5 0a.625.625 0 11-1.25 0 .625.625 0 011.25 0zm4.5 0a.625.625 0 11-1.25 0 .625.625 0 011.25 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12c0-5.385 4.365-9.75 9.75-9.75s9.75 4.365 9.75 9.75-4.365 9.75-9.75 9.75a9.763 9.763 0 01-3.03-.481l-3.327 1.109a.75.75 0 01-.987-.987l1.109-3.327A9.764 9.764 0 012.25 12z" />
                </svg>
                <h3 style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">Your Inbox</h3>
                <p style="font-size: 14px; margin: 0; max-width: 320px;">Choose a user from the left panel dropdown or click an ongoing thread to start messaging.</p>
            </div>
        <?php else: ?>
            <!-- Header bar for active conversation -->
            <div style="padding: 16px 24px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 12px; background: rgba(var(--border-color-rgb), 0.1);">
                <a href="<?= url('/user/messages') ?>" class="mobile-chat-back-btn" style="display: none; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 50%; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); text-decoration: none; font-weight: bold; font-size: 18px; margin-right: 4px;">←</a>
                <div style="width: 44px; height: 44px; border-radius: 50%; background: rgb(var(--color-secondary-rgb)); color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; overflow: hidden;">
                    <?php if (!empty($active_partner['photo'])): ?>
                        <img src="<?= esc(asset_url('/Public/uploads/' . $active_partner['photo'])) ?>" alt="<?= esc($active_partner['full_name'] ?? 'User avatar') ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                        <?php echo esc(mb_strtoupper(mb_substr((string)($active_partner['full_name'] ?? '?'), 0, 1))); ?>
                    <?php endif; ?>
                </div>
                <div>
                    <h3 style="font-size: 16px; font-weight: 700; color: var(--text-primary); margin: 0;"><?php echo esc($active_partner['full_name']); ?></h3>
                    <p style="font-size: 11px; color: var(--text-muted); margin: 0; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">
                        <?php echo esc($active_partner['role_name']); ?> • ID: <?php echo esc($active_partner['student_id']); ?>
                    </p>
                </div>
            </div>

            <!-- Chat Message History -->
            <div id="chat-bubble-container" style="flex: 1; overflow-y: auto; padding: 24px; display: flex; flex-direction: column; gap: 16px; background: rgba(var(--bg-body-rgb), 0.2);">
                <?php if (empty($chat_history)): ?>
                    <div style="flex: 1; display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 13px; font-style: italic;">
                        Say hello to <?php echo esc($active_partner['full_name']); ?>!
                    </div>
                <?php else: ?>
                    <?php if (!empty($has_older_messages) && ($msg_limit ?? 50) < 200): ?>
                        <div style="text-align: center; margin-bottom: 6px;">
                            <a href="?partner_id=<?php echo (int)$active_partner_id; ?>&msg_limit=<?php echo min(200, (int)($msg_limit ?? 50) + 50); ?>" class="btn btn-secondary" style="padding: 5px 12px; font-size: 12px; text-decoration: none;">Load older messages</a>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($chat_history as $msg): ?>
                        <?php 
                            $isMe = (int)$msg['sender_id'] === (int)$_SESSION['user_id'];
                        ?>
                        <div style="display: flex; justify-content: <?php echo $isMe ? 'flex-end' : 'flex-start'; ?>;">
                            <div style="max-width: 65%;">
                                <div style="background: <?php echo $isMe ? 'rgb(var(--color-primary-rgb))' : 'var(--bg-surface)'; ?>; color: <?php echo $isMe ? '#FFFFFF' : 'var(--text-primary)'; ?>; padding: 12px 16px; border-radius: 12px; border-top-<?php echo $isMe ? 'right' : 'left'; ?>-radius: 2px; border: 1px solid <?php echo $isMe ? 'transparent' : 'var(--border-color)'; ?>; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05); font-size: 14px; line-height: 1.5; word-break: break-word;">
                                    <?php echo nl2br(esc($msg['message_text'])); ?>
                                </div>
                                <span style="display: flex; justify-content: <?php echo $isMe ? 'flex-end' : 'flex-start'; ?>; align-items: center; gap: 8px; font-size: 10px; color: var(--text-muted); margin-top: 4px; padding: 0 4px;">
                                    <span><?php echo date('M d, H:i', strtotime($msg['created_at'])); ?><?php if ($isMe): ?> <?php echo !empty($msg['is_read']) ? '✓✓' : '✓'; ?><?php endif; ?></span>
                                    <?php if (!$isMe): ?>
                                        <form action="<?= url('/user/report_message') ?>" method="POST" style="display: inline; margin: 0;" data-confirm="Report this message to the Election Commissioner for review?" data-confirm-title="Report Message" data-confirm-type="warning">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="message_id" value="<?php echo (int)$msg['id']; ?>">
                                            <input type="hidden" name="reason" value="Inappropriate or abusive campaign message">
                                            <button type="submit" style="background: none; border: none; color: var(--text-muted); font-size: 10px; cursor: pointer; padding: 0;" title="Report message">Report</button>
                                        </form>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Message Form Input -->
            <div style="padding: 16px; border-top: 1px solid var(--border-color); background: rgba(var(--border-color-rgb), 0.1);">
                <form action="<?= url('/user/send_message') ?>" method="POST" style="display: flex; gap: 12px;">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="hidden" name="receiver_id" value="<?php echo (int)$active_partner['id']; ?>">
                    <textarea name="message_text" aria-label="Message text" maxlength="2000" required placeholder="Type a message (Enter or Ctrl+Enter to send)..." style="flex: 1; height: 44px; min-height: 44px; max-height: 120px; padding: 10px 14px; border: 1px solid transparent; border-radius: 12px; background: var(--neo-bg); box-shadow: var(--neo-inset); color: var(--text-primary); font-size: 14px; line-height: 1.4; resize: none; outline: none;" onkeydown="if(event.key==='Enter' && (!event.shiftKey || event.ctrlKey || event.metaKey)){ event.preventDefault(); this.form.requestSubmit(); }"></textarea>
                    <button type="submit" class="btn btn-primary" style="height: 44px; display: flex; align-items: center; justify-content: center; padding: 0 20px; font-weight: 600; gap: 8px;">
                        <span>Send</span>
                        <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="2" y1="10" x2="18" y2="10"></line>
                            <path d="M12 4l6 6-6 6"></path>
                        </svg>
                    </button>
                </form>
            </div>

            <!-- Auto-scroll history container to bottom -->
            <script>
                window.runWhenReady(function() {
                    var container = document.getElementById("chat-bubble-container");
                    if (container) {
                        container.scrollTop = container.scrollHeight;
                    }
                });
            </script>
        <?php endif; ?>
    </div>
</div>
