# Golo Framework — Complete Codebase Study Guide

> **Purpose:** This document is a complete architectural and class-by-class reference of the **Golo** PHP 8.2+ MVC & REST API framework (`manuels/golo`). It is structured for study in NotebookLM or technical onboarding.

---

## 1. High-Level Overview

**Golo** is a lightweight, zero-bloat PHP 8.2+ framework extracted from a production MVC codebase and decoupled into a reusable Composer library (`"type": "library"`, namespace `Golo\`).

### Design Philosophy
1. **Minimal Dependencies:** Only `php >= 8.2` and `vlucas/phpdotenv` are required.
2. **Graceful Degradation:** Applications can boot and serve views or JSON responses even when no database is configured (`Database::connection()` returns `null` rather than crashing).
3. **Dual Web + REST API First:** First-class support for both server-rendered PHP views (`Controller`, `Loader`) and JSON REST APIs (`ApiController`, `routes/api.php`, `Router::apiResource`, `CorsMiddleware`, `JsonBodyMiddleware`, JSON error negotiation).
4. **Convention with Opt-in Complexity:** Features like user-scoped multi-tenant URLs (`/{username}/dashboard`), tenant resolution (`TenantResolverInterface`), and DB post-connect hooks are completely opt-in.
5. **Instant Client Scaffolding:** Ships with a Composer binary (`bin/golo`) so developers can run `golo create-project <name>` in any empty folder and immediately get a runnable app whose framework lives cleanly inside `vendor/manuels/golo`.

---

## 2. Directory & File Inventory

```text
golo/
├── composer.json                          # Package metadata, PSR-4 (Golo\ -> src/), bin/golo, helpers autoload
├── bin/
│   └── golo                               # Executable CLI (create-project, make:controller, make:api, make:model)
├── src/
│   ├── Kernel.php                         # Top-level bootstrapper, DI registration, config boot, global error handler
│   ├── App.php                            # HTTP runtime: route loading, CORS preflight, dispatch, middleware execution
│   ├── Container.php                      # Reflection-based auto-wiring Dependency Injection container
│   ├── PathResolver.php                   # Normalized path resolution (root, webRoot, app, views, config, routes, storage)
│   ├── Config.php                         # .env loader, environment detection, DB credentials, i18n, PHP error config
│   ├── Router.php                         # HTTP verb routing, route groups, apiResource(), parameter extraction, opt-in tenancy
│   ├── Request.php                        # HTTP method, URI, headers, Bearer token, JSON/GET/POST input, validation proxy
│   ├── Response.php                       # HTTP status, headers, CORS, JSON/success/created/error/noContent/redirect/send
│   ├── Controller.php                     # Base MVC controller (views, layouts, partials, nav stack history, IDE helper)
│   ├── ApiController.php                  # Base REST API controller (ok, created, fail, noContent, validateOrFail)
│   ├── Loader.php                         # Isolated-closure PHP template renderer bound to Controller
│   ├── Database.php                       # Lazy PDO singleton with graceful fallback & onConnect() hooks
│   ├── QueryBuilder.php                   # Chainable parameterized SQL builder (select, join, where, whereIn, update, delete)
│   ├── Model.php                          # Base ActiveRecord-like model (CRUD, fillable, slugs, transactions)
│   ├── Session.php                        # Hardened PHP session wrapper (flash messages, CSRF token generation/validation)
│   ├── Validator.php                      # Rule-based input validator (required, email, min, matches + named rule groups)
│   ├── Console/
│   │   └── ProjectScaffolder.php          # Generates complete starter applications for `golo create-project`
│   ├── Database/
│   │   ├── Migration.php                  # Abstract migration base class (up/down, createTable, alterTable, execute)
│   │   ├── Schema.php                     # Static DDL runner (create, table, dropIfExists, hasTable, hasColumn)
│   │   ├── Blueprint.php                  # Fluent table/column/index/FK builder for CREATE & ALTER TABLE
│   │   ├── ColumnDefinition.php           # Column types & modifiers (nullable, default, unique, unsigned, after, change)
│   │   └── Migrator.php                   # Batch-tracked migration runner, rollback, reset, status & stub generator
│   ├── Contracts/
│   │   └── TenantResolverInterface.php    # Contract for resolving `/{username}/...` route tenants
│   ├── Middleware/
│   │   ├── MiddlewareInterface.php        # Standard middleware handle() signature
│   │   ├── BaseMiddleware.php             # Pass-through abstract middleware base
│   │   ├── Pipeline.php                   # Onion-style middleware pipeline runner
│   │   ├── CorsMiddleware.php             # Built-in CORS headers + OPTIONS 204 preflight handler
│   │   └── JsonBodyMiddleware.php         # Built-in malformed JSON payload guard (returns 400 JSON)
│   └── Support/
│       └── helpers.php                    # Global helpers: base_url(), get_back_url(), access(), getReadingTime(), dd(), __()
├── README.md                              # GitHub overview & quickstart
└── golo.md                                # This study guide
```

---

## 3. Request Lifecycle

Every HTTP request flows through a clean, predictable pipeline:

```text
public/index.php
  │
  ├── 1. new PathResolver(root, webRoot)
  ├── 2. $kernel = new Kernel($paths)
  ├── 3. $kernel->boot()
  │       ├── registerBaseServices()   -> binds PathResolver, Container, Session, Request, Response
  │       ├── loadAppConfig()          -> Config::init() (.env, app.php, timezone, lang, error logging)
  │       │                            -> loads middleware.php (merged with built-in 'cors' & 'json')
  │       │                            -> configures optional controller_namespace & router user-scoped rules
  │       │                            -> loads data.php validation groups -> injects Validator into Request
  │       └── bootApplication()        -> instantiates App with paths, container, middlewareMap, controllerNamespace
  │
  └── 4. $kernel->run()
          └── App::run()
                ├── bootCoreServices() -> ensures Request/Response/Router are bound & calls $request->init()
                ├── loadRoutes()       -> requires routes/web.php (if present)
                │                      -> requires routes/api.php inside group(prefix: 'api', middleware: ['cors'])
                └── handleRequest()
                      ├── OPTIONS /api/* -> immediate CORS headers + 204 No Content
                      ├── Router::dispatch($uri, $method) -> matches route, extracts {params} & optional username
                      ├── Optional TenantResolverInterface::resolve($username) -> sets $request->setUser()
                      ├── Instantiates Controller(Request, Response, PathResolver, Session) -> calls boot()
                      └── Middleware\Pipeline::send()->through($middlewares)->then($controller->$method(...$params))
```

### Content-Negotiated Error Handling
Both `App::abort()` and `Kernel::handleException()` check `$request->expectsJson()`:
- If the URI starts with `/api` or the `Accept` header includes `application/json`, Golo responds with structured JSON:
  ```json
  { "success": false, "message": "Route not found: api/unknown" }
  ```
- Otherwise, it renders a clean HTML error page (with stack trace only when `APP_ENV=development`).

---

## 4. Core Components Reference

### 4.1 `Golo\Kernel` (`src/Kernel.php`)
The entry point for booting and running an application.
- **Fluent Configuration API (before `boot()`):**
  - `setControllerNamespace(string $namespace): self` — defaults to `App\Controllers\`.
  - `setTenantResolver(string|TenantResolverInterface $resolver): self` — binds tenant resolver in the container.
  - `onDatabaseConnect(callable $hook): self` — registers a PDO post-connect callback.
  - `getContainer(): Container`, `getRouter(): Router`.
- **Built-in Middleware Aliases:** `'cors' => CorsMiddleware::class`, `'json' => JsonBodyMiddleware::class`. Any entries in `src/App/Config/middleware.php` are merged on top.
- **Crash Logging:** Uncaught `Throwable`s are logged to `storage/logs/error-YYYY-MM-DD.log` with timestamp, HTTP method, URI, IP, message, file/line, and stack trace.

### 4.2 `Golo\App` (`src/App.php`)
Orchestrates request handling once booted by `Kernel`.
- Loads `routes/web.php` (or `src/Utils/Routes.php`) and `routes/api.php` (automatically prefixed with `/api` and wrapped in `cors` middleware).
- Resolves middleware strings including colon parameters (e.g., `'role:admin'` splits into `[RoleMiddleware::class, 'admin']`).
- Resolves controllers either as relative names (`Api/HealthController` → `App\Controllers\Api\HealthController`) or already-qualified FQCNs.

### 4.3 `Golo\Container` (`src/Container.php`)
Lightweight Reflection-based Dependency Injection container.
- `set(string $abstract, mixed $concrete): void` — bind an instance, closure factory `fn(Container $c) => ...`, or class name string.
- `has(string $abstract): bool` — check explicit binding existence.
- `get(string $abstract): mixed` — returns bound value, invokes closure, or auto-wires concrete classes via `ReflectionClass` constructor inspection (respecting default parameter values).

### 4.4 `Golo\PathResolver` (`src/PathResolver.php`)
Normalizes Windows/Linux directory separators and abstracts project layout.
- Constructor accepts optional `$root`, `$webRoot`, `$appDir`, `$viewsDir`, `$configDir`, `$routesDir`.
- Defaults: `$root` from `APP_ROOT` env or `getcwd()`, `$webRoot` from `PUBLIC_ROOT` env or `<root>/public`.
- Key methods: `root()`, `webRoot()`, `src()`, `app()`, `views()`, `view($path)`, `config($file)`, `routes($file)`, `apiRoutes($file)`, `storage($subpath)`, `media($path)`, `baseUrl()`.

### 4.5 `Golo\Config` (`src/Config.php`)
Static configuration registry initialized once via `Config::init(PathResolver $paths)`.
- Loads `.env` via `Dotenv::createImmutable()`.
- Resolves environment (`APP_ENV`, default `'production'`), base URL (`BASE_URL_<ENV>` or `BASE_URL`), and database config (`DB_HOST_<ENV>`, `DB_USER_<ENV>`, `DB_PASS_<ENV>`, `DB_NAME_<ENV>`, `DB_PORT_<ENV>`, `DB_CONN`, with non-suffixed fallbacks).
- Loads `src/App/Config/app.php` into `Config::$settings` and applies `timezone`.
- Loads language translations from `src/App/Config/lang/<lang>.php` based on `allowed_languages` in `app.php`.
- Configures PHP error reporting and daily log files in `storage/logs/`.
- Helpers: `Config::env($key, $default)`, `Config::get($key, $default)`, `Config::getUrl()`, `Config::reset()`.

### 4.6 `Golo\Router` (`src/Router.php`)
Pure route matcher and context extractor.
- **HTTP Verbs:** `get()`, `post()`, `put()`, `patch()`, `delete()`, `options()`, `any()`.
- **Route Parameters:** Supports `{param}` segments (e.g., `/users/{id}/posts/{slug}`) extracted positionally into `$route['params']`.
- **Route Groups:** `group(['prefix' => 'v1', 'middleware' => ['auth']], fn(Router $Route) => ...)` — supports arbitrary nesting.
- **RESTful Resources:** `apiResource(string $prefix, string $controller, array $middleware = [])` — registers `index`, `show`, `store`, `update` (PUT & PATCH), and `destroy` in one call.
- **Opt-in User-Scoped Routing:** `configureUserScoped(array $userRoutes, array $reservedPrefixes = [])` enables `/{username}/{page}` routing; disabled by default when `$userRoutes` is empty.

### 4.7 `Golo\Request` (`src/Request.php`)
Encapsulates incoming HTTP request state.
- **Method & URI:** `method()`, `isMethod($method)`, `uri()`, `resolvedUri()`. Reads `$_GET['url']` (Apache `.htaccess`) or falls back to `parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)` (Nginx / PHP built-in server).
- **Headers & Auth:** `headers()` (case-insensitive), `header($name, $default)`, `bearerToken()`.
- **Content Negotiation:** `isJson()` (checks `Content-Type`), `expectsJson()` (checks `Accept` or `/api` prefix).
- **Input Access:** `query()` / `get()`, `post()`, `json($key, $default)` (cached `php://input` decode), `input($key, $default)`, `all()`.
- **Validation:** `validate(array|string $rules): bool`, `errors(): array`.
- **Tenant / User Context:** `username()`, `hasTenant()`, `setUser(object $user)`, `user()`.

### 4.8 `Golo\Response` (`src/Response.php`)
Fluent HTTP response builder.
- `setStatus(int $code): self`, `header(string $key, string $value): self`.
- `cors(string $origin, string $methods, string $headers): self` — sets `Access-Control-Allow-*` headers.
- `json(mixed $data, int $status = 200): void` — cleans output buffer, sets `application/json; charset=utf-8`, encodes with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`.
- `success($data, $message = 'OK', $status = 200): void` — `{ "success": true, "message": "...", "data": ... }`.
- `created($data, $message = 'Created'): void` — HTTP 201 wrapper.
- `error($message, $status = 400, $errors = []): void` — `{ "success": false, "message": "...", "errors": ... }`.
- `noContent(): void` — HTTP 204.
- `redirect($url, $status = 302): void`, `send(string $content): void`.

### 4.9 `Golo\Controller`, `Golo\ApiController` & `Golo\Loader`
- **`Controller` (`src/Controller.php`):**
  - Receives `Request`, `Response`, `PathResolver`, `Session` via constructor and invokes `protected function boot(): void` for child-class initialization.
  - `view($view, $data, $return)` and `partial($view, $data)` delegate to `Loader`.
  - `render($view, $layout, $data)` captures the inner view into `$shared['content']`, tracks session navigation history (`$backUrl`), optionally generates `_ide_views.php` on `.local` hosts, and renders the layout.
- **`ApiController` (`src/ApiController.php`):**
  - Extends `Controller` with `ok()`, `created()`, `fail()`, `noContent()`, and `validateOrFail($rules)` (automatically returns HTTP 422 JSON with validation errors).
- **`Loader` (`src/Loader.php`):**
  - Resolves dot or slash view names (`auth.login` → `Views/auth/login.php`).
  - Executes templates inside a bound closure (`Closure::bindTo($this->controller)`) so `$this` works inside views without leaking local scope variables.

### 4.10 `Golo\Database`, `Golo\QueryBuilder` & `Golo\Model`
- **`Database` (`src/Database.php`):**
  - Lazy PDO singleton (`Database::connection(): ?PDO`). Returns `null` if DB credentials are missing or connection fails.
  - `Database::onConnect(callable $hook)` registers callbacks executed once upon connection (e.g., SQLite pragmas, session timezone, schema checks).
  - `Database::setConnection(?PDO $pdo)` and `Database::reset()` support unit testing and custom PDO drivers.
- **`QueryBuilder` (`src/QueryBuilder.php`):**
  - Fluent, parameterized SQL builder with safe identifier backtick-escaping (`escapeColumn`) and unique sequential parameter binding (`$bindCounter`) to prevent placeholder collisions.
  - Supports `table()`, `tableRaw()`, `select()`, `selectRaw()`, `join()`, `joinRaw()`, `where()`, `orWhere()`, `whereIn()`, `whereRaw()`, `whereNotNull()`, `groupBy()`, `orderBy()`, `orderByRaw()`, `limit()`, `offset()`, `count()`, `get()`, `first()`, `updateWhere()`, `delete()`, `increment()`.
  - Degrades gracefully (returns `[]`, `0`, or `false`) if no DB connection exists.
- **`Model` (`src/Model.php`):**
  - Abstract base model defining `$table`, `$primaryKey`, `$fillable`, `$timestamps`, `$slugColumn`.
  - Magic properties `$this->query` (fresh `QueryBuilder`) and `$this->db` (lazy `PDO`).
  - CRUD: `findAll()`, `find()`, `where()`, `get()`, `first()`, `create()`, `update()`, `delete()`, `findBySlug()`, `findByEmail()`.
  - Slug generation: `slugify()` & `generateSlug()` (auto-increments suffix if slug exists).
  - Transactions: `beginTransaction()`, `commit()`, `rollBack()`, and `runInTransaction(callable $fn)` which catches **both** `Exception` and PHP 8 `Error`/`Throwable` to guarantee rollback.

### 4.11 `Golo\Session` & `Golo\Validator`
- **`Session` (`src/Session.php`):**
  - Enforces `session.use_strict_mode`, `use_only_cookies`, `cookie_httponly`, and `cookie_secure` on HTTPS.
  - Stores session files in `storage/sessions`.
  - Methods: `set()`, `get()`, `has()`, `remove()`, `destroy()`, `regenerate()`, `flash()`, `getFlash()`, `clearFlash()`, `all()`, `token()`, `validateToken()`.
- **`Validator` (`src/Validator.php`):**
  - Supports inline rules (`'email' => 'required|email'`) and named config rule groups (`validateGroup('register', $data)`).
  - Built-in rules: `required`, `email`, `min:<n>`, `matches:<other_field>`.

### 4.12 Middleware (`src/Middleware/`)
- **`MiddlewareInterface` / `BaseMiddleware`:** Contract `handle(Request $request, Response $response, callable $next, mixed $param = null): mixed`.
- **`Pipeline`:** Uses `array_reduce(array_reverse($middlewares), ...)` to wrap the controller destination in an onion-layered call stack, resolving each middleware class from `Container`.
- **`CorsMiddleware`:** Applies CORS headers from `Config::get('cors')` (or parameter override) and short-circuits `OPTIONS` preflight with 204.
- **`JsonBodyMiddleware`:** Guards `POST`/`PUT`/`PATCH` JSON requests against malformed JSON payloads (returns HTTP 400 JSON).

### 4.13 Helpers (`src/Support/helpers.php`)
Autoloaded by Composer (`"files": ["src/Support/helpers.php"]`), all wrapped in `function_exists()` guards:
- `base_url(string $path = '', string $type = ''): string` — builds URLs and cache-busted asset URLs (`css`, `js`, `img`, `doc`, `vid`).
- `get_back_url(string $fallback = '/'): string` — reads previous URL from session navigation stack.
- `access(string|array $roles): bool` — checks `$_SESSION['user']['role']`.
- `getReadingTime(string $content, int $wpm = 200): string`.
- `dd(mixed ...$vars): never` — dump & die helper.
- `__(string $key, string $default = ''): string` — translation lookup in `Config::$translations`.

---

## 5. CLI & Project Scaffolding (`bin/golo` & `src/Console/ProjectScaffolder.php`)

Golo acts as both the **framework library** and the **CLI project installer**:

| Command | Behavior |
|---|---|
| `golo create-project <name>` | Scaffolds a full Web + REST API starter project with `composer.json` pre-wired to `https://github.com/manuelseffe/golo.git` and a `README.md`. |
| `golo create-project <name> --local` | Wires `composer.json` to the local Golo directory via Composer's `path` repository. |
| `golo create-project <name> --repo=<url>` | Overrides the GitHub VCS repository URL in `composer.json`. |
| `golo create-project <name> --install` | Runs `composer install` automatically after scaffolding. |
| `golo make:controller <Name>` | Generates a web `Controller` in `src/App/Controllers/`. |
| `golo make:api <Name>` | Generates a REST `ApiController` with `index/show/store/update/destroy` in `src/App/Controllers/Api/`. |
| `golo make:model <Name>` | Generates a `Model` in `src/App/Models/` with inferred snake_case plural table name. |
| `golo make:migration <name>` | Generates a timestamped migration in `database/migrations/` (auto-detects `create_*_table` vs alter/update). |
| `golo migrate` / `migrate:run` / `make:migrate:run` | Runs all pending migrations in a new batch tracked in the `migrations` table. |
| `golo migrate:rollback` / `make:migrate-rollback [--step=N]` | Rolls back the last batch (or N batches) in reverse order via `down()`. |
| `golo migrate:reset` / `make:migrate-reset` | Rolls back all executed migrations. |
| `golo migrate:fresh` / `make:migrate-fresh` | Resets and re-runs all migrations from scratch. |
| `golo migrate:status` / `make:migrate-status` | Prints `Ran` / `Pending` status and batch numbers for every migration file. |

### 5.1 Database Migration Engine (`src/Database/`)
- **`Migration`:** Abstract base class with `up()`, `down()`, `createTable()`, `alterTable()`, `dropTableIfExists()`, and raw `execute(string $sql)`.
- **`Schema` & `Blueprint`:** Driver-aware DDL compiler supporting **MySQL/MariaDB** and **SQLite**. Supports `id()`, `string()`, `text()`, `longText()`, `integer()`, `bigInteger()`, `unsignedBigInteger()`, `decimal()`, `boolean()`, `enum()`, `json()`, `date()`, `dateTime()`, `timestamp()`, `timestamps()`, `softDeletes()`, plus modifiers (`nullable()`, `default()`, `unique()`, `unsigned()`, `after()`, `change()`) and alter commands (`dropColumn()`, `renameColumn()`, `index()`, `dropIndex()`, `foreign()`).
- **`Migrator`:** Automatically creates the `migrations` table (`id`, `migration`, `batch`, `executed_at`), tracks execution batches, and supports step-wise rollback, full reset, and status inspection.

---

## 6. Key Extension Points & Architecture Patterns

1. **Custom Middleware:** Extend `Golo\Middleware\BaseMiddleware`, implement `handle()`, and map an alias in `src/App/Config/middleware.php`.
2. **Multi-Tenant / User-Scoped URLs:** Configure `router.user_routes` and `router.reserved_prefixes` in `src/App/Config/app.php` and bind a `TenantResolverInterface` implementation via `$kernel->setTenantResolver(...)`.
3. **Database Boot Hooks:** Pass a closure to `$kernel->onDatabaseConnect(fn(\PDO $pdo) => ...)` to run migrations, PRAGMAs, or session settings once per connection.
4. **Custom Directory Layout:** Pass custom `$appDir`, `$viewsDir`, `$configDir`, `$routesDir` into `new PathResolver(...)`.
5. **Upgrading Across Client Projects:** Tag semantic versions in the `golo` GitHub repo (`v0.1.0`, `v1.0.0`, etc.), then run `composer update manuels/golo` in any client app to pull framework upgrades cleanly into `vendor/` without touching app code.
