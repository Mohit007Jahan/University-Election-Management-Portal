<?php
/**
 * University Election Management Platform (UEMP)
 * Production Mail Service: Pure-PHP SMTP (STARTTLS/SSL), Resend API,
 * AES-256-GCM DB Config Override, Queue & Diagnostics
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/config/database.php';

class MailService {
    private static ?array $cached_cfg = null;

    public static function clearConfigCache(): void {
        self::$cached_cfg = null;
    }

    private static function cryptoKey(): string {
        $base = defined('APP_KEY') && APP_KEY !== '' ? APP_KEY : 'uemp-mail-fallback-key';
        return hash('sha256', $base . ':mail_config', true);
    }

    private static function encryptJson(array $data): string {
        $iv = random_bytes(12);
        $tag = '';
        $plain = json_encode($data, JSON_UNESCAPED_SLASHES);
        $cipher = openssl_encrypt((string)$plain, 'aes-256-gcm', self::cryptoKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Failed to encrypt mail configuration.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    private static function decryptJson(string $encoded): ?array {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::cryptoKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            return null;
        }
        $arr = json_decode($plain, true);
        return is_array($arr) ? $arr : null;
    }

    /**
     * Resolve effective mail settings (encrypted DB override takes precedence over .env).
     * Never pass the raw returned array directly to HTML views!
     */
    public static function getConfig(): array {
        if (self::$cached_cfg !== null) {
            return self::$cached_cfg;
        }
        $env_cfg = [
            'driver'          => strtolower(trim(function_exists('uemp_env') ? uemp_env('MAIL_DRIVER', 'log') : 'log')),
            'smtp_host'       => trim(function_exists('uemp_env') ? uemp_env('SMTP_HOST', '') : ''),
            'smtp_port'       => (int)(function_exists('uemp_env') ? uemp_env('SMTP_PORT', '587') : '587'),
            'smtp_user'       => trim(function_exists('uemp_env') ? uemp_env('SMTP_USER', '') : ''),
            'smtp_pass'       => function_exists('uemp_env') ? uemp_env('SMTP_PASS', '') : '',
            'smtp_encryption' => strtolower(trim(function_exists('uemp_env') ? uemp_env('SMTP_ENCRYPTION', 'tls') : 'tls')),
            'resend_api_key'  => trim(function_exists('uemp_env') ? uemp_env('RESEND_API_KEY', '') : ''),
            'mail_from'       => trim(function_exists('uemp_env') ? uemp_env('MAIL_FROM', 'no-reply@uemp.edu') : 'no-reply@uemp.edu'),
            'mail_from_name'  => trim(function_exists('uemp_env') ? uemp_env('MAIL_FROM_NAME', 'UEMP Electoral Portal') : 'UEMP Electoral Portal'),
            'source'          => 'env',
        ];

        try {
            $db = Database::getInstance();
            $st = $db->query("SELECT setting_value FROM settings WHERE university_id IS NULL AND setting_key = 'mail_config_enc' LIMIT 1");
            $val = $st ? $st->fetchColumn() : false;
            if (is_string($val) && $val !== '') {
                $dec = self::decryptJson($val);
                if (is_array($dec)) {
                    $merged = array_merge($env_cfg, $dec);
                    $merged['driver'] = strtolower(trim((string)($merged['driver'] ?? 'log')));
                    $merged['smtp_port'] = (int)($merged['smtp_port'] ?? 587);
                    $merged['smtp_encryption'] = strtolower(trim((string)($merged['smtp_encryption'] ?? 'tls')));
                    $merged['source'] = 'database';
                    self::$cached_cfg = $merged;
                    return $merged;
                }
            }
        } catch (Throwable $e) {
            error_log('MailService::getConfig DB read warning: ' . $e->getMessage());
        }

        self::$cached_cfg = $env_cfg;
        return $env_cfg;
    }

    /**
     * Secret-free view representation of the current mail config.
     */
    public static function getPublicConfig(): array {
        $c = self::getConfig();
        return [
            'driver'          => $c['driver'],
            'smtp_host'       => $c['smtp_host'],
            'smtp_port'       => $c['smtp_port'],
            'smtp_user'       => $c['smtp_user'],
            'smtp_encryption' => $c['smtp_encryption'],
            'mail_from'       => $c['mail_from'],
            'mail_from_name'  => $c['mail_from_name'],
            'has_smtp_pass'   => $c['smtp_pass'] !== '',
            'has_resend_key'  => $c['resend_api_key'] !== '',
            'source'          => $c['source'],
        ];
    }

    /**
     * Persist encrypted mail configuration in global settings (university_id IS NULL).
     * Blank secret fields keep existing stored secret.
     */
    public static function saveConfig(array $input): bool {
        $existing = self::getConfig();
        $driver = strtolower(trim((string)($input['driver'] ?? 'log')));
        if (!in_array($driver, ['log', 'smtp', 'resend', 'mail'], true)) {
            return false;
        }
        $host = trim((string)($input['smtp_host'] ?? ''));
        $port = (int)($input['smtp_port'] ?? 587);
        if ($port <= 0 || $port > 65535) {
            $port = 587;
        }
        $enc = strtolower(trim((string)($input['smtp_encryption'] ?? 'tls')));
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            $enc = 'tls';
        }
        $user = trim((string)($input['smtp_user'] ?? ''));
        $raw_pass = (string)($input['smtp_pass'] ?? '');
        $pass = ($raw_pass !== '') ? $raw_pass : (string)$existing['smtp_pass'];
        // Gmail App Passwords are displayed with spaces ("abcd efgh ijkl mnop")
        if ($host !== '' && preg_match('/(?:^|\.)(?:gmail|googlemail)\.com$/i', $host)) {
            $pass = preg_replace('/\s+/', '', $pass) ?? $pass;
        }

        $raw_key = trim((string)($input['resend_api_key'] ?? ''));
        $api_key = ($raw_key !== '') ? $raw_key : (string)$existing['resend_api_key'];

        $from = trim((string)($input['mail_from'] ?? ''));
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $from = ($user !== '' && filter_var($user, FILTER_VALIDATE_EMAIL)) ? $user : (string)$existing['mail_from'];
        }
        $from_name = trim((string)($input['mail_from_name'] ?? 'UEMP Electoral Portal'));
        if ($from_name === '') {
            $from_name = 'UEMP Electoral Portal';
        }

        $payload = [
            'driver'          => $driver,
            'smtp_host'       => $host,
            'smtp_port'       => $port,
            'smtp_user'       => $user,
            'smtp_pass'       => $pass,
            'smtp_encryption' => $enc,
            'resend_api_key'  => $api_key,
            'mail_from'       => $from,
            'mail_from_name'  => substr($from_name, 0, 120),
        ];

        $encrypted = self::encryptJson($payload);
        $db = Database::getInstance();
        $chk = $db->prepare("SELECT id FROM settings WHERE university_id IS NULL AND setting_key = 'mail_config_enc' LIMIT 1");
        $chk->execute();
        $row_id = $chk->fetchColumn();
        if ($row_id) {
            $db->prepare("UPDATE settings SET setting_value = :v WHERE id = :id")
               ->execute(['v' => $encrypted, 'id' => (int)$row_id]);
        } else {
            $db->prepare("INSERT INTO settings (university_id, setting_key, setting_value) VALUES (NULL, 'mail_config_enc', :v)")
               ->execute(['v' => $encrypted]);
        }
        self::clearConfigCache();
        return true;
    }

    /**
     * Inspect current mail transport configuration (never exposes secrets).
     *
     * @return array{driver: string, configured: bool, label: string, reason: string, from: string, source: string}
     */
    public static function isConfigured(): array {
        $c = self::getConfig();
        $driver = $c['driver'];
        $from = $c['mail_from'];
        $src = $c['source'];

        if ($driver === 'smtp') {
            if ($c['smtp_host'] === '' || $c['smtp_port'] <= 0) {
                return ['driver' => 'smtp', 'configured' => false, 'label' => 'SMTP (Incomplete)', 'reason' => 'SMTP host or port is empty.', 'from' => $from, 'source' => $src];
            }
            if ($c['smtp_user'] !== '' && $c['smtp_pass'] === '') {
                return ['driver' => 'smtp', 'configured' => false, 'label' => 'SMTP (Missing Password)', 'reason' => 'SMTP user is set but App Password / SMTP password is empty.', 'from' => $from, 'source' => $src];
            }
            return ['driver' => 'smtp', 'configured' => true, 'label' => 'SMTP (' . $c['smtp_host'] . ':' . $c['smtp_port'] . ')', 'reason' => 'Ready for live SMTP delivery.', 'from' => $from, 'source' => $src];
        }

        if ($driver === 'resend') {
            if ($c['resend_api_key'] === '') {
                return ['driver' => 'resend', 'configured' => false, 'label' => 'Resend API (Missing Key)', 'reason' => 'Resend API key is empty.', 'from' => $from, 'source' => $src];
            }
            return ['driver' => 'resend', 'configured' => true, 'label' => 'Resend HTTPS API', 'reason' => 'Ready for live HTTPS delivery.', 'from' => $from, 'source' => $src];
        }

        if ($driver === 'mail') {
            return ['driver' => 'mail', 'configured' => true, 'label' => 'PHP mail()', 'reason' => 'Depends on host sendmail / local MTA.', 'from' => $from, 'source' => $src];
        }

        return [
            'driver'     => 'log',
            'configured' => false,
            'label'      => 'Log-Only (Not Sending)',
            'reason'     => 'No mail provider is active yet. Select Gmail, Brevo, Outlook, or Resend below and save your App Password or API key to enable real inbox delivery.',
            'from'       => $from,
            'source'     => $src,
        ];
    }

    /**
     * Build a clean HTML + plaintext pair for system emails.
     *
     * @return array{text: string, html: string}
     */
    public static function buildTemplate(string $title, string $body_text): array {
        $safe_title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safe_body = preg_replace(
            '~(https?://[^\s<]+)~',
            '<a href="$1" style="color:#1D4E89;font-weight:600;word-break:break-all;">$1</a>',
            nl2br(htmlspecialchars($body_text, ENT_QUOTES, 'UTF-8'))
        );
        $html = '<!DOCTYPE html><html lang="en"><body style="margin:0;padding:32px 16px;background:#E8EDF3;color:#1E293B;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">'
              . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:560px;margin:0 auto;background:#FFFFFF;border:1px solid #CBD5E1;border-radius:12px;overflow:hidden;">'
              . '<tr><td style="padding:20px 28px;background:#1D4E89;color:#FFFFFF;font-size:13px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;">UEMP &middot; Electoral Portal</td></tr>'
              . '<tr><td style="padding:28px;">'
              . '<h2 style="margin:0 0 14px;font-size:21px;font-weight:700;color:#1E293B;">' . $safe_title . '</h2>'
              . '<div style="font-size:14.5px;line-height:1.65;color:#334155;">' . $safe_body . '</div>'
              . '</td></tr>'
              . '<tr><td style="padding:16px 28px;border-top:1px solid #E2E8F0;background:#F8FAFC;font-size:12px;color:#64748B;">University Election Management Platform &middot; Automated transactional notice</td></tr>'
              . '</table></body></html>';
        return ['text' => $body_text, 'html' => $html];
    }

    /**
     * Persist an email to email_queue and optionally dispatch immediately.
     */
    public static function queue(string $to_email, string $subject, string $body_text, ?string $body_html = null, bool $dispatch_now = false): int {
        if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
            return 0;
        }
        $id = 0;
        $tpl = self::buildTemplate($subject, $body_text);
        $html = $body_html ?? $tpl['html'];

        try {
            $db = Database::getInstance();
            $st = $db->prepare("
                INSERT INTO email_queue (to_email, subject, body_text, body_html, status)
                VALUES (:to_email, :subject, :body_text, :body_html, 'pending')
                RETURNING id
            ");
            $st->execute([
                'to_email'  => substr($to_email, 0, 255),
                'subject'   => substr($subject, 0, 255),
                'body_text' => $tpl['text'],
                'body_html' => $html,
            ]);
            $id = (int)$st->fetchColumn();
        } catch (PDOException $e) {
            error_log('MailService::queue error: ' . $e->getMessage());
            return 0;
        }

        if ($dispatch_now && $id > 0) {
            $res = self::sendNow($to_email, $subject, $tpl['text'], $html);
            self::recordAttempt($id, $res['ok'], $res['error'], $res['driver']);
        }

        return $id;
    }

    private static function recordAttempt(int $id, bool $ok, string $error, string $driver = ''): void {
        try {
            $db = Database::getInstance();
            $now_utc = gmdate('Y-m-d H:i:sP');
            if ($driver === 'log') {
                $db->prepare("UPDATE email_queue SET last_error = :err WHERE id = :id")
                   ->execute(['err' => 'Logged locally (no SMTP/Resend provider configured yet)', 'id' => $id]);
                return;
            }
            if ($ok) {
                $db->prepare("UPDATE email_queue SET status = 'sent', attempts = attempts + 1, sent_at = :now, last_error = NULL WHERE id = :id")
                   ->execute(['now' => $now_utc, 'id' => $id]);
            } else {
                $st = $db->prepare("SELECT attempts, max_attempts FROM email_queue WHERE id = :id LIMIT 1");
                $st->execute(['id' => $id]);
                $meta = $st->fetch(PDO::FETCH_ASSOC);
                $next_attempts = (int)($meta['attempts'] ?? 0) + 1;
                $max_attempts = max(1, (int)($meta['max_attempts'] ?? 3));
                $status = ($next_attempts >= $max_attempts) ? 'failed' : 'pending';
                $retry_at = gmdate('Y-m-d H:i:sP', time() + (300 * $next_attempts));
                $db->prepare("UPDATE email_queue SET status = :st, attempts = :a, last_error = :err, scheduled_at = :sched WHERE id = :id")
                   ->execute([
                       'st'    => $status,
                       'a'     => $next_attempts,
                       'err'   => substr($error !== '' ? $error : 'Mail dispatch failed', 0, 500),
                       'sched' => $retry_at,
                       'id'    => $id,
                   ]);
            }
        } catch (Throwable $e) {
            error_log('MailService::recordAttempt error: ' . $e->getMessage());
        }
    }

    public static function processQueue(int $limit = 25, bool $include_future = false): array {
        $cfg = self::isConfigured();
        if ($cfg['driver'] === 'log' || !$cfg['configured']) {
            return [
                'processed'      => 0,
                'sent'           => 0,
                'failed'         => 0,
                'driver'         => $cfg['driver'],
                'skipped_reason' => $cfg['reason'],
            ];
        }
        $db = Database::getInstance();
        $now_utc = gmdate('Y-m-d H:i:sP');
        $sql = $include_future
            ? "SELECT id, to_email, subject, body_text, body_html FROM email_queue WHERE status = 'pending' ORDER BY id ASC LIMIT :lim"
            : "SELECT id, to_email, subject, body_text, body_html FROM email_queue WHERE status = 'pending' AND scheduled_at <= :now_utc ORDER BY id ASC LIMIT :lim";
        $st = $db->prepare($sql);
        if (!$include_future) {
            $st->bindValue(':now_utc', $now_utc);
        }
        $st->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $sent = 0;
        $failed = 0;
        foreach ($rows as $row) {
            $res = self::sendNow((string)$row['to_email'], (string)$row['subject'], (string)$row['body_text'], $row['body_html']);
            self::recordAttempt((int)$row['id'], $res['ok'], $res['error'], $res['driver']);
            if ($res['ok']) {
                $sent++;
            } else {
                $failed++;
            }
        }
        return ['processed' => count($rows), 'sent' => $sent, 'failed' => $failed, 'driver' => $cfg['driver'], 'skipped_reason' => ''];
    }

    public static function getQueueSummary(): array {
        try {
            $db = Database::getInstance();
            $counts = ['pending' => 0, 'sent' => 0, 'failed' => 0];
            foreach ($db->query("SELECT status, COUNT(*) AS cnt FROM email_queue GROUP BY status")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $counts[(string)$r['status']] = (int)$r['cnt'];
            }
            $recent = $db->query("
                SELECT id, to_email, subject, status, attempts, last_error, created_at, sent_at
                FROM email_queue
                ORDER BY id DESC
                LIMIT 8
            ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return ['counts' => $counts, 'recent' => $recent];
        } catch (Throwable $e) {
            return ['counts' => ['pending' => 0, 'sent' => 0, 'failed' => 0], 'recent' => []];
        }
    }

    public static function sendRaw(string $to_email, string $subject, string $body_text, ?string $body_html = null): bool {
        return self::sendNow($to_email, $subject, $body_text, $body_html)['ok'];
    }

    /**
     * Send one email immediately via active configured driver.
     *
     * @return array{ok: bool, error: string, driver: string}
     */
    public static function sendNow(string $to_email, string $subject, string $body_text, ?string $body_html = null): array {
        $to_email = trim($to_email);
        if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid recipient email address', 'driver' => 'none'];
        }
        $c = self::getConfig();
        $driver = $c['driver'];
        $from = $c['mail_from'];
        $from_name = $c['mail_from_name'];
        $safe_subject = str_replace(["\r", "\n"], '', $subject);

        if ($driver === 'log') {
            $line = '[' . gmdate('c') . '] TO=' . $to_email . ' SUBJECT=' . $safe_subject . "\n";
            $ok = @file_put_contents(LOG_DIR . '/mail_dev.log', $line, FILE_APPEND | LOCK_EX) !== false;
            return ['ok' => $ok, 'error' => $ok ? '' : 'Failed to write mail_dev.log', 'driver' => 'log'];
        }

        if ($driver === 'smtp') {
            $res = self::sendViaSmtp($c, $to_email, $from, $from_name, $safe_subject, $body_text, $body_html);
            $res['driver'] = 'smtp';
            return $res;
        }

        if ($driver === 'resend') {
            $res = self::sendViaResend($c, $to_email, $from, $from_name, $safe_subject, $body_text, $body_html);
            $res['driver'] = 'resend';
            return $res;
        }

        $headers = "From: {$from_name} <{$from}>\r\nMIME-Version: 1.0\r\n";
        if ($body_html) {
            $boundary = bin2hex(random_bytes(12));
            $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
            $payload = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                     . chunk_split(base64_encode($body_text))
                     . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                     . chunk_split(base64_encode($body_html))
                     . "--{$boundary}--";
        } else {
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $payload = $body_text;
        }
        $ok = @mail($to_email, $safe_subject, $payload, $headers);
        return ['ok' => $ok, 'error' => $ok ? '' : 'PHP mail() returned false (no local MTA configured)', 'driver' => 'mail'];
    }

    private static function sendViaResend(array $c, string $to, string $from, string $from_name, string $subject, string $text, ?string $html): array {
        $key = $c['resend_api_key'];
        if ($key === '') {
            return ['ok' => false, 'error' => 'RESEND_API_KEY is not configured'];
        }
        $payload = json_encode([
            'from'    => $from_name !== '' ? "{$from_name} <{$from}>" : $from,
            'to'      => [$to],
            'subject' => $subject,
            'text'    => $text,
            'html'    => $html ?? nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')),
        ]);
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP curl extension not available for Resend API'];
        }
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $key,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => $payload,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'Resend curl error: ' . $cerr];
        }
        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'error' => ''];
        }
        return ['ok' => false, 'error' => 'Resend HTTP ' . $code . ': ' . substr((string)$resp, 0, 220)];
    }

    private static function sendViaSmtp(array $c, string $to, string $from, string $from_name, string $subject, string $text, ?string $html): array {
        $host = $c['smtp_host'];
        $port = (int)$c['smtp_port'];
        $user = $c['smtp_user'];
        $pass = $c['smtp_pass'];
        $enc = $c['smtp_encryption'];
        $allow_self_signed = strtolower(uemp_env('SMTP_ALLOW_SELF_SIGNED', 'false')) === 'true';

        if ($host !== '' && preg_match('/(?:^|\.)(?:gmail|googlemail)\.com$/i', $host)) {
            $pass = preg_replace('/\s+/', '', $pass) ?? $pass;
        }
        if ($host === '' || $port <= 0) {
            return ['ok' => false, 'error' => 'SMTP host or port missing'];
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'       => !$allow_self_signed,
                'verify_peer_name'  => !$allow_self_signed,
                'allow_self_signed' => $allow_self_signed,
                'SNI_enabled'       => true,
                'peer_name'         => $host,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            return ['ok' => false, 'error' => "SMTP connect failed ({$host}:{$port}): {$errstr} ({$errno})"];
        }
        stream_set_timeout($sock, 12);

        $read = static function () use ($sock): array {
            $resp = '';
            $code = 0;
            while (($line = fgets($sock, 1024)) !== false) {
                $resp .= $line;
                if (preg_match('/^(\d{3})([ \-])/', $line, $m)) {
                    $code = (int)$m[1];
                    if ($m[2] === ' ') {
                        break;
                    }
                } else {
                    break;
                }
            }
            return ['code' => $code, 'text' => trim($resp)];
        };

        $cmd = static function (string $command, array $expect) use ($sock, $read): array {
            if (@fwrite($sock, $command . "\r\n") === false) {
                return ['ok' => false, 'error' => 'SMTP write failed'];
            }
            $r = $read();
            if (!in_array($r['code'], $expect, true)) {
                return ['ok' => false, 'error' => 'SMTP unexpected reply (' . $r['code'] . '): ' . substr($r['text'], 0, 180)];
            }
            return ['ok' => true, 'reply' => $r];
        };

        $ehlo_host = preg_replace('/[^a-zA-Z0-9.\-]/', '', gethostname() ?: 'uemp.local') ?: 'uemp.local';

        try {
            $greet = $read();
            if ($greet['code'] !== 220) {
                return ['ok' => false, 'error' => 'SMTP greeting failed (' . $greet['code'] . '): ' . substr($greet['text'], 0, 160)];
            }

            $res = $cmd("EHLO {$ehlo_host}", [250]);
            if (!$res['ok']) return $res;

            if ($enc === 'tls') {
                $tls = $cmd('STARTTLS', [220]);
                if (!$tls['ok']) return $tls;
                $crypto = @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
                if ($crypto !== true) {
                    return ['ok' => false, 'error' => 'SMTP STARTTLS handshake failed'];
                }
                $res = $cmd("EHLO {$ehlo_host}", [250]);
                if (!$res['ok']) return $res;
            }

            if ($user !== '') {
                $auth = $cmd('AUTH LOGIN', [334]);
                if ($auth['ok']) {
                    $u_res = $cmd(base64_encode($user), [334]);
                    if (!$u_res['ok']) return ['ok' => false, 'error' => 'SMTP username rejected'];
                    $p_res = $cmd(base64_encode($pass), [235]);
                    if (!$p_res['ok']) return ['ok' => false, 'error' => 'SMTP authentication failed (for Gmail, use a 16-character App Password)'];
                } else {
                    $plain = base64_encode("\0{$user}\0{$pass}");
                    $pl_res = $cmd("AUTH PLAIN {$plain}", [235]);
                    if (!$pl_res['ok']) return ['ok' => false, 'error' => 'SMTP AUTH failed (check credentials)'];
                }
            }

            $mfrom = $cmd("MAIL FROM:<{$from}>", [250]);
            if (!$mfrom['ok']) return $mfrom;

            $rcpt = $cmd("RCPT TO:<{$to}>", [250, 251]);
            if (!$rcpt['ok']) return $rcpt;

            $data = $cmd('DATA', [354]);
            if (!$data['ok']) return $data;

            $encoded_subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encoded_from_name = $from_name !== '' ? ('=?UTF-8?B?' . base64_encode($from_name) . '?= ') : '';
            $msg_id = '<' . bin2hex(random_bytes(12)) . '@' . (substr(strrchr($from, '@') ?: '@uemp.local', 1) ?: 'uemp.local') . '>';
            $headers = [
                'Date: ' . gmdate('D, d M Y H:i:s +0000'),
                'From: ' . $encoded_from_name . "<{$from}>",
                'To: <' . $to . '>',
                'Subject: ' . $encoded_subject,
                'Message-ID: ' . $msg_id,
                'MIME-Version: 1.0',
            ];

            if ($html !== null && $html !== '') {
                $boundary = 'uemp_' . bin2hex(random_bytes(12));
                $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
                $body = "--{$boundary}\r\n"
                      . "Content-Type: text/plain; charset=UTF-8\r\n"
                      . "Content-Transfer-Encoding: base64\r\n\r\n"
                      . chunk_split(base64_encode($text), 76, "\r\n")
                      . "--{$boundary}\r\n"
                      . "Content-Type: text/html; charset=UTF-8\r\n"
                      . "Content-Transfer-Encoding: base64\r\n\r\n"
                      . chunk_split(base64_encode($html), 76, "\r\n")
                      . "--{$boundary}--\r\n";
            } else {
                $headers[] = 'Content-Type: text/plain; charset=UTF-8';
                $headers[] = 'Content-Transfer-Encoding: base64';
                $body = chunk_split(base64_encode($text), 76, "\r\n");
            }

            $wire = implode("\r\n", $headers) . "\r\n\r\n" . $body;
            $wire = preg_replace('/(?<!\r)\n/', "\r\n", $wire);
            $wire = preg_replace('/^\./m', '..', $wire);

            $sent = $cmd($wire . "\r\n.", [250]);
            @fwrite($sock, "QUIT\r\n");
            return $sent['ok'] ? ['ok' => true, 'error' => ''] : $sent;
        } finally {
            @fclose($sock);
        }
    }
}
