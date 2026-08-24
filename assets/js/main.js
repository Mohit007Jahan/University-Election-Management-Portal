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
        setTimeout(() => {
            preloader.classList.add('hidden');
        }, 300); // 300ms minimum display for smooth visual experience
    };

    if (document.readyState === 'complete') {
        hidePreloader();
    } else {
        window.addEventListener('load', hidePreloader);
        // Fallback safety timeout if load hangs
        setTimeout(hidePreloader, 2000);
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

    // Retrieve saved theme preference, defaulting to dark mode
    let currentTheme = localStorage.getItem('theme') || 'dark';
    setTheme(currentTheme);

    themeToggleBtn.addEventListener('click', () => {
        const newTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        setTheme(newTheme);
    });

    function setTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('theme', theme);

        if (theme === 'dark') {
            if (sunIcon) sunIcon.style.display = 'block';
            if (moonIcon) moonIcon.style.display = 'none';
        } else {
            if (sunIcon) sunIcon.style.display = 'none';
            if (moonIcon) moonIcon.style.display = 'block';
        }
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
            warning: '⚠️',
            info: 'ℹ️'
        };

        const iconHtml = `<div class="uemp-toast-icon">${icons[type] || 'ℹ️'}</div>`;

        toast.innerHTML = `
            ${iconHtml}
            <div class="uemp-toast-content">
                <div class="uemp-toast-title">${title}</div>
                <div class="uemp-toast-message">${message}</div>
            </div>
            <button class="uemp-toast-close" title="Dismiss">&times;</button>
            <div class="uemp-toast-progress-bar">
                <div class="uemp-toast-progress-fill" style="animation-duration: ${duration}ms;"></div>
            </div>
        `;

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
        overlay.className = 'uemp-modal-overlay';

        const icons = {
            info: 'ℹ️',
            warning: '⚠️',
            danger: '⚠️',
            success: '✓'
        };

        const btnClass = type === 'danger' ? 'uemp-modal-btn-danger' : 'uemp-modal-btn-confirm';

        overlay.innerHTML = `
            <div class="uemp-modal-card">
                <div class="uemp-modal-header">
                    <div class="uemp-modal-icon icon-${type}">${icons[type] || 'ℹ️'}</div>
                    <h3 class="uemp-modal-title">${title}</h3>
                </div>
                <div class="uemp-modal-body">${message}</div>
                <div class="uemp-modal-actions">
                    <button class="uemp-modal-btn uemp-modal-btn-cancel">${cancelText}</button>
                    <button class="uemp-modal-btn ${btnClass}">${confirmText}</button>
                </div>
            </div>
        `;

        document.body.appendChild(overlay);

        const close = (confirmed) => {
            overlay.classList.add('hiding');
            setTimeout(() => {
                if (overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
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
                    target.form.submit();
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
            case 'vote_cast': title = 'Ballot Cast Successfully'; msg = 'Your vote has been securely recorded.'; break;
            case 'user_created': title = 'User Created'; msg = 'New account created successfully.'; break;
            case 'user_updated': title = 'User Updated'; msg = 'Account details updated.'; break;
            case 'election_created': title = 'Election Created'; msg = 'New election created successfully.'; break;
            case 'logged_out': title = 'Signed Out'; msg = 'You have been signed out safely.'; break;
            case 'code_sent': title = 'Code Dispatched'; msg = 'A 6-digit verification code was sent to your mail.'; break;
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
            case 'csrf_failed': title = 'Security Verification Failed'; msg = 'Invalid session token. Please refresh.'; break;
            case 'unauthorized': title = 'Access Denied'; msg = 'You do not have permission to access this page.'; break;
            case 'already_voted': title = 'Ballot Already Cast'; msg = 'You have already submitted a vote for this position.'; break;
            case 'session_expired': title = 'Session Expired'; msg = 'Your session timed out due to inactivity.'; break;
        }

        UEMPToast.show(title, msg, 'error');
    }
}

/**
 * Register Service Worker for PWA
 */
function registerServiceWorker() {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js')
            .then(reg => {
                console.log('UEMP Service Worker registered successfully:', reg.scope);
            })
            .catch(err => {
                console.warn('UEMP Service Worker registration failed:', err);
            });
    }
}
