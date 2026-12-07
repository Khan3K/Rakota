<?php
declare(strict_types=1);

namespace Ilmu\Infra\Dbx;

use RuntimeException;

/**
 * Minimal Dropbox API v2 client with OAuth2 + PKCE (no app secret needed).
 * Tokens are stored per workspace in dropbox_accounts and refreshed as needed.
 */
final class DropboxClient
{
    private const API = 'https://api.dropboxapi.com/2';
    private const CONTENT = 'https://content.dropboxapi.com/2';
    private const AUTH = 'https://www.dropbox.com/oauth2/authorize';
    private const TOKEN_URL = 'https://api.dropboxapi.com/oauth2/token';
    private const SCOPE = 'account_info.read files.metadata.read files.metadata.write files.content.read files.content.write';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** Public OAuth client id. Configure it via DROPBOX_APP_KEY in .env. */
    public static function appKey(): string
    {
        return (string) \Ilmu\Config::get('DROPBOX_APP_KEY', '');
    }

    /** True when a Dropbox app key has been configured. */
    public static function isConfigured(): bool
    {
        return self::appKey() !== '';
    }

    /** @return array{url:string,state:string} */
    public function startAuth(string $workspaceId, string $redirectUri): array
    {
        $state = bin2hex(random_bytes(16));
        $verifier = bin2hex(random_bytes(32));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        // Expire stale entries globally (10-minute TTL). We do NOT delete this
        // workspace's other pending states: a consent screen opened in another tab
        // must still be able to complete.
        $st = $this->pdo->prepare('DELETE FROM oauth_states WHERE created_at < ?');
        $st->execute([time() - 600]);
        $st = $this->pdo->prepare('INSERT INTO oauth_states(state, verifier, workspace_id, created_at) VALUES(?,?,?,?)');
        $st->execute([$state, $verifier, $workspaceId, time()]);
        $params = http_build_query([
            'client_id' => self::appKey(),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'token_access_type' => 'offline',
            // Ask for exactly the scopes this app needs, including write.
            // force_reapprove makes old read-only grants show a fresh consent
            // screen instead of silently reusing the old token.
            'scope' => self::SCOPE,
            'force_reapprove' => 'true',
        ]);
        return ['url' => self::AUTH . '?' . $params, 'state' => $state];
    }

    /** Exchange the authorization code for tokens and store the account. */
    public function finishAuth(string $workspaceId, string $code, string $redirectUri, string $state): array
    {
        $st = $this->pdo->prepare('SELECT verifier FROM oauth_states WHERE state = ? AND workspace_id = ?');
        $st->execute([$state, $workspaceId]);
        $verifier = $st->fetchColumn();
        if (!is_string($verifier) || $verifier === '') {
            throw new RuntimeException('oauth_state');
        }
        // consume the state (one-time use) before exchanging
        $st = $this->pdo->prepare('DELETE FROM oauth_states WHERE state = ? AND workspace_id = ?');
        $st->execute([$state, $workspaceId]);
        $res = $this->httpForm(self::TOKEN_URL, [
            'code' => $code,
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
            'client_id' => self::appKey(),
            'redirect_uri' => $redirectUri,
        ]);
        if (!isset($res['access_token'])) {
            throw new RuntimeException('oauth_exchange');
        }
        $account = $this->apiCall('POST', self::API . '/users/get_current_account', [], $res['access_token']);
        $accountId = (string) ($account['account_id'] ?? '');
        $email = isset($account['email']) ? (string) $account['email'] : null;
        $name = isset($account['name']['display_name']) ? (string) $account['name']['display_name'] : null;
        $this->storeAccount($workspaceId, $accountId, $email, $name, $res);
        // If Dropbox omitted the scope field, verify write access once and
        // record it so the UI does not ask for a pointless second reconnect.
        $stored = $this->account($workspaceId);
        if (($stored['has_write'] ?? null) === null && $this->canWrite($workspaceId)) {
            try {
                $st = $this->pdo->prepare("UPDATE dropbox_accounts SET scope = COALESCE(NULLIF(scope, ''), ?), needs_reconnect = 0, reconnect_reason = NULL WHERE workspace_id = ?");
                $st->execute(['files.content.write', $workspaceId]);
            } catch (\Throwable) {
            }
            $stored = $this->account($workspaceId);
        }
        return [
            'account_id' => $accountId,
            'email' => $email,
            'name' => $name,
            'scope' => $stored['scope'] ?? null,
            'has_write' => $stored['has_write'] ?? null,
            'needs_reconnect' => $stored['needs_reconnect'] ?? false,
        ];
    }

    public function disconnect(string $workspaceId): bool
    {
        $st = $this->pdo->prepare('DELETE FROM dropbox_accounts WHERE workspace_id = ?');
        $st->execute([$workspaceId]);
        return $st->rowCount() > 0;
    }

