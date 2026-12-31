<?php

/**
 * app/Controllers/FriendController.php
 *
 * Handles the friends system:
 *   - Friends list + pending requests
 *   - User search
 *   - Send / accept / decline / remove / block
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\FriendModel;
use App\Models\UserModel;
use App\Models\AuditLogModel;
use App\Services\EmailService;

class FriendController extends BaseController
{
    private FriendModel  $friends;
    private UserModel    $users;
    private AuditLogModel $audit;
    private EmailService $email;

    public function __construct()
    {
        $this->friends = new FriendModel();
        $this->users   = new UserModel();
        $this->audit   = new AuditLogModel();
        $this->email   = new EmailService();
    }

    // ── Friends list ──────────────────────────────────────────────────────────

    public function index(array $params = []): void
    {
        $userId          = SessionHelper::userId();
        $friends         = $this->friends->getFriends($userId);
        $pendingReceived = $this->friends->getPendingRequests($userId);
        $pendingSent     = $this->friends->getSentRequests($userId);
        $query           = trim($this->get('q', ''));
        $results         = $query ? $this->friends->searchUsers($userId, $query, 20) : [];

        $this->render('friends.index', [
            'title'           => 'Friends',
            'friends'         => $friends,
            'pendingReceived' => $pendingReceived,
            'pendingSent'     => $pendingSent,
            'query'           => $query,
            'results'         => $results,
        ]);
    }

    // ── Find players (search) ─────────────────────────────────────────────────

    public function find(array $params = []): void
    {
        $userId  = SessionHelper::userId();
        $query   = trim($this->get('q', ''));
        $results = $query ? $this->friends->searchUsers($userId, $query, 20) : [];

        $this->render('friends.index', [
            'title'           => 'Friends',
            'friends'         => $this->friends->getFriends($userId),
            'pendingReceived' => $this->friends->getPendingRequests($userId),
            'pendingSent'     => $this->friends->getSentRequests($userId),
            'query'           => $query,
            'results'         => $results,
            'showSearch'      => true,
        ]);
    }

    // ── Send request ──────────────────────────────────────────────────────────

    public function sendRequest(array $params = []): void
    {
        $userId     = SessionHelper::userId();
        $targetId   = $this->postInt('target_id', 0);

        if (!$targetId || $targetId === $userId) {
            $this->flashError('Invalid friend request.');
            $this->redirect('/friends');
        }

        $target = $this->users->findById($targetId);
        $this->notFoundUnless($target);

        // Check for existing relationship
        $existing = $this->friends->findRelationship($userId, $targetId);

        if ($existing) {
            if ($this->friends->isBlocked($userId, $targetId)) {
                $this->flashError('You cannot send a friend request to this user.');
            } else {
                $this->flashInfo('A friend request already exists with this user.');
            }
            $this->redirect('/friends');
        }

        $this->friends->sendRequest($userId, $targetId);
        $this->audit->log($userId, 'friend_request_sent', 'user', $targetId);

        // Notify the recipient
        $sender = $this->users->findById($userId);
        if (!empty($target['email'])) {
            $this->email->queue(
                $target['email'],
                "{$sender['username']} sent you a friend request",
                'emails.friend_request',
                ['sender_username' => $sender['username'], 'recipient_username' => $target['username']]
            );
        }

        $this->flashSuccess("Friend request sent to {$target['username']}.");
        $this->redirect('/friends');
    }

    // ── Accept request ────────────────────────────────────────────────────────

    public function accept(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $rowId    = (int)($params['id'] ?? 0);

        $ok = $this->friends->accept($rowId, $userId);

        if ($ok) {
            $this->audit->log($userId, 'friend_request_accepted', 'friends', $rowId);
            $this->flashSuccess('Friend request accepted.');
        } else {
            $this->flashError('Could not accept that request.');
        }

        $this->redirect('/friends');
    }

    // ── Decline request ───────────────────────────────────────────────────────

    public function decline(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $rowId  = (int)($params['id'] ?? 0);

        $this->friends->decline($rowId, $userId);
        $this->audit->log($userId, 'friend_request_declined', 'friends', $rowId);
        $this->flashInfo('Friend request declined.');
        $this->redirect('/friends');
    }

    // ── Remove friend ─────────────────────────────────────────────────────────

    public function remove(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $targetId = (int)($params['id'] ?? 0);

        $this->friends->remove($userId, $targetId);
        $this->audit->log($userId, 'friend_removed', 'user', $targetId);
        $this->flashInfo('Friend removed.');
        $this->redirect('/friends');
    }

    // ── Block user ────────────────────────────────────────────────────────────

    public function block(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $targetId = (int)($params['id'] ?? 0);

        if (!$targetId || $targetId === $userId) {
            $this->redirect('/friends');
        }

        $this->friends->block($userId, $targetId);
        $this->audit->log($userId, 'user_blocked', 'user', $targetId);
        $this->flashInfo('User has been blocked.');
        $this->redirect('/friends');
    }
}
