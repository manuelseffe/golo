<?php

declare(strict_types=1);

namespace Golo;

class PathResolver
{
    protected string $root;
    protected string $webRoot;
    protected string $appDir;
    protected string $viewsDir;
    protected string $configDir;
    protected string $routesDir;

    public function __construct(
        ?string $root = null,
        ?string $webRoot = null,
        string $appDir = 'src/App',
        string $viewsDir = 'src/App/Views',
        string $configDir = 'src/App/Config',
        string $routesDir = 'src/Utils'
    ) {
        $this->root = $this->normalize(
            $root
                ?? Config::env('APP_ROOT')
                ?? (getcwd() ?: dirname(__DIR__, 2))
        );

        $this->webRoot = $this->normalize(
            $webRoot
                ?? Config::env('PUBLIC_ROOT')
                ?? ($this->root . DIRECTORY_SEPARATOR . 'public')
        );

        $this->appDir = $this->normalize($appDir);
        $this->viewsDir = $this->normalize($viewsDir);
        $this->configDir = $this->normalize($configDir);
        $this->routesDir = $this->normalize($routesDir);
    }

    protected function normalize(string $path): string
    {
        return rtrim(
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path),
            DIRECTORY_SEPARATOR
        );
    }

    public function root(): string
    {
        return $this->root;
    }

    public function src(): string
    {
        return $this->path('src');
    }

    public function app(): string
    {
        return $this->path($this->appDir);
    }

    public function views(): string
    {
        return $this->path($this->viewsDir);
    }

    public function view(string $path): string
    {
        return $this->views() . DIRECTORY_SEPARATOR . ltrim($this->normalize($path), DIRECTORY_SEPARATOR);
    }

    public function webRoot(): string
    {
        return $this->webRoot;
    }

    public function media(string $path): string
    {
        return $this->webPath('assets/media') . DIRECTORY_SEPARATOR . ltrim($this->normalize($path), DIRECTORY_SEPARATOR);
    }

    public function config(string $file = ''): string
    {
        return $this->path(
            $this->configDir . ($file !== '' ? DIRECTORY_SEPARATOR . $file : '')
        );
    }

    public function routes(string $file = 'Routes.php'): string
    {
        $candidate = $this->path($this->routesDir . DIRECTORY_SEPARATOR . $file);
        if (file_exists($candidate)) {
            return $candidate;
        }

        $fallback = $this->path('routes' . DIRECTORY_SEPARATOR . 'web.php');
        if (file_exists($fallback)) {
            return $fallback;
        }

        return $candidate;
    }

    public function apiRoutes(string $file = 'api.php'): string
    {
        return $this->path('routes' . DIRECTORY_SEPARATOR . $file);
    }

    public function migrations(string $file = ''): string
    {
        return $this->path(
            'database' . DIRECTORY_SEPARATOR . 'migrations' . ($file !== '' ? DIRECTORY_SEPARATOR . $file : '')
        );
    }

    public function storage(string $subpath = ''): string
    {
        return $this->path(
            'storage' . ($subpath !== '' ? DIRECTORY_SEPARATOR . $subpath : '')
        );
    }

    public function baseUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

        return $protocol . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public function path(string $segment): string
    {
        return $this->root . DIRECTORY_SEPARATOR . ltrim($this->normalize($segment), DIRECTORY_SEPARATOR);
    }

    public function webPath(string $segment): string
    {
        return $this->webRoot . DIRECTORY_SEPARATOR . ltrim($this->normalize($segment), DIRECTORY_SEPARATOR);
    }
}
