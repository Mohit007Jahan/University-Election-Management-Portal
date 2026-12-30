/**
 * University Election Management Platform (UEMP)
 * Main Frontend Logic & Utilities
 */

function initApp() {
    // App Preloader Manager
    initPreloader();

    // Theme Manager
    initThemeManager();

    // Dropdown Manager
    initDropdowns();

    // Mobile Navigation Menu Drawer Manager
    initMobileMenu();

    // Auto Parse URL Messages into Animated Toasts
    parseUrlQueryToasts();

    // Bind Animated Modals to data-confirm Elements
    initConfirmDialogs();

    // Register PWA Service Worker
    registerServiceWorker();
}

if (typeof window.runWhenReady === 'function') {
    window.runWhenReady(initApp);
} else {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initApp);
    } else {
        initApp();
    }
}

/**
 * Handle App Preloader Fade-out
 */
function initPreloader() {
    const preloader = document.getElementById('uemp-preloader');
    if (!preloader) return;

    const hidePreloader = () => {
        preloader.classList.add('hidden');
    };

    if (document.readyState === 'interactive' || document.readyState === 'complete') {
        hidePreloader();
    } else {
        document.addEventListener('DOMContentLoaded', hidePreloader, { once: true });
        setTimeout(hidePreloader, 700);
    }
}

/**
 * Initialize Light/Dark Theme Switching
 */
function initThemeManager() {
    const themeToggleBtn = document.getElementById('theme-toggle');
    if (!themeToggleBtn) return;

    const sunIcon = themeToggleBtn.querySelector('.sun-icon');
    const moonIcon = themeToggleBtn.querySelector('.moon-icon');

    // Retrieve saved theme preference safely (defaults to warm paper light mode)
    let currentTheme = 'light';
    try {
        currentTheme = localStorage.getItem('theme') || 'light';
    } catch (e) {}
    setTheme(currentTheme);

    themeToggleBtn.addEventListener('click', () => {
        const newTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        setTheme(newTheme);
    });

    function setTheme(theme) {
        const root = document.documentElement;
        root.classList.add('uemp-theme-switching');
        root.setAttribute('data-theme', theme);
        try {
            localStorage.setItem('theme', theme);
        } catch (e) {}

        if (theme === 'dark') {
            if (sunIcon) sunIcon.style.display = 'block';
            if (moonIcon) moonIcon.style.display = 'none';
        } else {
            if (sunIcon) sunIcon.style.display = 'none';
            if (moonIcon) moonIcon.style.display = 'block';
        }
        void root.offsetHeight;
        requestAnimationFrame(() => root.classList.remove('uemp-theme-switching'));
    }
}

/**
 * Handle Header Dropdowns Interaction
 */