    /** @return array<string,mixed>|null */
    public function account(string $workspaceId): ?array
    {
        $st = $this->pdo->prepare('SELECT account_id, email, display_name, scope, needs_reconnect, reconnect_reason FROM dropbox_accounts WHERE workspace_id = ?');
        $st->execute([$workspaceId]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $scope = trim((string) ($row['scope'] ?? ''));
        $hasWrite = $this->scopeHasWrite($scope);
        $row['name'] = $row['display_name'] ?? null;
        $row['scope'] = $scope !== '' ? $scope : null;
        $row['has_write'] = $hasWrite;
        // Old tokens have no stored scope. Treat them as needing reconnect so
        // the UI offers a one-tap fresh grant before sync-out.
        $row['needs_reconnect'] = ((int) ($row['needs_reconnect'] ?? 0) === 1)
            || $hasWrite === false
            || $hasWrite === null;
        return $row;
    }

    /** True/false when the scope is known; null when the token predates scope storage. */
    private function scopeHasWrite(string $scope): ?bool
    {
        if (trim($scope) === '') {
            return null;
        }
        return (bool) preg_match('/(?:^|\s)files\.content\.write(?:\s|$)/', $scope);
    }

    /** Mark the stored connection so every page shows Reconnect, not a silent failure. */
    public function markNeedsReconnect(string $workspaceId, string $reason): void
    {
        try {
            $reason = mb_substr(trim($reason) !== '' ? $reason : 'reconnect_required', 0, 200);
            $st = $this->pdo->prepare('UPDATE dropbox_accounts SET needs_reconnect = 1, reconnect_reason = ?, updated_at = ? WHERE workspace_id = ?');
            $st->execute([$reason, time(), $workspaceId]);
        } catch (\Throwable) {
        }
    }

    /** List folder contents; returns entries with name, path, size, type. */
    public function listFolder(string $workspaceId, string $path = ''): array
    {
        $token = $this->freshToken($workspaceId);
        $res = $this->apiCall('POST', self::API . '/files/list_folder', ['path' => $path === '' ? '' : $path, 'limit' => 200], $token, $workspaceId);
        $out = [];
        foreach (($res['entries'] ?? []) as $e) {
            $out[] = [
                'name' => (string) ($e['name'] ?? ''),
                'path' => (string) ($e['path_lower'] ?? ''),
                'type' => ($e['.tag'] ?? '') === 'folder' ? 'folder' : 'file',
                'bytes' => (int) ($e['size'] ?? 0),
                'ext' => strtolower(pathinfo((string) ($e['name'] ?? ''), PATHINFO_EXTENSION)),
            ];
        }
        usort($out, fn ($a, $b) => ($a['type'] === $b['type']) ? strcasecmp($a['name'], $b['name']) : ($a['type'] === 'folder' ? -1 : 1));
        return $out;
    }

    /**
     * Long-poll for changes in a folder (real-time sync). Returns when Dropbox
     * reports changes or after ~timeout seconds. Returns ['changes'=>bool, 'cursor'=>?string].
     */
    public function longpoll(string $workspaceId, string $path, ?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            // first call: get a cursor for the current state, no waiting
            $token = $this->freshToken($workspaceId);
            $res = $this->apiCall('POST', self::API . '/files/list_folder/get_latest_cursor', ['path' => $path], $token, $workspaceId);
            return ['changes' => false, 'cursor' => (string) ($res['cursor'] ?? '')];
        }
        $token = $this->freshToken($workspaceId);
        $ch = curl_init('https://notify.dropboxapi.com/2/files/list_folder/longpoll');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['cursor' => $cursor, 'timeout' => 25]),
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($data)) {
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                $this->markNeedsReconnect($workspaceId, $reason);
                throw new DropboxAuthException($reason, 'Dropbox watch token problem');
            }
            return ['changes' => false, 'cursor' => $cursor];
        }
        if (!empty($data['changes'])) {
            // cursor is consumed: fetch a fresh one so the next poll starts clean
            $fresh = $this->apiCall('POST', self::API . '/files/list_folder/get_latest_cursor', ['path' => ''], $token, $workspaceId);
            return ['changes' => true, 'cursor' => (string) ($fresh['cursor'] ?? $cursor)];
        }
        return ['changes' => false, 'cursor' => $cursor];
    }

    /** @param array<string,mixed> $meta */
    public function fileMetadata(string $workspaceId, string $path): array
    {
        $token = $this->freshToken($workspaceId);
        return $this->apiCall('POST', self::API . '/files/get_metadata', ['path' => $path], $token, $workspaceId);
    }

    /** Upload bytes to the user's Dropbox (creates/overwrites a path). */
    public function uploadFile(string $workspaceId, string $path, string $bytes, bool $overwrite = true): array
    {
        $token = $this->freshToken($workspaceId);
        $ch = curl_init(self::CONTENT . '/files/upload');
        $args = json_encode([
            'path' => $path,
            'mode' => $overwrite ? 'overwrite' : 'add',
            'autorename' => false,
            'mute' => true,
        ]);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . $args,
                'Content-Type: application/octet-stream',
            ],
            CURLOPT_POSTFIELDS => $bytes,
            CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            $this->logDropboxError('upload', $status, (string) $body, $path);
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                $this->markNeedsReconnect($workspaceId, $reason);
                throw new DropboxAuthException($reason, 'Dropbox write permission or token problem');
            }
            throw new \RuntimeException('upload_failed_' . $status);
        }
        return $data;
    }

    /** True when the stored token includes write permission. */
    public function canWrite(string $workspaceId): bool
    {
        $st = $this->pdo->prepare('SELECT scope FROM dropbox_accounts WHERE workspace_id = ?');
        $st->execute([$workspaceId]);
        $scope = (string) ($st->fetchColumn() ?: '');
        $known = $this->scopeHasWrite($scope);
        if ($known !== null) {
            return $known;
        }
        try {
            $token = $this->freshToken($workspaceId);
            // Unknown scope: probe by creating an existing folder. 200/409 = write OK.
            $this->apiCall('POST', self::API . '/files/create_folder_v2', ['path' => '/ILMU', 'autorename' => false], $token, $workspaceId);
            return true;
        } catch (DropboxAuthException) {
            return false;
        } catch (\Throwable $e) {
            return (bool) preg_match('/conflict|exists/i', $e->getMessage());
        }
    }

    /** Download bytes by path (for serving Dropbox-stored photos). */
    public function downloadByPath(string $workspaceId, string $path): string
    {
        $token = $this->freshToken($workspaceId);
        $ch = curl_init(self::CONTENT . '/files/download');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . json_encode(['path' => $path]),
            ],
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status < 200 || $status >= 300 || !is_string($body) || strlen($body) < 16) {
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                $this->markNeedsReconnect($workspaceId, $reason);
                throw new DropboxAuthException($reason, 'Dropbox read permission or token problem');
            }
            throw new \RuntimeException('download_failed');
        }
        return $body;
    }

    /** Create a folder in the user's Dropbox (no error if it exists). */
    public function createFolder(string $workspaceId, string $path): void
    {
        try {
            $token = $this->freshToken($workspaceId);
            $this->apiCall('POST', self::API . '/files/create_folder_v2', ['path' => $path, 'autorename' => false], $token, $workspaceId);
        } catch (DropboxAuthException $e) {
            // A permission/token problem must reach sync-out, not be swallowed.
            throw $e;
        } catch (\Throwable) {
            // exists already or transient — folder creation is best-effort
        }
    }

    /** Download a file's bytes by path. */
    public function downloadFile(string $workspaceId, string $path): string
    {
        $token = $this->freshToken($workspaceId);
        $ch = curl_init(self::CONTENT . '/files/download');
        $args = json_encode(['path' => $path]);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . $args,
            ],
            CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status < 200 || $status >= 300 || !is_string($body) || strlen($body) < 32) {
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                $this->markNeedsReconnect($workspaceId, $reason);
                throw new DropboxAuthException($reason, 'Dropbox read permission or token problem');
            }
            throw new RuntimeException('download_failed');
        }
        return $body;
    }

    private function freshToken(string $workspaceId): string
    {
        $st = $this->pdo->prepare('SELECT * FROM dropbox_accounts WHERE workspace_id = ?');
        $st->execute([$workspaceId]);
        $row = $st->fetch();
        if (!$row) {
            throw new RuntimeException('not_connected');
        }
        if ((int) ($row['needs_reconnect'] ?? 0) === 1) {
            throw new DropboxAuthException(
                (string) ($row['reconnect_reason'] ?? 'reconnect_required'),
                'Dropbox needs to be reconnected'
            );
        }
        if ((int) $row['expires_at'] > time() + 120) {
            return (string) $row['access_token'];
        }
        if ((string) ($row['refresh_token'] ?? '') === '') {
            $this->markNeedsReconnect($workspaceId, 'token_expired');
            throw new DropboxAuthException('token_expired', 'Dropbox token expired');
        }
        try {
            $res = $this->httpForm(self::TOKEN_URL, [
                'grant_type' => 'refresh_token',
                'refresh_token' => (string) $row['refresh_token'],
                'client_id' => self::appKey(),
            ]);
        } catch (DropboxAuthException $e) {
            $this->markNeedsReconnect($workspaceId, $e->reason);
            throw $e;
        } catch (\Throwable $e) {
            // Transient network errors must not force a reconnect.
            throw $e;
        }
        if (!isset($res['access_token'])) {
            $this->markNeedsReconnect($workspaceId, 'refresh_failed');
            throw new DropboxAuthException('refresh_failed', 'Dropbox token refresh failed');
        }
        $this->updateTokens($workspaceId, (string) $row['account_id'], $res);
        return (string) $res['access_token'];
    }

    /** @param array<string,mixed> $res token endpoint response */
    private function storeAccount(string $workspaceId, string $accountId, ?string $email, ?string $name, array $res): void
    {
        $scope = trim((string) ($res['scope'] ?? ''));
        $st = $this->pdo->prepare('DELETE FROM dropbox_accounts WHERE workspace_id = ?');
        $st->execute([$workspaceId]);
        $st = $this->pdo->prepare('INSERT INTO dropbox_accounts(workspace_id, account_id, email, display_name, access_token, refresh_token, expires_at, scope, needs_reconnect, reconnect_reason, updated_at, created_at) VALUES(?,?,?,?,?,?,?,?,0,NULL,?,?)');
        $st->execute([
            $workspaceId, $accountId, $email, $name,
            (string) $res['access_token'],
            (string) ($res['refresh_token'] ?? ''),
            time() + (int) ($res['expires_in'] ?? 14400) - 120,
            $scope !== '' ? $scope : null,
            time(),
            time(),
        ]);
    }

    /** @param array<string,mixed> $res */
    private function updateTokens(string $workspaceId, string $accountId, array $res): void
    {
        $scope = trim((string) ($res['scope'] ?? ''));
        $st = $this->pdo->prepare('UPDATE dropbox_accounts SET access_token = ?, expires_at = ?, scope = COALESCE(?, scope), needs_reconnect = 0, reconnect_reason = NULL, updated_at = ? WHERE workspace_id = ? AND account_id = ?');
        $st->execute([
            (string) $res['access_token'],
            time() + (int) ($res['expires_in'] ?? 14400) - 120,
            $scope !== '' ? $scope : null,
            time(),
            $workspaceId, $accountId,
        ]);
    }

    /** @param array<string,mixed> $args */
    private function apiCall(string $method, string $url, array $args, string $token, ?string $workspaceId = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
            // Dropbox RPC endpoints demand a JSON OBJECT; an empty PHP array
            // would encode to '[]' and 400 with 'expected string or object, got array'.
            CURLOPT_POSTFIELDS => $args === [] ? '{}' : json_encode($args, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            $this->logDropboxError('api', $status, (string) $body, $url);
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                if ($workspaceId !== null) {
                    $this->markNeedsReconnect($workspaceId, $reason);
                }
                throw new DropboxAuthException($reason, 'Dropbox permission or token problem');
            }
            $summary = is_array($data) ? trim((string) ($data['error_summary'] ?? '')) : '';
            throw new RuntimeException('api_error_' . $status . ($summary !== '' ? ':' . $summary : ''));
        }
        return $data;
    }

    /** Return a reconnect reason for 401 / missing-scope / invalid-token errors. */
    private function authErrorReason(int $status, string $body): ?string
    {
        $lower = strtolower($body);
        foreach (['missing_scope', 'insufficient_scope', 'invalid_access_token', 'expired_access_token', 'invalid_grant', 'token_revoked', 'invalid_client'] as $needle) {
            if (str_contains($lower, $needle)) {
                return $needle;
            }
        }
        if ($status === 401) {
            return 'unauthorized';
        }
        return null;
    }

    /** @param array<string,string> $fields */
    private function httpForm(string $url, array $fields): array
    {
        $ch = curl_init($url);
        // PKCE: credentials go ONLY in the POST body — no Authorization header.
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            $this->logDropboxError('token', $status, (string) $body, $fields['grant_type'] ?? '');
            $reason = $this->authErrorReason($status, (string) $body);
            if ($reason !== null) {
                if ($status === 401 && ($fields['grant_type'] ?? '') === 'authorization_code') {
                    throw new RuntimeException('dev_mode_user_limit');
                }
                throw new DropboxAuthException($reason, 'Dropbox token endpoint rejected the grant');
            }
            throw new RuntimeException('token_http_' . $status);
        }
        return $data;
    }

    /** Log Dropbox error bodies so failures are diagnosable from storage/logs. */
    private function logDropboxError(string $stage, int $status, string $body, string $context = ''): void
    {
        $line = json_encode([
            'ts' => date('c'),
            'stage' => $stage,
            'status' => $status,
            'context' => $context,
            'body' => mb_substr($body, 0, 400),
        ], JSON_UNESCAPED_SLASHES);
        @file_put_contents(dirname(__DIR__, 4) . '/storage/logs/dropbox-' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND);
    }
}
