<?php
/**
 * University Election Management Platform (UEMP)
 * Pure-PHP RFC 6238 TOTP MFA Service (no external dependencies)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

class TotpService {
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string {
        return self::base32Encode(random_bytes(max(16, $bytes)));
    }

    public static function base32Encode(string $data): string {
        $binary = '';
        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($binary, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= self::ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $encoded): string {
        $encoded = strtoupper(preg_replace('/[^A-Z2-7]/', '', $encoded));
        $binary = '';
        for ($i = 0, $len = strlen($encoded); $i < $len; $i++) {
            $pos = strpos(self::ALPHABET, $encoded[$i]);
            if ($pos === false) continue;
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    public static function getCode(string $base32_secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string {
        $time = $timestamp ?? time();
        $counter = intdiv($time, $period);
        $bin_counter = pack('N*', 0) . pack('N*', $counter);
        $key = self::base32Decode($base32_secret);
        $hash = hash_hmac('sha1', $bin_counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        return str_pad((string)($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function verifyCode(string $base32_secret, string $code, int $window = 1, ?int $timestamp = null): bool {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }
        $time = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::getCode($base32_secret, $time + ($i * 30)), $code)) {
                return true;
            }
        }
        return false;
    }

    public static function provisioningUri(string $base32_secret, string $account_email, string $issuer = 'UEMP'): string {
        $label = rawurlencode($issuer . ':' . $account_email);
        return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($base32_secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /**
     * @return array{plain: string[], hashes: string[]}
     */
    public static function generateRecoveryCodes(int $count = 8): array {
        $plain = [];
        $hashes = [];
        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(bin2hex(random_bytes(5)));
            $plain[] = $code;
            $hashes[] = password_hash($code, PASSWORD_DEFAULT);
        }
        return ['plain' => $plain, 'hashes' => $hashes];
    }

    public static function encryptSecret(string $plain_secret): string {
        $key = hash('sha256', (defined('APP_KEY') ? APP_KEY : 'uemp-fallback') . ':mfa', true);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain_secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Failed to encrypt TOTP secret.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(string $encoded): ?string {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $key = hash('sha256', (defined('APP_KEY') ? APP_KEY : 'uemp-fallback') . ':mfa', true);
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}
