<?php

declare(strict_types=1);

namespace Golo\Middleware;

use Golo\Request;
use Golo\Response;

/**
 * Ensures write API requests (POST/PUT/PATCH) with JSON Content-Type contain valid JSON.
 */
class JsonBodyMiddleware extends BaseMiddleware
{
    public function handle(
        Request $request,
        Response $response,
        callable $next,
        mixed $param = null
    ): mixed {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true) && $request->isJson()) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && trim($raw) !== '') {
                json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $response->error('Invalid JSON payload: ' . json_last_error_msg(), 400);
                }
            }
        }

        return $next($request, $response);
    }
}
