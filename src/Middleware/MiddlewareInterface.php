<?php

declare(strict_types=1);

namespace Golo\Middleware;

use Golo\Request;
use Golo\Response;

interface MiddlewareInterface
{
    public function handle(
        Request $request,
        Response $response,
        callable $next,
        mixed $param = null
    ): mixed;
}