function initDropdowns() {
    const dropdowns = document.querySelectorAll('.nav-dropdown-container');

    dropdowns.forEach(container => {
        const trigger = container.querySelector('.nav-dropdown-trigger');
        const menu = container.querySelector('.nav-dropdown-menu');

        if (!trigger || !menu) return;

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();

            // Close other open dropdowns first
            dropdowns.forEach(other => {
                if (other !== container) {
                    const otherMenu = other.querySelector('.nav-dropdown-menu');
                    if (otherMenu) otherMenu.classList.remove('active');
                }
            });

            menu.classList.toggle('active');
        });
    });

    document.addEventListener('click', (e) => {
        dropdowns.forEach(container => {
            const menu = container.querySelector('.nav-dropdown-menu');
            if (menu && !container.contains(e.target)) {
                menu.classList.remove('active');
            }
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            dropdowns.forEach(container => {
                const menu = container.querySelector('.nav-dropdown-menu');
                if (menu) menu.classList.remove('active');
            });
            const drawer = document.getElementById('mobile-nav-drawer');
            const overlay = document.getElementById('mobile-drawer-overlay');
            if (drawer) drawer.classList.remove('active');
            if (overlay) overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
}

/**
 * Handle Mobile Drawer Menu Open/Close Toggles
 */
function initMobileMenu() {
    const toggleBtn = document.getElementById('mobile-menu-toggle');
    const closeBtn = document.getElementById('mobile-drawer-close');
    const drawer = document.getElementById('mobile-drawer');

    if (!toggleBtn || !drawer) return;

    toggleBtn.addEventListener('click', () => {
        drawer.classList.add('active');
        document.body.style.overflow = 'hidden'; // Disable background body scrolling
    });

    const closeMenu = () => {
        drawer.classList.remove('active');
        document.body.style.overflow = ''; // Restore background body scrolling
    };

    if (closeBtn) {
        closeBtn.addEventListener('click', closeMenu);
    }

    // Close drawer when clicking outside the menu drawer card on the overlay area
    drawer.addEventListener('click', (e) => {
        if (e.target === drawer) {
            closeMenu();
        }
    });
}

/**
 * Animated Toast Notification System
 */
const UEMPToast = {
    show: function(title, message, type = 'info', duration = 4000) {
        let container = document.getElementById('uemp-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'uemp-toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = `uemp-toast toast-${type}`;

        const icons = {
            success: '✓',
            error: '✕',
            warning: '!',
            info: 'i'
        };

        const iconDiv = document.createElement('div');
        iconDiv.className = 'uemp-toast-icon';
        iconDiv.textContent = icons[type] || 'i';

        const contentDiv = document.createElement('div');
        contentDiv.className = 'uemp-toast-content';
        const titleDiv = document.createElement('div');
        titleDiv.className = 'uemp-toast-title';
        titleDiv.textContent = String(title ?? '');
        const msgDiv = document.createElement('div');
        msgDiv.className = 'uemp-toast-message';
        msgDiv.textContent = String(message ?? '');
        contentDiv.appendChild(titleDiv);
        contentDiv.appendChild(msgDiv);

        const closeBtn = document.createElement('button');
        closeBtn.className = 'uemp-toast-close';
        closeBtn.title = 'Dismiss';
        closeBtn.textContent = '×';

        const progressBar = document.createElement('div');
        progressBar.className = 'uemp-toast-progress-bar';
        const progressFill = document.createElement('div');
        progressFill.className = 'uemp-toast-progress-fill';
        progressFill.style.animationDuration = `${duration}ms`;
        progressBar.appendChild(progressFill);

        toast.appendChild(iconDiv);
        toast.appendChild(contentDiv);
        toast.appendChild(closeBtn);
        toast.appendChild(progressBar);

        container.appendChild(toast);

        const dismiss = () => {
            toast.classList.add('hiding');
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 350);
        };

        toast.querySelector('.uemp-toast-close').addEventListener('click', dismiss);
        setTimeout(dismiss, duration);
    }
};

/**
 * Animated Glassmorphic Dialog Modal System
 */
const UEMPModal = {
    confirm: function(options) {
        const title = options.title || 'Confirmation';
        const message = options.message || 'Are you sure you want to proceed?';
        const type = options.type || 'warning'; // info, warning, danger, success
        const confirmText = options.confirmText || 'Confirm';
        const cancelText = options.cancelText || 'Cancel';
        const onConfirm = options.onConfirm || function() {};
        const onCancel = options.onCancel || function() {};

        const overlay = document.createElement('div');
        overlay.className = 'uemp-dialog-overlay';

        const icons = {
            info: 'i',
            warning: '!',
            danger: '!',
            success: '✓'
        };

        const btnClass = type === 'danger' ? 'uemp-modal-btn-danger' : 'uemp-modal-btn-confirm';

        const modalCard = document.createElement('div');
        modalCard.className = 'uemp-dialog-card';

        const modalHeader = document.createElement('div');
        modalHeader.className = 'uemp-modal-header';
        const iconEl = document.createElement('div');
        iconEl.className = `uemp-modal-icon icon-${type}`;
        iconEl.textContent = icons[type] || 'i';
        const titleEl = document.createElement('h3');
        titleEl.className = 'uemp-modal-title';
        titleEl.textContent = String(title ?? '');
        modalHeader.appendChild(iconEl);
        modalHeader.appendChild(titleEl);

        const bodyEl = document.createElement('div');
        bodyEl.className = 'uemp-modal-body';
        bodyEl.textContent = String(message ?? '');

        const actionsEl = document.createElement('div');
        actionsEl.className = 'uemp-modal-actions';
        const cancelBtn = document.createElement('button');
        cancelBtn.className = 'uemp-modal-btn uemp-modal-btn-cancel';
        cancelBtn.textContent = String(cancelText ?? 'Cancel');
        const confirmBtn = document.createElement('button');
        confirmBtn.className = `uemp-modal-btn ${btnClass}`;
        confirmBtn.textContent = String(confirmText ?? 'Confirm');
        actionsEl.appendChild(cancelBtn);
        actionsEl.appendChild(confirmBtn);

        modalCard.appendChild(modalHeader);
        modalCard.appendChild(bodyEl);
        modalCard.appendChild(actionsEl);
        const prevFocus = document.activeElement;
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');

        overlay.appendChild(modalCard);

        document.body.appendChild(overlay);
        confirmBtn.focus();

        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                close(false);
            }
        };
        document.addEventListener('keydown', onKeyDown);

        const close = (confirmed) => {
            document.removeEventListener('keydown', onKeyDown);
            overlay.classList.add('hiding');
            setTimeout(() => {
                if (overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
                }
                if (prevFocus && typeof prevFocus.focus === 'function') {
                    prevFocus.focus();
                }
                if (confirmed) {
                    onConfirm();
                } else {
                    onCancel();
                }
            }, 250);
        };

        overlay.querySelector('.uemp-modal-btn-cancel').addEventListener('click', () => close(false));
        overlay.querySelector('.uemp-modal-btn-confirm, .uemp-modal-btn-danger').addEventListener('click', () => close(true));
        
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) close(false);
        });
    }
};

