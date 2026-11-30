<?php

declare(strict_types=1);

namespace Golo;

use PDO;

/**
 * QueryBuilder - A chainable SQL query builder with graceful degradation.
 */
class QueryBuilder
{
    protected ?PDO $db = null;
    protected string $table = '';
    protected bool $tableIsRaw = false;
    protected array $select = [];
    protected array $selects = [];
    protected array $bindings = [];
    protected array $where = [];
    protected ?string $orderBy = null;
    protected ?int $limit = null;
    protected ?int $offset = null;
    protected array $joins = [];
    protected ?string $groupBy = null;
    protected int $bindCounter = 0;

    public function __construct(?PDO $db, string $table = '')
    {
        $this->db = $db ?? Database::connection();
        $this->table = $table;
    }

    protected function hasDb(): bool
    {
        if (!($this->db instanceof PDO)) {
            $this->db = Database::connection();
        }
        return $this->db instanceof PDO;
    }

    public function table(string $table): static
    {
        $this->table = $table;
        $this->tableIsRaw = false;
        return $this;
    }

    public function tableRaw(string $table): static
    {
        $this->table = $table;
        $this->tableIsRaw = true;
        return $this;
    }

    public function select(array $columns): static
    {
        $this->select = $columns;
        return $this;
    }

    public function selectRaw(string $expression): static
    {
        $this->selects[] = $expression;
        return $this;
    }

    public function join(string $table, string $on, string $type = 'INNER'): static
    {
        $this->joins[] = "{$type} JOIN `{$table}` ON {$on}";
        return $this;
    }

    public function joinRaw(string $expression): static
    {
        $this->joins[] = $expression;
        return $this;
    }

    protected function escapeColumn(string $column): string
    {
        if ($column === '*' || str_contains($column, '(') || str_contains($column, ' ')) {
            return $column;
        }

        return implode('.', array_map(
            fn($part) => $part === '*' ? '*' : '`' . trim($part, '`') . '`',
            explode('.', $column)
        ));
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): static
    {
        if ($value === null && $operator !== null) {
            $value = $operator;
            $operator = '=';
        }

        $operator = strtoupper((string) ($operator ?? '='));
        $columnEscaped = $this->escapeColumn($column);

        $this->bindCounter++;
        $cleanColumn = preg_replace('/[^a-zA-Z0-9_]/', '', str_replace('.', '_', $column));
        $paramName = "where_{$cleanColumn}_{$this->bindCounter}";
        $param = ":{$paramName}";

        $this->where[] = "{$columnEscaped} {$operator} {$param}";
        $this->bindings[$param] = $value;

        return $this;
    }

    public function whereIn(string $column, array $values): static
    {
        if (empty($values)) {
            $this->where[] = '1 = 0';
            return $this;
        }

        $columnEscaped = $this->escapeColumn($column);
        $placeholders = [];
        $cleanColumn = preg_replace('/[^a-zA-Z0-9_]/', '', str_replace('.', '_', $column));

        foreach ($values as $value) {
            $this->bindCounter++;
            $paramName = ":wherein_{$cleanColumn}_{$this->bindCounter}";
            $placeholders[] = $paramName;
            $this->bindings[$paramName] = $value;
        }

        $this->where[] = "{$columnEscaped} IN (" . implode(',', $placeholders) . ')';
        return $this;
    }

    public function whereRaw(string $condition, array $params = []): static
    {
        $this->where[] = $condition;
        foreach ($params as $key => $val) {
            $key = str_starts_with((string) $key, ':') ? (string) $key : ":{$key}";
            $this->bindings[$key] = $val;
        }
        return $this;
    }

    public function orWhere(string $column, mixed $operator = null, mixed $value = null): static
    {
        if (empty($this->where)) {
            return $this->where($column, $operator, $value);
        }

        if ($value === null && $operator !== null) {
            $value = $operator;
            $operator = '=';
        }

        $operator = strtoupper((string) ($operator ?? '='));
        $columnEscaped = $this->escapeColumn($column);

        $this->bindCounter++;
        $cleanColumn = preg_replace('/[^a-zA-Z0-9_]/', '', str_replace('.', '_', $column));
        $paramName = "orwhere_{$cleanColumn}_{$this->bindCounter}";
        $param = ":{$paramName}";

        $last = array_pop($this->where);
        $this->where[] = "({$last} OR {$columnEscaped} {$operator} {$param})";
        $this->bindings[$param] = $value;

        return $this;
    }

    public function whereNotNull(string $column): static
    {
        $columnEscaped = $this->escapeColumn($column);
        $this->where[] = "{$columnEscaped} IS NOT NULL";
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): static
    {
        $columnEscaped = $this->escapeColumn($column);
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderBy = "{$columnEscaped} {$direction}";
        return $this;
    }

