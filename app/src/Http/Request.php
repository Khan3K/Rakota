<?php
declare(strict_types=1);

namespace Ilmu\Http;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $server,
        public readonly string $body
    ) {
    }

    public static function capture(): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');
        if ($path === '//') {
            $path = '/';
        }
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $_POST,
            $_FILES,
            $_SERVER,
            (string) file_get_contents('php://input')
        );
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function input(string $key, ?string $default = null): ?string
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? null;
        return is_string($v) ? $v : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return $v === null || $v === '' ? $default : (int) $v;
    }

    public function bool(string $key): bool
    {
        $v = $this->input($key);
        return in_array($v, ['1', 'on', 'true', 'yes'], true);
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : [];
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string) ($this->server[$key] ?? '');
    }

    public function isSecure(): bool
    {
        if (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off') {
            return true;
        }
        // Respect reverse-proxy / CDN headers instead of hardcoding a hostname.
        $proto = strtolower(trim(explode(',', (string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($proto === 'https') {
            return true;
        }
        return strtolower((string) ($this->server['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
    }

    public function ip(): string
    {
        $forwarded = $this->header('X-Forwarded-For');
        if ($forwarded !== '') {
            return trim(explode(',', $forwarded)[0]);
        }
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function ipHash(): string
    {
        $salt = \Ilmu\Config::get('IP_HASH_SALT', 'ilmu');
        return substr(hash('sha256', $salt . '|' . date('Y-m-d') . '|' . $this->ip()), 0, 32);
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('Accept');
        if (str_contains($accept, 'application/json')) {
            return true;
        }
        if (str_contains($accept, 'text/html')) {
            return false;
        }
        return str_starts_with($this->path, '/api/') || str_starts_with($this->path, '/photo/');
    }
}