/**
 * Intercept links/forms with data-confirm to display UEMPModal
 */
function initConfirmDialogs() {
    document.addEventListener('click', (e) => {
        const target = e.target.closest('[data-confirm]');
        if (!target) return;

        const confirmMsg = target.getAttribute('data-confirm');
        const confirmTitle = target.getAttribute('data-confirm-title') || 'Confirm Action';
        const confirmType = target.getAttribute('data-confirm-type') || 'warning';

        e.preventDefault();

        UEMPModal.confirm({
            title: confirmTitle,
            message: confirmMsg,
            type: confirmType,
            confirmText: 'Proceed',
            cancelText: 'Cancel',
            onConfirm: function() {
                if (target.tagName === 'A') {
                    window.location.href = target.href;
                } else if (target.tagName === 'BUTTON' && target.form) {
                    if (typeof target.form.requestSubmit === 'function') {
                        target.form.requestSubmit();
                    } else {
                        target.form.submit();
                    }
                }
            }
        });
    });
}

/**
 * Automatically Parse URL success/error Query Parameters into Animated Toasts
 */
function parseUrlQueryToasts() {
    const params = new URLSearchParams(window.location.search);
    
    if (params.has('success')) {
        const s = params.get('success');
        let title = 'Success';
        let msg = 'Action completed successfully.';

        switch (s) {
            case 'logged_in': title = 'Welcome Back'; msg = 'You have successfully logged in.'; break;
            case 'registered': title = 'Registration Complete'; msg = 'Account created successfully! Please sign in.'; break;
            case 'password_reset': title = 'Password Updated'; msg = 'Your password has been reset successfully.'; break;
            case 'vote_cast':
            case 'vote_recorded': title = 'Ballot Cast Successfully'; msg = 'Your vote has been securely recorded.'; break;
            case 'user_created': title = 'User Created'; msg = 'New account created successfully.'; break;
            case 'user_updated': title = 'User Updated'; msg = 'Account details updated.'; break;
            case 'election_created': title = 'Election Created'; msg = 'New election created successfully.'; break;
            case 'logged_out': title = 'Signed Out'; msg = 'You have been signed out safely.'; break;
            case 'code_sent': title = 'Code Dispatched'; msg = 'If the email is registered, a verification code has been sent.'; break;
            case 'results_published': title = 'Results Published'; msg = 'Election results have been certified and published.'; break;
            case 'settings_saved': title = 'Settings Saved'; msg = 'Global configuration updated.'; break;
            case 'csv_imported': title = 'CSV Import Complete'; msg = 'Review the import report above for created and skipped rows.'; break;
            case 'csv_dry_run_complete': title = 'Dry-Run Complete'; msg = 'Validation finished with zero database writes.'; break;
            case 'mfa_enabled': title = '2FA Enabled'; msg = 'Save your single-use recovery codes displayed in your profile.'; break;
            case 'mfa_disabled': title = '2FA Disabled'; msg = 'Two-factor authentication has been turned off.'; break;
            case 'test_email_sent': title = 'Test Email Sent'; msg = 'Mail transport accepted the test message.'; break;
            case 'email_queue_processed': title = 'Queue Processed'; msg = 'See the Email Delivery panel below for results.'; break;
            case 'mail_config_saved': title = 'Mail Settings Saved'; msg = 'Encrypted mail provider configuration updated.'; break;
            case 'question_moderated': title = 'Question Updated'; msg = 'Pre-debate question moderation status saved.'; break;
        }

        UEMPToast.show(title, msg, 'success');
    }

    if (params.has('error')) {
        const err = params.get('error');
        let title = 'Attention Required';
        let msg = 'An error occurred. Please try again.';

        switch (err) {
            case 'invalid_credentials': title = 'Login Failed'; msg = 'Invalid email/student ID or password.'; break;
            case 'invalid_code': title = 'Verification Failed'; msg = 'Invalid or expired 6-digit verification code.'; break;
            case 'code_locked': title = 'Code Locked'; msg = 'Too many incorrect attempts. Request a new verification code.'; break;
            case 'too_many_attempts': title = 'Rate Limit Reached'; msg = 'Too many attempts. Please wait a few minutes and try again.'; break;
            case 'university_suspended': title = 'Portal Suspended'; msg = 'This university portal is currently suspended.'; break;
            case 'election_locked': title = 'Election Locked'; msg = 'Rules, positions, and candidates cannot change after voting opens.'; break;
            case 'integrity_check_failed': title = 'Certification Blocked'; msg = 'Live SQL integrity checks failed. Resolve issues before publishing.'; break;
            case 'reserved_slug': title = 'Reserved Slug'; msg = 'That URL slug is reserved by the platform.'; break;
            case 'cannot_remove_last_superadmin': title = 'Action Blocked'; msg = 'Cannot remove or demote the last active Super Admin.'; break;
            case 'cannot_lock_out_self': title = 'Action Blocked'; msg = 'You cannot demote or suspend your own account.'; break;
            case 'csrf_failed': title = 'Security Verification Failed'; msg = 'Invalid session token. Please refresh.'; break;
            case 'unauthorized': title = 'Access Denied'; msg = 'You do not have permission to access this page.'; break;
            case 'already_voted': title = 'Ballot Already Cast'; msg = 'You have already submitted a vote for this position.'; break;
            case 'auth_required': title = 'Sign In Required'; msg = 'Please sign in to access that page.'; break;
            case 'session_expired': title = 'Session Expired'; msg = 'Your session timed out due to inactivity.'; break;
            case 'invalid_password': title = 'Verification Failed'; msg = 'Incorrect password. Action cancelled.'; break;
            case 'mfa_setup_expired': title = 'Setup Expired'; msg = 'Please start 2FA setup again.'; break;
            case 'mfa_enable_failed': title = '2FA Setup Failed'; msg = 'Could not enable two-factor authentication.'; break;
            case 'mfa_disable_failed': title = '2FA Update Failed'; msg = 'Could not disable two-factor authentication.'; break;
            case 'csv_upload_failed': title = 'Upload Failed'; msg = 'Could not receive the CSV file.'; break;
            case 'invalid_csv_file': title = 'Invalid CSV'; msg = 'Upload a valid .csv file under 2 MB.'; break;
            case 'invalid_csv_headers':
            case 'missing_csv_columns': title = 'Missing Columns'; msg = 'CSV must include student_id, full_name, and email headers.'; break;
            case 'mail_not_configured': title = 'Email Not Configured'; msg = 'Configure SMTP or Resend credentials in .env first.'; break;
            case 'test_email_failed': title = 'Email Failed'; msg = 'See the Email Delivery panel below for the error detail.'; break;
            case 'invalid_test_email': title = 'Invalid Email'; msg = 'Enter a valid recipient email address.'; break;
            case 'mail_config_invalid': title = 'Invalid Mail Config'; msg = 'Select a supported mail transport driver.'; break;
            case 'mfa_required_for_staff': title = '2FA Enrollment Required'; msg = 'Enable TOTP two-factor authentication below to continue.'; break;
            case 'debate_question_failed': title = 'Moderation Failed'; msg = 'Could not update question status.'; break;
        }

        UEMPToast.show(title, msg, 'error');
    }

    // Strip one-shot toast query params so refreshing does not replay notifications
    if ((params.has('success') || params.has('error')) && window.history && typeof window.history.replaceState === 'function') {
        params.delete('success');
        params.delete('error');
        const nextQuery = params.toString();
        const cleanUrl = window.location.pathname + (nextQuery ? '?' + nextQuery : '') + window.location.hash;
        window.history.replaceState({}, document.title, cleanUrl);
    }
}

