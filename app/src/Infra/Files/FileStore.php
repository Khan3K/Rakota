<?php
declare(strict_types=1);

namespace Ilmu\Infra\Files;

use RuntimeException;

final class FileStore
{
    public function __construct(private readonly string $root)
    {
        if (!is_dir($root) && !mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Cannot create storage directory');
        }
    }

    public function sessionDir(string $sessionId): string
    {
        $dir = $this->root . '/sessions/' . $sessionId;
        foreach (['photos', 'thumbs', 'views', 'tmp'] as $sub) {
            if (!is_dir($dir . '/' . $sub) && !mkdir($dir . '/' . $sub, 0770, true) && !is_dir($dir . '/' . $sub)) {
                throw new RuntimeException('Cannot create session directory');
            }
        }
        return $dir;
    }

    public function storePhoto(string $sessionId, string $bytes, string $ext = 'jpg'): string
    {
        $dir = $this->sessionDir($sessionId) . '/photos';
        $name = bin2hex(random_bytes(12)) . '.' . preg_replace('/[^a-z0-9]/', '', strtolower($ext));
        $path = $dir . '/' . $name;
        if (file_put_contents($path, $bytes) === false) {
            throw new RuntimeException('Cannot write photo');
        }
        @chmod($path, 0640);
        return $path;
    }

    /** Cached screen-sized preview so the viewer never re-downloads a full original. */
    public function viewPath(string $sessionId, int $photoId): string
    {
        $dir = $this->sessionDir($sessionId) . '/views';
        return $dir . '/' . $photoId . '.jpg';
    }

    public function storeThumb(string $sessionId, string $bytes): string
    {
        $dir = $this->sessionDir($sessionId) . '/thumbs';
        $name = bin2hex(random_bytes(12)) . '.jpg';
        $path = $dir . '/' . $name;
        if (file_put_contents($path, $bytes) === false) {
            throw new RuntimeException('Cannot write thumbnail');
        }
        @chmod($path, 0640);
        return $path;
    }

    public function purgeSession(string $sessionId): void
    {
        $dir = $this->root . '/sessions/' . $sessionId;
        $this->removeTree($dir);
    }

    public function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public function exportPath(string $name): string
    {
        $dir = $this->root . '/exports';
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create export directory');
        }
        return $dir . '/' . $name;
    }

    public function tmpPath(string $name = ''): string
    {
        $dir = $this->root . '/tmp';
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create tmp directory');
        }
        return $dir . '/' . ($name !== '' ? $name : bin2hex(random_bytes(16)));
    }

    public function storageUsed(): int
    {
        $total = 0;
        foreach (['sessions', 'exports', 'tmp'] as $sub) {
            $dir = $this->root . '/' . $sub;
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $total += $file->getSize();
                }
            }
        }
        return $total;
    }

    public function oldestSessionFolderAgeHours(): ?float
    {
        $dir = $this->root . '/sessions';
        if (!is_dir($dir)) {
            return null;
        }
        $oldest = null;
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $mtime = filemtime($path) ?: time();
                $age = (time() - $mtime) / 3600;
                $oldest = $oldest === null ? $age : max($oldest, $age);
            }
        }
        return $oldest;
    }
}
