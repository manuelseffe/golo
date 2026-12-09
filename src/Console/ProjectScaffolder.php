<?php

declare(strict_types=1);

namespace Golo\Console;

class ProjectScaffolder
{
    public const DEFAULT_REPO_URL = 'https://github.com/manuelseffe/golo.git';

    /**
     * Scaffold a new Golo application inside $targetDir.
     *
     * @param string      $projectName Folder / slug name (e.g. "solar-app")
     * @param string      $targetDir   Absolute path to create
     * @param string|null $repoUrl     GitHub VCS URL for manuels/golo
     * @param bool        $useLocal    Use local Composer path repository instead of VCS
     * @param string|null $localPath   Path to local Golo package when $useLocal is true
     *
     * @return string[] Relative paths of created files
     */
    public function create(
        string $projectName,
        string $targetDir,
        ?string $repoUrl = null,
        bool $useLocal = false,
        ?string $localPath = null
    ): array {
        $slug = $this->slugify($projectName);
        $title = $this->titleize($projectName);

        if (is_dir($targetDir) && count(array_diff(scandir($targetDir) ?: [], ['.', '..'])) > 0) {
            throw new \RuntimeException("Target directory already exists and is not empty: {$targetDir}");
        }

        $repo = $repoUrl ?: (getenv('GOLO_REPO_URL') ?: self::DEFAULT_REPO_URL);
        $goloRoot = $localPath ? str_replace('\\', '/', $localPath) : str_replace('\\', '/', dirname(__DIR__, 2));

        $files = [
            'composer.json' => $this->composerJson($slug, $title, $repo, $useLocal, $goloRoot),
            'README.md' => $this->readme($slug, $title, $repo, $useLocal),
            '.env.example' => $this->envExample($slug, $title),
            '.gitignore' => $this->gitignore(),
            'public/index.php' => $this->publicIndex(),
            'public/.htaccess' => $this->publicHtaccess(),
            'routes/web.php' => $this->routesWeb(),
            'routes/api.php' => $this->routesApi(),
            'src/App/Config/app.php' => $this->configApp($title),
            'src/App/Config/middleware.php' => $this->configMiddleware(),
            'src/App/Config/data.php' => $this->configData(),
            'src/App/Config/lang/en.php' => $this->configLangEn($title),
            'src/App/Controllers/HomeController.php' => $this->homeController($title),
            'src/App/Controllers/Api/HealthController.php' => $this->healthApiController($title),
            'src/App/Views/layouts/main.php' => $this->layoutMain($title),
            'src/App/Views/home.php' => $this->viewHome(),
            'database/migrations/.gitkeep' => '',
            'storage/logs/.gitkeep' => '',
            'storage/sessions/.gitkeep' => '',
        ];

        $created = [];
        foreach ($files as $relative => $content) {
            $fullPath = $targetDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $dir = dirname($fullPath);

            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException("Failed to create directory: {$dir}");
            }

            if (file_put_contents($fullPath, $content) === false) {
                throw new \RuntimeException("Failed to write file: {$fullPath}");
            }

            $created[] = $relative;
        }

