<?php

/**
 * app/Models/AuditLogModel.php
 *
 * Writes to and queries the audit_log table.
 * Provides a single log() helper used throughout controllers and services.
 */

declare(strict_types=1);

namespace App\Models;

class AuditLogModel extends BaseModel
{
    /**
     * Record an audit event.
     *
     * @param int|null             $userId      Actor (null for system/anonymous)
     * @param string               $action      e.g. 'login_success', 'game_created'
     * @param string|null          $targetType  e.g. 'user', 'game'
     * @param int|null             $targetId    PK of the target entity
     * @param array<string,mixed>  $metadata    Any additional context
     */
    public function log(
        ?int    $userId,
        string  $action,
        ?string $targetType = null,
        ?int    $targetId   = null,
        array   $metadata   = []
    ): void {
        $ip        = $this->getClientIp();
        $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->insert('audit_log', [
            'user_id'     => $userId,
            'action'      => $action,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'ip_address'  => $ip,
            'user_agent'  => $userAgent,
            'metadata'    => !empty($metadata) ? json_encode($metadata) : null,
        ]);
    }

    /**
     * Paginated query for the admin audit log viewer.
     *
     * @param array<string,mixed>  $filters  Keys: user_id, action, ip_address, date_from, date_to
     * @return array<int,array<string,mixed>>
     */
    public function search(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where    = ['1'];
        $bindings = [];

        if (!empty($filters['user_id'])) {
            $where[]              = '`user_id` = :uid';
            $bindings[':uid']     = (int) $filters['user_id'];
        }

        if (!empty($filters['action'])) {
            $where[]              = '`action` LIKE :action';
            $bindings[':action']  = '%' . $filters['action'] . '%';
        }

        if (!empty($filters['ip_address'])) {
            $where[]              = '`ip_address` = :ip';
            $bindings[':ip']      = $filters['ip_address'];
        }

        if (!empty($filters['date_from'])) {
            $where[]              = '`created_at` >= :dfrom';
            $bindings[':dfrom']   = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[]              = '`created_at` <= :dto';
            $bindings[':dto']     = $filters['date_to'];
        }

        $whereClause = implode(' AND ', $where);

        return $this->fetchAll(
            "SELECT al.*, u.username
             FROM `audit_log` al
             LEFT JOIN `users` u ON u.id = al.user_id
             WHERE {$whereClause}
             ORDER BY al.`created_at` DESC
             LIMIT {$limit} OFFSET {$offset}",
            $bindings
        );
    }

    /**
     * Count log entries matching filters (for pagination).
     *
     * @param array<string,mixed> $filters
     */
    public function countSearch(array $filters = []): int
    {
        $where    = ['1'];
        $bindings = [];

        if (!empty($filters['user_id'])) {
            $where[]          = '`user_id` = :uid';
            $bindings[':uid'] = (int) $filters['user_id'];
        }
        if (!empty($filters['action'])) {
            $where[]             = '`action` LIKE :action';
            $bindings[':action'] = '%' . $filters['action'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[]           = '`created_at` >= :dfrom';
            $bindings[':dfrom']= $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[]          = '`created_at` <= :dto';
            $bindings[':dto'] = $filters['date_to'];
        }

        return (int) $this->fetchScalar(
            "SELECT COUNT(*) FROM `audit_log` WHERE " . implode(' AND ', $where),
            $bindings
        );
    }

    /**
     * Delete audit entries older than $days days.
     * Called by cron/audit_trim.php.
     */
    public function trimOld(int $days = 365): int
    {
        $stmt = $this->execute(
            "DELETE FROM `audit_log`
             WHERE `created_at` < DATE_SUB(NOW(), INTERVAL :days DAY)",
            [':days' => $days]
        );
        return $stmt->rowCount();
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
