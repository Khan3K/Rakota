<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Config;
use Ilmu\Http\Request;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Files\FileStore;

final class SessionService
{
    public const COOKIE = 'ilmu_sid';
    public const WORKSPACE = 'ilmu_ws';

    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files
    ) {
    }

    public function workspaceId(Request $request): string
    {
        $id = $_COOKIE[self::WORKSPACE] ?? '';
        if (is_string($id) && preg_match('/^[a-f0-9]{64}$/', $id)) {
            return $id;
        }
        $id = bin2hex(random_bytes(32));
        setcookie(self::WORKSPACE, $id, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::WORKSPACE] = $id;
        return $id;
    }

    public function open(Request $request, string $id): ?array
    {
        $session = $this->repo->session($id);
        if ($session === null || (int) $session['is_semester'] !== 1) {
            return null;
        }
        if (!hash_equals((string) $session['workspace_id'], $this->workspaceId($request))) {
            return null;
        }
        $this->repo->updateSession($id, ['last_opened_at' => time()]);
        $this->setCookie($id, (int) $session['expires_at'], $request->isSecure());
        return $this->repo->session($id);
    }

    public function current(Request $request): ?array
    {
        $id = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/', $id)) {
            return null;
        }
        $session = $this->repo->session($id);
        if ($session === null) {
            return null;
        }
        if ((int) $session['expires_at'] < time()) {
            $this->purge($id);
            return null;
        }
        return $session;
    }

    public function create(Request $request, bool $sample = false, array $opts = []): array
    {
        $id = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $now = time();
        $days = max(1, (int) ($opts['days'] ?? Config::int('SEMESTER_RETENTION_DAYS', 30)));
        $hours = $days * 24;
        $ua = (string) ($request->server['HTTP_USER_AGENT'] ?? '');
        $uaClass = preg_match('/Mobile|Android|iPhone|iPad/i', $ua) ? 'mobile' : 'desktop';
        $this->repo->createSession([
            'id' => $id,
            'csrf_token' => $csrf,
            'created_at' => $now,
            'expires_at' => $now + $hours * 3600,
            'locale' => Config::get('DEFAULT_LOCALE', 'en'),
            'timezone' => Config::get('TIMEZONE_DEFAULT', 'Asia/Kuala_Lumpur'),
            'is_sample' => $sample ? 1 : 0,
            'is_test' => 0,
            'grace_min' => Config::int('DEFAULT_GRACE_MIN', 10),
            'ip_hash' => $request->ipHash(),
            'ua_class' => $uaClass,
            'name' => $opts['name'] ?? 'My semester',
            'workspace_id' => $this->workspaceId($request),
            'is_semester' => 1,
            'last_opened_at' => $now,
        ]);
        $this->setCookie($id, $now + $hours * 3600, $request->isSecure());
        return $this->repo->session($id) ?? [];
    }

    public function setCookie(string $id, int $expires, bool $secure): void
    {
        setcookie(self::COOKIE, $id, [
            'expires' => $expires,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $id;
    }

    public function clearCookie(): void
    {
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[self::COOKIE]);
    }

    public function purge(string $id): void
    {
        $this->files->purgeSession($id);
        $st = $this->repo->pdo()->prepare('SELECT path FROM exports WHERE session_id = ?');
        $st->execute([$id]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) ?: [] as $path) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
        // photo_text and photo_text_fts have no FK to sessions, so clean them here.
        $pdo = $this->repo->pdo();
        $pdo->prepare('DELETE FROM photo_text WHERE session_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM photo_text_fts WHERE session_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM ai_jobs WHERE session_id = ?')->execute([$id]);
        $this->repo->deleteSession($id);
    }

    public function purgeExpired(): int
    {
        $n = 0;
        foreach ($this->repo->expiredSessions() as $id) {
            $this->purge((string) $id);
            $n++;
        }
        return $n;
    }
}
