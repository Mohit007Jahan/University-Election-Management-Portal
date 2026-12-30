<?php
/**
 * UEMP DB-Backed Integration, Concurrency & Security Suite (CLI-only, self-cleaning)
 * Usage: php tests/integration_security.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/app_config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/models/Position.php';
require_once dirname(__DIR__) . '/models/Candidate.php';
require_once dirname(__DIR__) . '/models/Vote.php';
require_once dirname(__DIR__) . '/models/Result.php';
require_once dirname(__DIR__) . '/middleware/Policy.php';
require_once dirname(__DIR__) . '/services/MailService.php';
require_once dirname(__DIR__) . '/services/TotpService.php';
require_once dirname(__DIR__) . '/services/MerkleService.php';

$pass = 0;
$fail = 0;
function check_int(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] $name\n"; }
    else { $fail++; echo "[FAIL] $name\n"; }
}

$db = Database::getInstance();
$studentRoleId = Policy::getRoleIdByName('student');
$cleanupUsers = [];
$cleanupElecs = [];

try {
    // 1. Academic catalog integrity (Migration 006)
    $uniCount = (int)$db->query("SELECT COUNT(*) FROM universities WHERE status = 'active'")->fetchColumn();
    $scFilled = (int)$db->query("SELECT COUNT(*) FROM universities WHERE status = 'active' AND short_code IS NOT NULL AND category IS NOT NULL")->fetchColumn();
    check_int('All 184 active universities populated with short_code & category', $uniCount === 184 && $scFilled === 184);

    $badDept = (int)$db->query("SELECT COUNT(*) FROM departments d LEFT JOIN faculties f ON d.faculty_id = f.id WHERE f.id IS NULL")->fetchColumn();
    check_int('Zero orphan departments', $badDept === 0);

    // 2. Create isolated mock voter (Uni 1) & mock election (Uni 1) & mock cross-tenant voter (Uni 2)
    $pwHash = password_hash('IntTest!99Aa', PASSWORD_BCRYPT, ['cost' => 4]);
    $u1 = User::create([
        'university_id' => 1, 'student_id' => 'INT_VOTER_U1', 'full_name' => 'Int Voter One',
        'email' => 'int_voter_u1@test.local', 'phone' => null, 'department_id' => 1, 'batch_id' => 1,
        'password_hash' => $pwHash, 'role_id' => $studentRoleId, 'status' => 'verified', 'photo' => null,
    ]);
    $cleanupUsers[] = $u1;

    $u2 = User::create([
        'university_id' => 2, 'student_id' => 'INT_VOTER_U2', 'full_name' => 'Int Voter Two',
        'email' => 'int_voter_u2@test.local', 'phone' => null, 'department_id' => null, 'batch_id' => null,
        'password_hash' => $pwHash, 'role_id' => $studentRoleId, 'status' => 'verified', 'photo' => null,
    ]);
    $cleanupUsers[] = $u2;

    check_int('Tenant isolation: findForAuthByEmail scoped to Uni 1 excludes Uni 2 user', User::findForAuthByEmail('int_voter_u2@test.local', 1) === null);
    check_int('Tenant isolation: findForAuthByEmail scoped to Uni 2 finds Uni 2 user', User::findForAuthByEmail('int_voter_u2@test.local', 2) !== null);

    // Create mock election in Uni 1 (draft first, verify draft voting rejected, then open voting_period)
    $e1 = Election::create([
        'university_id' => 1, 'title' => 'INT_TEST_ELECTION', 'description' => 'Integration test',
        'scope' => 'university', 'allowed_departments' => null, 'allowed_batches' => null,
        'start_time' => gmdate('Y-m-d H:i:s', time() - 3600),
        'end_time'   => gmdate('Y-m-d H:i:s', time() + 3600),
        'status'     => 'draft', 'prevent_dummy_votes' => true, 'created_by' => 1,
    ]);
    $cleanupElecs[] = $e1;
    check_int('Created integration test election', $e1 > 0);

    // Create a position (min 1, max 1), application, and approved candidate
    $posId = (int)$db->query("INSERT INTO positions (election_id, name, minimum_vote_limit, maximum_vote_limit) VALUES ($e1, 'INT_CHAIR', 1, 1) RETURNING id")->fetchColumn();
    $appId = (int)$db->query("INSERT INTO candidate_applications (election_id, position_id, user_id, manifesto, status) VALUES ($e1, $posId, $u1, 'Test manifesto 1', 'approved') RETURNING id")->fetchColumn();
    $c1 = (int)$db->query("INSERT INTO candidates (application_id, election_id, position_id, user_id) VALUES ($appId, $e1, $posId, $u1) RETURNING id")->fetchColumn();

    // Draft election MUST reject votes
    $draftCast = Vote::castBallot($e1, $u1, [$posId => [$c1]]);
    check_int('Draft election rejects ballot cast', is_array($draftCast) && empty($draftCast['ok']));

    // Open voting period
    $db->exec("UPDATE elections SET status = 'voting_period' WHERE id = $e1");

    // Cross-tenant voter MUST NOT be eligible for Uni 1 election
    check_int('Cross-tenant voter blocked from Uni 1 election', !Election::isUserEligible($u2, $e1));
    check_int('Same-tenant voter eligible for Uni 1 election', Election::isUserEligible($u1, $e1));

    // Cast valid ballot
    $receipt = Vote::castBallot($e1, $u1, [$posId => [$c1]]);
    $okCast = is_array($receipt) && !empty($receipt['ok']) && !empty($receipt['receipts']);
    check_int('Atomic ballot cast succeeds & issues receipt', $okCast);

    // Double-vote MUST be blocked atomically (empty_ballot or already_voted)
    $dup = Vote::castBallot($e1, $u1, [$posId => [$c1]]);
    check_int('Double-vote atomically rejected', is_array($dup) && empty($dup['ok']) && in_array($dup['error'] ?? '', ['already_voted', 'empty_ballot'], true));

    // Cross-election candidate injection MUST be rejected
    $inj = Vote::castBallot($e1, $u1, [$posId => [9999999]]);
    check_int('Invalid/cross-election candidate injection rejected', is_array($inj) && empty($inj['ok']));

    // Live SQL Integrity Audit must pass on the cast ballot
    $audit = Vote::runIntegrityAudit($e1);
    check_int('Vote::runIntegrityAudit passes after real cast', is_array($audit) && (!empty($audit['all_passed']) || !empty($audit['passed'])));

    // Verify tally parity = exactly 1 vote
    $results = Vote::getResultsByElection($e1);
    $totalVotes = 0;
    foreach ($results as $rr) { $totalVotes += (int)$rr['votes_count']; }
    check_int('Tally parity equals 1 vote', $totalVotes === 1);

    // Verify Merkle root computation from real DB receipt token
    $firstReceipt = is_array($receipt['receipts'] ?? null) ? (string)reset($receipt['receipts']) : 'fallback';
    $leaves = [hash('sha256', $firstReceipt)];
    $root = MerkleService::computeRoot($leaves);
    check_int('MerkleService computes valid 64-char hex root', strlen($root) === 64 && ctype_xdigit($root));

    // 3. MailService encrypted config round-trip (in-memory only, no DB overwrite)
    $refEnc = new ReflectionMethod(MailService::class, 'encryptJson');
    $refEnc->setAccessible(true);
    $refDec = new ReflectionMethod(MailService::class, 'decryptJson');
    $refDec->setAccessible(true);
    $enc = $refEnc->invoke(null, ['driver' => 'smtp', 'smtp_pass' => 'secret123']);
    $dec = $refDec->invoke(null, $enc);
    check_int('MailService AES-256-GCM config round-trip intact', ($dec['smtp_pass'] ?? '') === 'secret123');
    check_int('MailService getPublicConfig never leaks secrets', !array_key_exists('smtp_pass', MailService::getPublicConfig()) && !array_key_exists('resend_api_key', MailService::getPublicConfig()));

    // 4. absolute_url() helper
    check_int('absolute_url returns valid http URL', str_starts_with(absolute_url('/auth/verify_email?token=abc'), 'http'));

    // 5. Retention cron syntax & dry-run check
    $cronOut = shell_exec('"C:\\xampp\\php\\php.exe" -d display_errors=0 -f "' . dirname(__DIR__) . '/scripts/cron_anonymize_retention.php"');
    $cronJson = json_decode(ltrim((string)$cronOut, "\xEF\xBB\xBF"), true);
    check_int('Retention cron dry-run executes cleanly', is_array($cronJson) && ($cronJson['mode'] ?? '') === 'dry-run');

} catch (Throwable $e) {
    $fail++;
    echo '[EXCEPTION] ' . get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    // Always clean up every temporary test record (never touches real accounts #1/#3/#115)
    foreach ($cleanupElecs as $eid) {
        if ($eid > 0) {
            $db->exec("DELETE FROM vote_receipts WHERE election_id = $eid");
            $db->exec("DELETE FROM vote_logs WHERE election_id = $eid");
            $db->exec("DELETE FROM votes WHERE election_id = $eid");
            $db->exec("DELETE FROM candidates WHERE election_id = $eid");
            $db->exec("DELETE FROM candidate_applications WHERE election_id = $eid");
            $db->exec("DELETE FROM positions WHERE election_id = $eid");
            Election::delete($eid);
        }
    }
    foreach ($cleanupUsers as $uid) {
        if ($uid > 0) User::deleteUser($uid);
    }
}

echo "\nINTEGRATION & SECURITY SUMMARY: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
