<?php

declare(strict_types=1);

namespace Golo\Database;

class ColumnDefinition
{
    public string $name;
    public string $type;
    public array $options;

    public bool $nullable = false;
    public bool $hasDefault = false;
    public mixed $default = null;
    public bool $unique = false;
    public bool $unsigned = false;
    public bool $primary = false;
    public bool $autoIncrement = false;
    public bool $change = false;
    public ?string $after = null;

    public function __construct(string $name, string $type, array $options = [])
    {
        $this->name = $name;
        $this->type = $type;
        $this->options = $options;
    }

    public function nullable(bool $value = true): self
    {
        $this->nullable = $value;
        return $this;
    }

    public function default(mixed $value): self
    {
        $this->hasDefault = true;
        $this->default = $value;
        return $this;
    }

    public function unique(bool $value = true): self
    {
        $this->unique = $value;
        return $this;
    }

    public function unsigned(bool $value = true): self
    {
        $this->unsigned = $value;
        return $this;
    }

    public function primary(bool $value = true): self
    {
        $this->primary = $value;
        return $this;
    }

    public function autoIncrement(bool $value = true): self
    {
        $this->autoIncrement = $value;
        return $this;
    }

    public function after(string $column): self
    {
        $this->after = $column;
        return $this;
    }

    /**
     * Mark this column as a MODIFY/ALTER of an existing column (MySQL/MariaDB).
     */
    public function change(): self
    {
        $this->change = true;
        return $this;
    }

    public function toSql(string $driver = 'mysql'): string
    {
        $col = "`{$this->name}`";

        if ($driver === 'sqlite' && $this->autoIncrement) {
            return "{$col} INTEGER PRIMARY KEY AUTOINCREMENT";
        }

        $sqlType = $this->compileType($driver);
        $parts = [$col, $sqlType];

        if ($this->unsigned && $driver !== 'sqlite') {
            $parts[] = 'UNSIGNED';
        }

        $parts[] = $this->nullable ? 'NULL' : 'NOT NULL';

        if ($this->hasDefault) {
            $parts[] = 'DEFAULT ' . $this->compileDefault($this->default);
        }

        if ($this->autoIncrement) {
            $parts[] = 'AUTO_INCREMENT';
        }

        if ($this->primary) {
            $parts[] = 'PRIMARY KEY';
        }

        if ($this->unique) {
            $parts[] = 'UNIQUE';
        }

        if ($this->after !== null && $driver !== 'sqlite') {
            $parts[] = "AFTER `{$this->after}`";
        }

        return implode(' ', $parts);
    }

    protected function compileType(string $driver): string
    {
        return match ($this->type) {
            'id' => $driver === 'sqlite' ? 'INTEGER' : 'BIGINT',
            'string' => 'VARCHAR(' . (int) ($this->options['length'] ?? 255) . ')',
            'text' => 'TEXT',
            'longText' => $driver === 'sqlite' ? 'TEXT' : 'LONGTEXT',
            'integer' => $driver === 'sqlite' ? 'INTEGER' : 'INT',
            'bigInteger' => $driver === 'sqlite' ? 'INTEGER' : 'BIGINT',
            'decimal' => sprintf(
                'DECIMAL(%d, %d)',
                (int) ($this->options['precision'] ?? 12),
                (int) ($this->options['scale'] ?? 2)
            ),
            'boolean' => $driver === 'sqlite' ? 'INTEGER' : 'TINYINT(1)',
            'json' => $driver === 'sqlite' ? 'TEXT' : 'JSON',
            'date' => 'DATE',
            'dateTime' => 'DATETIME',
            'timestamp' => $driver === 'sqlite' ? 'DATETIME' : 'TIMESTAMP',
            'enum' => $this->compileEnum($driver),
            default => strtoupper($this->type),
        };
    }

    protected function compileEnum(string $driver): string
    {
        $allowed = $this->options['allowed'] ?? [];
        if ($driver === 'sqlite') {
            return 'VARCHAR(50)';
        }

        $quoted = array_map(
            fn($v) => "'" . str_replace("'", "''", (string) $v) . "'",
            $allowed
        );

        return 'ENUM(' . implode(', ', $quoted) . ')';
    }

    protected function compileDefault(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $str = (string) $value;
        if (strtoupper($str) === 'CURRENT_TIMESTAMP') {
            return 'CURRENT_TIMESTAMP';
        }

        return "'" . str_replace("'", "''", $str) . "'";
    }
}
