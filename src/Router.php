<?php

declare(strict_types=1);

namespace Golo;

class Router
{
    protected array $routes = [];
    protected array $middlewareAliases = [];

    /** @var string[] Route second-segments that trigger user-scoped routing (opt-in) */
    protected array $userScopedRoutes = [];

    /** @var string[] First-segment prefixes that are never treated as a username */
    protected array $reservedPrefixes = [];

    /** @var array<int, array{prefix: string, middleware: array}> */
    protected array $groupStack = [];

    public function get(string $route, string $action, array $middleware = []): void
    {
        $this->add('GET', $route, $action, $middleware);
    }

    public function post(string $route, string $action, array $middleware = []): void
    {
        $this->add('POST', $route, $action, $middleware);
    }

    public function put(string $route, string $action, array $middleware = []): void
    {
        $this->add('PUT', $route, $action, $middleware);
    }

    public function patch(string $route, string $action, array $middleware = []): void
    {
        $this->add('PATCH', $route, $action, $middleware);
    }

    public function delete(string $route, string $action, array $middleware = []): void
    {
        $this->add('DELETE', $route, $action, $middleware);
    }

    public function options(string $route, string $action, array $middleware = []): void
    {
        $this->add('OPTIONS', $route, $action, $middleware);
    }

    public function any(string $route, string $action, array $middleware = []): void
    {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $this->add($method, $route, $action, $middleware);
        }
    }

    /**
     * Group routes with shared prefix and/or middleware (nestable).
     *
     * Example:
     *   $Route->group(['prefix' => 'api/v1', 'middleware' => ['cors', 'auth']], function (Router $Route) {
     *       $Route->get('/users', 'Api/UserController@index');
     *   });
     */
    public function group(array $attributes, callable $callback): void
    {
        $prefix = trim((string) ($attributes['prefix'] ?? ''), '/');
        $middleware = $attributes['middleware'] ?? [];
        if (is_string($middleware)) {
            $middleware = [$middleware];
        }

        $this->groupStack[] = [
            'prefix' => $prefix,
            'middleware' => $middleware,
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    /**
     * Register standard RESTful API CRUD routes for a resource.
     *
     * Maps:
     *   GET    /{prefix}      -> Controller@index
     *   GET    /{prefix}/{id} -> Controller@show
     *   POST   /{prefix}      -> Controller@store
     *   PUT    /{prefix}/{id} -> Controller@update
     *   PATCH  /{prefix}/{id} -> Controller@update
     *   DELETE /{prefix}/{id} -> Controller@destroy
     */
    public function apiResource(string $prefix, string $controller, array $middleware = []): void
    {
        $base = trim($prefix, '/');

        $this->get($base, "{$controller}@index", $middleware);
        $this->get("{$base}/{id}", "{$controller}@show", $middleware);
        $this->post($base, "{$controller}@store", $middleware);
        $this->put("{$base}/{id}", "{$controller}@update", $middleware);
        $this->patch("{$base}/{id}", "{$controller}@update", $middleware);
        $this->delete("{$base}/{id}", "{$controller}@destroy", $middleware);
    }

    protected function add(
        string $method,
        string $route,
        string $action,
        array $middleware = []
    ): void {
        $fullPrefix = [];
        $groupMiddleware = [];

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $fullPrefix[] = $group['prefix'];
            }
            if (!empty($group['middleware'])) {
                $groupMiddleware = array_merge($groupMiddleware, $group['middleware']);
            }
        }

        $trimmedRoute = trim($route, '/');
        if ($trimmedRoute !== '') {
            $fullPrefix[] = $trimmedRoute;
        }

        $finalRoute = implode('/', $fullPrefix);

        $this->routes[$method][$finalRoute] = [
            'action' => $action,
            'middleware' => array_merge($groupMiddleware, $middleware),
        ];
    }

    public function aliasMiddleware(array $aliases): void
    {
        $this->middlewareAliases = array_merge(
            $this->middlewareAliases,
            $aliases
        );
    }

    /**
     * Opt-in configuration for `/{username}/{route}` user-scoped URLs.
     *
     * @param string[] $userRoutes       Second segments recognized as user-scoped pages
     * @param string[] $reservedPrefixes First segments never treated as a username
     */
    public function configureUserScoped(array $userRoutes, array $reservedPrefixes = []): self
    {
        $this->userScopedRoutes = $userRoutes;
        $this->reservedPrefixes = array_map('strtolower', $reservedPrefixes);

        return $this;
    }

    protected function isUserScoped(array $urlParts): bool
    {
        if (empty($this->userScopedRoutes)) {
            return false;
        }

        if (!isset($urlParts[0]) || !isset($urlParts[1])) {
            return false;
        }

        if (in_array(strtolower($urlParts[0]), $this->reservedPrefixes, true)) {
            return false;
        }

        return in_array($urlParts[1], $this->userScopedRoutes, true);
    }

    public function dispatch(string $url, ?string $method = null): ?array
    {
        $method = strtoupper($method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $url = trim($url, '/');
        $urlParts = $url === '' ? [] : explode('/', $url);

        $username = null;
        $isExactGlobalRoute = isset($this->routes[$method][$url]);

        if (!$isExactGlobalRoute && $this->isUserScoped($urlParts)) {
            $username = $urlParts[0];
            array_shift($urlParts);
            $url = implode('/', $urlParts);
        }

        $url = trim($url, '/');
        $urlParts = $url === '' ? [] : explode('/', $url);

        if (!isset($this->routes[$method])) {
            return null;
        }

        foreach ($this->routes[$method] as $route => $routeData) {
            $routeParts = $route === '' ? [] : explode('/', $route);

            if ($this->matchRoute($urlParts, $routeParts)) {
                [$controller, $methodName] = explode('@', $routeData['action']);

                return [
                    'controller' => $controller,
                    'method' => $methodName,
                    'params' => $this->extractParams($urlParts, $routeParts),
                    'middleware' => $this->resolveMiddleware($routeData['middleware']),
                    'resolved_uri' => $url,
                    'context' => [
                        'username' => $username,
                    ],
                ];
            }
        }

        return null;
    }

    protected function resolveMiddleware(array $middleware): array
    {
        $resolved = [];

        foreach ($middleware as $item) {
            if (isset($this->middlewareAliases[$item])) {
                $resolved[] = $this->middlewareAliases[$item];
                continue;
            }

            $resolved[] = $item;
        }

        return $resolved;
    }

    protected function matchRoute(array $urlParts, array $routeParts): bool
    {
        if (count($urlParts) !== count($routeParts)) {
            return false;
        }

        foreach ($routeParts as $index => $part) {
            if ($part !== $urlParts[$index] && !preg_match('/^{.+}$/', $part)) {
                return false;
            }
        }

        return true;
    }

    protected function extractParams(array $urlParts, array $routeParts): array
    {
        $params = [];

        foreach ($routeParts as $index => $part) {
            if (preg_match('/^{(.+)}$/', $part)) {
                $params[] = $urlParts[$index];
            }
        }

        return $params;
    }
}