// Expose global UI helpers explicitly
UEMPModal.prompt = function(options) {
    const title = options.title || 'Enter Reason';
    const message = options.message || 'Please provide details to continue.';
    const placeholder = options.placeholder || '';
    const confirmText = options.confirmText || 'Submit';
    const cancelText = options.cancelText || 'Cancel';
    const onConfirm = options.onConfirm || function() {};

    const overlay = document.createElement('div');
    overlay.className = 'uemp-dialog-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    const card = document.createElement('div');
    card.className = 'uemp-dialog-card';

    const header = document.createElement('div');
    header.className = 'uemp-modal-header';
    const titleEl = document.createElement('h3');
    titleEl.className = 'uemp-modal-title';
    titleEl.textContent = String(title);
    header.appendChild(titleEl);

    const body = document.createElement('div');
    body.className = 'uemp-modal-body';
    const p = document.createElement('p');
    p.style.marginBottom = '10px';
    p.textContent = String(message);
    const input = document.createElement('textarea');
    input.className = 'form-input';
    input.rows = 3;
    input.placeholder = String(placeholder);
    input.style.width = '100%';
    body.appendChild(p);
    body.appendChild(input);

    const footer = document.createElement('div');
    footer.className = 'uemp-modal-footer';
    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'uemp-modal-btn uemp-modal-btn-cancel';
    cancelBtn.textContent = cancelText;
    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'uemp-modal-btn uemp-modal-btn-danger';
    confirmBtn.textContent = confirmText;
    footer.appendChild(cancelBtn);
    footer.appendChild(confirmBtn);

    card.appendChild(header);
    card.appendChild(body);
    card.appendChild(footer);
    overlay.appendChild(card);
    document.body.appendChild(overlay);
    requestAnimationFrame(() => {
        overlay.classList.add('active');
        input.focus();
    });

    const close = () => {
        overlay.classList.remove('active');
        setTimeout(() => overlay.remove(), 200);
        document.removeEventListener('keydown', onKey);
    };
    const onKey = (ev) => { if (ev.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    cancelBtn.addEventListener('click', close);
    confirmBtn.addEventListener('click', () => {
        const val = input.value.trim();
        if (!val) {
            input.focus();
            input.style.borderColor = '#EF4444';
            return;
        }
        close();
        onConfirm(val);
    });
};

window.UEMPToast = UEMPToast;
window.UEMPModal = UEMPModal;

// Declarative modal confirmation & prompt for forms/buttons (replaces native confirm()/prompt())
document.addEventListener('submit', function(e) {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.uempConfirmed === '1') {
        delete form.dataset.uempConfirmed;
        return;
    }
    const submitter = e.submitter || null;
    const promptMsg = form.getAttribute('data-prompt');
    if (promptMsg) {
        e.preventDefault();
        const targetField = form.getAttribute('data-prompt-field') || 'reason';
        UEMPModal.prompt({
            title: form.getAttribute('data-prompt-title') || 'Provide Reason',
            message: promptMsg,
            placeholder: form.getAttribute('data-prompt-placeholder') || 'Enter reason...',
            confirmText: form.getAttribute('data-prompt-btn') || 'Submit',
            onConfirm: function(val) {
                const field = form.querySelector(`[name="${targetField}"]`);
                if (field) field.value = val;
                form.dataset.uempConfirmed = '1';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter || undefined);
                } else {
                    form.submit();
                }
            }
        });
        return;
    }
    const msg = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
    if (!msg) return;
    e.preventDefault();
    const isDanger = ((submitter && submitter.getAttribute('data-confirm-type')) || form.getAttribute('data-confirm-type') || 'danger') === 'danger';
    UEMPModal.confirm({
        title: (submitter && submitter.getAttribute('data-confirm-title')) || form.getAttribute('data-confirm-title') || 'Confirm Action',
        message: msg,
        type: isDanger ? 'danger' : 'warning',
        confirmText: (submitter && submitter.getAttribute('data-confirm-btn')) || 'Confirm',
        onConfirm: function() {
            form.dataset.uempConfirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter || undefined);
            } else {
                form.submit();
            }
        }
    });
});

