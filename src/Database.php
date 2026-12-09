<?php

declare(strict_types=1);

namespace Golo;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;
    private static bool $attempted = false;

    /** @var array<int, callable(PDO): void> */
    private static array $onConnectHooks = [];

    /**
     * Register a hook to run once when a PDO connection is established.
     */
    public static function onConnect(callable $hook): void
    {
        self::$onConnectHooks[] = $hook;
    }

    /**
     * Manually inject an existing PDO instance (useful for testing or custom drivers).
     */
    public static function setConnection(?PDO $pdo): void
    {
        self::$instance = $pdo;
        self::$attempted = $pdo !== null;
    }

    /**
     * Reset cached connection state (useful for testing or reconnecting).
     */
    public static function reset(): void
    {
        self::$instance = null;
        self::$attempted = false;
        self::$onConnectHooks = [];
    }

    /**
     * Returns a PDO instance or null if connection fails or DB config is unavailable.
     * Allows applications to degrade gracefully when no database is configured.
     */
    public static function connection(): ?PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        if (self::$attempted && self::$instance === null) {
            return null;
        }

        self::$attempted = true;

        if (!(Config::$db['is_available'] ?? false)) {
            return null;
        }

        try {
            $driver = Config::$db['conn'] ?? 'mysql';
            $host = Config::$db['host'] ?? '';
            $name = Config::$db['name'] ?? '';
            $port = Config::$db['port'] ?? null;

            if ($driver === 'sqlite') {
                $dsn = 'sqlite:' . $name;
                $user = null;
                $pass = null;
            } else {
                $dsn = sprintf('%s:host=%s;dbname=%s;charset=utf8mb4', $driver, $host, $name);
                if ($port !== null && $port !== '') {
                    $dsn = sprintf('%s:host=%s;port=%s;dbname=%s;charset=utf8mb4', $driver, $host, $port, $name);
                }
                $user = Config::$db['user'] ?? '';
                $pass = Config::$db['pass'] ?? '';
            }

            self::$instance = new PDO(
                $dsn,
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 2,
                ]
            );

            foreach (self::$onConnectHooks as $hook) {
                $hook(self::$instance);
            }

            return self::$instance;
        } catch (PDOException $e) {
            error_log('[DATABASE] Graceful Failure: ' . $e->getMessage());

            self::$instance = null;
            return null;
        }
    }
}
