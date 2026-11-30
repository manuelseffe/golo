<?php

declare(strict_types=1);

namespace Golo;

class Request
{
    protected ?string $username = null;
    protected string $resolvedUri = '/';
    protected ?object $user = null;

    protected ?Validator $validator = null;
    protected array $errors = [];
    protected ?array $parsedJson = null;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function isMethod(string $method): bool
    {
        return $this->method() === strtoupper($method);
    }

    protected function rawUri(): string
    {
        if (isset($_GET['url'])) {
            return (string) $_GET['url'];
        }

        if (!empty($_SERVER['REQUEST_URI'])) {
            return (string) (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
        }

        return '';
    }

    public function uri(): string
    {
        return trim($this->rawUri(), '/');
    }

    public function headers(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $key => $value) {
                $headers[strtolower((string) $key)] = $value;
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] ??= $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] ??= $value;
            }
        }

        return $headers;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        $headers = $this->headers();
        return $headers[strtolower($name)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $auth = (string) ($this->header('authorization') ?? '');
        if (preg_match('/^Bearer\s+(.+)$/i', trim($auth), $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    public function isJson(): bool
    {
        $contentType = strtolower((string) ($this->header('content-type') ?? ''));
        return str_contains($contentType, 'application/json') || str_contains($contentType, '+json');
    }

    public function expectsJson(): bool
    {
        $accept = strtolower((string) ($this->header('accept') ?? ''));
        if (str_contains($accept, 'application/json') || str_contains($accept, '+json')) {
            return true;
        }

        $uri = $this->uri();
        return $uri === 'api' || str_starts_with($uri, 'api/');
    }

    public function json(?string $key = null, mixed $default = null): mixed
    {
        if ($this->parsedJson === null) {
            $rawBody = file_get_contents('php://input');
            $decoded = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : [];
            $this->parsedJson = is_array($decoded) ? $decoded : [];
        }

        if ($key === null) {
            return $this->parsedJson;
        }

        return $this->parsedJson[$key] ?? $default;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_GET;
        }

        return $_GET[$key] ?? $default;
    }

    public function get(?string $key = null, mixed $default = null): mixed
    {
        return $this->query($key, $default);
    }

    public function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_POST;
        }

        return $_POST[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        return $all[$key] ?? $default;
    }

    public function all(): array
    {
        return array_merge($_GET, $_POST, $this->json());
    }

    public function setValidator(Validator $validator): void
    {
        $this->validator = $validator;
    }

    public function validate(array|string $rules): bool
    {
        if (!$this->validator) {
            throw new \RuntimeException('Validator engine has not been initialized inside the Request lifecycle.');
        }

        $data = $this->all();

        if (is_string($rules)) {
            $isValid = $this->validator->validateGroup($rules, $data);
        } else {
            $isValid = $this->validator->validate($data, $rules);
        }

        if (!$isValid) {
            $this->errors = $this->validator->errors();
        } else {
            $this->errors = [];
        }

        return $isValid;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function setUsername(?string $username): void
    {
        $this->username = $username;
    }

    public function username(): ?string
    {
        return $this->username;
    }

    private function normalize(string $uri): string
    {
        $uri = trim($uri, '/');
        return $uri === '' ? '/' : '/' . $uri;
    }

    public function setResolvedUri(string $uri): void
    {
        $this->resolvedUri = $this->normalize($uri);
    }

    public function resolvedUri(): string
    {
        return $this->resolvedUri;
    }

    public function init(): void
    {
        $this->resolvedUri = $this->normalize($this->rawUri());
    }

    public function hasTenant(): bool
    {
        return $this->username !== null;
    }

    public function isTenantResolved(): bool
    {
        return $this->username !== null;
    }

    public function setUser(object $user): void
    {
        $this->user = $user;
    }

    public function user(): ?object
    {
        return $this->user;
    }
}
