<?php
/**
 * University Election Management Platform (UEMP)
 * User Database Model
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class User {
    /**
     * Safe column projection excluding password_hash for all non-auth queries.
     */
    private const PUBLIC_COLUMNS = 'u.id, u.university_id, u.student_id, u.full_name, u.email, u.phone, u.department_id, u.batch_id, u.photo, u.role_id, u.status, u.email_verified, u.commissioner_scope, u.commissioner_departments, u.created_at, u.updated_at';

    /**
     * Explicit column allowlist for User::updateUser() to prevent SQLi / mass assignment.
     */
    private const UPDATABLE_COLUMNS = [
        'student_id',
        'full_name',
        'email',
        'phone',
        'role_id',
        'status',
        'department_id',
        'batch_id',
        'commissioner_scope',
        'commissioner_departments',
        'email_verified',
    ];

    /**
     * Retrieve user profile details by numeric primary key (excludes password_hash).
     * 
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name, d.name as department_name, b.name as batch_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                LEFT JOIN departments d ON u.department_id = d.id
                LEFT JOIN batches b ON u.batch_id = b.id
                WHERE u.id = :id 
                LIMIT 1
            ");
            $stmt->execute(['id' => $id]);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Retrieve ONLY the password hash for a user ID (for password change verification).
     */
    public static function getPasswordHashById(int $id): ?string {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            $hash = $stmt->fetchColumn();
            return is_string($hash) ? $hash : null;
        } catch (PDOException $e) {
            error_log("User::getPasswordHashById error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Locate user record by email address (excludes password_hash).
     * 
     * @param string $email
     * @param int|null $university_id
     * @return array|null
     */
    public static function findByEmail(string $email, ?int $university_id = null): ?array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE LOWER(u.email) = LOWER(:email)
            ";
            $params = ['email' => $email];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findByEmail error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Locate user record INCLUDING password_hash strictly for authentication.
     */
    public static function findForAuthByEmail(string $email, ?int $university_id = null): ?array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT " . self::PUBLIC_COLUMNS . ", u.password_hash, r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE LOWER(u.email) = LOWER(:email)
            ";
            $params = ['email' => $email];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findForAuthByEmail error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Retrieve user record by unique Student ID (excludes password_hash).
     * 
     * @param string $student_id
     * @param int|null $university_id
     * @return array|null
     */
    public static function findByStudentId(string $student_id, ?int $university_id = null): ?array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.student_id = :student_id
            ";
            $params = ['student_id' => $student_id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findByStudentId error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Retrieve user record by Student ID INCLUDING password_hash strictly for auth.
     */
    public static function findForAuthByStudentId(string $student_id, ?int $university_id = null): ?array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT " . self::PUBLIC_COLUMNS . ", u.password_hash, r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.student_id = :student_id
            ";
            $params = ['student_id' => $student_id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findForAuthByStudentId error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Insert a new student voter record.
     * 
     * @param array $data
     * @return int Inserted ID or 0 on failure
     */
    public static function create(array $data): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                INSERT INTO users (university_id, student_id, full_name, email, phone, department_id, batch_id, photo, password_hash, role_id, status, commissioner_scope, commissioner_departments)
                VALUES (:university_id, :student_id, :full_name, :email, :phone, :department_id, :batch_id, :photo, :password_hash, :role_id, :status, :commissioner_scope, :commissioner_departments)
            ");
            
            $success = $stmt->execute([
                'university_id' => $data['university_id'],
                'student_id'    => $data['student_id'],
                'full_name'     => $data['full_name'],
                'email'         => $data['email'],
                'phone'         => $data['phone'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'batch_id'      => $data['batch_id'] ?? null,
                'photo'         => $data['photo'] ?? null,
                'password_hash' => $data['password_hash'],
                'role_id'       => $data['role_id'],
                'status'        => $data['status'] ?? 'pending',
                'commissioner_scope' => $data['commissioner_scope'] ?? 'university',
                'commissioner_departments' => $data['commissioner_departments'] ?? null
            ]);

            return $success ? (int)$db->lastInsertId() : 0;
        } catch (PDOException $e) {
            error_log("User::create error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Update user verification status.
     * 
     * @param int $id
     * @param string $status ('pending', 'verified', 'suspended', 'rejected')
     * @return bool
     */
    public static function updateStatus(int $id, string $status, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "UPDATE users SET status = :status WHERE id = :id";
            $params = ['status' => $status, 'id' => $id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("User::updateStatus error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieve all users belonging to a university with role_name joined.
     * 
     * @param int $university_id
     * @return array
     */
    public static function getAllByUniversity(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name, d.name as department 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                WHERE u.university_id = :university_id AND r.name = 'student' 
                ORDER BY u.created_at DESC
            ");
            $stmt->execute(['university_id' => $university_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("User::getAllByUniversity error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Find all users with pending status for a university.
     * 
     * @param int $university_id
     * @return array
     */
    public static function findAllPending(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name, d.name as department 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                LEFT JOIN departments d ON u.department_id = d.id 
                WHERE u.university_id = :university_id AND u.status = 'pending' AND r.name = 'student' 
                ORDER BY u.created_at ASC
            ");
            $stmt->execute(['university_id' => $university_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("User::findAllPending error: " . $e->getMessage());
            return [];
        }
    }



    /**
     * Delete a user record by ID.
     * 
     * @param int $id
     * @return bool
     */
    public static function deleteUser(int $id, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "DELETE FROM users WHERE id = :id";
            $params = ['id' => $id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("User::deleteUser error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count users grouped by status for a university.
     * 
     * @param int $university_id
     * @return array Associative array e.g. ['pending' => 5, 'verified' => 20, ...]
     */
    public static function countByStatus(int $university_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT u.status, COUNT(*) as count 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.university_id = :university_id AND r.name = 'student' 
                GROUP BY u.status
            ");
            $stmt->execute(['university_id' => $university_id]);
            $rows = $stmt->fetchAll();
            $counts = [];
            foreach ($rows as $row) {
                $counts[$row['status']] = (int)$row['count'];
            }
            return $counts;
        } catch (PDOException $e) {
            error_log("User::countByStatus error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Change a user's password hash.
     * 
     * @param int $id
     * @param string $new_hash
     * @return bool
     */
    public static function changePassword(int $id, string $new_hash, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            $sql = "UPDATE users SET password_hash = :password_hash WHERE id = :id";
            $params = ['password_hash' => $new_hash, 'id' => $id];
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            $stmt = $db->prepare($sql);
            if (!$stmt->execute($params)) {
                return false;
            }
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("User::changePassword error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Count total users for a university.
     * 
     * @param int $university_id
     * @return int
     */
    public static function countAll(int $university_id): int {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT COUNT(*) as total 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.university_id = :university_id AND r.name = 'student'
            ");
            $stmt->execute(['university_id' => $university_id]);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("User::countAll error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get recent audit logs for a user.
     * 
     * @param int $user_id
     * @param int $limit
     * @return array
     */
    public static function getAuditLogs(int $user_id, int $limit = 5): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT action, ip_address, created_at 
                FROM audit_logs 
                WHERE user_id = :user_id 
                ORDER BY created_at DESC 
                LIMIT :limit
            ");
            $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("User::getAuditLogs error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get distinct voting history for a user.
     * 
     * @param int $user_id
     * @return array
     */
    public static function getVotingHistory(int $user_id): array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT DISTINCT e.title as election_title, vl.voted_at 
                FROM vote_logs vl 
                JOIN elections e ON vl.election_id = e.id 
                WHERE vl.user_id = :user_id 
                ORDER BY vl.voted_at DESC
            ");
            $stmt->execute(['user_id' => $user_id]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("User::getVotingHistory error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Update user profile information.
     * 
     * @param int $id
     * @param array $data Contains full_name, email, phone, photo (optional)
     * @return bool
     */
    public static function updateProfile(int $id, array $data, ?int $university_id = null): bool {
        try {
            $db = Database::getInstance();
            
            $fields = "full_name = :full_name, email = :email, phone = :phone";
            $params = [
                'full_name' => $data['full_name'],
                'email'     => $data['email'],
                'phone'     => $data['phone'] ?? null,
                'id'        => $id
            ];

            if (array_key_exists('photo', $data)) {
                $fields .= ", photo = :photo";
                $params['photo'] = $data['photo'];
            }

            $sql = "UPDATE users SET $fields, updated_at = CURRENT_TIMESTAMP WHERE id = :id";
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }

            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("User::updateProfile error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Search all users across all university tenants (for Super Admin).
     */
    public static function searchAllUsers(?int $university_id, ?int $role_id, string $search = '', int $limit = 25, int $offset = 0): array {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT " . self::PUBLIC_COLUMNS . ", r.name as role_name, univ.name as university_name,
                       d.name as department_name, b.name as batch_name
                FROM users u
                JOIN roles r ON u.role_id = r.id
                JOIN universities univ ON u.university_id = univ.id
                LEFT JOIN departments d ON u.department_id = d.id
                LEFT JOIN batches b ON u.batch_id = b.id
                WHERE 1=1
            ";
            $params = [];
            
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            if ($role_id !== null && $role_id > 0) {
                $sql .= " AND u.role_id = :role_id";
                $params['role_id'] = $role_id;
            }
            if (!empty($search)) {
                $sql .= " AND (LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(u.email) LIKE LOWER(:search) OR LOWER(u.student_id) LIKE LOWER(:search))";
                $params['search'] = '%' . $search . '%';
            }
            
            $sql .= " ORDER BY u.created_at DESC LIMIT :limit OFFSET :offset";
            $stmt = $db->prepare($sql);
            
            foreach ($params as $key => $val) {
                $stmt->bindValue(':' . $key, $val);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            
            $stmt->execute();
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("User::searchAllUsers error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Count matching users across all university tenants (for Super Admin).
     */
    public static function countAllUsers(?int $university_id, ?int $role_id, string $search = ''): int {
        try {
            $db = Database::getInstance();
            $sql = "
                SELECT COUNT(*) as total
                FROM users u
                JOIN roles r ON u.role_id = r.id
                JOIN universities univ ON u.university_id = univ.id
                WHERE 1=1
            ";
            $params = [];
            
            if ($university_id !== null && $university_id > 0) {
                $sql .= " AND u.university_id = :uni_id";
                $params['uni_id'] = $university_id;
            }
            if ($role_id !== null && $role_id > 0) {
                $sql .= " AND u.role_id = :role_id";
                $params['role_id'] = $role_id;
            }
            if (!empty($search)) {
                $sql .= " AND (LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(u.email) LIKE LOWER(:search) OR LOWER(u.student_id) LIKE LOWER(:search))";
                $params['search'] = '%' . $search . '%';
            }
            
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return $row ? (int)$row['total'] : 0;
        } catch (PDOException $e) {
            error_log("User::countAllUsers error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Update user details with variable keys (for Super Admin).
     */
    public static function updateUser(int $id, array $data): bool {
        $fields = [];
        $params = ['id' => $id];
        
        foreach ($data as $key => $val) {
            if (!is_string($key) || !in_array($key, self::UPDATABLE_COLUMNS, true)) {
                throw new InvalidArgumentException("Invalid column for User::updateUser: " . (string)$key);
            }
            $fields[] = "$key = :$key";
            $params[$key] = $val;
        }
        
        if (empty($fields)) {
            return true;
        }

        try {
            $db = Database::getInstance();
            $fields_sql = implode(', ', $fields);
            $stmt = $db->prepare("UPDATE users SET $fields_sql, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("User::updateUser error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Synchronize normalized commissioner_departments junction rows.
     */
    public static function syncCommissionerDepartments(int $user_id, string $csv_ids): void {
        if ($user_id <= 0) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $csv_ids)), fn($v) => $v > 0)));
        try {
            $db = Database::getInstance();
            $db->prepare("DELETE FROM commissioner_departments WHERE user_id = :uid")->execute(['uid' => $user_id]);
            if (!empty($ids)) {
                $ins = $db->prepare("INSERT INTO commissioner_departments (user_id, department_id) VALUES (:uid, :did) ON CONFLICT DO NOTHING");
                if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $ins = $db->prepare("INSERT OR IGNORE INTO commissioner_departments (user_id, department_id) VALUES (:uid, :did)");
                }
                foreach ($ids as $did) {
                    $ins->execute(['uid' => $user_id, 'did' => $did]);
                }
            }
        } catch (Throwable $e) {
            error_log("User::syncCommissionerDepartments error: " . $e->getMessage());
        }
    }

    /**
     * Read commissioner assigned department IDs (junction-first, CSV fallback).
     */
    public static function getCommissionerDepartmentIds(int $user_id, string $fallback_csv = ''): array {
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT department_id FROM commissioner_departments WHERE user_id = :uid");
            $st->execute(['uid' => $user_id]);
            $rows = array_values(array_filter(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []), fn($v) => $v > 0));
            if (!empty($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            error_log("User::getCommissionerDepartmentIds error: " . $e->getMessage());
        }
        return array_values(array_filter(array_map('intval', explode(',', $fallback_csv)), fn($v) => $v > 0));
    }
}
