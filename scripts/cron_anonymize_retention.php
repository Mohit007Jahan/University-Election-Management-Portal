<?php
/**
 * UEMP - CLI Cron Worker: Data Retention & Token Hygiene
 * Default mode is --dry-run (read-only). Pass --apply to execute deletions.
 * Usage: php scripts/cron_anonymize_retention.php [--apply]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/app_config.php';
require_once dirname(__DIR__) . '/config/database.php';

$apply = in_array('--apply', $argv, true);
$db = Database::getInstance();

$jobs = [
    'expired_password_resets'    => "FROM password_resets WHERE expires_at < CURRENT_TIMESTAMP - INTERVAL '7 days'",
    'expired_email_tokens'       => "FROM email_verification_tokens WHERE expires_at < CURRENT_TIMESTAMP - INTERVAL '7 days'",
    'stale_sessions'             => "FROM sessions WHERE last_activity < CURRENT_TIMESTAMP - INTERVAL '7 days'",
    'old_sent_emails_90d'        => "FROM email_queue WHERE status = 'sent' AND sent_at < CURRENT_TIMESTAMP - INTERVAL '90 days'",
];

$summary = [];
foreach ($jobs as $name => $clause) {
    try {
        $count = (int)$db->query("SELECT COUNT(*) {$clause}")->fetchColumn();
        $deleted = 0;
        if ($apply && $count > 0) {
            $deleted = (int)$db->exec("DELETE {$clause}");
        }
        $summary[$name] = ['eligible' => $count, 'deleted' => $deleted];
    } catch (Throwable $e) {
        $summary[$name] = ['error' => $e->getMessage()];
    }
}

echo json_encode([
    'mode'      => $apply ? 'apply' : 'dry-run',
    'timestamp' => gmdate('c'),
    'results'   => $summary,
], JSON_PRETTY_PRINT) . PHP_EOL;