/**
 * Register Service Worker for PWA
 */
function registerServiceWorker() {
    if ('serviceWorker' in navigator) {
        const appBaseMeta = document.querySelector('meta[name="app-base"]');
        const appBase = appBaseMeta ? appBaseMeta.getAttribute('content') || '' : '';
        navigator.serviceWorker.register(appBase + '/sw.js')
            .catch(() => {});
    }
}

// Staff / App Command Palette (Ctrl+K / Cmd+K) — indexes visible nav links dynamically
(function initCommandPalette() {
    let overlay = null;
    function getItems() {
        const seen = new Set();
        const items = [];
        document.querySelectorAll('.uemp-sidebar a[href], header .nav-links a[href], footer a[href]').forEach(a => {
            const href = a.getAttribute('href');
            const label = (a.textContent || '').replace(/\s+/g, ' ').trim();
            if (!href || !label || !href.startsWith('/') || seen.has(href)) return;
            seen.add(href);
            items.push({ label, href });
        });
        return items;
    }
    function closePalette() {
        if (overlay) { overlay.remove(); overlay = null; }
    }
    function openPalette() {
        if (overlay) { closePalette(); return; }
        const items = getItems();
        if (!items.length) return;
        overlay = document.createElement('div');
        overlay.className = 'uemp-cmd-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Quick Navigation');
        const box = document.createElement('div');
        box.className = 'uemp-cmd-box';
        const input = document.createElement('input');
        input.type = 'search';
        input.className = 'uemp-cmd-input';
        input.placeholder = 'Jump to page... (Esc to close)';
        const list = document.createElement('div');
        list.className = 'uemp-cmd-list';
        let activeIdx = 0;
        let filtered = items.slice();
        function render() {
            list.replaceChildren();
            if (!filtered.length) {
                const empty = document.createElement('div');
                empty.className = 'uemp-cmd-empty';
                empty.textContent = 'No matching pages';
                list.appendChild(empty);
                return;
            }
            filtered.forEach((it, idx) => {
                const a = document.createElement('a');
                a.href = it.href;
                a.className = 'uemp-cmd-item' + (idx === activeIdx ? ' is-selected' : '');
                const lbl = document.createElement('span');
                lbl.textContent = it.label;
                const path = document.createElement('code');
                path.textContent = it.href;
                a.appendChild(lbl);
                a.appendChild(path);
                list.appendChild(a);
            });
        }
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            filtered = items.filter(it => it.label.toLowerCase().includes(q) || it.href.toLowerCase().includes(q));
            activeIdx = 0;
            render();
        });
        input.addEventListener('keydown', ev => {
            if (ev.key === 'Escape') { closePalette(); }
            else if (ev.key === 'ArrowDown' && filtered.length) { ev.preventDefault(); activeIdx = (activeIdx + 1) % filtered.length; render(); }
            else if (ev.key === 'ArrowUp' && filtered.length) { ev.preventDefault(); activeIdx = (activeIdx - 1 + filtered.length) % filtered.length; render(); }
            else if (ev.key === 'Enter' && filtered[activeIdx]) { ev.preventDefault(); window.location.href = filtered[activeIdx].href; }
        });
        overlay.addEventListener('click', ev => { if (ev.target === overlay) closePalette(); });
        box.appendChild(input);
        box.appendChild(list);
        overlay.appendChild(box);
        document.body.appendChild(overlay);
        render();
        input.focus();
    }
    document.addEventListener('keydown', ev => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
            ev.preventDefault();
            openPalette();
        }
    });
})();

