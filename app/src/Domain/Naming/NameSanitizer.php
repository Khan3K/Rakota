<?php
declare(strict_types=1);

namespace Ilmu\Domain\Naming;

final class NameSanitizer
{
    private const RESERVED = ['CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9', 'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9'];

    /** @param array<string,int> $seen */
    public static function sanitize(string $name, array &$seen = []): string
    {
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($name, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                $name = $normalized;
            }
        }
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        $name = trim($name, " .\t\n\r\0\x0B");
        if (mb_strlen($name, 'UTF-8') > 80) {
            $name = mb_substr($name, 0, 80, 'UTF-8');
            $name = rtrim($name, " .");
        }
        if ($name === '') {
            $name = 'Subject';
        }
        $base = strtoupper(explode('.', $name, 2)[0]);
        if (in_array($base, self::RESERVED, true)) {
            $name .= '_';
        }

        $key = mb_strtolower($name, 'UTF-8');
        if (!isset($seen[$key])) {
            $seen[$key] = 1;
            return $name;
        }
        $n = $seen[$key] + 1;
        do {
            $candidate = $name . ' (' . $n . ')';
            $candidateKey = mb_strtolower($candidate, 'UTF-8');
            $n++;
        } while (isset($seen[$candidateKey]));
        $seen[$key] = $n - 1;
        $seen[$candidateKey] = 1;
        return $candidate;
    }

    public static function path(array $parts): string
    {
        $path = implode('/', $parts);
        if (mb_strlen($path, 'UTF-8') > 180) {
            $path = mb_substr($path, 0, 180, 'UTF-8');
            $path = rtrim($path, '/.');
        }
        return $path;
    }
}