    public function orderByRaw(string $expression): static
    {
        $this->orderBy = $expression;
        return $this;
    }

    public function groupBy(string $column): static
    {
        $this->groupBy = $this->escapeColumn($column);
        return $this;
    }

    public function limit(int $limit): static
    {
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): static
    {
        $this->offset = $offset;
        return $this;
    }

    public function count(): int
    {
        if (!$this->hasDb()) {
            $this->reset();
            return 0;
        }

        $table = $this->tableIsRaw ? $this->table : "`{$this->table}`";
        $sql = "SELECT COUNT(*) as total FROM {$table}";

        if (!empty($this->joins)) {
            $sql .= ' ' . implode(' ', $this->joins);
        }
        if (!empty($this->where)) {
            $sql .= ' WHERE ' . implode(' AND ', $this->where);
        }
        if ($this->groupBy) {
            $sql .= " GROUP BY {$this->groupBy}";
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($this->bindings);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->reset();

        return (int) ($result['total'] ?? 0);
    }

    public function get(): array
    {
        if (!$this->hasDb()) {
            $this->reset();
            return [];
        }

        $sql = $this->buildSelect();
        $stmt = $this->db->prepare($sql);
        $stmt->execute($this->bindings);

        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->reset();
        return $results;
    }

    public function first(): ?array
    {
        $this->limit(1);
        $results = $this->get();
        return $results[0] ?? null;
    }

    public function updateWhere(array $data): bool
    {
        if (!$this->hasDb() || empty($this->table) || empty($data) || empty($this->where)) {
            $this->reset();
            return false;
        }

        $set = [];
        $updateBindings = [];
        foreach ($data as $column => $value) {
            $param = ':update_' . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
            $set[] = "`{$column}` = {$param}";
            $updateBindings[$param] = $value;
        }

        $sql = "UPDATE `{$this->table}` SET " . implode(', ', $set) . ' WHERE ' . implode(' AND ', $this->where);

        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute(array_merge($this->bindings, $updateBindings));
        $this->reset();
        return $result;
    }

    public function delete(): bool
    {
        if (!$this->hasDb() || empty($this->table) || empty($this->where)) {
            $this->reset();
            return false;
        }

        $sql = "DELETE FROM `{$this->table}` WHERE " . implode(' AND ', $this->where);
        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute($this->bindings);
        $this->reset();
        return $result;
    }

    public function increment(string $column, int $amount = 1): bool
    {
        if (!$this->hasDb() || empty($this->table)) {
            $this->reset();
            return false;
        }

        $col = $this->escapeColumn($column);
        $sql = "UPDATE `{$this->table}` SET {$col} = {$col} + :inc_amt";
        if (!empty($this->where)) {
            $sql .= ' WHERE ' . implode(' AND ', $this->where);
        }

        $stmt = $this->db->prepare($sql);
        $this->bindings[':inc_amt'] = $amount;
        $result = $stmt->execute($this->bindings);
        $this->reset();
        return $result;
    }

    protected function buildSelect(): string
    {
        $table = $this->tableIsRaw ? $this->table : "`{$this->table}`";
        $cols = '*';

        if (!empty($this->select)) {
            $cols = implode(', ', array_map([$this, 'escapeColumn'], $this->select));
        }

        if (!empty($this->selects)) {
            $raw = implode(', ', $this->selects);
            $cols = ($cols === '*') ? $raw : $cols . ', ' . $raw;
        }

        $sql = "SELECT {$cols} FROM {$table}";
        if (!empty($this->joins)) {
            $sql .= ' ' . implode(' ', $this->joins);
        }
        if (!empty($this->where)) {
            $sql .= ' WHERE ' . implode(' AND ', $this->where);
        }
        if ($this->groupBy) {
            $sql .= " GROUP BY {$this->groupBy}";
        }
        if ($this->orderBy) {
            $sql .= " ORDER BY {$this->orderBy}";
        }
        if ($this->limit !== null) {
            $sql .= " LIMIT {$this->limit}";
        }
        if ($this->offset !== null) {
            $sql .= " OFFSET {$this->offset}";
        }

        return $sql;
    }

    protected function reset(): void
    {
        $this->select = [];
        $this->selects = [];
        $this->where = [];
        $this->bindings = [];
        $this->orderBy = null;
        $this->limit = null;
        $this->offset = null;
        $this->joins = [];
        $this->groupBy = null;
        $this->tableIsRaw = false;
        $this->bindCounter = 0;
    }
}