// Acronym-aware university search combobox helper (shared by /auth/register & /auth/login)
window.uempBindUniversitySearch = function(searchEl, selectEl) {
    if (!searchEl || !selectEl) return;
    const stopWords = new Set(['of', 'and', 'the', 'for', 'in', 'at', 'to', 'a']);
    const acronymOverrides = {
        'green-university-of-bangladesh': 'gub',
        'university-of-dhaka': 'du',
        'du': 'du dhaka university',
        'buet': 'buet',
        'kuet': 'kuet',
        'cuet': 'cuet',
        'ruet': 'ruet',
        'duet': 'duet',
        'bracu': 'bracu brac',
        'nsu': 'nsu',
        'aiub': 'aiub',
        'iub': 'iub',
        'ewu': 'ewu',
        'diu': 'diu daffodil',
        'uiu': 'uiu',
        'aust': 'aust',
        'ru': 'ru rajshahi university',
        'cu': 'cu chittagong university',
        'ju': 'ju jahangirnagar',
        'sust': 'sust shahjalal',
        'ku': 'ku khulna university',
        'jnu': 'jnu jagannath',
        'bau': 'bau',
        'sau': 'sau',
        'bup': 'bup',
        'brur': 'brur',
        'cou': 'cou comilla',
        'pust': 'pust',
        'nstu': 'nstu',
        'pstu': 'pstu',
        'bou': 'bou open',
        'bu': 'bu barisal university',
        'ulab': 'ulab',
        'bangladesh-university-of-textiles': 'butex',
        'bangladesh-university-of-business-and-technology': 'bubt',
        'bangladesh-maritime-university': 'bmu bsmrmu',
        'bangladesh-medical-university': 'bmu bsmmu',
        'bgmea-university-of-fashion-technology': 'buft',
        'chittagong-independent-university-ciu': 'ciu',
        'chittagong-veterinary-and-animal-sciences-university': 'cvasu',
        'central-university-of-science-and-technology': 'cust',
        'central-women-s-university': 'cwu',
        'east-delta-university': 'edu',
        'fareast-international-university': 'fiu',
        'first-capital-university-of-bangladesh': 'fcub',
        'gazipur-agricultural-university': 'gau bsmrau',
        'international-islamic-university-chittagong': 'iiuc',
        'islamic-university-of-technology': 'iut',
        'international-university-of-business-agriculture-and-technology': 'iubat',
        'military-institute-of-science-and-technology': 'mist',
        'mawlana-bhashani-science-and-technology-university': 'mbstu',
        'notre-dame-university-bangladesh': 'ndub',
        'northern-university-bangladesh': 'nub',
        'npi-university-of-bangladesh': 'npiub',
        'port-city-international-university': 'pciu',
        'shanto-mariam-university-of-creative-technology': 'smuct',
        'southeast-university': 'seu',
        'state-university-of-bangladesh': 'sub',
        'university-of-asia-pacific-bangladesh': 'uap',
        'university-of-creative-technology-chittagong': 'uctc',
        'university-of-development-alternative': 'uoda',
        'university-of-information-technology-and-sciences': 'uits',
        'university-of-science-technology-chittagong': 'ustc',
        'varendra-university': 'vu',
        'world-university-of-bangladesh': 'wub',
        'zh-sikder-university-of-science-technology': 'zhsust',
        'znrf-university-of-management-sciences': 'zums',
        'rangpur-textile-engineering-college': 'rtec',
        'sylhet-engineering-college': 'sec',
        'faridpur-engineering-college': 'fec',
        'barisal-engineering-college': 'bec',
        'rajshahi-medical-university': 'rmu',
        'sylhet-medical-university': 'smu',
        'chittagong-medical-university': 'cmu',
        'khulna-medical-university': 'kmu',
    };
    const buildAcronym = (name) => name
        .replace(/[()&,]/g, ' ')
        .split(/[\s\-]+/)
        .filter(w => w && !stopWords.has(w.toLowerCase()))
        .map(w => w[0].toLowerCase())
        .join('');

    const allOptions = Array.from(selectEl.options).map((o, idx) => {
        const slug = (o.dataset.slug || '').toLowerCase();
        const extra = acronymOverrides[slug] || '';
        const ac = idx === 0 ? '' : buildAcronym(o.text);
        return {
            value: o.value,
            text: o.text,
            slug,
            haystack: `${o.text.toLowerCase()} ${slug.replace(/-/g, ' ')} ${ac} ${extra}`.trim()
        };
    });

    let countEl = document.createElement('small');
    countEl.className = 'uemp-uni-match-count';
    countEl.setAttribute('aria-live', 'polite');
    searchEl.insertAdjacentElement('afterend', countEl);

    const update = () => {
        const q = searchEl.value.trim().toLowerCase();
        const tokens = q.split(/\s+/).filter(Boolean);
        const currentVal = selectEl.value;
        selectEl.replaceChildren();
        let matched = 0;
        allOptions.forEach((opt, idx) => {
            const isMatch = idx === 0 || !tokens.length || tokens.every(t => opt.haystack.includes(t)) || opt.value === currentVal;
            if (!isMatch) return;
            if (idx > 0) matched++;
            const el = document.createElement('option');
            el.value = opt.value;
            el.textContent = opt.text;
            if (opt.slug) el.dataset.slug = opt.slug;
            if (opt.value === currentVal) el.selected = true;
            selectEl.appendChild(el);
        });
        countEl.textContent = q ? `${matched} matching universit${matched === 1 ? 'y' : 'ies'}` : '';
    };

    searchEl.addEventListener('input', update);
};

