<?php

declare(strict_types=1);

namespace Golo;

use Golo\Contracts\TenantResolverInterface;
use Golo\Middleware\CorsMiddleware;
use Golo\Middleware\JsonBodyMiddleware;
use Throwable;

class Kernel
{
    protected PathResolver $paths;
    protected Container $container;
    protected array $middlewareMap = [
        'cors' => CorsMiddleware::class,
        'json' => JsonBodyMiddleware::class,
    ];
    protected string $controllerNamespace = 'App\\Controllers\\';

    public function __construct(PathResolver $paths)
    {
        $this->paths = $paths;
        $this->container = new Container();

        $router = new Router();
        $this->container->set(Router::class, $router);
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    public function getRouter(): Router
    {
        return $this->container->get(Router::class);
    }

    public function setControllerNamespace(string $namespace): self
    {
        $this->controllerNamespace = rtrim($namespace, '\\') . '\\';
        return $this;
    }

    public function setTenantResolver(string|TenantResolverInterface $resolver): self
    {
        $this->container->set(TenantResolverInterface::class, $resolver);
        return $this;
    }

    public function onDatabaseConnect(callable $hook): self
    {
        Database::onConnect($hook);
        return $this;
    }

    public function boot(): void
    {
        $this->registerBaseServices();
        $this->loadAppConfig();
        $this->bootApplication();
    }

    protected function registerBaseServices(): void
    {
        $this->container->set(PathResolver::class, $this->paths);
        $this->container->set(Container::class, $this->container);
        $this->container->set(Session::class, new Session($this->paths));
        $this->container->set(Request::class, new Request());
        $this->container->set(Response::class, new Response());
    }

    protected function loadAppConfig(): void
    {
        Config::init($this->paths);

        $middlewarePath = $this->paths->config('middleware.php');
        if (file_exists($middlewarePath)) {
            $loaded = require $middlewarePath;
            if (is_array($loaded)) {
                $this->middlewareMap = array_merge($this->middlewareMap, $loaded);
            }
        }

        if (!empty(Config::$settings['controller_namespace'])) {
            $this->setControllerNamespace((string) Config::$settings['controller_namespace']);
        }

        if (!empty(Config::$settings['router']) && is_array(Config::$settings['router'])) {
            $routerConfig = Config::$settings['router'];
            $this->getRouter()->configureUserScoped(
                $routerConfig['user_routes'] ?? [],
                $routerConfig['reserved_prefixes'] ?? []
            );
        }

        $dataConfigPath = $this->paths->config('data.php');
        $dataConfig = file_exists($dataConfigPath) ? require $dataConfigPath : [];
        $validationConfig = is_array($dataConfig) ? ($dataConfig['validation'] ?? []) : [];

        $validator = new Validator($validationConfig);

        /** @var Request $request */
        $request = $this->container->get(Request::class);
        $request->setValidator($validator);
    }

    protected function bootApplication(): void
    {
        $app = new App(
            $this->paths,
            $this->container,
            $this->middlewareMap,
            $this->controllerNamespace
        );

        $this->container->set(App::class, $app);
    }

    public function run(): void
    {
        try {
            /** @var App $app */
            $app = $this->container->get(App::class);
            $app->run();
        } catch (Throwable $e) {
            $this->handleException($e);
        }
    }

    protected function handleException(Throwable $e): void
    {
        $logDir = $this->paths->storage('logs');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }

        $date = date('Y-m-d');
        $time = date('Y-m-d H:i:s');
        $uri = $_SERVER['REQUEST_URI'] ?? 'CLI';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'CLI';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $logMessage = sprintf(
            "[%s] [%s %s] [IP: %s]\nException: %s in %s:%d\nStack trace:\n%s\n%s\n",
            $time,
            $method,
            $uri,
            $ip,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString(),
            str_repeat('-', 80)
        );

        @file_put_contents($logDir . DIRECTORY_SEPARATOR . "error-{$date}.log", $logMessage, FILE_APPEND | LOCK_EX);
        error_log($e->getMessage());

        http_response_code(500);

        $request = $this->container->has(Request::class) ? $this->container->get(Request::class) : null;
        if ($request instanceof Request && $request->expectsJson()) {
            $payload = [
                'success' => false,
                'message' => Config::$env === 'development' ? $e->getMessage() : 'Internal Server Error',
            ];
            if (Config::$env === 'development') {
                $payload['file'] = $e->getFile() . ':' . $e->getLine();
            }
            $response = $this->container->has(Response::class) ? $this->container->get(Response::class) : new Response();
            $response->json($payload, 500);
        }

        if (Config::$env === 'development') {
            echo '<h1>Kernel Crash</h1>';
            echo '<pre>';
            echo htmlspecialchars($e->getMessage()) . PHP_EOL . PHP_EOL;
            echo htmlspecialchars($e->getFile() . ':' . $e->getLine()) . PHP_EOL . PHP_EOL;
            echo htmlspecialchars($e->getTraceAsString());
            echo '</pre>';
        } else {
            echo '<h1>Application Error</h1>';
            echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
        }
    }
}
