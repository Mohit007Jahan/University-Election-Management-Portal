<?php
/**
 * University Election Management Platform (UEMP)
 * Shared Header Template
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Generate CSRF token for the session if not set
$csrf_token = generate_csrf_token();

// Detect authenticated staff routes to mount the SaaS left sidebar shell
$uemp_req_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uemp_has_sidebar = is_authenticated()
    && (has_role('super_admin') || has_role('university_admin') || has_role('election_commissioner'))
    && (bool)preg_match('#/(admin|commissioner|superadmin)(/|$)#', $uemp_req_path);
$uemp_is_nav = static function (string $target) use ($uemp_req_path): string {
    return (strpos($uemp_req_path, $target) !== false) ? ' is-active' : '';
};

?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? esc($page_title) . ' | UEMP' : 'University Election Management Platform'; ?></title>

    <!-- Pre-paint theme initializer (defaults to warm archival paper light mode) -->
    <script>
        try {
            var _t = localStorage.getItem('theme');
            if (_t === 'light' || _t === 'dark') {
                document.documentElement.setAttribute('data-theme', _t);
            }
        } catch (e) {}
    </script>
    
    <!-- Meta tags for PWA and Mobile responsive -->
    <meta name="theme-color" content="#E8EDF3">
    <meta name="description" content="Secure, digital, and anonymous voting platform for university elections.">
    
    <!-- Favicon & PWA Manifest -->
    <link rel="icon" type="image/png" href="<?= asset_url('/assets/images/logo.png') ?>">
    <link rel="apple-touch-icon" href="<?= asset_url('/assets/images/logo_192.png') ?>">
    <link rel="manifest" href="<?= asset_url('/Public/manifest.json') ?>">
    <meta name="app-base" content="<?= esc(BASE_URL) ?>">
    
    <!-- Google Fonts: Plus Jakarta Sans + Inter + JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Core stylesheets -->
    <link rel="stylesheet" href="<?= asset_url('/assets/css/styles.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/assets/css/ux-polish.css') ?>">
    
    <?php if (isset($extra_css) && is_array($extra_css)): ?>
        <?php foreach ($extra_css as $css_file): ?>
            <link rel="stylesheet" href="<?= asset_url('/assets/css/' . $css_file . '.css') ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if (!empty($uemp_has_sidebar)): ?>
        <link rel="stylesheet" href="<?= asset_url('/assets/css/sidebar.css') ?>">
    <?php endif; ?>
    
    <!-- CSRF Token Meta -->
    <meta name="csrf-token" content="<?php echo $csrf_token; ?>">

    <script>
        // Password toggle visibility helper function
        window.togglePasswordVisibility = function(btn) {
            const container = btn.closest('.password-input-container');
            if (!container) return;
            const input = container.querySelector('input');
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.textContent = isHidden ? 'Hide' : 'Show';
            btn.title = isHidden ? 'Hide password' : 'Show password';
            btn.setAttribute('aria-pressed', String(isHidden));
        };
        
        window.runWhenReady = function(fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn);
            } else {
                fn();
            }
        };
    </script>
</head>
<body>
    <a href="#main-content" class="skip-to-content">Skip to main content</a>
    <!-- Header Navigation Bar -->
    <header class="app-header">
        <div class="container header-container">
            <a href="<?= url('/') ?>" class="logo-area" style="display: flex; align-items: center; gap: 10px; text-decoration: none;">
                <img src="<?= asset_url('/assets/images/logo.png') ?>" alt="UEMP Logo" style="height: 34px; width: auto; object-fit: contain; border-radius: 6px;">
                <div class="logo-text">
                    <span class="logo-main">UEMP</span>
                    <span class="logo-sub">ELECTORAL PORTAL</span>
                </div>
            </a>
            
            <nav class="nav-links" aria-label="Main Navigation">
                <?php if (is_authenticated()): ?>
                    <?php 
                    require_once dirname(__DIR__) . '/../models/Notification.php';
                    require_once dirname(__DIR__) . '/../models/Message.php';
                    $unread_count = Notification::countUnreadByUser((int)$_SESSION['user_id']);
                    $unread_msg_count = !empty($_SESSION['university_id']) ? Message::countUnreadByUser((int)$_SESSION['user_id'], (int)$_SESSION['university_id']) : 0;
                    ?>
                    <a href="<?= url('/user/profile') ?>" class="nav-link<?= $uemp_is_nav('/user/profile') ? ' is-current' : '' ?>" style="display: inline-flex; align-items: center; gap: 6px;">
                        Profile 
                        <?php if ($unread_count > 0): ?>
                            <span style="background: rgb(var(--color-secondary-rgb)); color: white; font-size: 10px; font-weight: 700; border-radius: 10px; padding: 2px 6px; line-height: 1; min-width: 16px; text-align: center;"><?php echo $unread_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= url('/user/candidates') ?>" class="nav-link<?= $uemp_is_nav('/user/candidates') ? ' is-current' : '' ?>">Candidates</a>
                    <a href="<?= url('/user/messages') ?>" class="nav-link<?= $uemp_is_nav('/user/messages') ? ' is-current' : '' ?>" style="display: inline-flex; align-items: center; gap: 6px;">
                        Messages
                        <?php if ($unread_msg_count > 0): ?>
                            <span style="background: rgb(var(--color-primary-rgb, 59, 130, 246)); color: white; font-size: 10px; font-weight: 700; border-radius: 10px; padding: 2px 6px; line-height: 1; min-width: 16px; text-align: center;" aria-label="<?php echo (int)$unread_msg_count; ?> unread messages"><?php echo (int)$unread_msg_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= url('/user/debates') ?>" class="nav-link<?= $uemp_is_nav('/user/debates') ? ' is-current' : '' ?>">Debates</a>
                    
                    <?php if (has_role('super_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="nav-link">Dashboard</a>
                        <!-- Super Admin System Dropdown -->
                        <div class="nav-dropdown-container">
                            <button class="nav-dropdown-trigger" style="display:inline-flex;align-items:center;gap:4px;">System Panel <?= uemp_icon('chevron-down', 14) ?></button>
                            <div class="nav-dropdown-menu">
                                <a href="<?= url('/superadmin/universities') ?>">Universities</a>
                                <a href="<?= url('/superadmin/users') ?>">Users</a>
                                <a href="<?= url('/superadmin/commissioners') ?>">Commissioners</a>
                                <a href="<?= url('/superadmin/settings') ?>">System Config</a>
                                <a href="<?= url('/superadmin/analytics') ?>">Global Analytics</a>
                                <a href="<?= url('/superadmin/monitoring') ?>">Monitoring</a>
                            </div>
                        </div>

                    <?php elseif (has_role('election_commissioner')): ?>
                        <a href="<?= url('/commissioner/dashboard') ?>" class="nav-link">Dashboard</a>
                        <!-- Commissioner Dropdown -->
                        <div class="nav-dropdown-container">
                            <button class="nav-dropdown-trigger" style="display:inline-flex;align-items:center;gap:4px;">Commissioner <?= uemp_icon('chevron-down', 14) ?></button>
                            <div class="nav-dropdown-menu">
                                <a href="<?= url('/commissioner/dashboard') ?>" style="font-weight: 600; color: #60a5fa;">Oversight Dashboard</a>
                                <a href="<?= url('/admin/election_management') ?>">Elections</a>
                                <a href="<?= url('/admin/user_management') ?>">Users</a>
                                <a href="<?= url('/admin/academics') ?>">Academics</a>
                                <a href="<?= url('/admin/sessions') ?>">Sessions</a>
                                <a href="<?= url('/admin/analytics') ?>">Analytics</a>
                                <a href="<?= url('/admin/announcements') ?>">Announcements</a>
                                <a href="<?= url('/admin/audit_logs') ?>">Security Audits</a>
                            </div>
                        </div>

                    <?php elseif (has_role('university_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="nav-link">Dashboard</a>
                        <!-- University Admin Dropdown -->
                        <div class="nav-dropdown-container">
                            <button class="nav-dropdown-trigger" style="display:inline-flex;align-items:center;gap:4px;">Admin Panel <?= uemp_icon('chevron-down', 14) ?></button>
                            <div class="nav-dropdown-menu">
                                <a href="<?= url('/admin/dashboard') ?>" style="font-weight: 600; color: #10b981;">Dashboard</a>
                                <a href="<?= url('/admin/election_management') ?>">Elections</a>
                                <a href="<?= url('/admin/user_management') ?>">Users</a>
                                <a href="<?= url('/admin/academics') ?>">Academics</a>
                                <a href="<?= url('/admin/sessions') ?>">Sessions</a>
                                <a href="<?= url('/admin/analytics') ?>">Analytics</a>
                                <a href="<?= url('/admin/announcements') ?>">Announcements</a>
                                <a href="<?= url('/admin/audit_logs') ?>">Audits</a>
                            </div>
                        </div>

                    <?php elseif (has_role('student')): ?>
                        <a href="<?= url('/user/voting_booth') ?>" class="nav-link voting-booth-btn">Voting Booth</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?= url('/auth/verify_receipt') ?>" class="nav-link<?= $uemp_is_nav('/auth/verify_receipt') ? ' is-current' : '' ?>">Verify Receipt</a>
                    <a href="<?= url('/pages/audit_registry') ?>" class="nav-link<?= $uemp_is_nav('/pages/audit_registry') ? ' is-current' : '' ?>">Audit Registry</a>
                    <a href="<?= url('/pages/security') ?>" class="nav-link<?= $uemp_is_nav('/pages/security') ? ' is-current' : '' ?>">Security</a>
                    <a href="<?= url('/auth/login') ?>" class="nav-link<?= $uemp_is_nav('/auth/login') ? ' is-current' : '' ?>">Sign In</a>
                    <a href="<?= url('/auth/register') ?>" class="nav-link register-btn">Register</a>
                <?php endif; ?>
            </nav>

            <div class="header-actions">
                <!-- Theme Toggle Switch -->
                <button id="theme-toggle" class="theme-toggle-btn" aria-label="Toggle Theme">
                    <svg class="sun-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="5"></circle>
                        <line x1="12" y1="1" x2="12" y2="3"></line>
                        <line x1="12" y1="21" x2="12" y2="23"></line>
                        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                        <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                        <line x1="1" y1="12" x2="3" y2="12"></line>
                        <line x1="21" y1="12" x2="23" y2="12"></line>
                        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                        <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
                    </svg>
                    <svg class="moon-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: none;">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                    </svg>
                </button>

                <?php if (is_authenticated()): ?>
                    <!-- User Account Dropdown -->
                    <div class="nav-dropdown-container user-menu">
                        <button class="nav-dropdown-trigger user-menu-trigger">
                            <?php if (!empty($_SESSION['photo'])): ?>
                                <img src="<?= esc(asset_url('/Public/uploads/' . $_SESSION['photo'])) ?>" alt="User Photo" loading="lazy" class="user-avatar">
                            <?php else: ?>
                                <div class="avatar-placeholder"><?php echo esc(mb_strtoupper(mb_substr($_SESSION['full_name'] ?? '?', 0, 1))); ?></div>
                            <?php endif; ?>
                            <span class="user-name-label"><?php echo esc(explode(' ', $_SESSION['full_name'])[0]); ?></span> <?= uemp_icon('chevron-down', 14) ?>
                        </button>
                        <div class="nav-dropdown-menu user-dropdown">
                            <div class="dropdown-header">
                                <p class="dropdown-fullname"><?php echo esc($_SESSION['full_name']); ?></p>
                                <p class="dropdown-role"><?php echo esc(ucwords(str_replace('_', ' ', $_SESSION['role_name']))); ?></p>
                            </div>
                            <hr class="dropdown-divider">
                            <a href="<?= url('/user/profile') ?>" class="dropdown-item">My Profile</a>
                            <form action="<?= url('/auth/logout') ?>" method="POST" style="margin: 0;">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <button type="submit" class="dropdown-item logout-link" style="width: 100%; background: none; border: none; cursor: pointer; font-family: inherit;">Logout</button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>


                <!-- Mobile Navigation Menu Toggle -->
                <button id="mobile-menu-toggle" class="mobile-menu-toggle-btn" aria-label="Toggle Navigation Menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
            </div>
        </div>
    </header>

    <!-- Mobile Navigation Drawer Overlay -->
    <div id="mobile-drawer" class="mobile-drawer-overlay">
        <div class="mobile-drawer-card">
            <div class="mobile-drawer-header">
                <span class="mobile-drawer-title">Navigation Menu</span>
                <button id="mobile-drawer-close" class="mobile-drawer-close-btn" aria-label="Close Menu">&times;</button>
            </div>
            
            <nav class="mobile-drawer-links">
                <?php if (is_authenticated()): ?>
                    <div class="mobile-drawer-user-info">
                        <?php if (!empty($_SESSION['photo'])): ?>
                            <img src="<?= esc(asset_url('/Public/uploads/' . $_SESSION['photo'])) ?>" alt="User Photo" loading="lazy" class="mobile-drawer-avatar">
                        <?php else: ?>
                            <div class="mobile-drawer-avatar-placeholder"><?php echo esc(mb_strtoupper(mb_substr($_SESSION['full_name'] ?? '?', 0, 1))); ?></div>
                        <?php endif; ?>
                        <div class="mobile-drawer-user-text">
                            <p class="mobile-drawer-fullname"><?php echo esc($_SESSION['full_name']); ?></p>
                            <p class="mobile-drawer-role"><?php echo esc(ucwords(str_replace('_', ' ', $_SESSION['role_name']))); ?></p>
                        </div>
                    </div>
                    
                    <a href="<?= url('/user/profile') ?>" class="mobile-drawer-item">My Profile</a>
                    <a href="<?= url('/user/candidates') ?>" class="mobile-drawer-item">Candidates</a>
                    <a href="<?= url('/user/messages') ?>" class="mobile-drawer-item">Messages</a>
                    <a href="<?= url('/user/debates') ?>" class="mobile-drawer-item">Debates</a>
                    
                    <?php if (has_role('super_admin')): ?>
                        <a href="<?= url('/superadmin/universities') ?>" class="mobile-drawer-item admin-link">Universities</a>
                        <a href="<?= url('/superadmin/users') ?>" class="mobile-drawer-item">Users</a>
                        <a href="<?= url('/superadmin/commissioners') ?>" class="mobile-drawer-item">Commissioners</a>
                        <a href="<?= url('/superadmin/settings') ?>" class="mobile-drawer-item">System Config</a>
                        <a href="<?= url('/superadmin/analytics') ?>" class="mobile-drawer-item">Global Analytics</a>
                        <a href="<?= url('/superadmin/monitoring') ?>" class="mobile-drawer-item">Monitoring</a>
                        <?php if (!empty($_SESSION['university_id'])): ?>
                            <hr class="mobile-drawer-divider">
                            <a href="<?= url('/admin/dashboard') ?>" class="mobile-drawer-item" style="color: #F59E0B; font-weight: 600;">Manage: <?= esc(strtoupper($_SESSION['university_slug'] ?? 'Uni')) ?></a>
                            <a href="<?= url('/admin/election_management') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Elections</a>
                            <a href="<?= url('/admin/user_management') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Users</a>
                            <a href="<?= url('/admin/academics') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Academics</a>
                            <a href="<?= url('/admin/sessions') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Sessions</a>
                            <a href="<?= url('/admin/analytics') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Analytics</a>
                            <a href="<?= url('/admin/announcements') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Announcements</a>
                            <a href="<?= url('/admin/audit_logs') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Audits</a>
                            <a href="<?= url('/admin/backups') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Backups</a>
                        <?php endif; ?>
                    <?php elseif (has_role('election_commissioner')): ?>
                        <a href="<?= url('/commissioner/dashboard') ?>" class="mobile-drawer-item admin-link">Oversight Dashboard</a>
                        <a href="<?= url('/admin/election_management') ?>" class="mobile-drawer-item">Elections</a>
                        <a href="<?= url('/admin/user_management') ?>" class="mobile-drawer-item">Users</a>
                        <a href="<?= url('/admin/sessions') ?>" class="mobile-drawer-item">Sessions</a>
                        <a href="<?= url('/admin/analytics') ?>" class="mobile-drawer-item">Analytics</a>
                        <a href="<?= url('/admin/announcements') ?>" class="mobile-drawer-item">Announcements</a>
                        <a href="<?= url('/admin/audit_logs') ?>" class="mobile-drawer-item">Security Audits</a>
                    <?php elseif (has_role('university_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="mobile-drawer-item admin-link">Admin Dashboard</a>
                        <a href="<?= url('/admin/election_management') ?>" class="mobile-drawer-item">Elections</a>
                        <a href="<?= url('/admin/user_management') ?>" class="mobile-drawer-item">Users</a>
                        <a href="<?= url('/admin/academics') ?>" class="mobile-drawer-item">Academics</a>
                        <a href="<?= url('/admin/sessions') ?>" class="mobile-drawer-item">Sessions</a>
                        <a href="<?= url('/admin/analytics') ?>" class="mobile-drawer-item">Analytics</a>
                        <a href="<?= url('/admin/announcements') ?>" class="mobile-drawer-item">Announcements</a>
                        <a href="<?= url('/admin/audit_logs') ?>" class="mobile-drawer-item">Audits</a>
                    <?php elseif (has_role('student')): ?>
                        <a href="<?= url('/user/voting_booth') ?>" class="mobile-drawer-item mobile-drawer-voting-btn">Voting Booth</a>
                    <?php endif; ?>
                    
                    <hr class="mobile-drawer-divider">
                    <form action="<?= url('/auth/logout') ?>" method="POST" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <button type="submit" class="mobile-drawer-item mobile-drawer-logout" style="width: 100%; background: none; border: none; cursor: pointer; font-family: inherit; text-align: left;">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="<?= url('/auth/login') ?>" class="mobile-drawer-item">Login</a>
                    <a href="<?= url('/auth/register') ?>" class="mobile-drawer-item mobile-drawer-register-btn">Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </div>

    <?php if (!empty($uemp_has_sidebar)): ?>
        <div class="uemp-shell">
            <aside class="uemp-sidebar" aria-label="Staff Navigation">
                <div class="uemp-sidebar-brand">
                    <div class="uemp-sidebar-kicker">
                        <?= has_role('super_admin') ? 'Global Console' : (has_role('election_commissioner') ? 'Oversight Desk' : 'University Admin') ?>
                    </div>
                    <div class="uemp-sidebar-tenant">
                        <?= esc(!empty($_SESSION['university_name']) ? $_SESSION['university_name'] : (has_role('super_admin') ? 'All Universities' : 'Campus Tenant')) ?>
                    </div>
                </div>

                <?php if (has_role('super_admin')): ?>
                    <div class="uemp-sidebar-group">
                        <div class="uemp-sidebar-group-label">Platform</div>
                        <a href="<?= url('/superadmin/universities') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/universities') ?>"><?= uemp_icon('building', 15) ?> Universities</a>
                        <a href="<?= url('/superadmin/users') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/users') ?>"><?= uemp_icon('users', 15) ?> Global Users</a>
                        <a href="<?= url('/superadmin/commissioners') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/commissioners') ?>"><?= uemp_icon('scale', 15) ?> Commissioners</a>
                        <a href="<?= url('/superadmin/analytics') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/analytics') ?>"><?= uemp_icon('chart', 15) ?> Global Analytics</a>
                        <a href="<?= url('/superadmin/monitoring') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/monitoring') ?>"><?= uemp_icon('activity', 15) ?> Monitoring</a>
                        <a href="<?= url('/superadmin/settings') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/superadmin/settings') ?>"><?= uemp_icon('settings', 15) ?> System Config</a>
                    </div>
                <?php endif; ?>

                <div class="uemp-sidebar-group">
                    <div class="uemp-sidebar-group-label">Operations</div>
                    <?php if (has_role('election_commissioner')): ?>
                        <a href="<?= url('/commissioner/dashboard') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/commissioner/dashboard') ?>"><?= uemp_icon('shield-check', 15) ?> Oversight</a>
                    <?php else: ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/dashboard') ?>"><?= uemp_icon('layout', 15) ?> Dashboard</a>
                    <?php endif; ?>
                    <a href="<?= url('/admin/election_management') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/election_management') ?>"><?= uemp_icon('ballot', 15) ?> Elections</a>
                    <a href="<?= url('/admin/user_management') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/user_management') ?>"><?= uemp_icon('user-check', 15) ?> Voters &amp; Users</a>
                    <a href="<?= url('/admin/academics') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/academics') ?>"><?= uemp_icon('graduation', 15) ?> Academics</a>
                    <a href="<?= url('/admin/announcements') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/announcements') ?>"><?= uemp_icon('megaphone', 15) ?> Announcements</a>
                </div>

                <div class="uemp-sidebar-group">
                    <div class="uemp-sidebar-group-label">Security &amp; Data</div>
                    <a href="<?= url('/admin/analytics') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/analytics') ?>"><?= uemp_icon('chart', 15) ?> Analytics</a>
                    <a href="<?= url('/admin/sessions') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/sessions') ?>"><?= uemp_icon('key', 15) ?> Sessions</a>
                    <a href="<?= url('/admin/audit_logs') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/audit_logs') ?>"><?= uemp_icon('shield', 15) ?> Audit Logs</a>
                    <?php if (has_role('super_admin')): ?>
                        <a href="<?= url('/admin/backups') ?>" class="uemp-sidebar-link<?= $uemp_is_nav('/admin/backups') ?>"><?= uemp_icon('database', 15) ?> Backups</a>
                    <?php endif; ?>
                </div>

                <div class="uemp-sidebar-footer">
                    <a href="<?= url('/user/profile') ?>" class="uemp-sidebar-link"><?= uemp_icon('user', 15) ?> My Profile</a>
                    <a href="<?= url('/auth/verify_receipt') ?>" class="uemp-sidebar-link"><?= uemp_icon('fingerprint', 15) ?> Verify Receipt</a>
                </div>
            </aside>
            <main id="main-content" class="app-main">
    <?php else: ?>
        <!-- Main Container -->
        <main id="main-content" class="app-main container">
    <?php endif; ?>
