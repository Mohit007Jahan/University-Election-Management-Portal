<?php
/**
 * UEMP - CLI Cron Worker: Process pending emails in email_queue with retries
 * Usage: php scripts/cron_send_emails.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/services/MailService.php';

$result = MailService::processQueue(25, false);
echo '[' . gmdate('c') . "] Processed email_queue (driver={$result['driver']}): processed={$result['processed']}, sent={$result['sent']}, failed={$result['failed']}"
   . ($result['skipped_reason'] !== '' ? " note=\"{$result['skipped_reason']}\"" : '')
   . "\n";