// Subtle top progress bar for navigation submits and fetch requests
(function initTopProgressBar() {
    let bar = null;
    let active = 0;
    function getBar() {
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'uemp-top-progress';
            bar.setAttribute('aria-hidden', 'true');
            document.body.appendChild(bar);
        }
        return bar;
    }
    function start() {
        active++;
        const el = getBar();
        el.classList.add('is-active');
        el.style.width = active === 1 ? '45%' : '75%';
    }
    function done() {
        active = Math.max(0, active - 1);
        if (active === 0 && bar) {
            bar.style.width = '100%';
            setTimeout(() => {
                if (active === 0 && bar) {
                    bar.classList.remove('is-active');
                    bar.style.width = '0%';
                }
            }, 220);
        }
    }
    if (typeof window.fetch === 'function') {
        const origFetch = window.fetch.bind(window);
        window.fetch = function(...args) {
            start();
            return origFetch(...args).finally(done);
        };
    }
    document.addEventListener('submit', (e) => {
        if (!e.defaultPrevented && e.target instanceof HTMLFormElement) {
            start();
        }
    });
})();

// Unsaved-changes guard on core edit/configuration pages
(function initUnsavedGuard() {
    const path = window.location.pathname || '';
    const guarded = ['/admin/election_management', '/user/campaign_edit', '/superadmin/settings', '/admin/academics'];
    if (!guarded.some(p => path.includes(p))) return;
    let dirty = false;
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (el instanceof HTMLElement && el.closest('form') && el.getAttribute('type') !== 'search') {
            dirty = true;
        }
    });
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (el instanceof HTMLElement && el.closest('form') && el.getAttribute('type') !== 'search') {
            dirty = true;
        }
    });
    document.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', (e) => {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });
})();

