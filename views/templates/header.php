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

?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? esc($page_title) . ' | UEMP' : 'University Election Management Platform'; ?></title>
    
    <!-- Meta tags for PWA and Mobile responsive -->
    <meta name="theme-color" content="#4F46E5">
    <meta name="description" content="Secure, digital, and anonymous voting platform for university elections.">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="/Public/manifest.json">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Core stylesheets -->
    <link rel="stylesheet" href="/assets/css/styles.css">
    
    <?php if (isset($extra_css) && is_array($extra_css)): ?>
        <?php foreach ($extra_css as $css_file): ?>
            <link rel="stylesheet" href="/assets/css/<?php echo esc($css_file); ?>.css">
        <?php endforeach; ?>
    <?php endif; ?>
    
    <!-- CSRF Token Meta -->
    <meta name="csrf-token" content="<?php echo $csrf_token; ?>">

    <script>
        // Password toggle visibility helper function
        window.togglePasswordVisibility = function(btn) {
            const container = btn.closest('.password-input-container');
            if (!container) return;
            const input = container.querySelector('input');
            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    btn.innerHTML = '🙈';
                    btn.title = 'Hide password';
                } else {
                    input.type = 'password';
                    btn.innerHTML = '👁️';
                    btn.title = 'Show password';
                }
            }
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
    <!-- App Preloader Overlay with Pulsing Flashing Logo -->
    <div id="uemp-preloader" class="uemp-preloader-overlay">
        <div class="uemp-preloader-content">
            <div class="uemp-logo-pulse-wrapper">
                <div class="uemp-logo-pulse-ring"></div>
                <div class="uemp-logo-pulse-ring delay-1"></div>
                <img src="<?= url('/assets/images/logo.png') ?>" alt="UEMP Logo" class="uemp-preloader-logo">
            </div>
            <div class="uemp-preloader-text">
                <span class="uemp-preloader-title">UEMP</span>
                <span class="uemp-preloader-subtitle">ELECTORAL PLATFORM INITIALIZING...</span>
            </div>
            <div class="uemp-preloader-bar">
                <div class="uemp-preloader-progress"></div>
            </div>
        </div>
    </div>

    <!-- Premium Backdrop Glows (Glassmorphism styling support) -->
    <div class="backdrop-glow glow-primary"></div>
    <div class="backdrop-glow glow-secondary"></div>

    <!-- Header Navigation Bar -->
    <header class="app-header">
        <div class="container header-container">
            <a href="<?= url('/') ?>" class="logo-area" style="display: flex; align-items: center; gap: 10px;">
                <img src="<?= url('/assets/images/logo.png') ?>" alt="UEMP Logo" style="height: 38px; width: auto; object-fit: contain; border-radius: 6px;">
                <div class="logo-text">
                    <span class="logo-main">UEMP</span>
                    <span class="logo-sub">PORTAL</span>
                </div>
            </a>
            
            <nav class="nav-links">
                <?php if (is_authenticated()): ?>
                    <?php 
                    require_once dirname(__DIR__) . '/../models/Notification.php';
                    $unread_count = Notification::countUnreadByUser($_SESSION['user_id']);
                    ?>
                    <a href="<?= url('/user/profile') ?>" class="nav-link" style="display: inline-flex; align-items: center; gap: 6px;">
                        Profile 
                        <?php if ($unread_count > 0): ?>
                            <span style="background: rgb(var(--color-secondary-rgb)); color: white; font-size: 10px; font-weight: 700; border-radius: 10px; padding: 2px 6px; line-height: 1; min-width: 16px; text-align: center;"><?php echo $unread_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= url('/user/candidates') ?>" class="nav-link">Candidates</a>
                    <a href="<?= url('/user/messages') ?>" class="nav-link">Messages</a>
                    <a href="<?= url('/user/debates') ?>" class="nav-link">Debates</a>
                    
                    <?php if (has_role('super_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="nav-link">Dashboard</a>
                        <!-- Super Admin System Dropdown -->
                        <div class="nav-dropdown-container">
                            <button class="nav-dropdown-trigger">System Panel ▾</button>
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
                            <button class="nav-dropdown-trigger">Commissioner Panel ▾</button>
                            <div class="nav-dropdown-menu">
                                <a href="<?= url('/commissioner/dashboard') ?>" style="font-weight: 600; color: #60a5fa;">Oversight Dashboard</a>
                                <a href="<?= url('/admin/election_management') ?>">Elections</a>
                                <a href="<?= url('/admin/user_management') ?>">Users</a>
                                <a href="<?= url('/admin/sessions') ?>">Sessions</a>
                                <a href="<?= url('/admin/analytics') ?>">Analytics</a>
                                <a href="<?= url('/admin/announcements') ?>">Announcements</a>
                                <a href="<?= url('/admin/audit_logs') ?>">Security Audits</a>
                                <a href="<?= url('/admin/backups') ?>">Backups</a>
                            </div>
                        </div>

                    <?php elseif (has_role('university_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="nav-link">Dashboard</a>
                        <!-- University Admin Dropdown -->
                        <div class="nav-dropdown-container">
                            <button class="nav-dropdown-trigger">Admin Panel ▾</button>
                            <div class="nav-dropdown-menu">
                                <a href="<?= url('/admin/dashboard') ?>" style="font-weight: 600; color: #10b981;">Dashboard</a>
                                <a href="<?= url('/admin/election_management') ?>">Elections</a>
                                <a href="<?= url('/admin/user_management') ?>">Users</a>
                                <a href="<?= url('/admin/sessions') ?>">Sessions</a>
                                <a href="<?= url('/admin/analytics') ?>">Analytics</a>
                                <a href="<?= url('/admin/announcements') ?>">Announcements</a>
                                <a href="<?= url('/admin/audit_logs') ?>">Audits</a>
                                <a href="<?= url('/admin/backups') ?>">Backups</a>
                            </div>
                        </div>

                    <?php elseif (has_role('student')): ?>
                        <a href="<?= url('/user/voting_booth') ?>" class="nav-link voting-booth-btn">Voting Booth</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?= url('/auth/login') ?>" class="nav-link">Login</a>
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
                                <img src="/Public/uploads/<?php echo esc($_SESSION['photo']); ?>" alt="User Photo" class="user-avatar">
                            <?php else: ?>
                                <div class="avatar-placeholder"><?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?></div>
                            <?php endif; ?>
                            <span class="user-name-label"><?php echo esc(explode(' ', $_SESSION['full_name'])[0]); ?></span> ▾
                        </button>
                        <div class="nav-dropdown-menu user-dropdown">
                            <div class="dropdown-header">
                                <p class="dropdown-fullname"><?php echo esc($_SESSION['full_name']); ?></p>
                                <p class="dropdown-role"><?php echo esc(ucwords(str_replace('_', ' ', $_SESSION['role_name']))); ?></p>
                            </div>
                            <hr class="dropdown-divider">
                            <a href="<?= url('/user/profile') ?>" class="dropdown-item">My Profile</a>
                            <a href="<?= url('/auth/logout') ?>" class="dropdown-item logout-link">Logout</a>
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
                            <img src="/Public/uploads/<?php echo esc($_SESSION['photo']); ?>" alt="User Photo" class="mobile-drawer-avatar">
                        <?php else: ?>
                            <div class="mobile-drawer-avatar-placeholder"><?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?></div>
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
                        <?php if (isset($_SESSION['university_id'])): ?>
                            <hr class="mobile-drawer-divider">
                            <a href="<?= url('/admin/dashboard') ?>" class="mobile-drawer-item" style="color: #F59E0B; font-weight: 600;">Manage: <?= esc(strtoupper($uni_slug_display ?: 'Uni')) ?></a>
                            <a href="<?= url('/admin/election_management') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Elections</a>
                            <a href="<?= url('/admin/user_management') ?>" class="mobile-drawer-item" style="color: #F59E0B;">Users</a>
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
                        <a href="<?= url('/admin/backups') ?>" class="mobile-drawer-item">Backups</a>
                    <?php elseif (has_role('university_admin')): ?>
                        <a href="<?= url('/admin/dashboard') ?>" class="mobile-drawer-item admin-link">Admin Dashboard</a>
                        <a href="<?= url('/admin/election_management') ?>" class="mobile-drawer-item">Elections</a>
                        <a href="<?= url('/admin/user_management') ?>" class="mobile-drawer-item">Users</a>
                        <a href="<?= url('/admin/sessions') ?>" class="mobile-drawer-item">Sessions</a>
                        <a href="<?= url('/admin/analytics') ?>" class="mobile-drawer-item">Analytics</a>
                        <a href="<?= url('/admin/announcements') ?>" class="mobile-drawer-item">Announcements</a>
                        <a href="<?= url('/admin/audit_logs') ?>" class="mobile-drawer-item">Audits</a>
                        <a href="<?= url('/admin/backups') ?>" class="mobile-drawer-item">Backups</a>
                    <?php elseif (has_role('student')): ?>
                        <a href="<?= url('/user/voting_booth') ?>" class="mobile-drawer-item mobile-drawer-voting-btn">Voting Booth</a>
                    <?php endif; ?>
                    
                    <hr class="mobile-drawer-divider">
                    <a href="<?= url('/auth/logout') ?>" class="mobile-drawer-item mobile-drawer-logout">Logout</a>
                <?php else: ?>
                    <a href="<?= url('/auth/login') ?>" class="mobile-drawer-item">Login</a>
                    <a href="<?= url('/auth/register') ?>" class="mobile-drawer-item mobile-drawer-register-btn">Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </div>

    <!-- Main Container -->
    <main class="app-main container">
