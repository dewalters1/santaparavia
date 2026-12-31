<?php

/**
 * app/Controllers/InviteController.php
 *
 * Handles site-wide email invitations so existing users can invite
 * friends who don't yet have accounts.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\InvitationModel;
use App\Models\AuditLogModel;
use App\Services\EmailService;

class InviteController extends BaseController
{
    private InvitationModel $invites;
    private AuditLogModel   $audit;
    private EmailService    $email;

    public function __construct()
    {
        $this->invites = new InvitationModel();
        $this->audit   = new AuditLogModel();
        $this->email   = new EmailService();
    }

    // ── Invitation form ───────────────────────────────────────────────────────

    public function form(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $sent   = $this->invites->getSentByUser((int) $userId);

        $this->render('invitations.index', [
            'title' => 'Invite a Friend',
            'sent'  => $sent,
        ]);
    }

    // ── Send invitation ───────────────────────────────────────────────────────

    public function send(array $params = []): void
    {
        $userId = (int) SessionHelper::userId();
        $email  = trim($this->post('email', ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flashError('Please enter a valid email address.');
            $this->redirect('/invitations');
        }

        // Don't invite existing users
        $existing = (new \App\Models\UserModel())->findByEmail($email);
        if ($existing) {
            $this->flashInfo('That email address already has an account. Add them as a friend instead.');
            $this->redirect('/invitations');
        }

        // Prevent duplicate pending invitations
        if ($this->invites->hasPendingInvitation($userId, $email)) {
            $this->flashInfo('You already have a pending invitation for that address.');
            $this->redirect('/invitations');
        }

        $token = bin2hex(random_bytes(32));
        $this->invites->create($userId, $email, $token, 7);

        $sender = (new \App\Models\UserModel())->findById($userId);

        $this->email->queue(
            $email,
            "{$sender['username']} invited you to play Santa Paravia and Fiumaccio",
            'emails.invitation',
            [
                'sender_username' => $sender['username'],
                'token'           => $token,
            ]
        );

        $this->audit->log($userId, 'invitation_sent', null, null, ['email' => $email]);
        $this->flashSuccess("Invitation sent to {$email}.");
        $this->redirect('/invitations');
    }

    // ── Accept invitation (public — no auth required) ─────────────────────────

    public function accept(array $params = []): void
    {
        $token  = trim($params['token'] ?? '');
        if (!$token) {
            $this->redirect('/register');
        }
        $invite = $this->invites->findByToken($token);
        if (!$invite || $invite['status'] !== 'pending') {
            $this->flashError('This invitation link is invalid or has already been used.');
            $this->redirect('/register');
        }
        $this->redirect('/register?invite=' . urlencode($token));
    }
}
