<?php

/**
 * app/Controllers/ProfileController.php
 *
 * Handles:
 *   - Profile view / edit (email preferences, secondary email, auto-add)
 *   - MFA enable (generate secret → show QR → verify → save)
 *   - MFA disable (password confirmation required)
 *   - Backup code regeneration
 *   - Vacation mode toggle
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\UserModel;
use App\Models\AuditLogModel;
use App\Models\EmailQueueModel;
use App\Services\MfaService;
use App\Services\EmailService;

class ProfileController extends BaseController
{
    private UserModel       $users;
    private MfaService      $mfa;
    private AuditLogModel   $audit;
    private EmailService    $email;
    private EmailQueueModel $emailQueue;

    public function __construct()
    {
        $this->users      = new UserModel();
        $this->mfa        = new MfaService();
        $this->audit      = new AuditLogModel();
        $this->email      = new EmailService();
        $this->emailQueue = new EmailQueueModel();
    }

    // ── Profile view / edit ───────────────────────────────────────────────────

    public function show(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        $this->render('profile.index', [
            'title' => 'Your Profile',
            'user'  => $user,
        ]);
    }

    public function edit(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        $emailSecondary   = $this->post('email_secondary', '');
        $emailNotifyFreq  = $this->post('email_notify_freq', 'immediate');
        $autoAdd          = !empty($_POST['auto_add_to_games']) ? 1 : 0;

        $errors = [];

        // Validate secondary email if provided
        if ($emailSecondary !== '' && !filter_var($emailSecondary, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Secondary email address is not valid.';
        }

        // Validate notification frequency
        $validFreqs = ['immediate', 'daily', 'weekly', 'never'];
        if (!in_array($emailNotifyFreq, $validFreqs, true)) {
            $errors[] = 'Invalid notification frequency.';
        }

        if (!empty($errors)) {
            $this->render('profile.index', [
                'title'  => 'Your Profile',
                'user'   => $user,
                'errors' => $errors,
            ]);
            return;
        }

        $this->users->updateProfile($userId, [
            'email_secondary'   => $emailSecondary ?: null,
            'email_notify_freq' => $emailNotifyFreq,
            'auto_add_to_games' => $autoAdd,
        ]);

        // If the user just switched to 'immediate', release any emails that
        // were deferred for daily/weekly delivery so they go out next cron run.
        $previousFreq = $user['email_notify_freq'] ?? '';
        if ($emailNotifyFreq === 'immediate' && $previousFreq !== 'immediate') {
            $this->emailQueue->releaseForUser($user['email']);
            error_log("[ProfileController] Released pending queue emails for user {$userId} ({$user['email']}) after switching to immediate.");
        }

        $this->audit->log($userId, 'profile_updated', 'user', $userId);
        $this->flashSuccess('Profile updated successfully.');
        $this->redirect('/profile');
    }

    // ── Vacation mode ─────────────────────────────────────────────────────────

    public function toggleVacation(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        if ($user['on_vacation']) {
            $this->users->disableVacation($userId);
            $this->audit->log($userId, 'vacation_disabled', 'user', $userId);
            $this->flashSuccess('Vacation mode disabled. Turn deadlines will apply normally.');
        } else {
            $this->users->enableVacation($userId);
            $this->audit->log($userId, 'vacation_enabled', 'user', $userId);
            $this->flashInfo('Vacation mode enabled. Your turn deadlines are suspended.');
        }

        $this->redirect('/profile');
    }

    // ── MFA: Enable flow ──────────────────────────────────────────────────────

    /**
     * Step 1: Generate secret, show QR code.
     */
    public function mfaSetup(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        if ($user['mfa_enabled']) {
            $this->flashInfo('Two-factor authentication is already enabled.');
            $this->redirect('/profile');
        }

        // Generate new secret and store in session for the verify step
        $secret        = $this->mfa->generateSecret();
        $otpauthUri    = $this->mfa->generateQrCodeUri($secret, $user['username']);

        $_SESSION['mfa_setup_secret'] = $secret;

        $this->render('profile.mfa_setup', [
            'title'      => 'Enable Two-Factor Authentication',
            'user'       => $user,
            'secret'     => $secret,
            'otpauthUri' => $otpauthUri,
            'qrDataUri'  => '',   // unused — QR rendered client-side
        ]);
    }

    /**
     * Step 2: Verify the user scanned correctly by checking a submitted code.
     */
    public function mfaSetupVerify(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        if ($user['mfa_enabled']) {
            $this->redirect('/profile');
        }

        $secret = $_SESSION['mfa_setup_secret'] ?? '';
        if (empty($secret)) {
            $this->flashError('MFA setup session expired. Please start again.');
            $this->redirect('/profile/mfa/setup');
        }

        $code = trim($this->post('code', ''));

        if (!$this->mfa->verifyCode($secret, $code)) {
            // Reload QR page with error
            $otpauthUri = $this->mfa->generateQrCodeUri($secret, $user['username']);

            $this->render('profile.mfa_setup', [
                'title'      => 'Enable Two-Factor Authentication',
                'user'       => $user,
                'secret'     => $secret,
                'otpauthUri' => $otpauthUri,
                'qrDataUri'  => '',
                'error'      => 'Invalid code. Please scan the QR code again and try once more.',
            ]);
            return;
        }

        // ── Verified — encrypt and save secret ────────────────────────────────
        $encrypted = $this->mfa->encryptSecret($secret);
        $this->users->enableMfa($userId, $encrypted);

        // Generate backup codes
        $backupResult = $this->mfa->generateBackupCodes(10);
        $this->users->saveBackupCodes($userId, $backupResult['hashed']);

        unset($_SESSION['mfa_setup_secret']);

        $this->audit->log($userId, 'mfa_enabled', 'user', $userId);

        // Store plain codes in session for one-time display
        $_SESSION['mfa_backup_codes_display'] = $backupResult['plain'];

        $this->redirect('/profile/mfa/backup-codes');
    }

    /**
     * Show backup codes after MFA enable (one-time display).
     */
    public function mfaBackupCodes(array $params = []): void
    {
        $userId = SessionHelper::userId();

        $codes = $_SESSION['mfa_backup_codes_display'] ?? [];
        unset($_SESSION['mfa_backup_codes_display']);

        if (empty($codes)) {
            $this->flashError('Backup codes have already been shown or have expired.');
            $this->redirect('/profile');
        }

        $this->render('profile.mfa_backup_codes', [
            'title' => 'Your Backup Codes',
            'codes' => $codes,
        ]);
    }

    /**
     * Regenerate backup codes (requires password confirmation).
     */
    public function mfaRegenerateBackupCodes(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $user     = $this->users->findById($userId);
        $this->notFoundUnless($user);

        $password = $this->post('password', '');

        if (!password_verify($password, $user['password_hash'])) {
            $this->flashError('Incorrect password. Backup codes were not regenerated.');
            $this->redirect('/profile');
        }

        $backupResult = $this->mfa->generateBackupCodes(10);
        $this->users->saveBackupCodes($userId, $backupResult['hashed']);
        $this->audit->log($userId, 'mfa_backup_codes_regenerated', 'user', $userId);

        $_SESSION['mfa_backup_codes_display'] = $backupResult['plain'];
        $this->redirect('/profile/mfa/backup-codes');
    }

    // ── MFA: Disable ──────────────────────────────────────────────────────────

    public function mfaDisableForm(array $params = []): void
    {
        $userId = SessionHelper::userId();
        $user   = $this->users->findById($userId);
        $this->notFoundUnless($user);

        if (!$user['mfa_enabled']) {
            $this->redirect('/profile');
        }

        $this->render('profile.mfa_disable', [
            'title' => 'Disable Two-Factor Authentication',
            'user'  => $user,
        ]);
    }

    public function mfaDisable(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $user     = $this->users->findById($userId);
        $this->notFoundUnless($user);

        $password = $this->post('password', '');
        $code     = trim($this->post('code', ''));

        $errors = [];

        // Verify password
        if (!password_verify($password, $user['password_hash'])) {
            $errors[] = 'Incorrect password.';
        }

        // Verify current TOTP code
        if (empty($errors)) {
            $secret = $this->mfa->decryptSecret($user['mfa_secret'] ?? '');
            if (!$this->mfa->verifyCode($secret, $code)) {
                $errors[] = 'Invalid authenticator code.';
            }
        }

        if (!empty($errors)) {
            $this->render('profile.mfa_disable', [
                'title'  => 'Disable Two-Factor Authentication',
                'user'   => $user,
                'errors' => $errors,
            ]);
            return;
        }

        $this->users->disableMfa($userId);
        $this->audit->log($userId, 'mfa_disabled', 'user', $userId);

        $this->flashWarning('Two-factor authentication has been disabled. Your account is less secure.');
        $this->redirect('/profile');
    }
}
