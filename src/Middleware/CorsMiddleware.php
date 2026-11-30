<?php

declare(strict_types=1);

namespace Golo\Middleware;

use Golo\Config;
use Golo\Request;
use Golo\Response;

/**
 * Built-in CORS middleware for API & REST endpoints.
 * Automatically responds to OPTIONS preflight requests with HTTP 204.
 */
class CorsMiddleware extends BaseMiddleware
{
    public function handle(
        Request $request,
        Response $response,
        callable $next,
        mixed $param = null
    ): mixed {
        $corsConfig = Config::get('cors', []);
        $origin = (string) ($param ?: ($corsConfig['origin'] ?? '*'));
        $methods = (string) ($corsConfig['methods'] ?? 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $headers = (string) ($corsConfig['headers'] ?? 'Content-Type, Authorization, X-Requested-With, Accept');

        $response->cors($origin, $methods, $headers);

        if ($request->isMethod('OPTIONS')) {
            $response->noContent();
        }

        return $next($request, $response);
    }
}
