<?php
declare(strict_types=1);

namespace Ilmu\Infra\Db;

use PDO;
use PDOException;
use RuntimeException;

final class Db
{
    private PDO $pdo;
    private string $path;

    public function __construct(string $path)
    {
        $this->path = $path;
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create database directory');
        }
        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // WAL lets a reader and one writer work at the same time. The busy
        // timeout makes SQLite wait for a short writer instead of throwing
        // "database is locked" on the first overlap.
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA busy_timeout=30000');
        $this->pdo->exec('PRAGMA synchronous=NORMAL');
        $this->pdo->exec('PRAGMA wal_autocheckpoint=1000');
        $this->pdo->exec('PRAGMA foreign_keys=ON');
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function migrate(string $dir): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name TEXT PRIMARY KEY, applied_at INTEGER NOT NULL)');
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file);
            $st = $this->pdo->prepare('SELECT 1 FROM schema_migrations WHERE name = ?');
            $st->execute([$name]);
            if ($st->fetchColumn()) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read migration ' . $name);
            }
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec($sql);
                $st = $this->pdo->prepare('INSERT INTO schema_migrations(name, applied_at) VALUES(?,?)');
                $st->execute([$name, time()]);
                $this->pdo->commit();
            } catch (PDOException $e) {
                $this->pdo->rollBack();
                throw new RuntimeException('Migration failed: ' . $name . ': ' . $e->getMessage(), 0, $e);
            }
        }
    }

    public function schemaVersion(): string
    {
        try {
            $st = $this->pdo->query('SELECT name FROM schema_migrations ORDER BY name DESC LIMIT 1');
            return (string) ($st->fetchColumn() ?: 'none');
        } catch (\Throwable) {
            return 'none';
        }
    }
}
