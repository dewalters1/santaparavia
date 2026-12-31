<?php

/**
 * app/Models/FriendModel.php
 *
 * Manages the friends table: send requests, accept/decline/block,
 * list friends, and mutual-relationship queries.
 *
 * NOTE: Relationships are directional in the DB (requester/addressee)
 * but displayed as mutual once accepted.
 */

declare(strict_types=1);

namespace App\Models;

class FriendModel extends BaseModel
{
    // ── Lookups ───────────────────────────────────────────────────────────────

    /**
     * Find the relationship row between two users (regardless of direction).
     *
     * @return array<string,mixed>|null
     */
    public function findRelationship(int $userA, int $userB): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM `friends`
             WHERE (`requester_id` = :a AND `addressee_id` = :b)
                OR (`requester_id` = :b2 AND `addressee_id` = :a2)
             LIMIT 1",
            [':a' => $userA, ':b' => $userB, ':a2' => $userA, ':b2' => $userB]
        );
    }

    /**
     * Return all accepted friends for a user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getFriends(int $userId): array
    {
        return $this->fetchAll(
            "SELECT
                f.*,
                CASE WHEN f.requester_id = :uid
                     THEN u2.id   ELSE u1.id   END AS friend_id,
                CASE WHEN f.requester_id = :uid2
                     THEN u2.username ELSE u1.username END AS friend_username,
                CASE WHEN f.requester_id = :uid3
                     THEN u2.email    ELSE u1.email    END AS friend_email
             FROM `friends` f
             JOIN `users` u1 ON u1.id = f.requester_id
             JOIN `users` u2 ON u2.id = f.addressee_id
             WHERE (`requester_id` = :uid4 OR `addressee_id` = :uid5)
               AND `status` = 'accepted'
             ORDER BY friend_username",
            [
                ':uid'  => $userId, ':uid2' => $userId, ':uid3' => $userId,
                ':uid4' => $userId, ':uid5' => $userId,
            ]
        );
    }

    /**
     * Return all pending friend requests addressed to a user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getPendingRequests(int $userId): array
    {
        return $this->fetchAll(
            "SELECT f.*, u.username AS requester_username, u.email AS requester_email
             FROM `friends` f
             JOIN `users` u ON u.id = f.requester_id
             WHERE f.`addressee_id` = :uid AND f.`status` = 'pending'
             ORDER BY f.`created_at` DESC",
            [':uid' => $userId]
        );
    }

    /**
     * Return pending requests this user has SENT (awaiting response).
     */
    public function getSentRequests(int $userId): array
    {
        return $this->fetchAll(
            "SELECT f.*, u.username, u.email
             FROM `friends` f
             JOIN `users` u ON u.id = f.addressee_id
             WHERE f.`requester_id` = :uid AND f.`status` = 'pending'
             ORDER BY f.`created_at` DESC",
            [':uid' => $userId]
        );
    }

    /**
     * Return count of pending incoming requests (for notification badge).
     */
    public function countPendingRequests(int $userId): int
    {
        return $this->count(
            'friends',
            '`addressee_id` = :uid AND `status` = \'pending\'',
            [':uid' => $userId]
        );
    }

    // ── Actions ───────────────────────────────────────────────────────────────

    /**
     * Send a friend request from $requesterId to $addresseeId.
     * Returns the new row ID.
     */
    public function sendRequest(int $requesterId, int $addresseeId): int
    {
        return $this->insert('friends', [
            'requester_id' => $requesterId,
            'addressee_id' => $addresseeId,
            'status'       => 'pending',
        ]);
    }

    /**
     * Accept a pending request.
     * Only the addressee may accept.
     */
    public function accept(int $friendRowId, int $addresseeId): bool
    {
        $rows = $this->update(
            'friends',
            ['status' => 'accepted'],
            '`id` = :id AND `addressee_id` = :uid AND `status` = \'pending\'',
            [':id' => $friendRowId, ':uid' => $addresseeId]
        );
        return $rows > 0;
    }

    /**
     * Decline a pending request.
     * Only the addressee may decline.
     */
    public function decline(int $friendRowId, int $addresseeId): bool
    {
        $rows = $this->update(
            'friends',
            ['status' => 'declined'],
            '`id` = :id AND `addressee_id` = :uid AND `status` = \'pending\'',
            [':id' => $friendRowId, ':uid' => $addresseeId]
        );
        return $rows > 0;
    }

    /**
     * Remove an accepted friendship (either party may remove).
     */
    public function remove(int $userA, int $userB): void
    {
        $this->execute(
            "DELETE FROM `friends`
             WHERE (`requester_id` = :a AND `addressee_id` = :b)
                OR (`requester_id` = :b2 AND `addressee_id` = :a2)
             AND `status` = 'accepted'",
            [':a' => $userA, ':b' => $userB, ':a2' => $userA, ':b2' => $userB]
        );
    }

    /**
     * Block a user. Sets status to 'blocked' regardless of current state.
     * The blocker is always stored as requester_id to track who blocked whom.
     */
    public function block(int $blockerId, int $targetId): void
    {
        $existing = $this->findRelationship($blockerId, $targetId);

        if ($existing) {
            $this->update(
                'friends',
                ['status' => 'blocked', 'requester_id' => $blockerId, 'addressee_id' => $targetId],
                '`id` = :id',
                [':id' => $existing['id']]
            );
        } else {
            $this->insert('friends', [
                'requester_id' => $blockerId,
                'addressee_id' => $targetId,
                'status'       => 'blocked',
            ]);
        }
    }

    /**
     * Check whether $viewerId is blocked by $targetId (cannot send requests).
     */
    public function isBlocked(int $viewerId, int $targetId): bool
    {
        $row = $this->findRelationship($viewerId, $targetId);
        return $row !== null
            && $row['status'] === 'blocked'
            && (int)$row['requester_id'] === $targetId;
    }

    /**
     * Search for users by username (for friend search UI).
     * Excludes the searching user and already-related users.
     *
     * @return array<int,array<string,mixed>>
     */
    public function searchUsers(int $currentUserId, string $query, int $limit = 20): array
    {
        return $this->fetchAll(
            "SELECT u.id, u.username
             FROM `users` u
             WHERE u.`is_active`        = 1
               AND u.`email_verified_at` IS NOT NULL
               AND u.`id`              != :uid
               AND u.`username`        LIKE :q
               AND u.`id` NOT IN (
                   SELECT CASE WHEN requester_id = :uid2
                               THEN addressee_id
                               ELSE requester_id END
                   FROM `friends`
                   WHERE (requester_id = :uid3 OR addressee_id = :uid4)
                     AND `status` IN ('accepted','blocked')
               )
             ORDER BY u.`username`
             LIMIT " . (int) $limit,
            [
                ':uid'  => $currentUserId,
                ':uid2' => $currentUserId,
                ':uid3' => $currentUserId,
                ':uid4' => $currentUserId,
                ':q'    => '%' . $query . '%',
            ]
        );
    }
}

