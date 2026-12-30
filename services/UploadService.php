<?php
/**
 * University Election Management Platform (UEMP)
 * Centralized Secure Image Upload Service
 *
 * Defends against:
 * - User-controlled file extension spoofing / polyglot PHP RCE
 * - Corrupt or non-image payloads & decompression bombs
 * - Path traversal in deletion or replacement
 * - Orphaned files on failed DB transactions
 */

if (!defined('UEMP_ALLOWED')) {
    http_response_code(403);
    exit('No direct script access allowed');
}

class UploadService {
    private const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    private const IMAGETYPE_MAP = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    private const MAX_DIMENSION = 4096;

    /**
     * Validate and store an uploaded image securely inside UPLOAD_DIR.
     *
     * @param array  $file       Entry from $_FILES
     * @param int    $max_bytes  Maximum allowed file size in bytes
     * @param string $prefix     Safe filename prefix (e.g. 'avatar_1_', 'cand_')
     * @return array{ok: bool, filename: ?string, error: string}
     */
    public static function storeImage(array $file, int $max_bytes = 2097152, string $prefix = ''): array {
        if (!isset($file['error'], $file['tmp_name'], $file['size'])) {
            return ['ok' => false, 'filename' => null, 'error' => 'missing_file'];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'filename' => null, 'error' => 'file_upload_failed'];
        }

        $tmp = (string)$file['tmp_name'];
        $size = (int)$file['size'];

        if (!is_uploaded_file($tmp)) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_upload'];
        }

        if ($size <= 0 || $size > $max_bytes) {
            return ['ok' => false, 'filename' => null, 'error' => 'file_too_large'];
        }

        // 1. Validate MIME type from actual file bytes
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = $finfo ? (string)finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!array_key_exists($mime_type, self::MIME_EXTENSION_MAP)) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_file_type'];
        }

        // Extension is ALWAYS derived from verified MIME type, NEVER from user filename
        $extension = self::MIME_EXTENSION_MAP[$mime_type];

        // 2. Verify image header, format match, and safe dimensions
        $info = @getimagesize($tmp);
        if ($info === false || empty($info[0]) || empty($info[1]) || !isset($info[2])) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_file_type'];
        }

        $width = (int)$info[0];
        $height = (int)$info[1];
        $image_type = (int)$info[2];

        if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_image_dimensions'];
        }

        if (!isset(self::IMAGETYPE_MAP[$image_type]) || self::IMAGETYPE_MAP[$image_type] !== $extension) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_file_type'];
        }

        // 3. Ensure upload directory exists
        if (!is_dir(UPLOAD_DIR)) {
            if (!mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
                return ['ok' => false, 'filename' => null, 'error' => 'file_upload_failed'];
            }
        }

        // Sanitize prefix and generate unpredictable filename
        $safe_prefix = preg_replace('/[^a-zA-Z0-9_\-]/', '', $prefix) ?? '';
        $filename = $safe_prefix . bin2hex(random_bytes(16)) . '.' . $extension;
        $dest = UPLOAD_DIR . '/' . $filename;

        // 4. Re-encode with GD when available (strips EXIF/GPS & destroys polyglot payloads)
        if (extension_loaded('gd')) {
            $reencoded = self::reencodeWithGd($tmp, $dest, $extension);
            if ($reencoded) {
                @chmod($dest, 0644);
                return ['ok' => true, 'filename' => $filename, 'error' => ''];
            }
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_file_type'];
        }

        // Fallback when GD extension is unavailable: reject embedded PHP/HTML script tags
        $raw = @file_get_contents($tmp);
        if ($raw === false || preg_match('/<\?(?:php|=)|\<\s*script\b/i', $raw)) {
            return ['ok' => false, 'filename' => null, 'error' => 'invalid_file_type'];
        }

        if (!move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'filename' => null, 'error' => 'file_upload_failed'];
        }

        @chmod($dest, 0644);
        return ['ok' => true, 'filename' => $filename, 'error' => ''];
    }

    /**
     * Validate a stored upload filename (strict basename + allowed image extension).
     */
    public static function isValidFilename(?string $filename): bool {
        if ($filename === null || $filename === '') {
            return false;
        }
        return (bool)preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp)$/i', $filename);
    }

    /**
     * Safely delete an uploaded file inside UPLOAD_DIR (blocks path traversal).
     */
    public static function delete(?string $filename): bool {
        if (!self::isValidFilename($filename)) {
            return false;
        }
        $upload_root = realpath(UPLOAD_DIR);
        $target = realpath(UPLOAD_DIR . '/' . basename((string)$filename));
        if ($upload_root === false || $target === false) {
            return false;
        }
        if (strpos($target, $upload_root . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        return is_file($target) ? @unlink($target) : false;
    }

    /**
     * Re-encode an image via GD to strip metadata and neutralize polyglots.
     */
    private static function reencodeWithGd(string $src, string $dest, string $extension): bool {
        $img = null;
        if ($extension === 'jpg' && function_exists('imagecreatefromjpeg')) {
            $img = @imagecreatefromjpeg($src);
            if ($img) {
                $ok = @imagejpeg($img, $dest, 88);
                imagedestroy($img);
                return $ok;
            }
        } elseif ($extension === 'png' && function_exists('imagecreatefrompng')) {
            $img = @imagecreatefrompng($src);
            if ($img) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = @imagepng($img, $dest, 6);
                imagedestroy($img);
                return $ok;
            }
        } elseif ($extension === 'webp' && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($src);
            if ($img) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = @imagewebp($img, $dest, 86);
                imagedestroy($img);
                return $ok;
            }
        }
        return false;
    }
}
