<?php
declare(strict_types=1);

namespace Ilmu\Infra\Ilmu;

use Ilmu\Config;
use Ilmu\Infra\Db\Repo;

final class IlmuClient
{
    private string $lastModel = '';
    /** @var array<int,array{model:string,ok:bool,code:?string,message:string}> */
    private array $attempts = [];
    private const DEFAULT_FREE_FALLBACKS = ['deepseek-v4.1-flash-free', 'mimo-v2.6-flash-free', 'nemotron-3.5-super-vl-free', 'iceman-free'];
    private const DEFAULT_PAID_FALLBACKS = ['deepseek-v4.1-flash'];

    public function __construct(private readonly Repo $repo)
    {
    }

    public function enabled(): bool
    {
        return Config::bool('AI_ENABLED', false)
            && $this->baseUrl() !== ''
            && $this->apiKey() !== '';
    }

    /** Base URL: admin-configured value overrides .env. */
    private function baseUrl(): string
    {
        $db = (string) ($this->repo->setting('ai_base_url') ?? '');
        return $db !== '' ? $db : Config::get('ILMU_BASE_URL');
    }

    /** API key: admin-configured value overrides .env. Never exposed to clients. */
    private function apiKey(): string
    {
        $db = (string) ($this->repo->setting('ai_api_key') ?? '');
        return $db !== '' ? $db : Config::get('ILMU_API_KEY');
    }

    /** Paid fallback base URL. OpenCode Go models are served from /inference/go/v1. */
    private function goBaseUrl(): string
    {
        $db = (string) ($this->repo->setting('ai_go_base_url') ?? '');
        $env = $db !== '' ? $db : Config::get('ILMU_GO_BASE_URL');
        return $env !== '' ? $env : 'https://opencode.ai/inference/go/v1';
    }

    /** Go can use its own key; otherwise the normal API key also works. */
    private function goApiKey(): string
    {
        $db = (string) ($this->repo->setting('ai_go_api_key') ?? '');
        return $db !== '' ? $db : $this->apiKey();
    }

    /** OpenCode Go requires a stable per-conversation session id. */
    private function goSession(?string $sessionId): string
    {
        $configured = (string) ($this->repo->setting('ai_go_session') ?? '');
        if ($configured !== '') {
            return $configured;
        }
        if ($sessionId !== null && $sessionId !== '') {
            return $sessionId;
        }
        return 'ilmu-admin-' . substr(hash('sha256', $this->goApiKey()), 0, 24);
    }

    public function visionModel(): string
    {
        $db = (string) ($this->repo->setting('ai_vision_model') ?? '');
        $env = $db !== '' ? $db : Config::get('ILMU_VISION_MODEL');
        return $env !== '' ? $env : $this->textModel();
    }

    public function textModel(): string
    {
        $db = (string) ($this->repo->setting('ai_text_model') ?? '');
        return $db !== '' ? $db : Config::get('ILMU_TEXT_MODEL');
    }

    /** Model used when the admin-selected model is unavailable or over quota. */
    public function fallbackModel(): string
    {
        $db = (string) ($this->repo->setting('ai_fallback_model') ?? '');
        $env = $db !== '' ? $db : Config::get('ILMU_FALLBACK_MODEL');
        return $env !== '' ? $env : 'deepseek-v4.1-flash-free';
    }

    /** @return array<int,string> */
    public function fallbackModels(): array
    {
        $out = [];
        foreach (preg_split('/[,\s]+/', $this->fallbackModel()) ?: [] as $model) {
            $model = trim($model);
            if ($model !== '') $out[] = $model;
        }
        // Keep a resilient free chain even when the admin saved only one
        // fallback. DeepSeek R1 can be added to the saved field if the
        // provider makes it available; it is tried in the same order.
        foreach (self::DEFAULT_FREE_FALLBACKS as $model) {
            if (!in_array($model, $out, true)) $out[] = $model;
        }
        return array_values(array_unique($out));
    }

