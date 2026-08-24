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
     * Retrieve user profile details by numeric primary key.
     * 
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT u.*, r.name as role_name, d.name as department_name, b.name as batch_name 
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
     * Locate user record by email address.
     * 
     * @param string $email
     * @return array|null
     */
    public static function findByEmail(string $email): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT u.*, r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.email = :email 
                LIMIT 1
            ");
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findByEmail error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Retrieve user record by unique Student ID.
     * 
     * @param string $student_id
     * @return array|null
     */
    public static function findByStudentId(string $student_id): ?array {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT u.*, r.name as role_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.student_id = :student_id 
                LIMIT 1
            ");
            $stmt->execute(['student_id' => $student_id]);
            $user = $stmt->fetch();
            return $user ?: null;
        } catch (PDOException $e) {
            error_log("User::findByStudentId error: " . $e->getMessage());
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
    public static function updateStatus(int $id, string $status): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE users SET status = :status WHERE id = :id");
            return $stmt->execute(['status' => $status, 'id' => $id]);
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
                SELECT u.*, r.name as role_name, d.name as department 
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
                SELECT u.*, r.name as role_name, d.name as department 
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
    public static function deleteUser(int $id): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
            return $stmt->execute(['id' => $id]);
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
    public static function changePassword(int $id, string $new_hash): bool {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE users SET password_hash = :password_hash WHERE id = :id");
            return $stmt->execute(['password_hash' => $new_hash, 'id' => $id]);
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
    public static function updateProfile(int $id, array $data): bool {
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

            $stmt = $db->prepare("UPDATE users SET $fields, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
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
                SELECT u.*, r.name as role_name, univ.name as university_name,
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
                $sql .= " AND (u.full_name ILIKE :search OR u.email ILIKE :search OR u.student_id ILIKE :search)";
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
                $sql .= " AND (u.full_name ILIKE :search OR u.email ILIKE :search OR u.student_id ILIKE :search)";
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
        try {
            $db = Database::getInstance();
            
            $fields = [];
            $params = ['id' => $id];
            
            foreach ($data as $key => $val) {
                $fields[] = "$key = :$key";
                $params[$key] = $val;
            }
            
            if (empty($fields)) {
                return true;
            }
            
            $fields_sql = implode(', ', $fields);
            $stmt = $db->prepare("UPDATE users SET $fields_sql, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("User::updateUser error: " . $e->getMessage());
            return false;
        }
    }
}
