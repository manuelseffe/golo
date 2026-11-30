<?php

declare(strict_types=1);

namespace Golo;

class Response
{
    public function setStatus(int $code): self
    {
        http_response_code($code);
        return $this;
    }

    public function header(string $key, string $value): self
    {
        if (!headers_sent()) {
            header("{$key}: {$value}");
        }
        return $this;
    }

    public function cors(
        string $origin = '*',
        string $methods = 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
        string $headers = 'Content-Type, Authorization, X-Requested-With, Accept'
    ): self {
        return $this->header('Access-Control-Allow-Origin', $origin)
            ->header('Access-Control-Allow-Methods', $methods)
            ->header('Access-Control-Allow-Headers', $headers);
    }

    public function json(mixed $data, int $status = 200): void
    {
        if (ob_get_length()) {
            ob_clean();
        }

        $this->setStatus($status)
            ->header('Content-Type', 'application/json; charset=utf-8');

        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function success(mixed $data = null, string $message = 'OK', int $status = 200): void
    {
        $payload = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        $this->json($payload, $status);
    }

    public function created(mixed $data = null, string $message = 'Created'): void
    {
        $this->success($data, $message, 201);
    }

    public function error(string $message, int $status = 400, array $errors = []): void
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        $this->json($payload, $status);
    }

    public function noContent(): void
    {
        if (ob_get_length()) {
            ob_clean();
        }

        $this->setStatus(204);
        exit;
    }

    public function redirect(string $url, int $status = 302): void
    {
        $this->setStatus($status);
        $this->header('Location', $url);
        exit;
    }

    public function send(string $content): void
    {
        echo $content;
    }
}