    public function paidFallbackEnabled(): bool
    {
        $value = $this->repo->setting('ai_paid_fallback');
        if ($value === null || $value === '') {
            return true;
        }
        return (string) $value === '1';
    }

    /** @return array<int,string> */
    public function paidFallbackModels(): array
    {
        if (!$this->paidFallbackEnabled()) {
            return [];
        }
        $saved = trim((string) ($this->repo->setting('ai_paid_models') ?? ''));
        $raw = $saved !== '' ? $saved : implode(',', self::DEFAULT_PAID_FALLBACKS);
        $out = [];
        foreach (preg_split('/[,\s]+/', $raw) ?: [] as $model) {
            $model = trim($model);
            if ($model !== '') $out[] = $model;
        }
        return array_values(array_unique($out));
    }

    private function cooldownFile(): string
    {
        return dirname(__DIR__, 4) . '/storage/tmp/ai-free-exhausted.json';
    }

    private function freeCooldownUntil(): int
    {
        $file = $this->cooldownFile();
        if (!is_file($file)) return 0;
        $data = json_decode((string) @file_get_contents($file), true);
        $until = is_array($data) ? (int) ($data['until'] ?? 0) : 0;
        return $until > time() ? $until : 0;
    }

    private function markFreeExhausted(): void
    {
        @file_put_contents($this->cooldownFile(), json_encode(['until' => time() + 900]), LOCK_EX);
    }

    private function noteFreeExhaustion(): void
    {
        $freeAttempted = false;
        $freeAllLimited = true;
        foreach ($this->attempts as $a) {
            if (!$this->isFreeModel($a['model'])) continue;
            $freeAttempted = true;
            if (($a['code'] ?? '') !== 'E_AI_LIMIT') $freeAllLimited = false;
        }
        if ($freeAttempted && $freeAllLimited) {
            $this->markFreeExhausted();
        }
    }

    private function isFreeModel(string $model): bool
    {
        return $model === 'big-pickle' || str_contains(strtolower($model), 'free');
    }

    public function lastModel(): string
    {
        return $this->lastModel;
    }

    /** @return array<int,array{model:string,ok:bool,code:?string,message:string}> */
    public function attempts(): array
    {
        return $this->attempts;
    }

    /** @return array<int,string> */
    public function triedModels(): array
    {
        return array_map(static fn (array $a): string => $a['model'], $this->attempts);
    }

    /**
     * @param array<int,array<string,mixed>> $messages
     * @return array<string,mixed>
     */
    public function chat(array $messages, string $model, int $timeout, int $maxTokens, bool $jsonMode, ?string $sessionId, string $kind): array
    {
        if (!$this->enabled()) {
            throw new AiException('E_AI_OFF', 'Rakota reading is off');
        }
        // Once the free quota has failed, skip the five dead free models for a
        // short cooldown and go straight to the working paid Go model.
        $cooling = $this->freeCooldownUntil() > 0;
        $models = [];
        if (!$cooling || !$this->isFreeModel($model)) $models[] = $model;
        foreach ($this->fallbackModels() as $fallback) {
            if ($cooling && $this->isFreeModel($fallback)) continue;
            if (!in_array($fallback, $models, true)) $models[] = $fallback;
        }
        foreach ($this->paidFallbackModels() as $paid) {
            if (!in_array($paid, $models, true)) $models[] = $paid;
        }
        if ($models === []) {
            throw new AiException('E_AI_LIMIT', 'The free AI limit is cooling down. Retry later or enable paid backup.');
        }
        $models = array_values(array_unique($models));
        $paidModels = $this->paidFallbackModels();
        $last = null;
        $this->attempts = [];
        foreach ($models as $candidate) {
            $isPaid = in_array($candidate, $paidModels, true);
            try {
                $res = $this->chatModel($messages, $candidate, $timeout, $maxTokens, $jsonMode, $sessionId, $kind, $isPaid);
                $this->attempts[] = ['model' => $candidate, 'ok' => true, 'code' => null, 'message' => '', 'paid' => $isPaid];
                $this->noteFreeExhaustion();
                return $res;
            } catch (AiException $e) {
                $last = $e;
                $this->attempts[] = [
                    'model' => $candidate,
                    'ok' => false,
                    'code' => $e->errorCode,
                    'message' => $e->getMessage(),
                    'paid' => $isPaid,
                ];
                if (!in_array($e->errorCode, ['E_AI_LIMIT', 'E_AI_AUTH', 'E_AI_CREDITS', 'E_AI_TIMEOUT', 'E_AI_BAD_JSON'], true)) {
                    throw $e;
                }
            }
        }
        $this->noteFreeExhaustion();
        if ($last === null) {
            throw new AiException('E_AI_OFF', 'No AI model available');
        }
        $tried = implode(', ', array_map(static fn (array $a): string => $a['model'], $this->attempts));
        $message = count($this->attempts) > 1 ? 'Tried ' . $tried . '. ' . $last->getMessage() : $last->getMessage();
        throw new AiException($last->errorCode, $message, $last->errorCode === 'E_AI_TIMEOUT');
    }

