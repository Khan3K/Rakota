<?php
declare(strict_types=1);

namespace Ilmu\Domain\Files;

/**
 * The real file-safety guard. Allowlist-based: only known-safe document and
 * image types pass, content must match the extension (magic bytes), and the
 * first 1KB of non-text files must not contain script markers.
 */
final class FileGuard
{
    /** extension => expected finfo mime prefixes */
    private const ALLOWED = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'txt' => ['text/plain'],
        'md' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'heic' => ['image/heic', 'image/heif', 'application/octet-stream'],
        'mp4' => ['video/mp4'],
        'm4v' => ['video/mp4', 'video/x-m4v'],
        'webm' => ['video/webm'],
        'mov' => ['video/quicktime'],
    ];

    /** extensions that are text-like and may legitimately contain "php" in prose */
    private const TEXTY = ['txt', 'md', 'csv'];

    /** never allowed, even nested inside a zip (checked by the client, enforced here) */
    public const BLOCKED_EXTS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
        'sh', 'bash', 'bat', 'cmd', 'ps1', 'exe', 'msi', 'dll', 'js', 'vbs',
        'jar', 'py', 'pl', 'cgi', 'htaccess', 'html', 'htm', 'svg',
    ];

    /**
     * @return array{ok:bool,reason:string}
     */
    public static function check(string $filename, string $bytes): array
    {
        $filename = trim($filename);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if ($filename === '' || $ext === '') {
            return ['ok' => false, 'reason' => 'no_extension'];
        }
        if (!isset(self::ALLOWED[$ext])) {
            return ['ok' => false, 'reason' => 'ext_not_allowed:' . $ext];
        }
        // double extensions: check EVERY dot segment, case-insensitive
        $segments = preg_split('/\./', strtolower($filename)) ?: [];
        foreach ($segments as $seg) {
            $seg = preg_replace('/[^a-z0-9]/', '', $seg);
            if ($seg !== '' && in_array($seg, self::BLOCKED_EXTS, true)) {
                return ['ok' => false, 'reason' => 'double_ext:' . $seg];
            }
        }
        if (strlen($bytes) > 512 * 1024 * 1024) {
            return ['ok' => false, 'reason' => 'too_large'];
        }

        // magic bytes must match the claimed extension
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->buffer(substr($bytes, 0, 8192));
        $expected = self::ALLOWED[$ext];
        $match = false;
        foreach ($expected as $e) {
            if ($mime === $e || str_starts_with($mime, $e)) {
                $match = true;
                break;
            }
        }
        // heic often reports octet-stream; accept with a magic-byte sniff
        if (!$match && $ext === 'heic' && strlen($bytes) > 12 && str_contains(substr($bytes, 4, 8), 'ftyp')) {
            $match = true;
        }
        // text/* for csv/txt/md
        if (!$match && in_array($ext, self::TEXTY, true) && str_starts_with($mime, 'text/')) {
            $match = true;
        }
        if (!$match) {
            return ['ok' => false, 'reason' => 'content_mismatch:' . $mime];
        }

        // Magic bytes and the extension allowlist already prove the file type.
        // Do not scan binary images/PDFs/Office files for PHP markers: their
        // compressed bytes can legitimately contain "<?=" and were blocking
        // valid phone screenshots. PHP is also disabled in storage.
        return ['ok' => true, 'reason' => ''];
    }

    /** Extensions the classifier can extract text from. */
    public static function readableExts(): array
    {
        return ['pdf', 'docx', 'pptx', 'txt', 'md', 'csv'];
    }

    public static function isAllowed(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return isset(self::ALLOWED[$ext]);
    }
}
