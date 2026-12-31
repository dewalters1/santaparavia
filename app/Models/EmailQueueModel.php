<?php

/**
 * app/Models/EmailQueueModel.php
 *
 * Manages the email_queue table.
 * Used by EmailService to enqueue and process outbound emails.
 */

declare(strict_types=1);

namespace App\Models;

class EmailQueueModel extends BaseModel
{
    /**
     * Add an email to the queue.
     *
     * @param array<string,mixed> $data  Keys: to_email, to_name, subject,
     *                                        body_html, body_text, scheduled_at
     * @return int  New queue item ID
     */
    public function enqueue(array $data): int
    {
        return $this->insert('email_queue', [
            'to_email'     => $data['to_email'],
            'to_name'      => $data['to_name']      ?? null,
            'subject'      => $data['subject'],
            'body_html'    => $data['body_html'],
            'body_text'    => $data['body_text']     ?? null,
            'status'       => 'pending',
            'attempts'     => 0,
            'scheduled_at' => $data['scheduled_at']  ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Fetch pending emails that are due for delivery.
     * Excludes items that have failed more than 3 times.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getDue(int $limit = 50): array
    {
        return $this->fetchAll(
            "SELECT * FROM `email_queue`
             WHERE  `status`       = 'pending'
               AND  `scheduled_at` <= NOW()
               AND  `attempts`     < 4
             ORDER BY `scheduled_at`
             LIMIT " . $limit,
            []
        );
    }

    /**
     * Mark an item as successfully sent.
     */
    public function markSent(int $id): void
    {
        $this->update(
            'email_queue',
            ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $id]
        );
    }

    /**
     * Record a delivery failure and increment the attempt counter.
     * After 4 attempts the item will no longer be retried automatically.
     */
    public function markFailed(int $id, string $error): void
    {
        $this->execute(
            "UPDATE `email_queue`
             SET `status`   = 'failed',
                 `attempts` = `attempts` + 1,
                 `error`    = :error
             WHERE `id` = :id",
            [':error' => substr($error, 0, 1000), ':id' => $id]
        );
    }

    /**
     * Reset a failed item back to pending so it will be retried.
     */
    public function retry(int $id): void
    {
        $this->update(
            'email_queue',
            ['status' => 'pending', 'attempts' => 0, 'error' => null, 'scheduled_at' => date('Y-m-d H:i:s')],
            '`id` = :id',
            [':id' => $id]
        );
    }

    /**
     * Paginated list for admin email queue viewer.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAll(string $status = '', int $limit = 50, int $offset = 0): array
    {
        $where    = $status ? "`status` = :status" : '1';
        $bindings = $status ? [':status' => $status] : [];

        return $this->fetchAll(
            "SELECT * FROM `email_queue`
             WHERE {$where}
             ORDER BY `scheduled_at` DESC
             LIMIT {$limit} OFFSET {$offset}",
            $bindings
        );
    }

    /**
     * Count queue items (for pagination).
     */
    public function countByStatus(string $status = ''): int
    {
        if ($status) {
            return $this->count('email_queue', '`status` = :s', [':s' => $status]);
        }
        return $this->count('email_queue');
    }

    /**
     * Release all future-scheduled pending emails for a given address,
     * setting scheduled_at to NOW() so the next cron run delivers them.
     *
     * Called when a user switches their notification preference to 'immediate'.
     *
     * @return int  Number of rows released
     */
    public function releaseForUser(string $email): int
    {
        $this->execute(
            "UPDATE `email_queue`
             SET    `scheduled_at` = NOW()
             WHERE  `to_email`     = :email
               AND  `status`       = 'pending'
               AND  `scheduled_at` > NOW()",
            [':email' => $email]
        );

        // BaseModel::execute() doesn't return row count — re-query is not
        // needed; the cron will pick up the rows within 5 minutes.
        // Return 1 to signal the operation ran (used only for logging).
        return 1;
    }

    /**
     * Hard-delete a specific queue item.
     */
    public function deleteItem(int $id): void
    {
        $this->delete('email_queue', '`id` = :id', [':id' => $id]);
    }
}
