<?php

declare(strict_types=1);

namespace Golo;

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidPathException;
use Throwable;

class Config
{
    public static string $env = 'production';
    public static string $url = '/';
    public static array $db = [];
    public static string $publicPath = '';
    public static array $settings = [];
    public static string $lang = 'en';
    public static array $translations = [];

    private static bool $initialized = false;

    public static function init(PathResolver $paths): void
    {
        if (self::$initialized) {
            return;
        }

        self::loadEnv($paths);
        self::loadEnvironment();
        self::loadUrl();
        self::loadDatabase();
        self::$publicPath = $paths->webRoot();

        self::loadAppSettings($paths);
        self::applyGlobalSettings();
        self::loadLanguage($paths);

        self::configureErrorReporting($paths);
        self::registerExceptionHandler();

        self::$initialized = true;
    }

    public static function reset(): void
    {
        self::$env = 'production';
        self::$url = '/';
        self::$db = [];
        self::$publicPath = '';
        self::$settings = [];
        self::$lang = 'en';
        self::$translations = [];
        self::$initialized = false;
    }

    private static function loadLanguage(PathResolver $paths): void
    {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
            session_start();
        }

        $allowed = self::$settings['allowed_languages'] ?? ['en'];
        $defaultLang = $allowed[0] ?? 'en';
        $candidate = (string) ($_SESSION['lang'] ?? $_COOKIE['lang'] ?? $defaultLang);
        self::$lang = in_array($candidate, $allowed, true) ? $candidate : $defaultLang;

        $fallbackPath = $paths->config('lang/' . $defaultLang . '.php');
        $fallbackTranslations = file_exists($fallbackPath) ? (array) require $fallbackPath : [];

        $langFile = $paths->config('lang/' . self::$lang . '.php');
        if (self::$lang !== $defaultLang && file_exists($langFile)) {
            self::$translations = array_merge($fallbackTranslations, (array) require $langFile);
        } else {
            self::$translations = $fallbackTranslations;
        }
    }

    private static function loadAppSettings(PathResolver $paths): void
    {
        $path = $paths->config('app.php');
        if (file_exists($path)) {
            $loaded = require $path;
            self::$settings = is_array($loaded) ? $loaded : [];
        }
    }

    private static function applyGlobalSettings(): void
    {
        $timezone = self::$settings['timezone'] ?? 'UTC';
        date_default_timezone_set((string) $timezone);
    }

    private static function loadEnv(PathResolver $paths): void
    {
        $envPath = $paths->root() . DIRECTORY_SEPARATOR . '.env';

        if (!file_exists($envPath)) {
            return;
        }

        try {
            Dotenv::createImmutable($paths->root())->load();
        } catch (InvalidPathException) {
            // silently ignore
        }
    }

    private static function loadEnvironment(): void
    {
        self::$env = (string) (self::env('APP_ENV', 'production'));
    }

    private static function loadUrl(): void
    {
        $key = 'BASE_URL_' . strtoupper(self::$env);

        self::$url = (string) (self::env($key) ?? self::env('BASE_URL', '/'));
    }

    private static function loadDatabase(): void
    {
        $suffix = strtoupper(self::$env);
        $driver = (string) self::env('DB_CONN', 'mysql');
        self::$db['conn'] = $driver;

        if ($driver === 'sqlite') {
            $name = self::env("DB_NAME_{$suffix}") ?? self::env('DB_NAME');
            self::$db['host'] = '';
            self::$db['user'] = '';
            self::$db['pass'] = '';
            self::$db['name'] = (string) ($name ?? '');
            self::$db['port'] = null;
            self::$db['is_available'] = $name !== null && $name !== '';
            return;
        }

        $fields = ['HOST', 'USER', 'PASS', 'NAME'];

        $missing = false;

        foreach ($fields as $field) {
            $envKey = "DB_{$field}_{$suffix}";
            $fallbackKey = "DB_{$field}";
            $value = self::env($envKey) ?? self::env($fallbackKey);

            if ($value === null || ($field !== 'PASS' && $value === '')) {
                $missing = true;
                self::$db[strtolower($field)] = '';
                continue;
            }

            self::$db[strtolower($field)] = (string) $value;
        }

        self::$db['port'] = self::env("DB_PORT_{$suffix}") ?? self::env('DB_PORT');
        self::$db['is_available'] = !$missing;
    }

    private static function configureErrorReporting(PathResolver $paths): void
    {
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        $display = self::$env === 'development' ? '1' : '0';

        ini_set('display_errors', $display);
        ini_set('display_startup_errors', $display);

        $logDir = $paths->storage('logs');

        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        if (is_dir($logDir) && is_writable($logDir)) {
            ini_set(
                'error_log',
                $logDir . DIRECTORY_SEPARATOR . 'error-' . date('Y-m-d') . '.log'
            );
        } else {
            error_log("Warning: Application log directory {$logDir} is not writable.");
        }
    }

    private static function registerExceptionHandler(): void
    {
        set_exception_handler(function (Throwable $e) {
            error_log((string) $e);
            http_response_code(500);

            if (self::$env === 'development') {
                echo '<h1>Application Error</h1>';
                echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
                echo '<pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
            } else {
                echo '<h1>500 Internal Server Error</h1>';
            }
            exit;
        });
    }

    public static function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        return $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$settings[$key] ?? $default;
    }

    public static function getUrl(): string
    {
        return rtrim(self::$url, '/');
    }
}
