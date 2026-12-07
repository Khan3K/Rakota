<?php
declare(strict_types=1);

namespace Ilmu;

final class Config
{
    /** @var array<string,string> */
    private static array $values = [];

    public static function load(string $path): void
    {
        self::$values = [
            'APP_ENV' => 'production',
            'APP_NAME' => 'ILMU',
            'APP_URL' => '',
            'DEFAULT_LOCALE' => 'en',
            'TIMEZONE_DEFAULT' => 'Asia/Kuala_Lumpur',
            'AI_ENABLED' => '0',
            'DEMO_CACHE_ENABLED' => '1',
            'ILMU_BASE_URL' => '',
            'ILMU_API_KEY' => '',
            'ILMU_VISION_MODEL' => '',
            'ILMU_TEXT_MODEL' => '',
            'ILMU_FALLBACK_MODEL' => '',
            'SMTP_ENABLED' => '0',
            'MAIL_TRANSPORT' => 'php',
            'SMTP_HOST' => '',
            'SMTP_PORT' => '465',
            'SMTP_SECURE' => 'ssl',
            'SMTP_USER' => '',
            'SMTP_PASS' => '',
            'SMTP_FROM' => '',
            'SMTP_FROM_NAME' => '',
            'SESSION_RETENTION_HOURS' => '2',
            'MAX_PHOTOS_PER_SESSION' => '150',
            'MAX_UPLOAD_MB' => '15',
            'HEALTH_KEY' => '',
            'HEALTH_TOKEN' => '',
            'IP_HASH_SALT' => '',
            'ADMIN_PASSWORD_HASH' => '',
            'ADMIN_IP_ALLOWLIST' => '',
            'DROPBOX_APP_KEY' => '',
            'DEFAULT_GRACE_MIN' => '10',
            'SECONDS_SAVED_PER_PHOTO' => '6',
            'SEMESTER_RETENTION_DAYS' => '30',
        ];
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                    (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                    $value = substr($value, 1, -1);
                }
                self::$values[$key] = $value;
            }
        }
    }

    public static function get(string $key, ?string $default = null): string
    {
        return self::$values[$key] ?? (string) $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return $v === '' ? $default : (int) $v;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = strtolower(self::get($key));
        return $v === '' ? $default : in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    /** @return array<string,string> */
    public static function set(string $key, string $value): void
    {
        self::$values[$key] = $value;
    }

    public static function all(): array
    {
        return self::$values;
    }
}
