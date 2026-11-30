<?php

declare(strict_types=1);

namespace Golo;

use Exception;
use PDO;
use Throwable;

abstract class Model
{
    protected ?PDO $db = null;

    protected string $table = '';
    protected ?string $primaryKey = null;
    protected array $fillable = [];
    protected bool $timestamps = true;
    protected ?string $slugColumn = null;

    public function __get(string $name): mixed
    {
        if ($name === 'query') {
            return $this->builder();
        }

        if ($name === 'db') {
            return $this->getDb();
        }

        $trace = debug_backtrace();
        trigger_error(
            "Undefined property via __get(): {$name} in {$trace[0]['file']} on line {$trace[0]['line']}",
            E_USER_NOTICE
        );
        return null;
    }

    public function getDb(): PDO
    {
        if ($this->db === null) {
            $this->db = Database::connection();
        }

        if (!$this->db) {
            throw new Exception('Database connection is currently unavailable. Framework is operating in offline bypass mode.');
        }

        return $this->db;
    }

    protected function builder(): QueryBuilder
    {
        if (empty($this->table)) {
            throw new Exception(static::class . ' does not define a table name');
        }

        return new QueryBuilder($this->getDb(), $this->table);
    }

    public function findAll(?int $limit = null): array
    {
        $query = $this->builder();
        if ($limit !== null) {
            $query->limit($limit);
        }
        return $query->get();
    }

    public function find(int|string $id): ?array
    {
        if (!$this->primaryKey) {
            throw new Exception('Primary key not defined in model ' . static::class);
        }

        return $this->builder()
            ->where($this->primaryKey, $id)
            ->first();
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): QueryBuilder
    {
        return $this->builder()->where($column, $operator, $value);
    }

    public function create(array $data): int
    {
        $data = $this->filterFillable($data);

        if ($this->timestamps) {
            $now = date('Y-m-d H:i:s');
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
        }

        $columns = implode(',', array_map(fn($col) => "`{$col}`", array_keys($data)));
        $placeholders = ':' . implode(', :', array_keys($data));

        $sql = "INSERT INTO `{$this->table}` ({$columns}) VALUES ({$placeholders})";

        $db = $this->getDb();
        $stmt = $db->prepare($sql);
        $stmt->execute($data);

        return (int) $db->lastInsertId();
    }

    public function update(int|string $id, array $data): bool
    {
        if (!$this->primaryKey) {
            throw new Exception('Primary key not defined in model ' . static::class);
        }

        $data = $this->filterFillable($data);

        if (empty($data)) {
            return false;
        }

        if ($this->timestamps) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        $set = [];
        foreach ($data as $column => $value) {
            $set[] = "`{$column}` = :update_{$column}";
        }

        $sql = "UPDATE `{$this->table}`
            SET " . implode(', ', $set) . "
            WHERE `{$this->primaryKey}` = :pk_id";

        $bindData = [];
        foreach ($data as $column => $value) {
            $bindData["update_{$column}"] = $value;
        }
        $bindData['pk_id'] = $id;

        $db = $this->getDb();
        $stmt = $db->prepare($sql);
        return $stmt->execute($bindData);
    }

    public function delete(int|string $id): bool
    {
        if (!$this->primaryKey) {
            throw new Exception('Primary key not defined in model ' . static::class);
        }

        $sql = "DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = :pk_id";
        $db = $this->getDb();
        $stmt = $db->prepare($sql);
        $stmt->execute(['pk_id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function filterFillable(array $data): array
    {
        if (empty($this->fillable)) {
            return $data;
        }
        return array_intersect_key($data, array_flip($this->fillable));
    }

    public function slugify(string $text): string
    {
        $text = (string) preg_replace('~[^\pL\d]+~u', '-', $text);
        if (function_exists('iconv')) {
            $converted = @iconv('utf-8', 'us-ascii//TRANSLIT', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }
        $text = (string) preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = (string) preg_replace('~-+~', '-', $text);
        $text = strtolower($text);

        return $text === '' ? 'n-a' : $text;
    }

    public function generateSlug(string $title, ?string $manualSlug = null, ?string $existingSlug = null): string
    {
        if ($existingSlug) {
            return $existingSlug;
        }

        if (!$this->slugColumn) {
            throw new Exception('Slug Column not defined on model.');
        }

        $baseSlug = $manualSlug ?: $this->slugify($title);
        $slug = $baseSlug;
        $counter = 1;

        while ($this->builder()->where($this->slugColumn, $slug)->first()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function findBySlug(string $slug): ?array
    {
        if (!$this->slugColumn) {
            throw new Exception('Slug column not defined for ' . static::class);
        }

        return $this->builder()
            ->where($this->slugColumn, $slug)
            ->first();
    }

    public function findByEmail(string $email): ?array
    {
        return $this->builder()
            ->where('email', $email)
            ->first();
    }

    public function get(array $conditions = [], array $columns = ['*']): array
    {
        $query = $this->builder()->select($columns);

        foreach ($conditions as $field => $value) {
            $query->where($field, $value);
        }

        return $query->get();
    }

    public function first(array $conditions = [], array $columns = ['*']): ?array
    {
        $query = $this->builder()->select($columns);

        foreach ($conditions as $field => $value) {
            $query->where($field, $value);
        }

        return $query->first();
    }

    public function beginTransaction(): bool
    {
        $db = $this->getDb();
        if (!$db->inTransaction()) {
            return $db->beginTransaction();
        }
        return false;
    }

    public function commit(): bool
    {
        $db = $this->getDb();
        if ($db->inTransaction()) {
            return $db->commit();
        }
        return false;
    }

    public function rollBack(): bool
    {
        $db = $this->getDb();
        if ($db->inTransaction()) {
            return $db->rollBack();
        }
        return false;
    }

    public function runInTransaction(callable $executionBlock): mixed
    {
        try {
            $this->beginTransaction();
            $result = $executionBlock($this);
            $this->commit();
            return $result;
        } catch (Throwable $fatalError) {
            try {
                $this->rollBack();
            } catch (Exception $rollbackIssue) {
                error_log('Nested transaction rollback failed: ' . $rollbackIssue->getMessage());
            }

            error_log('Transaction Isolation Engine caught fatal crash: ' . $fatalError->getMessage());
            throw $fatalError;
        }
    }
}
