<?php

declare(strict_types=1);

namespace Golo\Database;

use PDO;

class Migrator
{
    protected PDO $pdo;
    protected string $migrationsPath;
    protected string $table = 'migrations';

    public function __construct(PDO $pdo, string $migrationsPath)
    {
        $this->pdo = $pdo;
        $this->migrationsPath = rtrim($migrationsPath, '/\\');
    }

    public function ensureMigrationsTable(): void
    {
        Schema::create($this->pdo, $this->table, function (Blueprint $table) {
            $table->id();
            $table->string('migration')->unique();
            $table->integer('batch');
            $table->dateTime('executed_at')->default('CURRENT_TIMESTAMP');
        });
    }

    /**
     * Run all pending migrations in chronological order.
     *
     * @return string[] Names of executed migrations
     */
    public function run(): array
    {
        $this->ensureMigrationsTable();

        $files = $this->getMigrationFiles();
        $ran = $this->getRanMigrations();
        $pending = array_values(array_diff(array_keys($files), $ran));

        if (empty($pending)) {
            return [];
        }

        $batch = $this->getNextBatchNumber();
        $executed = [];

        foreach ($pending as $name) {
            $migration = $this->resolveMigration($files[$name]);
            $migration->up();
            $this->logMigration($name, $batch);
            $executed[] = $name;
        }

        return $executed;
    }

    /**
     * Roll back the last batch (or last $steps batches) of migrations.
     *
     * @param int|null $steps Number of batches to roll back (default 1)
     * @return string[] Names of rolled-back migrations
     */
    public function rollback(?int $steps = 1): array
    {
        $this->ensureMigrationsTable();

        $steps = max(1, (int) ($steps ?? 1));
        $batches = $this->getRecentBatches($steps);

        if (empty($batches)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($batches), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT `migration` FROM `{$this->table}` WHERE `batch` IN ({$placeholders}) ORDER BY `id` DESC"
        );
        $stmt->execute($batches);
        $toRollback = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return $this->rollbackList($toRollback);
    }

    /**
     * Roll back all executed migrations in reverse order.
     *
     * @return string[] Names of rolled-back migrations
     */
    public function reset(): array
    {
        $this->ensureMigrationsTable();

        $stmt = $this->pdo->query("SELECT `migration` FROM `{$this->table}` ORDER BY `id` DESC");
        $toRollback = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

        return $this->rollbackList($toRollback);
    }

