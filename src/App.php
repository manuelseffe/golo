<?php

declare(strict_types=1);

namespace Golo;

use Golo\Contracts\TenantResolverInterface;
use Golo\Middleware\Pipeline;
use Throwable;

class App
{
    protected Router $router;
    protected Request $request;
    protected Response $response;
    protected array $middlewareMap;
    protected string $controllerNamespace;

    public function __construct(
        protected PathResolver $paths,
        protected Container $container,
        array $middlewareMap = [],
        string $controllerNamespace = 'App\\Controllers\\'
    ) {
        $this->middlewareMap = $middlewareMap;
        $this->controllerNamespace = rtrim($controllerNamespace, '\\') . '\\';
    }

    public function run(): void
    {
        try {
            $this->bootstrap();
        } catch (Throwable $e) {
            $this->abort($e->getMessage());
        }
    }

    protected function bootstrap(): void
    {
        Config::init($this->paths);

        $this->bootCoreServices();
        $this->loadRoutes();
        $this->handleRequest();
    }

    protected function bootCoreServices(): void
    {
        $this->response = $this->container->has(Response::class)
            ? $this->container->get(Response::class)
            : new Response();

        $this->request = $this->container->get(Request::class);
        $this->router = $this->container->get(Router::class);

        $this->container->set(Request::class, $this->request);
        $this->container->set(Response::class, $this->response);

        $this->request->init();
    }

    protected function loadRoutes(): void
    {
        $webRoutesFile = $this->paths->routes();
        $apiRoutesFile = $this->paths->apiRoutes();

        if (!file_exists($webRoutesFile) && !file_exists($apiRoutesFile)) {
            throw new \RuntimeException("Routes file not found: {$webRoutesFile}");
        }

        $Route = $this->router;

        if (file_exists($webRoutesFile)) {
            require $webRoutesFile;
        }

        if (file_exists($apiRoutesFile)) {
            $this->router->group(['prefix' => 'api', 'middleware' => ['cors']], function (Router $Route) use ($apiRoutesFile) {
                require $apiRoutesFile;
            });
        }
    }

    protected function handleRequest(): void
    {
        $uri = $this->request->uri();
        $method = $this->request->method();

        // Handle CORS preflight automatically for /api/* routes
        if ($method === 'OPTIONS' && ($uri === 'api' || str_starts_with($uri, 'api/'))) {
            $corsConfig = Config::get('cors', []);
            $this->response->cors(
                (string) ($corsConfig['origin'] ?? '*'),
                (string) ($corsConfig['methods'] ?? 'GET, POST, PUT, PATCH, DELETE, OPTIONS'),
                (string) ($corsConfig['headers'] ?? 'Content-Type, Authorization, X-Requested-With, Accept')
            )->noContent();
        }

        $route = $this->router->dispatch($uri, $method);

        if (!$route) {
            $this->abort("Route not found: {$uri}", 404);
        }

        if (isset($route['context']['username']) && $route['context']['username'] !== null) {
            $this->request->setUsername($route['context']['username']);
        }

        if (isset($route['resolved_uri'])) {
            $this->request->setResolvedUri($route['resolved_uri']);
        }

        if (
            isset($route['context']['username'])
            && $route['context']['username'] !== null
            && $this->container->has(TenantResolverInterface::class)
        ) {
            /** @var TenantResolverInterface $resolver */
            $resolver = $this->container->get(TenantResolverInterface::class);
            $tenant = $resolver->resolve($route['context']['username']);

            if (!$tenant) {
                $this->abort('User not found: ' . $route['context']['username'], 404);
            }

            $this->request->setUser(is_object($tenant) ? $tenant : (object) $tenant);
        }

        $this->dispatchController($route);
    }

    protected function resolveMiddleware(array $middlewares): array
    {
        $resolved = [];

        foreach ($middlewares as $m) {
            $param = null;

            if (str_contains($m, ':')) {
                [$name, $param] = explode(':', $m, 2);
            } else {
                $name = $m;
            }

            $class = $this->middlewareMap[$name] ?? $name;
            $resolved[] = [$class, $param];
        }

        return $resolved;
    }

    protected function dispatchController(array $route): void
    {
        $controllerRef = str_replace('/', '\\', $route['controller']);
        $controllerClass = class_exists($controllerRef)
            ? $controllerRef
            : $this->controllerNamespace . ltrim($controllerRef, '\\');

        if (!class_exists($controllerClass)) {
            $this->abort("Controller not found: {$controllerClass}");
        }

        $controller = new $controllerClass(
            $this->request,
            $this->response,
            $this->paths,
            $this->container->get(Session::class)
        );

        $method = $route['method'];
        $params = $route['params'] ?? [];
        $middlewares = $this->resolveMiddleware($route['middleware'] ?? []);

        $pipeline = new Pipeline($this->container);

        $pipeline->send($this->request, $this->response)
            ->through($middlewares)
            ->then(function ($request, $response) use ($controller, $method, $params) {
                return call_user_func_array([$controller, $method], $params);
            });
    }

    protected function abort(string $message, int $status = 500): void
    {
        if (isset($this->request) && $this->request->expectsJson()) {
            $response = $this->response ?? new Response();
            $response->error($message, $status);
        }

        http_response_code($status);
        echo '<h1>Application Error</h1>';
        echo '<p>' . htmlspecialchars($message) . '</p>';
        exit;
    }
}
