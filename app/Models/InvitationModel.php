<?php

/**
 * app/Models/InvitationModel.php
 *
 * Manages the invitations table: send site-wide invitations to non-members,
 * validate tokens, and mark invitations as accepted.
 */

declare(strict_types=1);

namespace App\Models;

class InvitationModel extends BaseModel
{
    /**
     * Create an invitation and return the new row ID.
     */
    public function create(int $senderId, string $email, string $token, int $expiryDays = 7): int
    {
        return $this->insert('invitations', [
            'sender_id'  => $senderId,
            'email'      => strtolower(trim($email)),
            'token'      => $token,
            'expires_at' => date('Y-m-d H:i:s', time() + ($expiryDays * 86400)),
        ]);
    }

    /**
     * Find a valid (unused, unexpired) invitation by token.
     *
     * @return array<string,mixed>|null
     */
    public function findByToken(string $token): ?array
    {
        return $this->fetchOne(
            "SELECT i.*, u.username AS sender_username
             FROM `invitations` i
             JOIN `users` u ON u.id = i.sender_id
             WHERE i.`token`       = :token
               AND i.`accepted_at` IS NULL
               AND i.`expires_at`  > NOW()
             LIMIT 1",
            [':token' => $token]
        );
    }

    /**
     * Mark an invitation as accepted.
     */
    public function accept(string $token): void
    {
        $this->execute(
            "UPDATE `invitations`
             SET `accepted_at` = NOW()
             WHERE `token` = :token AND `accepted_at` IS NULL",
            [':token' => $token]
        );
    }

    /**
     * Check if an email address has already been invited by a sender
     * and the invitation is still pending (not expired, not accepted).
     */
    public function hasPendingInvitation(int $senderId, string $email): bool
    {
        return $this->exists(
            'invitations',
            '`sender_id` = :sid AND `email` = :email AND `accepted_at` IS NULL AND `expires_at` > NOW()',
            [':sid' => $senderId, ':email' => strtolower(trim($email))]
        );
    }

    /**
     * Return all invitations sent by a user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getSentByUser(int $userId): array
    {
        return $this->fetchAll(
            "SELECT * FROM `invitations`
             WHERE `sender_id` = :uid
             ORDER BY `created_at` DESC",
            [':uid' => $userId]
        );
    }
}
