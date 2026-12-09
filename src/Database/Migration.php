<?php

declare(strict_types=1);

namespace Golo\Database;

use PDO;

abstract class Migration
{
    protected ?PDO $pdo = null;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    public function setPdo(PDO $pdo): void
    {
        $this->pdo = $pdo;
    }

    protected function pdo(): PDO
    {
        if (!$this->pdo instanceof PDO) {
            throw new \RuntimeException('PDO instance has not been attached to migration.');
        }

        return $this->pdo;
    }

    abstract public function up(): void;

    abstract public function down(): void;

    protected function execute(string $sql): void
    {
        $this->pdo()->exec($sql);
    }

    protected function createTable(string $table, callable $callback): void
    {
        Schema::create($this->pdo(), $table, $callback);
    }

    protected function alterTable(string $table, callable $callback): void
    {
        Schema::table($this->pdo(), $table, $callback);
    }

    protected function dropTableIfExists(string $table): void
    {
        Schema::dropIfExists($this->pdo(), $table);
    }
}
