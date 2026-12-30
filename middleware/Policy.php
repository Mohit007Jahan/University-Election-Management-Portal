<?php
/**
 * University Election Management Platform (UEMP)
 * Centralized RBAC Policy / Gate & Role Lookup Helper
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once __DIR__ . '/AuthMiddleware.php';

class Policy {
    /**
     * Explicit least-privilege permission matrix per role.
     */
    private const PERMISSIONS = [
        'super_admin' => [
            'tenants.manage',
            'system.settings',
            'system.backups',
            'system.monitoring',
            'global.users',
            'global.analytics',
            'context.switch',
            'users.view',
            'users.manage',
            'elections.view',
            'elections.setup',
            'elections.transition',
            'positions.manage',
            'candidates.review',
            'candidates.create',
            'debates.manage',
            'announcements.view',
            'announcements.manage',
            'results.publish',
            'audit.view',
            'sessions.view',
            'sessions.revoke',
            'analytics.view',
        ],
        'election_commissioner' => [
            'users.view',
            'elections.view',
            'elections.transition',
            'candidates.review',
            'debates.manage',
            'announcements.view',
            'results.publish',
            'audit.view',
            'sessions.view',
            'analytics.view',
        ],
        'university_admin' => [
            'users.view',
            'users.manage',
            'elections.view',
            'elections.setup',
            'elections.transition',
            'positions.manage',
            'candidates.review',
            'candidates.create',
            'debates.manage',
            'announcements.view',
            'announcements.manage',
            'audit.view',
            'sessions.view',
            'sessions.revoke',
            'analytics.view',
        ],
        'student' => [
            'profile.self',
            'candidates.apply',
            'candidates.view',
            'campaign.self',
            'debates.view',
            'results.view',
            'messages.use',
            'vote.cast',
        ],
    ];

    /** @var array<string, int> Request-scoped role name -> ID cache */
    private static array $roleCache = [];

    /**
     * Check whether a role has a specific permission.
     */
    public static function can(string $role, string $permission): bool {
        if (!isset(self::PERMISSIONS[$role])) {
            return false;
        }
        return in_array($permission, self::PERMISSIONS[$role], true);
    }

    /**
     * Check whether an actor (user row) can oversee/access a specific election.
     * Fails CLOSED for department-scoped commissioners when allowed_departments
     * or commissioner_departments is empty.
     */
    public static function canAccessElection(array $actor, array $election): bool {
        $role = $actor['role_name'] ?? '';
        $actor_uni = (int)($actor['university_id'] ?? 0);
        $elec_uni = (int)($election['university_id'] ?? 0);

        if ($role === 'super_admin') {
            return true;
        }

        if ($actor_uni <= 0 || $elec_uni <= 0 || $actor_uni !== $elec_uni) {
            return false;
        }

        if ($role === 'university_admin') {
            return true;
        }

        if ($role === 'election_commissioner') {
            $scope = $actor['commissioner_scope'] ?? 'university';
            if ($scope === 'university') {
                return true;
            }

            if (($election['scope'] ?? 'university') !== 'department') {
                return false;
            }

            $assigned_depts = array_values(array_filter(
                array_map('intval', explode(',', (string)($actor['commissioner_departments'] ?? ''))),
                fn(int $id): bool => $id > 0
            ));
            $elec_depts = array_values(array_filter(
                array_map('intval', explode(',', (string)($election['allowed_departments'] ?? ''))),
                fn(int $id): bool => $id > 0
            ));

            // Fail CLOSED on empty department lists
            if (empty($assigned_depts) || empty($elec_depts)) {
                return false;
            }

            return empty(array_diff($elec_depts, $assigned_depts));
        }

        return false;
    }

    /**
     * Resolve a role's numeric ID by its canonical name (eliminates magic numbers).
     */
    public static function getRoleIdByName(string $role_name): int {
        if (isset(self::$roleCache[$role_name])) {
            return self::$roleCache[$role_name];
        }
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id FROM roles WHERE name = :name LIMIT 1");
            $stmt->execute(['name' => $role_name]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) {
                self::$roleCache[$role_name] = $id;
            }
            return $id;
        } catch (Exception $e) {
            error_log("Policy::getRoleIdByName error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Resolve a role's canonical name by its numeric ID.
     */
    public static function getRoleNameById(int $role_id): ?string {
        if ($role_id <= 0) {
            return null;
        }
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT name FROM roles WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $role_id]);
            $name = $stmt->fetchColumn();
            return is_string($name) ? $name : null;
        } catch (Exception $e) {
            error_log("Policy::getRoleNameById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Enforce a permission check for the current session user.
     */
    public static function require(string $permission, bool $json = false): void {
        AuthMiddleware::handle();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $role = $_SESSION['role_name'] ?? '';
        if (!self::can($role, $permission)) {
            $is_api = $json || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
            http_response_code(403);
            if ($is_api) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'Access denied. Insufficient permissions.'
                ]);
            } else {
                echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
                echo "<p style='text-align:center;'>You do not have permission to perform this action.</p>";
            }
            exit;
        }
    }
}