// Global copy-to-clipboard helper with toast feedback
window.uempCopyText = function(text, label) {
    if (!text) return;
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(String(text))
            .then(() => {
                if (window.UEMPToast) window.UEMPToast.show('Copied', label || 'Copied to clipboard.', 'success', 2400);
            })
            .catch(() => {
                if (window.UEMPToast) window.UEMPToast.show('Copy Failed', 'Copy manually from the screen.', 'warning', 2600);
            });
    }
};

// Live countdown timers for elements with data-countdown-to="<ISO-8601 UTC>"
(function initCountdowns() {
    const els = Array.from(document.querySelectorAll('[data-countdown-to]'));
    if (!els.length) return;
    function tick() {
        const now = Date.now();
        els.forEach(el => {
            const target = Date.parse(el.getAttribute('data-countdown-to') || '');
            if (Number.isNaN(target)) return;
            const diff = Math.floor((target - now) / 1000);
            if (diff <= 0) {
                el.textContent = el.getAttribute('data-countdown-done') || 'Started';
                return;
            }
            const d = Math.floor(diff / 86400);
            const h = Math.floor((diff % 86400) / 3600);
            const m = Math.floor((diff % 3600) / 60);
            const s = diff % 60;
            el.textContent = d > 0 ? `${d}d ${h}h ${m}m` : `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        });
    }
    tick();
    setInterval(tick, 1000);
})();
