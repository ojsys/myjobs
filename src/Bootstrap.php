<?php
declare(strict_types=1);

/**
 * Single entry point for config + DB + autoloader.
 * Required by every CLI script and every web page.
 */

namespace DjangoDesk;

use PDO;
use PDOException;
use RuntimeException;

final class Bootstrap
{
    private static ?array $config = null;
    private static ?PDO   $pdo    = null;

    public static function init(): void
    {
        // Composer autoloader
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            throw new RuntimeException(
                "vendor/autoload.php missing. Run: composer install"
            );
        }
        require_once $autoload;

        // Config
        $configPath = dirname(__DIR__) . '/config/config.php';
        if (!file_exists($configPath)) {
            throw new RuntimeException(
                "config/config.php missing. Copy config.example.php and fill in."
            );
        }
        self::$config = require $configPath;

        date_default_timezone_set(self::$config['app']['timezone'] ?? 'UTC');
    }

    public static function config(?string $key = null): mixed
    {
        if (self::$config === null) {
            self::init();
        }
        if ($key === null) return self::$config;
        // dot-path: 'db.host'
        $cur = self::$config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return null;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    public static function db(): PDO
    {
        if (self::$pdo !== null) return self::$pdo;

        $c = self::config('db');
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            $c['host'], $c['name'], $c['charset']
        );
        try {
            self::$pdo = new PDO($dsn, $c['user'], $c['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException("DB connection failed: " . $e->getMessage());
        }
        return self::$pdo;
    }

    public static function log(string $level, string $msg, array $ctx = []): void
    {
        $path = self::config('app.log_path');
        if (!$path) return;
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0750, true);

        $line = sprintf(
            "[%s] %s %s %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $msg,
            $ctx ? json_encode($ctx, JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }
}
