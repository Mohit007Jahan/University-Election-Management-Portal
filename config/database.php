<?php
/**
 * University Election Management Platform (UEMP)
 * Database Connection Manager (PostgreSQL PDO Wrapper)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once __DIR__ . '/app_config.php';

class Database {
    private static ?PDO $instance = null;

    /**
     * Get the active PostgreSQL PDO database connection instance.
     * Implements the Singleton pattern.
     * 
     * @return PDO
     */
    public static function getInstance(): PDO {
        if (self::$instance === null) {
            try {
                // Build PostgreSQL DSN
                $dsn = sprintf(
                    "pgsql:host=%s;port=%s;dbname=%s;sslmode=%s",
                    DB_HOST,
                    DB_PORT,
                    DB_NAME,
                    DB_SSLMODE
                );

                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false
                ];

                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // If PostgreSQL connection fails (e.g. offline network/DNS host unreachable), fall back to local SQLite database
                $sqlite_file = dirname(__DIR__) . '/database.sqlite';
                if (extension_loaded('pdo_sqlite') && file_exists($sqlite_file)) {
                    try {
                        self::$instance = new PDO("sqlite:" . $sqlite_file, null, null, [
                            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                        ]);
                        return self::$instance;
                    } catch (PDOException $sqle) {
                        error_log("SQLite fallback failed: " . $sqle->getMessage());
                    }
                }
                
                if (UEMP_DEBUG) {
                    die("Database connection failure (Supabase/PostgreSQL): " . $e->getMessage());
                } else {
                    error_log("Database connection failure: " . $e->getMessage());
                    die("A database connection error occurred. Please verify host connectivity.");
                }
            }
        }
        return self::$instance;
    }

    // Prevent direct instantiation or cloning
    private function __construct() {}
    private function __clone() {}
}