    /**
     * Get the status of every migration file.
     *
     * @return array<int, array{migration: string, status: string, batch: int|null}>
     */
    public function status(): array
    {
        $this->ensureMigrationsTable();

        $files = $this->getMigrationFiles();
        $stmt = $this->pdo->query("SELECT `migration`, `batch` FROM `{$this->table}`");
        $ranMap = [];
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $ranMap[$row['migration']] = (int) $row['batch'];
            }
        }

        $rows = [];
        foreach (array_keys($files) as $name) {
            $isRan = array_key_exists($name, $ranMap);
            $rows[] = [
                'migration' => $name,
                'status' => $isRan ? 'Ran' : 'Pending',
                'batch' => $isRan ? $ranMap[$name] : null,
            ];
        }

        return $rows;
    }

    /**
     * Generate a timestamped migration file in $migrationsPath.
     */
    public static function createMigrationFile(
        string $migrationsPath,
        string $name,
        ?string $createTable = null,
        ?string $alterTable = null
    ): string {
        $cleanName = strtolower(trim($name));
        $cleanName = (string) preg_replace('/[^a-z0-9_]+/', '_', $cleanName);
        $cleanName = trim($cleanName, '_');

        if ($cleanName === '') {
            throw new \InvalidArgumentException('Migration name cannot be empty.');
        }

        if (!is_dir($migrationsPath) && !mkdir($migrationsPath, 0775, true) && !is_dir($migrationsPath)) {
            throw new \RuntimeException("Unable to create migrations directory: {$migrationsPath}");
        }

        // Auto-infer create vs alter table when not explicitly provided
        if ($createTable === null && $alterTable === null) {
            if (preg_match('/^create_(.+)_table$/', $cleanName, $m)) {
                $createTable = $m[1];
            } elseif (preg_match('/(?:to|from|in|update|alter)_([a-z0-9_]+?)_table$/', $cleanName, $m)) {
                $alterTable = $m[1];
            }
        }

        $timestamp = date('Y_m_d_His');
        $filename = "{$timestamp}_{$cleanName}.php";
        $fullPath = rtrim($migrationsPath, '/\\') . DIRECTORY_SEPARATOR . $filename;

        $stub = self::buildStub($createTable, $alterTable);
        if (file_put_contents($fullPath, $stub) === false) {
            throw new \RuntimeException("Failed to write migration file: {$fullPath}");
        }

        return $fullPath;
    }

    protected static function buildStub(?string $createTable, ?string $alterTable): string
    {
        if ($createTable !== null) {
            return <<<PHP
<?php

declare(strict_types=1);

use Golo\Database\Blueprint;
use Golo\Database\Migration;

return new class extends Migration {
    public function up(): void
    {
        \$this->createTable('{$createTable}', function (Blueprint \$table) {
            \$table->id();
            // \$table->string('name');
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        \$this->dropTableIfExists('{$createTable}');
    }
};

PHP;
        }

        if ($alterTable !== null) {
            return <<<PHP
<?php

declare(strict_types=1);

use Golo\Database\Blueprint;
use Golo\Database\Migration;

return new class extends Migration {
    public function up(): void
    {
        \$this->alterTable('{$alterTable}', function (Blueprint \$table) {
            // \$table->string('phone')->nullable();
            // \$table->string('status')->default('active')->change();
        });
    }

    public function down(): void
    {
        \$this->alterTable('{$alterTable}', function (Blueprint \$table) {
            // \$table->dropColumn('phone');
        });
    }
};

PHP;
        }

        return <<<'PHP'
<?php

declare(strict_types=1);

use Golo\Database\Blueprint;
use Golo\Database\Migration;

return new class extends Migration {
    public function up(): void
    {
        // $this->createTable('example', function (Blueprint $table) {
        //     $table->id();
        //     $table->timestamps();
        // });
    }

    public function down(): void
    {
        // $this->dropTableIfExists('example');
    }
};

PHP;
    }

    /**
     * @param string[] $names
     * @return string[]
     */
    protected function rollbackList(array $names): array
    {
        if (empty($names)) {
            return [];
        }

        $files = $this->getMigrationFiles();
        $rolledBack = [];

        foreach ($names as $name) {
            if (!isset($files[$name])) {
                throw new \RuntimeException("Migration file not found for rollback: {$name}");
            }

            $migration = $this->resolveMigration($files[$name]);
            $migration->down();
            $this->deleteMigrationLog($name);
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * @return array<string, string> Map of migration name (without .php) => full file path
     */
    protected function getMigrationFiles(): array
    {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }

        $paths = glob($this->migrationsPath . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($paths, SORT_STRING);

        $files = [];
        foreach ($paths as $path) {
            $name = basename($path, '.php');
            $files[$name] = $path;
        }

        return $files;
    }

    protected function resolveMigration(string $filePath): Migration
    {
        $result = require $filePath;

        if ($result instanceof Migration) {
            $result->setPdo($this->pdo);
            return $result;
        }

        throw new \RuntimeException(
            "Migration file [{$filePath}] must return an instance of " . Migration::class
        );
    }

    /**
     * @return string[]
     */
    protected function getRanMigrations(): array
    {
        $stmt = $this->pdo->query("SELECT `migration` FROM `{$this->table}` ORDER BY `batch` ASC, `id` ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    }

    protected function getNextBatchNumber(): int
    {
        $stmt = $this->pdo->query("SELECT MAX(`batch`) FROM `{$this->table}`");
        $max = $stmt ? (int) $stmt->fetchColumn() : 0;
        return $max + 1;
    }

    /**
     * @return int[]
     */
    protected function getRecentBatches(int $steps): array
    {
        $stmt = $this->pdo->prepare("SELECT DISTINCT `batch` FROM `{$this->table}` ORDER BY `batch` DESC LIMIT :lim");
        $stmt->bindValue(':lim', $steps, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    protected function logMigration(string $name, int $batch): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO `{$this->table}` (`migration`, `batch`, `executed_at`) VALUES (:migration, :batch, :executed_at)"
        );
        $stmt->execute([
            'migration' => $name,
            'batch' => $batch,
            'executed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function deleteMigrationLog(string $name): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `{$this->table}` WHERE `migration` = :migration");
        $stmt->execute(['migration' => $name]);
    }
}
