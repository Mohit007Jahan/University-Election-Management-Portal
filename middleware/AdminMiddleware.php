<?php
/**
 * University Election Management Platform (UEMP)
 * Administrator Authorization Middleware
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once __DIR__ . '/AuthMiddleware.php';
require_once __DIR__ . '/Policy.php';

class AdminMiddleware {
    /**
     * Intercepts request and ensures the user has administrative privileges
     * (and optionally a granular Policy permission).
     * Throws 403 Forbidden error or redirects if unauthorized.
     * 
     * @param string|null $permission Optional Policy permission name
     * @return void
     */
    public static function handle(?string $permission = null): void {
        // First verify authentication
        AuthMiddleware::handle();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $allowed_roles = ['super_admin', 'university_admin', 'election_commissioner'];
        $user_role = $_SESSION['role_name'] ?? '';

        if (!in_array($user_role, $allowed_roles, true)) {
            $is_api = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

            if ($is_api) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Access denied. Administrator privileges required.'
                ]);
                exit;
            } else {
                http_response_code(403);
                echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
                echo "<p style='text-align:center;'>You do not have permission to access this resource.</p>";
                exit;
            }
        }

        // Enforce granular Policy permission when specified
        if ($permission !== null && !Policy::can($user_role, $permission)) {
            $is_api = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
            http_response_code(403);
            if ($is_api) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Access denied. Insufficient role permissions.'
                ]);
            } else {
                echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
                echo "<p style='text-align:center;'>You do not have permission to access this resource.</p>";
            }
            exit;
        }

        // Strict Tenant Boundary Lock: Non-Super Admins are restricted to their registered university
        if ($user_role !== 'super_admin') {
            $auth_uni_id = $_SESSION['auth_university_id'] ?? null;
            if ($auth_uni_id === null && isset($_SESSION['user_id'])) {
                try {
                    $db = Database::getInstance();
                    $stmt = $db->prepare("SELECT university_id FROM users WHERE id = :id LIMIT 1");
                    $stmt->execute(['id' => $_SESSION['user_id']]);
                    $auth_uni_id = (int)$stmt->fetchColumn();
                    $_SESSION['auth_university_id'] = $auth_uni_id;
                } catch (Exception $e) {
                    $auth_uni_id = null;
                }
            }

            if ($auth_uni_id === null || (int)$_SESSION['university_id'] !== (int)$auth_uni_id) {
                $is_api = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
                if ($is_api) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Access denied. Tenant boundary violation.'
                    ]);
                    exit;
                } else {
                    http_response_code(403);
                    echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
                    echo "<p style='text-align:center;'>Access denied. You do not have permission to manage this university portal.</p>";
                    exit;
                }
            }
        }
    }
}
