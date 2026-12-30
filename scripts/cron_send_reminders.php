<?php
/**
 * UEMP - CLI Election Reminder Worker (24h & 1h before poll open/close)
 * Usage: php scripts/cron_send_reminders.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/app_config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/services/MailService.php';
require_once dirname(__DIR__) . '/models/Notification.php';

$db = Database::getInstance();
$now = time();

$windows = [
    ['type' => 'start_24h', 'col' => 'start_time', 'min' => 23 * 3600, 'max' => 25 * 3600, 'statuses' => ['campaign_period', 'candidate_verification'], 'label' => 'opens in ~24 hours'],
    ['type' => 'start_1h',  'col' => 'start_time', 'min' => 0,         'max' => 75 * 60,   'statuses' => ['campaign_period', 'voting_period'],          'label' => 'opens within 1 hour'],
    ['type' => 'end_24h',   'col' => 'end_time',   'min' => 23 * 3600, 'max' => 25 * 3600, 'statuses' => ['voting_period'],                              'label' => 'closes in ~24 hours'],
    ['type' => 'end_1h',    'col' => 'end_time',   'min' => 0,         'max' => 75 * 60,   'statuses' => ['voting_period'],                              'label' => 'closes within 1 hour'],
];

$sent_total = 0;
foreach ($windows as $w) {
    $st = $db->prepare("
        SELECT id, university_id, title, {$w['col']} AS target_time
        FROM elections
        WHERE {$w['col']} BETWEEN :from_t AND :to_t
    ");
    $st->execute([
        'from_t' => gmdate('Y-m-d H:i:s', $now + $w['min']),
        'to_t'   => gmdate('Y-m-d H:i:s', $now + $w['max']),
    ]);
    $elections = $st->fetchAll() ?: [];

    foreach ($elections as $elec) {
        $ins = $db->prepare("
            INSERT INTO election_reminders_sent (election_id, reminder_type)
            VALUES (:eid, :rtype)
            ON CONFLICT (election_id, reminder_type) DO NOTHING
        ");
        $ins->execute(['eid' => (int)$elec['id'], 'rtype' => $w['type']]);
        if ($ins->rowCount() === 0) {
            continue;
        }

        $msg = "Reminder: Election '{$elec['title']}' {$w['label']} (UTC: {$elec['target_time']}).";
        $uSt = $db->prepare("
            SELECT u.id, u.email
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE u.university_id = :uni AND u.status = 'verified' AND r.name = 'student'
        ");
        $uSt->execute(['uni' => (int)$elec['university_id']]);
        foreach ($uSt->fetchAll() ?: [] as $u) {
            Notification::create((int)$u['id'], 'Election Reminder', $msg);
            MailService::queue((string)$u['email'], 'Election Reminder: ' . $elec['title'], $msg);
            $sent_total++;
        }
    }
}

echo "Sent/queued $sent_total election reminder(s).\n";
