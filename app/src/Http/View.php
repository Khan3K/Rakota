<?php
declare(strict_types=1);

namespace Ilmu\Http;

use Ilmu\Config;
use Ilmu\I18n;

final class View
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function asset(string $path): string
    {
        $sep = str_contains($path, '?') ? '&' : '?';
        return $path . $sep . 'v=' . rawurlencode(Config::get('ASSET_VERSION', '1'));
    }

    public static function icon(string $name, string $class = ''): string
    {
        $safe = preg_replace('/[^a-z0-9-]/', '', $name);
        return '<svg class="icon ' . self::e($class) . '" aria-hidden="true"><use href="' . self::asset('/assets/icons/sprite.svg') . '#i-' . $safe . '"></use></svg>';
    }

    public static function t(string $key, array $params = []): string
    {
        return I18n::get($key, $params);
    }

    public static function csrf(array $session): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($session['csrf_token'] ?? '') . '">';
    }

    public static function render(string $view, array $data = [], bool $layout = true): void
    {
        $appDir = dirname(__DIR__, 2);
        extract($data, EXTR_SKIP);
        ob_start();
        $file = $appDir . '/views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $view);
        }
        require $file;
        $content = (string) ob_get_clean();
        if (I18n::locale() === 'ms') {
            $content = I18n::translateMarkup($content);
        }
        if (!$layout) {
            echo $content;
            return;
        }
        $title = $data['title'] ?? 'Rakota';
        // Use the request-level session so home/account (which pass session=null
        // to their views) still render the same header and expose a CSRF token.
        $session = $GLOBALS['layout_session'] ?? ($data['session'] ?? null);
        $step = $data['step'] ?? 0;
        $locale = I18n::locale();
        $csrf = $session['csrf_token'] ?? '';
        $flash = $data['flash'] ?? null;
        $adminPage = str_starts_with($view, 'admin/');
        require $appDir . '/views/layout.php';
    }
}
