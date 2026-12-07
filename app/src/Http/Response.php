<?php
declare(strict_types=1);

namespace Ilmu\Http;

final class Response
{
    public static function securityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        // Safe default for every dynamic page/API response. Media controllers
        // override this with a private browser cache to make Prev/Next instant.
        header('Cache-Control: private, max-age=0, no-store');
        header('Pragma: no-cache');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: DENY');
        header("Permissions-Policy: geolocation=(), camera=(), microphone=()");
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'wasm-unsafe-eval' https://www.dropbox.com https://cdn.jsdelivr.net; worker-src 'self' blob: https://cdn.jsdelivr.net; child-src 'self' blob: https://cdn.jsdelivr.net; font-src 'self'; connect-src 'self' https://cdn.jsdelivr.net https://tessdata.projectnaptha.com; frame-src https://www.dropbox.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header_remove('X-Powered-By');
    }

    public static function html(string $html, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    }

    /** @param array<string,mixed> $data */
    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function error(string $code, string $messageKey, int $status, ?string $requestId = null): void
    {
        self::json(['error' => [
            'code' => $code,
            'message_key' => $messageKey,
            'request_id' => $requestId ?? '',
        ]], $status);
    }

    public static function redirect(string $to, int $status = 303): void
    {
        http_response_code($status);
        header('Location: ' . $to);
    }

    public static function file(string $path, string $mime, ?string $downloadName = null, bool $deleteAfter = false): void
    {
        if (!is_file($path)) {
            self::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        $size = filesize($path) ?: 0;
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('Cache-Control: private, max-age=0, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($downloadName !== null) {
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
        }
        $fp = fopen($path, 'rb');
        if ($fp !== false) {
            fpassthru($fp);
            fclose($fp);
        }
        if ($deleteAfter) {
            @unlink($path);
        }
    }
}
