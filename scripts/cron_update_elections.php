<?php
/**
 * University Election Management Platform (UEMP)
 * CLI Cron Worker — Time-Based Election Lifecycle Transitions
 *
 * Usage (crontab / Windows Task Scheduler, e.g. every minute):
 *   php scripts/cron_update_elections.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);

require_once dirname(__DIR__) . '/config/app_config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/models/Election.php';

$count = Election::autoUpdateStatuses();
echo '[' . gmdate('c') . "] Transitioned {$count} election(s).\n";
