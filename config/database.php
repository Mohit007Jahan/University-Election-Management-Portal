<?php
/**
 * University Election Management Platform (UEMP)
 * Database Connection Manager (Explicit Driver: PostgreSQL or SQLite)
 * No silent cross-database fallback to prevent split-brain election state.
 */

if (!defined('UEMP_ALLOWED')) {
    http_response_code(403);
    exit('No direct script access allowed');
}

require_once __DIR__ . '/app_config.php';

class Database {
    private static ?PDO $instance = null;

    /**
     * Get the active PDO database connection instance (Singleton).
     * Driver is selected explicitly via DB_DRIVER ('pgsql' or 'sqlite').
     *
     * @return PDO
     */
    public static function getInstance(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        try {
            if (DB_DRIVER === 'sqlite') {
                if (!extension_loaded('pdo_sqlite')) {
                    throw new PDOException('PDO SQLite extension is not loaded.');
                }
                $sqlite_file = dirname(__DIR__) . '/database.sqlite';
                if (!file_exists($sqlite_file)) {
                    throw new PDOException('Configured SQLite database file does not exist.');
                }
                $pdo = new PDO('sqlite:' . $sqlite_file, null, null, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA journal_mode = WAL;');
                $pdo->exec('PRAGMA busy_timeout = 5000;');
                self::$instance = $pdo;
                return self::$instance;
            }

            if (DB_DRIVER !== 'pgsql') {
                throw new PDOException('Unsupported DB_DRIVER configured: ' . DB_DRIVER);
            }

            $dsn = sprintf(
                'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
                DB_HOST,
                DB_PORT,
                DB_NAME,
                DB_SSLMODE
            );
            if (DB_SSLROOTCERT !== '') {
                $dsn .= ';sslrootcert=' . DB_SSLROOTCERT;
            }

            self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => DB_TIMEOUT,
            ]);
            return self::$instance;
        } catch (PDOException $e) {
            error_log('Database connection failure (' . DB_DRIVER . '): ' . $e->getMessage());

            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, UEMP_DEBUG
                    ? 'Database connection failure: ' . $e->getMessage() . PHP_EOL
                    : 'Database connection unavailable.' . PHP_EOL);
                exit(1);
            }

            if (!headers_sent()) {
                http_response_code(503);
                header('Retry-After: 30');
                header('Content-Type: text/html; charset=utf-8');
            }

            if (UEMP_DEBUG) {
                die('Database connection failure (' . htmlspecialchars(DB_DRIVER, ENT_QUOTES, 'UTF-8') . '): '
                    . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }

            die('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Service Temporarily Unavailable | UEMP</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0b0f19;color:#f3f4f6;font-family:system-ui,-apple-system,sans-serif;padding:24px}.card{max-width:460px;background:#111827;border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:32px;text-align:center}h1{font-size:22px;margin:0 0 12px;color:#fbbf24}p{font-size:14px;line-height:1.6;color:#9ca3af;margin:0}</style></head><body><div class="card"><h1>Service Temporarily Unavailable</h1><p>The election database is currently unreachable. To protect ballot integrity, no offline fallback is used. Please try again shortly.</p></div></body></html>');
        }
    }

    /**
     * Execute an INSERT statement and return its generated integer ID portably
     * across PostgreSQL (RETURNING id) and SQLite (lastInsertId()).
     */
    public static function insertGetId(string $sql, array $params): int {
        $db = self::getInstance();
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql' && stripos($sql, 'RETURNING') === false) {
            $sql = rtrim($sql, " \t\n\r;") . ' RETURNING id';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return (int)$stmt->fetchColumn();
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        if ($driver === 'pgsql') {
            return (int)$stmt->fetchColumn();
        }
        return (int)$db->lastInsertId();
    }

    /**
     * Pass the authenticated actor ID into PostgreSQL session settings so
     * audit triggers attribute mutations to the real actor (transaction-local).
     */
    public static function setAuditActor(?int $user_id): void {
        try {
            $db = self::getInstance();
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' && $user_id !== null && $user_id > 0) {
                $stmt = $db->prepare("SELECT set_config('app.current_user_id', :uid, true)");
                $stmt->execute(['uid' => (string)$user_id]);
            }
        } catch (PDOException $e) {
            // Non-fatal fallback
        }
    }

    // Prevent direct instantiation or cloning
    private function __construct() {}
    private function __clone() {}
}
