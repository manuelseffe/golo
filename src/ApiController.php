<?php

declare(strict_types=1);

namespace Golo;

/**
 * Base controller tailored for JSON / REST API endpoints.
 */
abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): void
    {
        $this->response->success($data, $message, $status);
    }

    protected function created(mixed $data = null, string $message = 'Created'): void
    {
        $this->response->created($data, $message);
    }

    protected function fail(string $message, int $status = 400, array $errors = []): void
    {
        $this->response->error($message, $status, $errors);
    }

    protected function noContent(): void
    {
        $this->response->noContent();
    }

    /**
     * Validate request input and automatically respond with HTTP 422 JSON on failure.
     */
    protected function validateOrFail(array|string $rules): array
    {
        if (!$this->request->validate($rules)) {
            $this->fail('Validation failed.', 422, $this->request->errors());
        }

        return $this->request->all();
    }
}
