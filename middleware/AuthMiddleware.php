<?php
/**
 * University Election Management Platform (UEMP)
 * Authentication Verification Middleware
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

class AuthMiddleware {
    /**
     * Intercepts request and ensures the user is logged in.
     * Redirects to login page if unauthenticated.
     * 
     * @return void
     */
    public static function handle(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id'])) {
            // Check if request is an API request (JSON) or page load
            $is_api = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
                || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);

            if ($is_api) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Authentication required. Please sign in.'
                ]);
                exit;
            } else {
                // Save original target URL for redirect after login
                $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
                header('Location: ' . url('/auth/login?error=session_expired'));
                exit;
            }
        }
    }
}
