<?php
/**
 * UEMP Standalone Security Regression Suite (no DB required, CI-ready)
 * Usage: php tests/security_regression.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/config/app_config.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/services/TotpService.php';
require_once dirname(__DIR__) . '/services/MerkleService.php';

$pass = 0;
$fail = 0;

function assert_check(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] $name\n";
    } else {
        $fail++;
        echo "[FAIL] $name\n";
    }
}

// 1. XSS escaping
assert_check('esc() neutralizes script tags', esc('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');
assert_check('esc() neutralizes double quotes', esc('" onmouseover="x') === '&quot; onmouseover=&quot;x');

// 2. CSV Formula Injection (CWE-1236)
assert_check('csv_escape_cell prefixes =', csv_escape_cell('=CMD|"/C calc"!A0')[0] === "'");
assert_check('csv_escape_cell prefixes +', csv_escape_cell('+1+1')[0] === "'");
assert_check('csv_escape_cell prefixes -', csv_escape_cell('-1+1')[0] === "'");
assert_check('csv_escape_cell prefixes @', csv_escape_cell('@SUM(A1)')[0] === "'");
assert_check('csv_escape_cell preserves safe text', csv_escape_cell('Jane Doe') === 'Jane Doe');

// 3. Open-redirect validation
assert_check('is_safe_redirect_path allows local path', is_safe_redirect_path('/gub/user/profile'));
assert_check('is_safe_redirect_path blocks absolute URL', !is_safe_redirect_path('https://evil.example'));
assert_check('is_safe_redirect_path blocks protocol-relative URL', !is_safe_redirect_path('//evil.example'));

// 4. Password policy
assert_check('is_strong_password accepts strong password', is_strong_password('Str0ng!Pass'));
assert_check('is_strong_password rejects short password', !is_strong_password('Aa1!'));
assert_check('is_strong_password rejects missing symbol', !is_strong_password('StrongPass123'));
assert_check('is_strong_password rejects >72 bytes bcrypt truncation', !is_strong_password(str_repeat('A', 70) . 'a1!'));

// 5. Reserved slugs protection
assert_check('UEMP_RESERVED_SLUGS blocks admin/api/auth', in_array('admin', UEMP_RESERVED_SLUGS, true) && in_array('api', UEMP_RESERVED_SLUGS, true) && in_array('auth', UEMP_RESERVED_SLUGS, true));

// 6. TOTP & AES-256-GCM integrity
$sec = TotpService::generateSecret();
$t = 1700000000;
$code = TotpService::getCode($sec, $t);
assert_check('TotpService accepts valid window code', TotpService::verifyCode($sec, $code, 1, $t + 30));
assert_check('TotpService rejects expired code', !TotpService::verifyCode($sec, $code, 1, $t + 90));
$enc = TotpService::encryptSecret($sec);
assert_check('TotpService encrypt/decrypt round-trip', TotpService::decryptSecret($enc) === $sec);
assert_check('TotpService rejects tampered GCM tag', TotpService::decryptSecret(substr($enc, 0, -2) . 'ZZ') === null);

// 7. Merkle tree integrity & tamper detection
$leaves = [hash('sha256', 'ballot-1'), hash('sha256', 'ballot-2'), hash('sha256', 'ballot-3')];
$root = MerkleService::computeRoot($leaves);
$proof = MerkleService::buildProof($leaves, $leaves[0]);
assert_check('MerkleService verifies valid proof', $proof !== null && MerkleService::verifyProof($leaves[0], $proof, $root));
assert_check('MerkleService rejects tampered leaf', !MerkleService::verifyProof(hash('sha256', 'fake'), $proof, $root));

// 8. i18n locale allowlist fallback
assert_check('t() returns EN translation', t('voting_booth', 'en') === 'Voting Booth');
assert_check('t() returns BN translation', t('voting_booth', 'bn') === 'ভোট কেন্দ্র');
assert_check('t() safely falls back on traversal locale', t('login', '../../etc/passwd') === 'Login');

// 9. Receipt token & OTP HMAC helpers
$h1 = hash_receipt_token(str_repeat('a', 64));
$h2 = hash_receipt_token(str_repeat('b', 64));
assert_check('hash_receipt_token returns 64-char hex', strlen($h1) === 64 && ctype_xdigit($h1) && $h1 !== $h2);

// 10. UploadService filename & traversal defense
require_once dirname(__DIR__) . '/services/UploadService.php';
assert_check('UploadService accepts safe jpg filename', UploadService::isValidFilename('avatar_1_abc123.jpg'));
assert_check('UploadService accepts safe webp filename', UploadService::isValidFilename('banner_deadbeef.webp'));
assert_check('UploadService rejects path traversal', !UploadService::isValidFilename('../../etc/passwd.png'));
assert_check('UploadService rejects PHP extension', !UploadService::isValidFilename('shell.php'));
assert_check('UploadService rejects double extension', !UploadService::isValidFilename('evil.php.jpg'));
assert_check('UploadService rejects empty filename', !UploadService::isValidFilename(''));

// 11. Timezone formatting helper (UTC -> Asia/Dhaka +6h)
assert_check('uemp_format_dt converts UTC to Asia/Dhaka', uemp_format_dt('2026-06-15 10:00:00', 'Y-m-d H:i', 'Asia/Dhaka') === '2026-06-15 16:00');
assert_check('uemp_format_dt falls back on invalid timezone', uemp_format_dt('2026-06-15 10:00:00', 'Y-m-d H:i', 'Invalid/Zone') === '2026-06-15 16:00');
assert_check('uemp_format_dt handles null safely', uemp_format_dt(null) === '—');

// 12. Catalog cache round-trip & traversal rejection
$ckey = '_selftest_reg_' . bin2hex(random_bytes(4));
uemp_catalog_cache_set($ckey, ['ok' => true, 'n' => 42]);
$cval = uemp_catalog_cache_get($ckey, 60);
assert_check('uemp_catalog_cache round-trip works', is_array($cval) && ($cval['n'] ?? 0) === 42);
assert_check('uemp_catalog_cache rejects traversal key', uemp_catalog_cache_get('../secret', 60) === null);
@unlink(uemp_catalog_cache_dir() . '/' . $ckey . '.json');

// 13. TOTP provisioning URI & recovery codes
$uri = TotpService::provisioningUri($sec, 'student@example.edu', 'UEMP');
assert_check('TotpService provisioningUri starts with otpauth://totp/', str_starts_with($uri, 'otpauth://totp/'));
$rec = TotpService::generateRecoveryCodes(4);
assert_check('TotpService generates 4 hashed recovery codes', count($rec['plain']) === 4 && count($rec['hashes']) === 4 && password_verify($rec['plain'][0], $rec['hashes'][0]));

// 14. Static view hygiene scans (no native dialogs, emojis, or /Public/uploads/)
$viewsDir = dirname(__DIR__) . '/views';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir));
$nativeDialogs = [];
$emojiFiles = [];
$hardcodedUploads = [];
foreach ($it as $f) {
    if (!$f->isFile() || strtolower($f->getExtension()) !== 'php') continue;
    $content = (string)file_get_contents($f->getPathname());
    $rel = str_replace(dirname(__DIR__) . DIRECTORY_SEPARATOR, '', $f->getPathname());
    // Strip HTML/PHP comments before scanning dialogs
    $stripped = preg_replace('/\/\*.*?\*\/|<!--.*?-->|\/\/[^\r\n]*/s', '', $content);
    if (preg_match('/(?<![\.\w])(?:window\.)?(?:confirm|alert|prompt)\s*\(/', (string)$stripped)) {
        $nativeDialogs[] = $rel;
    }
    if (preg_match('/[\x{1F300}-\x{1FAFF}]/u', $content)) {
        $emojiFiles[] = $rel;
    }
    if (preg_match('/(?<!asset_url\(\')\/Public\/uploads\//', $content)) {
        $hardcodedUploads[] = $rel;
    }
}
assert_check('Zero native confirm()/alert()/prompt() in views/', empty($nativeDialogs));
assert_check('Zero colorful surrogate-pair emojis in views/', empty($emojiFiles));
assert_check('Zero hardcoded /Public/uploads/ paths in views/', empty($hardcodedUploads));
assert_check('uemp_icon(upload) returns SVG element', str_starts_with(uemp_icon('upload', 15), '<svg'));
if (!empty($nativeDialogs)) echo '  -> dialogs: ' . implode(', ', $nativeDialogs) . "\n";
if (!empty($emojiFiles)) echo '  -> emojis: ' . implode(', ', $emojiFiles) . "\n";
if (!empty($hardcodedUploads)) echo '  -> uploads: ' . implode(', ', $hardcodedUploads) . "\n";

// 15. Required controller syntax & security-policy files exist
assert_check('phpstan.neon.dist present', is_file(dirname(__DIR__) . '/phpstan.neon.dist'));
assert_check('.gitleaks.toml present', is_file(dirname(__DIR__) . '/.gitleaks.toml'));
assert_check('views/auth/mfa_verify.php present', is_file(dirname(__DIR__) . '/views/auth/mfa_verify.php'));

echo "\nSECURITY REGRESSION SUMMARY: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
