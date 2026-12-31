<?php

/**
 * app/Controllers/SupportController.php
 *
 * Handles the public support contact form at /support.
 * Guests must supply their email; logged-in users have it pre-filled.
 * Supports optional screenshot upload (PNG/JPG/GIF/WEBP, max 5 MB).
 * Submissions are emailed to SUPPORT_EMAIL (env: SUPPORT_EMAIL) via
 * the existing EmailService queue.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\AuditLogModel;
use App\Models\KnownIssueModel;
use App\Services\EmailService;

class SupportController extends BaseController
{
    private EmailService    $email;
    private AuditLogModel   $audit;
    private KnownIssueModel $issues;

    // Upload directory relative to BASE_PATH (must exist and be writable)
    private const UPLOAD_DIR     = '/uploads/support/';
    private const MAX_FILE_BYTES = 5 * 1024 * 1024; // 5 MB
    private const ALLOWED_TYPES  = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function __construct()
    {
        $this->email  = new EmailService();
        $this->audit  = new AuditLogModel();
        $this->issues = new KnownIssueModel();
    }

    // ── Show the contact form ─────────────────────────────────────────────────

    public function form(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = null;

        if ($userId) {
            $user = (new \App\Models\UserModel())->findById((int) $userId);
        }

        $this->render('support.index', [
            'title'        => 'Support',
            'user'         => $user,
            'knownIssues'  => $this->issues->getVisible(),
            'prefill'      => [
                'email'   => $user['email']    ?? '',
                'name'    => $user['username'] ?? '',
                'subject' => $_GET['subject']  ?? '',
            ],
        ]);
    }

    // ── Handle form submission ────────────────────────────────────────────────

    public function submit(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $name     = trim($this->post('name',     ''));
        $email    = trim($this->post('email',    ''));
        $subject  = trim($this->post('subject',  ''));
        $message  = trim($this->post('message',  ''));
        $category = trim($this->post('category', 'General'));

        // ── CAPTCHA ──────────────────────────────────────────────────────────
        if (!$this->verifyCaptcha()) {
            $this->flashError('Security check failed. Please try again.');
            $this->redirect('/support');
        }

        // ── Validation ───────────────────────────────────────────────────────
        $errors = [];
        if ($name === '') {
            $errors[] = 'Please enter your name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($subject === '') {
            $errors[] = 'Please enter a subject.';
        }
        if (strlen($message) < 10) {
            $errors[] = 'Please enter a message (at least 10 characters).';
        }
        if (strlen($message) > 4000) {
            $errors[] = 'Message is too long (maximum 4,000 characters).';
        }
        if ($errors) {
            foreach ($errors as $err) {
                $this->flashError($err);
            }
            $this->redirect('/support');
        }

        // ── Screenshot upload (optional) ─────────────────────────────────────
        $screenshotInfo = null;

        if (!empty($_FILES['screenshot']['name'])) {
            $file     = $_FILES['screenshot'];
            $tmpPath  = $file['tmp_name'] ?? '';
            $origName = basename($file['name'] ?? '');
            $size     = (int)($file['size'] ?? 0);
            $error    = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);

            if ($error !== UPLOAD_ERR_OK) {
                $this->flashError('Screenshot upload failed (error code ' . $error . '). Please try again.');
                $this->redirect('/support');
            }
            if ($size > self::MAX_FILE_BYTES) {
                $this->flashError('Screenshot is too large. Maximum file size is 5 MB.');
                $this->redirect('/support');
            }

            // Validate MIME via finfo — never trust user-supplied type
            $finfo    = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpPath);
            if (!in_array($mimeType, self::ALLOWED_TYPES, true)) {
                $this->flashError('Only PNG, JPG, GIF, or WEBP screenshots are accepted.');
                $this->redirect('/support');
            }

            $uploadDir = \BASE_PATH . self::UPLOAD_DIR;
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0750, true);
            }

            $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION) ?: 'png');
            $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (!move_uploaded_file($tmpPath, $destPath)) {
                error_log('[SupportController] Failed to save screenshot to ' . $destPath);
                $this->flashError('Failed to save screenshot. Please try again.');
                $this->redirect('/support');
            }

            $screenshotInfo = [
                'original_name' => $origName,
                'saved_name'    => $safeName,
                'size_kb'       => round($size / 1024, 1),
                'mime'          => $mimeType,
                'path'          => $destPath,
            ];
        }

        $supportEmail = defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : 'support@santaparavia.online';

        // ── Email to support inbox ────────────────────────────────────────────
        $this->email->queue(
            $supportEmail,
            "[Support] [{$category}] {$subject}",
            'emails.support_staff',
            [
                'sender_name'    => $name,
                'sender_email'   => $email,
                'sender_user_id' => $userId ?? 'guest',
                'category'       => $category,
                'subject'        => $subject,
                'message'        => $message,
                'submitted_at'   => gmdate('Y-m-d H:i:s') . ' UTC',
                'user_agent'     => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'screenshot'     => $screenshotInfo,
            ]
        );

        // ── Confirmation email to the sender ──────────────────────────────────
        $this->email->queue(
            $email,
            "We received your support request — Santa Paravia",
            'emails.support_confirm',
            [
                'sender_name' => $name,
                'category'    => $category,
                'subject'     => $subject,
                'message'     => $message,
            ],
            $name
        );

        $this->audit->log(
            $userId ?? 0,
            'support_request',
            null, null,
            [
                'email'      => $email,
                'category'   => $category,
                'subject'    => $subject,
                'screenshot' => $screenshotInfo ? $screenshotInfo['saved_name'] : null,
            ]
        );

        $this->flashSuccess(
            'Your message has been sent. We\'ll reply to ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . ' as soon as possible.'
        );
        $this->redirect('/support');
    }
}
