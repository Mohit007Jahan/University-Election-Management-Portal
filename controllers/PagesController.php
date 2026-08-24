<?php
/**
 * University Election Management Platform (UEMP)
 * Static & Public Information Pages Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

class PagesController {

    /**
     * Privacy Policy Page
     */
    public function privacy_policy(): void {
        $csrf_token = generate_csrf_token();
        $page_title = 'Privacy Policy';
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/pages/privacy_policy.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Terms of Service Page
     */
    public function terms(): void {
        $csrf_token = generate_csrf_token();
        $page_title = 'Terms of Service';
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/pages/terms.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Cryptographic Audit Registry Page
     */
    public function audit_registry(): void {
        $csrf_token = generate_csrf_token();
        $page_title = 'Cryptographic Audit Registry';
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/pages/audit_registry.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Security & Architecture Information Page
     */
    public function security(): void {
        $csrf_token = generate_csrf_token();
        $page_title = 'Security & Systems Architecture';
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/pages/security.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }
}
