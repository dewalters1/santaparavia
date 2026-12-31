<?php

/**
 * app/Models/BaseModel.php
 *
 * Abstract base class for all models.
 * Provides thin wrappers around PDO for common query patterns:
 *   - fetchOne / fetchAll
 *   - insert / update / delete
 *   - exists / count
 *   - transaction helpers
 */

declare(strict_types=1);

namespace App\Models;

abstract class BaseModel
{
    protected \PDO $db;

    public function __construct()
    {
        $this->db = getDbConnection();
    }

    // ── Fetch ─────────────────────────────────────────────────────────────────

    /**
     * Fetch a single row. Returns null if not found.
     *
     * @param  array<string,mixed> $bindings
     * @return array<string,mixed>|null
     */
    protected function fetchOne(string $sql, array $bindings = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Fetch all matching rows.
     *
     * @param  array<string,mixed>   $bindings
     * @return array<int,array<string,mixed>>
     */
    protected function fetchAll(string $sql, array $bindings = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);
        return $stmt->fetchAll();
    }

    /**
     * Fetch a single scalar value (first column of first row).
     */
    protected function fetchScalar(string $sql, array $bindings = []): mixed
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);
        $value = $stmt->fetchColumn();
        return $value !== false ? $value : null;
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * Execute an INSERT and return the new row's ID.
     *
     * @param  string              $table
     * @param  array<string,mixed> $data   Column => value pairs
     * @return int                         Last insert ID
     */
    protected function insert(string $table, array $data): int
    {
        $columns     = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($data)));
        $placeholders = implode(', ', array_map(fn ($c) => ":{$c}", array_keys($data)));

        $sql  = "INSERT INTO `{$table}` ({$columns}) VALUES ({$placeholders})";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Execute an UPDATE and return the number of affected rows.
     *
     * @param  string              $table
     * @param  array<string,mixed> $data        Columns to update
     * @param  string              $where       WHERE clause (use named placeholders)
     * @param  array<string,mixed> $whereBindings
     * @return int
     */
    protected function update(
        string $table,
        array  $data,
        string $where,
        array  $whereBindings = []
    ): int {
        $sets = implode(', ', array_map(fn ($c) => "`{$c}` = :set_{$c}", array_keys($data)));

        // Prefix data keys to avoid collisions with $whereBindings
        $prefixedData = [];
        foreach ($data as $key => $value) {
            $prefixedData["set_{$key}"] = $value;
        }

        $sql  = "UPDATE `{$table}` SET {$sets} WHERE {$where}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge($prefixedData, $whereBindings));

        return $stmt->rowCount();
    }

    /**
     * Execute a DELETE and return affected row count.
     *
     * @param  array<string,mixed> $bindings
     */
    protected function delete(string $table, string $where, array $bindings = []): int
    {
        $sql  = "DELETE FROM `{$table}` WHERE {$where}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);
        return $stmt->rowCount();
    }

    /**
     * Execute any arbitrary SQL (for complex queries).
     *
     * @param  array<string,mixed> $bindings
     */
    protected function execute(string $sql, array $bindings = []): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);
        return $stmt;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Check whether at least one row matches the condition.
     *
     * @param  array<string,mixed> $bindings
     */
    protected function exists(string $table, string $where, array $bindings = []): bool
    {
        $count = $this->fetchScalar(
            "SELECT COUNT(*) FROM `{$table}` WHERE {$where} LIMIT 1",
            $bindings
        );
        return (int) $count > 0;
    }

    /**
     * Count rows matching a condition.
     *
     * @param  array<string,mixed> $bindings
     */
    protected function count(string $table, string $where = '1', array $bindings = []): int
    {
        return (int) $this->fetchScalar(
            "SELECT COUNT(*) FROM `{$table}` WHERE {$where}",
            $bindings
        );
    }

    // ── Transactions ──────────────────────────────────────────────────────────

    protected function beginTransaction(): void
    {
        $this->db->beginTransaction();
    }

    protected function commit(): void
    {
        $this->db->commit();
    }

    protected function rollback(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    /**
     * Execute a callable inside a transaction.
     * Rolls back automatically on exception.
     */
    protected function transaction(callable $callback): mixed
    {
        $this->beginTransaction();
        try {
            $result = $callback();
            $this->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }
}
