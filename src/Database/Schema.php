<?php

declare(strict_types=1);

namespace Golo\Database;

use PDO;

class Schema
{
    public static function create(PDO $pdo, string $table, callable $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        foreach ($blueprint->toCreateSql($driver) as $sql) {
            $pdo->exec($sql);
        }
    }

    public static function table(PDO $pdo, string $table, callable $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        foreach ($blueprint->toAlterSql($driver) as $sql) {
            $pdo->exec($sql);
        }
    }

    public static function dropIfExists(PDO $pdo, string $table): void
    {
        $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
    }

    public static function hasTable(PDO $pdo, string $table): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name");
            $stmt->execute(['name' => $table]);
            return $stmt->fetchColumn() !== false;
        }

        $stmt = $pdo->prepare('SHOW TABLES LIKE :name');
        $stmt->execute(['name' => $table]);
        return $stmt->fetchColumn() !== false;
    }

    public static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
            $columns = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($columns as $col) {
                if (($col['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }

        $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE :col");
        $stmt->execute(['col' => $column]);
        return $stmt->fetchColumn() !== false;
    }
}
