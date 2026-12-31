<?php

/**
 * app/Models/KnownIssueModel.php
 *
 * CRUD for the `known_issues` table.
 * Used by SupportController (public read) and AdminController (full CRUD).
 */

declare(strict_types=1);

namespace App\Models;

class KnownIssueModel extends BaseModel
{
    // ── Public read ───────────────────────────────────────────────────────────

    /**
     * Return all non-resolved issues ordered by sort_order, then id.
     * Used on the public support page.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getVisible(): array
    {
        return $this->fetchAll(
            "SELECT * FROM `known_issues`
             WHERE `status` != 'resolved'
             ORDER BY `sort_order` ASC, `id` ASC"
        );
    }

    // ── Admin read ────────────────────────────────────────────────────────────

    /**
     * Return all issues (including resolved) for the admin panel.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAll(): array
    {
        return $this->fetchAll(
            "SELECT * FROM `known_issues`
             ORDER BY `sort_order` ASC, `id` ASC"
        );
    }

    /**
     * Find a single issue by ID.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `known_issues` WHERE `id` = :id LIMIT 1",
            [':id' => $id]
        );
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * Insert a new known issue and return its new ID.
     */
    public function create(
        string $title,
        string $description,
        string $severity,
        string $status,
        int    $sortOrder
    ): int {
        return $this->insert('known_issues', [
            'title'       => $title,
            'description' => $description,
            'severity'    => $severity,
            'status'      => $status,
            'sort_order'  => $sortOrder,
            'resolved_at' => $status === 'resolved' ? date('Y-m-d H:i:s') : null,
        ]);
    }

    /**
     * Update an existing known issue.
     */
    public function save(
        int    $id,
        string $title,
        string $description,
        string $severity,
        string $status,
        int    $sortOrder
    ): void {
        // Fetch current status to detect transition → resolved
        $current    = $this->findById($id);
        $resolvedAt = $current['resolved_at'] ?? null;

        if ($status === 'resolved' && $resolvedAt === null) {
            $resolvedAt = date('Y-m-d H:i:s');
        } elseif ($status !== 'resolved') {
            $resolvedAt = null;
        }

        $this->execute(
            "UPDATE `known_issues`
             SET `title`       = :title,
                 `description` = :desc,
                 `severity`    = :severity,
                 `status`      = :status,
                 `sort_order`  = :sort,
                 `resolved_at` = :resolved_at
             WHERE `id` = :id",
            [
                ':title'       => $title,
                ':desc'        => $description,
                ':severity'    => $severity,
                ':status'      => $status,
                ':sort'        => $sortOrder,
                ':resolved_at' => $resolvedAt,
                ':id'          => $id,
            ]
        );
    }

    /**
     * Delete an issue permanently.
     */
    public function remove(int $id): void
    {
        $this->execute(
            "DELETE FROM `known_issues` WHERE `id` = :id",
            [':id' => $id]
        );
    }
}
