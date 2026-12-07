<?php
declare(strict_types=1);

/**
 * Router for PHP's built-in development server:
 *   php -S 127.0.0.1:8000 router.php
 *
 * Serves real files directly and sends every other path to the front
 * controller, mirroring the Apache rewrite in .htaccess.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

// Mirror .htaccess: never expose application code, runtime data or dotfiles.
if (preg_match('#^/(app|storage|tests|docs|bin)(/|$)#', $path) || preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
