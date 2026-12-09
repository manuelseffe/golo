# Golo Framework

A lightweight, dependency-minimal **PHP 8.2+ MVC & REST API micro-framework** with a built-in CLI project scaffolder (`golo`).

## Features

- **Zero-bloat core**: Only requires `php >= 8.2` and `vlucas/phpdotenv`.
- **Web MVC & REST APIs out of the box**:
  - Automatic loading of `routes/web.php` and `routes/api.php` (auto-prefixed with `/api` + CORS).
  - Route groups (`$Route->group(['prefix' => ..., 'middleware' => ...])`) and 1-line RESTful CRUD (`$Route->apiResource(...)`).
  - `ApiController` base class with `$this->ok()`, `$this->created()`, `$this->fail()`, `$this->noContent()`, and `$this->validateOrFail()`.
  - Built-in `CorsMiddleware` (with automatic `OPTIONS` preflight handling) and `JsonBodyMiddleware`.
  - JSON-aware error & exception handling (returns JSON for `/api/*` or `Accept: application/json`).
- **Auto-wiring DI Container** (`Golo\Container`) & **Middleware Pipeline** (`Golo\Middleware\Pipeline`).
- **Database & Models**: Graceful PDO connection (`Database`), chainable `QueryBuilder`, and `Model` with fillable filtering, slugs, timestamps, and `runInTransaction()`.
- **Views & Layouts**: Isolated-scope `Loader` with layout wrapping, partials, navigation history (`$backUrl`), and local IDE view-variable helper generation.
- **Sessions, CSRF, Validation & i18n**: Built-in `Session`, `Validator`, and `__('key')` translation helper.
- **CLI Scaffolder (`bin/golo`)**: Create ready-to-run client apps in seconds (`golo create-project solar-app`).

---

## Quick Start

### 1. Install the Golo CLI Globally (One-Time Setup)

```bash
composer global config repositories.golo vcs https://github.com/manuelseffe/golo.git
composer global require manuels/golo:^1.0
```

Make sure Composer's global `vendor/bin` folder is on your `PATH` (check with `composer global config bin-dir --absolute`).

### 2. Create a New Client Project

From any directory:

```bash
golo create-project solar-app
```

This scaffolds `solar-app/` with a complete starter template (Web + API) and a `README.md`.

### 3. Install the Framework & Run

```bash
cd solar-app
composer install
php -S localhost:8000 -t public
```

- Web home page: `http://localhost:8000/`
- API health check: `http://localhost:8000/api/health`

*(Tip: Pass `--install` to run `composer install` automatically during creation: `golo create-project solar-app --install`.)*

---

## Routing (Web & REST API)

### Web Routes (`routes/web.php`)

```php
<?php

/** @var \Golo\Router $Route */
$Route->get('/', 'HomeController@index');
$Route->post('/contact', 'ContactController@submit', ['auth']);
```

### REST API Routes (`routes/api.php`)

Everything in `routes/api.php` is automatically prefixed with `/api` and wrapped with `cors` middleware:

```php
<?php

/** @var \Golo\Router $Route */
$Route->get('/health', 'Api/HealthController@index');

$Route->group(['prefix' => 'v1', 'middleware' => ['json']], function (\Golo\Router $Route) {
    $Route->apiResource('/products', 'Api/ProductController');
});
```

`$Route->apiResource('/products', 'Api/ProductController')` registers:

| Method | URI | Action |
|---|---|---|
| `GET` | `/api/v1/products` | `Api\ProductController@index` |
| `GET` | `/api/v1/products/{id}` | `Api\ProductController@show` |
| `POST` | `/api/v1/products` | `Api\ProductController@store` |
| `PUT` / `PATCH` | `/api/v1/products/{id}` | `Api\ProductController@update` |
| `DELETE` | `/api/v1/products/{id}` | `Api\ProductController@destroy` |

### Building an API Controller

```php
<?php

namespace App\Controllers\Api;

use Golo\ApiController;

class ProductController extends ApiController
{
    public function store(): void
    {
        $data = $this->validateOrFail([
            'name' => 'required|min:3',
            'email' => 'required|email',
        ]);

        // Save via Model...
        $this->created($data, 'Product created');
    }
}
```

Read headers, bearer tokens, and JSON payloads directly from `$this->request`:

```php
$token = $this->request->bearerToken();
$name  = $this->request->json('name');
$all   = $this->request->all();
```

---

## CLI Commands

```bash
golo create-project <name> [--repo=<url>] [--local] [--install]
golo make:controller <Name>
golo make:api <Name>
golo make:model <Name>
golo --version
```

---

## Updating Golo in Existing Projects

Whenever a new version of `manuels/golo` is tagged on GitHub, run inside any project:

```bash
composer update manuels/golo
```

---

## Documentation

For a full architectural deep-dive and class-by-class study reference (ideal for NotebookLM or onboarding), see [golo.md](golo.md).

## License

MIT