        return $created;
    }

    protected function slugify(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = (string) preg_replace('/[^a-z0-9\-]+/', '-', $slug);
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : 'golo-app';
    }

    protected function titleize(string $name): string
    {
        return ucwords(str_replace(['-', '_'], ' ', trim($name)));
    }

    protected function composerJson(
        string $slug,
        string $title,
        string $repoUrl,
        bool $useLocal,
        string $localPath
    ): string {
        $repository = $useLocal
            ? [
                'type' => 'path',
                'url' => $localPath,
                'options' => ['symlink' => true],
            ]
            : [
                'type' => 'vcs',
                'url' => $repoUrl,
            ];

        $versionConstraint = $useLocal ? '@dev' : '^1.0';

        $data = [
            'name' => "app/{$slug}",
            'description' => "{$title} — built with the Golo PHP framework",
            'type' => 'project',
            'license' => 'proprietary',
            'repositories' => [$repository],
            'require' => [
                'php' => '>=8.2',
                'manuels/golo' => $versionConstraint,
            ],
            'autoload' => [
                'psr-4' => [
                    'App\\' => 'src/App/',
                ],
            ],
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    protected function readme(string $slug, string $title, string $repoUrl, bool $useLocal): string
    {
        $sourceNote = $useLocal
            ? "This project is configured to install `manuels/golo` from your local path repository."
            : "This project is configured to install `manuels/golo` from GitHub (`{$repoUrl}`). Update the `repositories[0].url` in `composer.json` if your fork/repository URL differs.";

        return <<<MD
# {$title}

Built with the **Golo** PHP MVC framework.

## Setup & Installing the Framework

{$sourceNote}

### 1. Install the Golo framework into `vendor/`

```bash
cd {$slug}
composer install
```

### 2. Configure your environment

Copy `.env.example` to `.env` and update your base URL and database settings:

```bash
cp .env.example .env
```

### 3. Run the development server

```bash
php -S localhost:8000 -t public
```

Open [http://localhost:8000](http://localhost:8000) in your browser.

## Project Structure

```text
{$slug}/
├── public/               # Web root (index.php, .htaccess, assets)
├── routes/
│   └── web.php           # Application routes
├── src/
│   └── App/
│       ├── Config/       # app.php, middleware.php, data.php, lang/
│       ├── Controllers/  # Application controllers (App\\Controllers\\*)
│       ├── Models/       # Database models extending Golo\\Model
│       └── Views/        # PHP templates & layouts
├── storage/              # Logs & sessions
└── vendor/               # Golo framework & Composer dependencies
```

## Updating the Golo Framework

Whenever a new version of `manuels/golo` is released on GitHub, pull it into `vendor/` with:

```bash
composer update manuels/golo
```

## Database Migrations

```bash
# Create a new table migration
golo make:migration create_users_table

# Create an alter/update table migration
golo make:migration add_phone_to_users_table

# Run pending migrations
golo migrate:run          # or: golo make:migrate:run

# Roll back the last batch (or --step=2)
golo migrate:rollback     # or: golo make:migrate-rollback

# Check migration status
golo migrate:status
```
MD;
    }

    protected function envExample(string $slug, string $title): string
    {
        return <<<ENV
APP_NAME="{$title}"
APP_ENV=development
BASE_URL_DEVELOPMENT=http://localhost:8000
BASE_URL_PRODUCTION=https://example.com

# Database (optional — app runs cleanly without DB until a Model queries it)
DB_CONN=mysql
DB_HOST_DEVELOPMENT=127.0.0.1
DB_PORT_DEVELOPMENT=3306
DB_NAME_DEVELOPMENT={$slug}
DB_USER_DEVELOPMENT=root
DB_PASS_DEVELOPMENT=
ENV;
    }

    protected function gitignore(): string
    {
        return <<<TXT
/vendor/
.env
_ide_views.php
storage/logs/*.log
storage/sessions/*
!storage/logs/.gitkeep
!storage/sessions/.gitkeep
.DS_Store
Thumbs.db
TXT;
    }

    protected function publicIndex(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    http_response_code(500);
    exit('Golo framework not installed yet. Run: composer install');
}

require_once $autoload;

use Golo\Kernel;
use Golo\PathResolver;

$paths = new PathResolver(
    root: dirname(__DIR__),
    webRoot: __DIR__
);

$kernel = new Kernel($paths);
$kernel->boot();
$kernel->run();
PHP;
    }

    protected function publicHtaccess(): string
    {
        return <<<'HTACCESS'
<IfModule mod_rewrite.c>
    RewriteEngine On

    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^(.*)$ index.php?url=$1 [QSA,L]
</IfModule>
HTACCESS;
    }

    protected function routesWeb(): string
    {
        return <<<'PHP'
<?php

/** @var \Golo\Router $Route */
$Route->get('/', 'HomeController@index');
PHP;
    }

    protected function routesApi(): string
    {
        return <<<'PHP'
<?php

/**
 * API Routes — automatically prefixed with `/api` and wrapped with CORS middleware.
 *
 * @var \Golo\Router $Route
 */
$Route->get('/health', 'Api/HealthController@index');

// Example RESTful resource:
// $Route->apiResource('/v1/items', 'Api/ItemController', ['json']);
PHP;
    }

    protected function healthApiController(string $title): string
    {
        $escapedTitle = addslashes($title);

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use Golo\ApiController;

class HealthController extends ApiController
{
    public function index(): void
    {
        \$this->ok([
            'app' => '{$escapedTitle}',
            'status' => 'healthy',
            'timestamp' => gmdate('c'),
        ], 'API is running');
    }
}
PHP;
    }

    protected function configApp(string $title): string
    {
        $escapedTitle = addslashes($title);

        return <<<PHP
<?php

return [
    'siteName' => '{$escapedTitle}',
    'timezone' => 'UTC',
    'controller_namespace' => 'App\\\\Controllers\\\\',
    'allowed_languages' => ['en'],
    'default_back_url' => '/',
];
PHP;
    }

    protected function configMiddleware(): string
    {
        return <<<'PHP'
<?php

return [
    // 'auth' => App\Middleware\AuthMiddleware::class,
];
PHP;
    }

    protected function configData(): string
    {
        return <<<'PHP'
<?php

return [
    'validation' => [
        // 'login' => [
        //     'email' => 'required|email',
        //     'password' => 'required|min:6',
        // ],
    ],
];
PHP;
    }

    protected function configLangEn(string $title): string
    {
        $escapedTitle = addslashes($title);

        return <<<PHP
<?php

return [
    'welcome' => 'Welcome to {$escapedTitle}',
];
PHP;
    }

    protected function homeController(string $title): string
    {
        $escapedTitle = addslashes($title);

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Controllers;

use Golo\Controller;

class HomeController extends Controller
{
    public function index(): void
    {
        \$this->render('home', 'layouts/main', [
            'title' => '{$escapedTitle}',
            'heading' => __('welcome', 'Welcome to {$escapedTitle}'),
        ]);
    }
}
PHP;
    }

    protected function layoutMain(string $title): string
    {
        return <<<'PHP'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? $siteName ?? 'Golo App') ?></title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; margin: 0; padding: 3rem 1.5rem; background: #0f172a; color: #f8fafc; }
        .card { max-width: 640px; margin: 0 auto; background: #1e293b; border-radius: 12px; padding: 2rem; box-shadow: 0 10px 30px rgba(0,0,0,0.3); }
        h1 { margin-top: 0; color: #38bdf8; }
        code { background: #0f172a; padding: 0.15rem 0.4rem; border-radius: 4px; color: #a5f3fc; }
    </style>
</head>
<body>
    <main class="card">
        <?= $content ?? '' ?>
    </main>
</body>
</html>
PHP;
    }

    protected function viewHome(): string
    {
        return <<<'PHP'
<h1><?= htmlspecialchars($heading ?? 'Welcome') ?></h1>
<p>Your new <strong>Golo</strong> application is up and running.</p>
<p>Edit <code>routes/web.php</code> and <code>src/App/Controllers/HomeController.php</code> to start building.</p>
PHP;
    }
}
