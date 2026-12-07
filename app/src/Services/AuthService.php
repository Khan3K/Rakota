<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Infra\Db\Repo;
use RuntimeException;

/**
 * Email + password accounts. A logged-in user is bound to a stable workspace
 * (the same one on every device), so their semesters, photos and the linked
 * Dropbox account follow them wherever they sign in.
 */
final class AuthService
{
    private const TOKEN_TTL = 3600 * 24 * 14; // remember-me: 14 days

    public function __construct(private readonly Repo $repo)
    {
    }

    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** @return array<string,mixed>|null user row */
    public function userByEmail(string $email): ?array
    {
        $st = $this->repo->pdo()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([mb_strtolower(trim($email), 'UTF-8')]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** @return array<string,mixed>|null user row */
    public function userById(int $id): ?array
    {
        $st = $this->repo->pdo()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /**
     * Create an account. On success the caller should adopt the user's workspace.
     * @return array{user:array<string,mixed>,adopted:string|null} adopted = previous workspace id whose data was merged
     */
    public function register(string $email, string $password, string $displayName, string $currentWorkspace): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            throw new RuntimeException('E_EMAIL');
        }
        if (strlen($password) < 8 || strlen($password) > 200) {
            throw new RuntimeException('E_PASSWORD');
        }
        if ($this->userByEmail($email) !== null) {
            throw new RuntimeException('E_TAKEN');
        }
        // A workspace can only belong to one account. If this browser is
        // already tied to another account (for example after creating one
        // account and then trying to create a second one), use a fresh
        // workspace instead of failing with a database error.
        $workspace = trim($currentWorkspace);
        if (!preg_match('/^[a-f0-9]{64}$/', $workspace)) {
            $workspace = bin2hex(random_bytes(32));
        } else {
            $st = $this->repo->pdo()->prepare('SELECT 1 FROM users WHERE workspace_id = ? LIMIT 1');
            $st->execute([$workspace]);
            if ($st->fetchColumn()) {
                $workspace = bin2hex(random_bytes(32));
            }
        }
        $name = trim($displayName);
        $st = $this->repo->pdo()->prepare('INSERT INTO users(email, password_hash, display_name, workspace_id, created_at) VALUES(?,?,?,?,?)');
        $st->execute([$email, $this->hashPassword($password), $name !== '' ? mb_substr($name, 0, 80) : null, $workspace, time()]);
        return ['user' => $this->userByEmail($email), 'adopted' => null, 'workspace' => $workspace];
    }

    public function isVerified(array $user): bool
    {
        return !empty($user['email_verified_at']);
    }

    public function markVerified(int $userId): void
    {
        $st = $this->repo->pdo()->prepare('UPDATE users SET email_verified_at = ?, verify_token = NULL, verify_expires = NULL, verify_code = NULL, verify_code_expires = NULL, verify_attempts = 0 WHERE id = ?');
        $st->execute([time(), $userId]);
    }

    /**
     * Create a confirmation link + 6-digit code. The link token is reused
     * until it expires, so an older email still works after a resend.
     *
     * @return array{token:string,code:string,expires:int}
     */
    public function createVerification(int $userId, string $email): array
    {
        $st = $this->repo->pdo()->prepare('SELECT verify_token, verify_expires FROM users WHERE id = ?');
        $st->execute([$userId]);
        $row = $st->fetch() ?: [];
        $token = (string) ($row['verify_token'] ?? '');
        $expires = (int) ($row['verify_expires'] ?? 0);
        if (!preg_match('/^[a-f0-9]{64}$/', $token) || $expires < time() + 300) {
            $token = bin2hex(random_bytes(32));
            $expires = time() + 172800;
        }
        $code = (string) random_int(100000, 999999);
        $st = $this->repo->pdo()->prepare('UPDATE users SET verify_token = ?, verify_expires = ?, verify_code = ?, verify_code_expires = ?, verify_sent_at = ?, verify_attempts = 0 WHERE id = ?');
        $st->execute([$token, $expires, password_hash($code, PASSWORD_DEFAULT), time() + 172800, time(), $userId]);
        return ['token' => $token, 'code' => $code, 'expires' => $expires];
    }

    /** Confirm an email with the 6-digit code instead of the link. */
    public function verifyCode(string $email, string $code): ?array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $code = (string) preg_replace('/\D+/', '', $code);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $st = $this->repo->pdo()->prepare('SELECT * FROM users WHERE email = ? AND email_verified_at IS NULL LIMIT 1');
        $st->execute([$email]);
        $user = $st->fetch();
        if (!$user || (string) ($user['verify_code'] ?? '') === '') {
            return null;
        }
        if ((int) ($user['verify_code_expires'] ?? 0) < time()) {
            return null;
        }
        // Brute-force guard: after 5 wrong codes the user must resend.
        if ((int) ($user['verify_attempts'] ?? 0) >= 5) {
            return null;
        }
        $stored = (string) $user['verify_code'];
        $valid = (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2'))
            ? password_verify($code, $stored)
            : hash_equals($stored, hash('sha256', $code)); // legacy codes
        if (!$valid) {
            $this->repo->pdo()->prepare('UPDATE users SET verify_attempts = verify_attempts + 1 WHERE id = ?')->execute([(int) $user['id']]);
            return null;
        }
        $this->markVerified((int) $user['id']);
        return $this->userById((int) $user['id']);
    }

    /** @return array<string,mixed>|null user row when the token is valid */
    public function verifyEmail(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $st = $this->repo->pdo()->prepare('SELECT * FROM users WHERE verify_token = ? AND verify_expires > ? LIMIT 1');
        $st->execute([$token, time()]);
        $user = $st->fetch();
        if (!$user) {
            return null;
        }
        $this->markVerified((int) $user['id']);
        return $this->userById((int) $user['id']);
    }

    /** Avoid spamming the same mailbox more than once a minute. */
    public function canResend(int $userId): bool
    {
        $st = $this->repo->pdo()->prepare('SELECT verify_sent_at FROM users WHERE id = ?');
        $st->execute([$userId]);
        $last = (int) ($st->fetchColumn() ?: 0);
        return time() - $last >= 60;
    }

    /** @return array<string,mixed>|null user row on success */
    public function login(string $email, string $password, string $currentWorkspace): ?array
    {
        $user = $this->userByEmail($email);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }
        if (!empty($user['banned_at'])) {
            return null;
        }
        // Rehash on login if the algorithm cost changed.
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $st = $this->repo->pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $st->execute([$this->hashPassword($password), (int) $user['id']]);
        }
        $st = $this->repo->pdo()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?');
        $st->execute([time(), (int) $user['id']]);
        // If this browser arrived with an empty/anonymous workspace that has real
        // content, adopt the user's own workspace so they see their data.
        return $user;
    }

    public function logout(int $userId): void
    {
        $st = $this->repo->pdo()->prepare('DELETE FROM login_tokens WHERE email = (SELECT email FROM users WHERE id = ?) AND purpose = ?');
        $st->execute([$userId, 'remember']);
    }

    /** Issue a login token. TTL can be shorter for browser-session logins. */
    public function issueToken(string $email, string $purpose = 'remember', ?int $ttl = null): string
    {
        // self-clean: used and expired tokens never accumulate
        $st = $this->repo->pdo()->prepare('DELETE FROM login_tokens WHERE used = 1 OR expires_at < ?');
        $st->execute([time() - 86400]);
        $token = bin2hex(random_bytes(32));
        $st = $this->repo->pdo()->prepare('INSERT INTO login_tokens(token, email, purpose, expires_at, created_at) VALUES(?,?,?,?,?)');
        $st->execute([$token, mb_strtolower(trim($email), 'UTF-8'), $purpose, time() + ($ttl ?? self::TOKEN_TTL), time()]);
        return $token;
    }

    /** @return array<string,mixed>|null user row if the token is valid */
    public function userByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $st = $this->repo->pdo()->prepare('SELECT u.*, t.expires_at AS token_expires_at FROM login_tokens t JOIN users u ON lower(u.email) = lower(t.email) WHERE t.token = ? AND t.purpose = ? AND t.used = 0 AND u.banned_at IS NULL AND u.email_verified_at IS NOT NULL');
        $st->execute([$token, 'remember']);
        $row = $st->fetch();
        if (!$row || (int) ($row['token_expires_at'] ?? 0) < time()) {
            return null;
        }
        return $row;
    }

    public function consumeToken(string $token): void
    {
        $st = $this->repo->pdo()->prepare('UPDATE login_tokens SET used = 1 WHERE token = ?');
        $st->execute([$token]);
    }

    /** Ban: the user can no longer sign in; existing remember tokens die. */
    public function ban(int $userId): bool
    {
        $st = $this->repo->pdo()->prepare('UPDATE users SET banned_at = ? WHERE id = ?');
        $st->execute([time(), $userId]);
        $this->revokeTokens($userId);
        return $st->rowCount() > 0;
    }

    public function unban(int $userId): bool
    {
        $st = $this->repo->pdo()->prepare('UPDATE users SET banned_at = NULL WHERE id = ?');
        $st->execute([$userId]);
        return $st->rowCount() > 0;
    }

    /** Admin-set temporary password. Returns false for unknown users. */
    public function resetPassword(int $userId, string $newPassword): bool
    {
        if (strlen($newPassword) < 8) {
            throw new RuntimeException('E_PASSWORD');
        }
        $st = $this->repo->pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $st->execute([$this->hashPassword($newPassword), $userId]);
        $this->revokeTokens($userId);
        return $st->rowCount() > 0;
    }

    /** Delete the account and everything its workspace owns. */
    public function deleteAccount(int $userId, \Ilmu\Infra\Files\FileStore $files, \Ilmu\Services\SessionService $sessions): bool
    {
        $user = $this->userById($userId);
        if ($user === null) {
            return false;
        }
        $workspace = (string) $user['workspace_id'];
        // purge every semester in the workspace (photos, files, exports)
        $st = $this->repo->pdo()->prepare('SELECT id FROM sessions WHERE workspace_id = ?');
        $st->execute([$workspace]);
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) ?: [] as $sessionId) {
            $sessions->purge((string) $sessionId);
        }
        // dropbox link + oauth states + login tokens
        $this->repo->pdo()->prepare('DELETE FROM dropbox_accounts WHERE workspace_id = ?')->execute([$workspace]);
        $this->repo->pdo()->prepare('DELETE FROM oauth_states WHERE workspace_id = ?')->execute([$workspace]);
        $this->repo->pdo()->prepare('DELETE FROM course_map WHERE workspace_id = ?')->execute([$workspace]);
        $this->repo->pdo()->prepare('DELETE FROM blocked_files WHERE workspace_id = ?')->execute([$workspace]);
        $this->repo->pdo()->prepare('DELETE FROM login_tokens WHERE lower(email) = lower(?)')->execute([(string) $user['email']]);
        $this->repo->pdo()->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        return true;
    }

    private function revokeTokens(int $userId): void
    {
        $st = $this->repo->pdo()->prepare('DELETE FROM login_tokens WHERE lower(email) = (SELECT lower(email) FROM users WHERE id = ?)');
        $st->execute([$userId]);
    }
}
