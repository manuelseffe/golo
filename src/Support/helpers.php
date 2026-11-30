<?php

declare(strict_types=1);

use Golo\Config;

if (!function_exists('base_url')) {
    function base_url(string $path = '', string $type = ''): string
    {
        $base = rtrim(Config::$url, '/') . '/';
        $path = ltrim($path, '/');

        $assetPaths = [
            'css' => 'assets/css/',
            'js' => 'assets/js/',
            'img' => 'assets/media/images/',
            'doc' => 'assets/media/doc/',
            'vid' => 'assets/media/videos/',
        ];

        $assetPrefix = $assetPaths[$type] ?? '';
        $url = $base . $assetPrefix . $path;

        if ($assetPrefix && $path) {
            $fullDiskPath = rtrim(Config::$publicPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR .
                str_replace('/', DIRECTORY_SEPARATOR, $assetPrefix . $path);

            if (Config::$env === 'development') {
                return $url . '?v=' . time();
            }

            if (file_exists($fullDiskPath)) {
                return $url . '?v=' . filemtime($fullDiskPath);
            }
        }

        return $url;
    }
}

if (!function_exists('get_back_url')) {
    function get_back_url(string $fallback = '/'): string
    {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
            session_start();
        }

        $host = $_SERVER['HTTP_HOST'] ?? null;
        $requestUri = $_SERVER['REQUEST_URI'] ?? null;

        if ($host !== null && $requestUri !== null) {
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
            $currentUrl = "{$protocol}://{$host}{$requestUri}";

            $history = $_SESSION['nav_stack_history'] ?? [];

            if (empty($history) || end($history) !== $currentUrl) {
                $history[] = $currentUrl;

                if (count($history) > 10) {
                    array_shift($history);
                }

                $_SESSION['nav_stack_history'] = $history;
            }

            $count = count($history);
            if ($count >= 2) {
                return (string) $_SESSION['nav_stack_history'][$count - 2];
            }
        }

        return $fallback;
    }
}

if (!function_exists('access')) {
    function access(string|array $roles): bool
    {
        if (!isset($_SESSION['user']['role'])) {
            return false;
        }

        $role = $_SESSION['user']['role'];

        if (is_array($roles)) {
            return in_array($role, $roles, true);
        }

        return $role === $roles;
    }
}

if (!function_exists('getReadingTime')) {
    function getReadingTime(string $content, int $wpm = 200): string
    {
        $text = strip_tags($content);
        $wordCount = str_word_count($text);
        $minutes = max(1, (int) ceil($wordCount / max(1, $wpm)));

        return $minutes . ' min read';
    }
}

if (!function_exists('dd')) {
    function dd(mixed ...$vars): never
    {
        echo '<pre>';
        foreach ($vars as $var) {
            var_dump($var);
        }
        echo '</pre>';
        exit;
    }
}

if (!function_exists('__')) {
    function __(string $key, string $default = ''): string
    {
        return Config::$translations[$key] ?? ($default !== '' ? $default : $key);
    }
}
