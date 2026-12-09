<?php

declare(strict_types=1);

namespace Golo\Database;

class Blueprint
{
    protected string $table;

    /** @var ColumnDefinition[] */
    protected array $columns = [];

    /** @var array<int, array{type: string, data: array}> */
    protected array $commands = [];

    public function __construct(string $table)
    {
        $this->table = $table;
    }

    public function id(string $name = 'id'): ColumnDefinition
    {
        return $this->addColumn($name, 'id')
            ->unsigned()
            ->autoIncrement()
            ->primary();
    }

    public function string(string $name, int $length = 255): ColumnDefinition
    {
        return $this->addColumn($name, 'string', ['length' => $length]);
    }

    public function text(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'text');
    }

    public function longText(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'longText');
    }

    public function integer(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'integer');
    }

    public function bigInteger(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'bigInteger');
    }

    public function unsignedBigInteger(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'bigInteger')->unsigned();
    }

    public function decimal(string $name, int $precision = 12, int $scale = 2): ColumnDefinition
    {
        return $this->addColumn($name, 'decimal', [
            'precision' => $precision,
            'scale' => $scale,
        ]);
    }

    public function boolean(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'boolean');
    }

    public function enum(string $name, array $allowed): ColumnDefinition
    {
        return $this->addColumn($name, 'enum', ['allowed' => $allowed]);
    }

    public function json(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'json');
    }

    public function date(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'date');
    }

    public function dateTime(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'dateTime');
    }

    public function timestamp(string $name): ColumnDefinition
    {
        return $this->addColumn($name, 'timestamp');
    }

    public function timestamps(): void
    {
        $this->dateTime('created_at')->nullable()->default('CURRENT_TIMESTAMP');
        $this->dateTime('updated_at')->nullable()->default('CURRENT_TIMESTAMP');
    }

    public function softDeletes(string $column = 'deleted_at'): ColumnDefinition
    {
        return $this->dateTime($column)->nullable();
    }

    public function index(string|array $columns, ?string $name = null): self
    {
        $cols = is_array($columns) ? $columns : [$columns];
        $indexName = $name ?? ('idx_' . $this->table . '_' . implode('_', $cols));
        $this->commands[] = [
            'type' => 'index',
            'data' => ['columns' => $cols, 'name' => $indexName],
        ];
        return $this;
    }

    public function dropIndex(string $name): self
    {
        $this->commands[] = [
            'type' => 'dropIndex',
            'data' => ['name' => $name],
        ];
        return $this;
    }

    public function foreign(
        string $column,
        string $references,
        string $on,
        string $onDelete = 'CASCADE',
        ?string $name = null
    ): self {
        $fkName = $name ?? "fk_{$this->table}_{$column}";
        $this->commands[] = [
            'type' => 'foreign',
            'data' => [
                'column' => $column,
                'references' => $references,
                'on' => $on,
                'onDelete' => strtoupper($onDelete),
                'name' => $fkName,
            ],
        ];
        return $this;
    }

    public function dropColumn(string $name): self
    {
        $this->commands[] = [
            'type' => 'dropColumn',
            'data' => ['name' => $name],
        ];
        return $this;
    }

    public function renameColumn(string $from, string $to): self
    {
        $this->commands[] = [
            'type' => 'renameColumn',
            'data' => ['from' => $from, 'to' => $to],
        ];
        return $this;
    }

    protected function addColumn(string $name, string $type, array $options = []): ColumnDefinition
    {
        $column = new ColumnDefinition($name, $type, $options);
        $this->columns[] = $column;
        return $column;
    }

    /**
     * Compile CREATE TABLE statement(s).
     *
     * @return string[]
     */
    public function toCreateSql(string $driver = 'mysql'): array
    {
        $definitions = [];
        $postStatements = [];

        foreach ($this->columns as $column) {
            $definitions[] = '    ' . $column->toSql($driver);
        }

        foreach ($this->commands as $command) {
            if ($command['type'] === 'index') {
                $cols = implode(', ', array_map(fn($c) => "`{$c}`", $command['data']['columns']));
                $idxName = $command['data']['name'];
                if ($driver === 'sqlite') {
                    $postStatements[] = "CREATE INDEX IF NOT EXISTS `{$idxName}` ON `{$this->table}` ({$cols})";
                } else {
                    $definitions[] = "    INDEX `{$idxName}` ({$cols})";
                }
            } elseif ($command['type'] === 'foreign') {
                $d = $command['data'];
                $definitions[] = "    CONSTRAINT `{$d['name']}` FOREIGN KEY (`{$d['column']}`) REFERENCES `{$d['on']}` (`{$d['references']}`) ON DELETE {$d['onDelete']}";
            }
        }

        $body = implode(",\n", $definitions);
        $suffix = $driver === 'sqlite'
            ? ''
            : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $createSql = "CREATE TABLE IF NOT EXISTS `{$this->table}` (\n{$body}\n){$suffix}";

        return array_merge([$createSql], $postStatements);
    }

    /**
     * Compile ALTER TABLE statement(s).
     *
     * @return string[]
     */
    public function toAlterSql(string $driver = 'mysql'): array
    {
        $statements = [];

        foreach ($this->columns as $column) {
            if ($column->change) {
                if ($driver === 'sqlite') {
                    throw new \RuntimeException('SQLite does not support MODIFY COLUMN via Blueprint::change(). Use raw SQL or recreate the table.');
                }
                $statements[] = "ALTER TABLE `{$this->table}` MODIFY COLUMN " . $column->toSql($driver);
            } else {
                $statements[] = "ALTER TABLE `{$this->table}` ADD COLUMN " . $column->toSql($driver);
            }
        }

        foreach ($this->commands as $command) {
            $d = $command['data'];
            if ($command['type'] === 'dropColumn') {
                $statements[] = "ALTER TABLE `{$this->table}` DROP COLUMN `{$d['name']}`";
            } elseif ($command['type'] === 'renameColumn') {
                $statements[] = "ALTER TABLE `{$this->table}` RENAME COLUMN `{$d['from']}` TO `{$d['to']}`";
            } elseif ($command['type'] === 'index') {
                $cols = implode(', ', array_map(fn($c) => "`{$c}`", $d['columns']));
                if ($driver === 'sqlite') {
                    $statements[] = "CREATE INDEX IF NOT EXISTS `{$d['name']}` ON `{$this->table}` ({$cols})";
                } else {
                    $statements[] = "ALTER TABLE `{$this->table}` ADD INDEX `{$d['name']}` ({$cols})";
                }
            } elseif ($command['type'] === 'dropIndex') {
                if ($driver === 'sqlite') {
                    $statements[] = "DROP INDEX IF EXISTS `{$d['name']}`";
                } else {
                    $statements[] = "ALTER TABLE `{$this->table}` DROP INDEX `{$d['name']}`";
                }
            } elseif ($command['type'] === 'foreign') {
                $statements[] = "ALTER TABLE `{$this->table}` ADD CONSTRAINT `{$d['name']}` FOREIGN KEY (`{$d['column']}`) REFERENCES `{$d['on']}` (`{$d['references']}`) ON DELETE {$d['onDelete']}";
            }
        }

        return $statements;
    }
}
