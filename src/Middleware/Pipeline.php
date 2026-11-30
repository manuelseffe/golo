<?php

declare(strict_types=1);

namespace Golo\Middleware;

use Closure;
use Golo\Container;
use Golo\Request;
use Golo\Response;

class Pipeline
{
    protected Container $container;
    protected Request $request;
    protected Response $response;

    /**
     * Already resolved middleware:
     * [
     *   [ClassName::class, param]
     * ]
     */
    protected array $middlewares = [];

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    public function send(Request $request, Response $response): self
    {
        $this->request = $request;
        $this->response = $response;

        return $this;
    }

    public function through(array $middlewares): self
    {
        $this->middlewares = $middlewares;

        return $this;
    }

    public function then(Closure $destination): mixed
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            function ($next, $layer) {
                return function (Request $request, Response $response) use ($next, $layer) {
                    [$class, $param] = $layer + [null, null];

                    $middleware = $this->container->get($class);

                    if (!method_exists($middleware, 'handle')) {
                        throw new \RuntimeException(
                            "Middleware [{$class}] must implement handle()"
                        );
                    }

                    return $middleware->handle(
                        $request,
                        $response,
                        $next,
                        $param
                    );
                };
            },
            $destination
        );

        return $pipeline($this->request, $this->response);
    }
}