    /** @param array<int,array<string,mixed>> $messages
     *  @return array<string,mixed>
     */
    private function chatModel(array $messages, string $model, int $timeout, int $maxTokens, bool $jsonMode, ?string $sessionId, string $kind, bool $go = false): array
    {
        if (!$this->enabled()) {
            throw new AiException('E_AI_OFF', 'Rakota reading is off');
        }
        $this->guardBudget($sessionId, $kind);
        $this->guardCircuit();
        $base = $go ? $this->goBaseUrl() : $this->baseUrl();
        $apiKey = $go ? $this->goApiKey() : $this->apiKey();
        // Go's Flash model can take longer than the free/text timeout on
        // longer timetable prompts. Give the paid fallback a real window.
        if ($go) {
            $timeout = max($timeout, 45);
        }
        $url = rtrim($base, '/') . '/chat/completions';
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
            'User-Agent: Rakota/1.0',
        ];
        if ($go) {
            $headers[] = 'x-opencode-session: ' . $this->goSession($sessionId);
        }
        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0,
            'max_tokens' => $maxTokens,
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        // DeepSeek Flash on Go otherwise spends the whole token budget on
        // hidden reasoning and returns an empty JSON body. Structured
        // extraction does not need that reasoning.
        if ($go && str_starts_with($model, 'deepseek-')) {
            $payload['reasoning_effort'] = 'none';
        }
        $start = microtime(true);
        $attempt = 0;
        $lastError = 'E_AI_TIMEOUT';
        $lastMessage = 'Rakota request failed';
        while ($attempt < 2) {
            $attempt++;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 8,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            $curlErrno = curl_errno($ch);
            curl_close($ch);
            $latency = (int) round((microtime(true) - $start) * 1000);
            if ($body !== false && $status >= 200 && $status < 300) {
                $data = json_decode((string) $body, true);
                $content = $data['choices'][0]['message']['content'] ?? null;
                if (is_array($content)) {
                    $content = implode("\n", array_map(
                        static fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : (string) $part,
                        $content
                    ));
                }
                if (is_string($content) && trim($content) !== '') {
                    $this->lastModel = $model;
                    $this->log($sessionId, $kind, true, $latency, $model, $data['usage']['prompt_tokens'] ?? null, $data['usage']['completion_tokens'] ?? null);
                    return ['content' => $content, 'latency_ms' => $latency, 'status' => $status, 'model' => $model];
                }
                $lastError = 'E_AI_BAD_JSON';
                $lastMessage = 'The AI returned an empty or unreadable answer.';
                $this->log($sessionId, $kind, false, $latency, $model, null, null, $lastError);
                break;
            }

            // Keep the provider's own wording: "Free usage limit reached" is far
            // clearer to an admin than a generic "request failed".
            $provider = json_decode((string) ($body === false ? '' : $body), true);
            $providerMessage = '';
            if (is_array($provider)) {
                $providerMessage = (string) ($provider['error']['message'] ?? $provider['message'] ?? '');
                $providerType = (string) ($provider['error']['type'] ?? $provider['type'] ?? '');
                if ($providerType !== '' && $providerMessage !== '') {
                    $providerMessage = $providerType . ': ' . $providerMessage;
                }
            }
            $lastError = match (true) {
                $status === 401 || $status === 403 => 'E_AI_AUTH',
                $status === 402 => 'E_AI_CREDITS',
                $status === 429 => 'E_AI_LIMIT',
                $status >= 500 || $body === false => 'E_AI_TIMEOUT',
                default => 'E_AI_BAD_JSON',
            };
            $lastMessage = $providerMessage !== ''
                ? $providerMessage
                : ($body === false
                    ? 'Could not reach the AI provider' . ($curlError !== '' ? ': ' . $curlError : ' (network error).')
                    : 'The AI provider refused the request (HTTP ' . $status . ').');
            $this->log($sessionId, $kind, false, $latency, $model, null, null, $lastError);

            // Retry only transport/server failures. A 429 free-limit or a 402
            // empty balance will not fix itself in 250 ms.
            if (($status >= 500 || $body === false) && $attempt < 2) {
                usleep(250000);
                continue;
            }
            break;
        }
        throw new AiException($lastError, $lastMessage, $lastError === 'E_AI_TIMEOUT');
    }

    /** @return array<string,mixed> */
    public function json(array $messages, string $model, int $timeout, int $maxTokens, ?string $sessionId, string $kind): array
    {
        $res = $this->chat($messages, $model, $timeout, $maxTokens, true, $sessionId, $kind);
        $content = trim((string) $res['content']);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/', '', $content) ?? $content;
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new AiException('E_AI_BAD_JSON', 'Rakota returned unreadable JSON');
        }
        return $decoded;
    }

    public function passwordHashSafe(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algo);
    }

    private function guardCircuit(): void
    {
        // Only transport / bad-answer failures trip the circuit. Quota and
        // auth errors are shown to the admin and must not lock the lab out.
        $st = $this->repo->pdo()->prepare("SELECT COUNT(*) FROM ai_calls WHERE ok = 0 AND ts > ? AND error_code IN ('E_AI_TIMEOUT','E_AI_BAD_JSON')");
        $st->execute([time() - 60]);
        if ((int) $st->fetchColumn() >= 5) {
            throw new AiException('E_AI_OFF', 'Rakota is busy');
        }
    }

    private function guardBudget(?string $sessionId, string $kind): void
    {
        $daily = Config::int('AI_BUDGET_DAILY', 2000);
        $st = $this->repo->pdo()->prepare('SELECT COUNT(*) FROM ai_calls WHERE ts > ?');
        $st->execute([strtotime('today')]);
        if ($daily > 0 && (int) $st->fetchColumn() >= $daily) {
            throw new AiException('E_AI_BUDGET', 'Daily AI budget reached');
        }
    }

    private function log(?string $sessionId, string $kind, bool $ok, int $latency, string $model, ?int $tokensIn, ?int $tokensOut, ?string $error = null): void
    {
        // AI usage logging is diagnostic only. A busy SQLite writer must not
        // turn a successful timetable import into a 500.
        try {
            $st = $this->repo->pdo()->prepare('INSERT INTO ai_calls(session_id, ts, kind, ok, latency_ms, tokens_in, tokens_out, model, prompt_version, error_code) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$sessionId, time(), $kind, $ok ? 1 : 0, $latency, $tokensIn, $tokensOut, $model, 'v1', $error]);
        } catch (\Throwable) {
        }
    }
}
