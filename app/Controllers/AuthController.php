<?php

/**
 * app/Controllers/AuthController.php
 *
 * Handles all authentication flows:
 *   - Registration with email verification
 *   - Login (username or email) with rate limiting
 *   - Multi-Factor Authentication (TOTP)
 *   - Password reset
 *   - Logout
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\UserModel;
use App\Services\EmailService;
use App\Services\MfaService;
use App\Models\AuditLogModel;

class AuthController extends BaseController
{
    private UserModel    $users;
    private EmailService $email;
    private MfaService   $mfa;
    private AuditLogModel $audit;

    public function __construct()
    {
        $this->users = new UserModel();
        $this->email = new EmailService();
        $this->mfa   = new MfaService();
        $this->audit = new AuditLogModel();
    }

    // ── Registration ──────────────────────────────────────────────────────────

    public function registerForm(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        // Pre-fill invite token if arriving via invitation link
        $inviteToken = $this->get('invite');

        $this->render('auth.register', [
            'title'       => 'Create Account',
            'inviteToken' => $inviteToken,
            'old'         => $_SESSION['_old_input'] ?? [],
        ]);

        unset($_SESSION['_old_input']);
    }

    public function register(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        // ── Rate limit: registrations per IP per hour ─────────────────────────
        // Counts registration submissions specifically. This previously read the
        // login_attempts table, which registration never wrote to, so the limit
        // could never be reached.
        $ip = $this->getClientIp();
        $attempts = $this->users->countRecentRegistrationAttempts($ip, RATE_REGISTER_WINDOW);
        if ($attempts >= RATE_REGISTER_MAX) {
            $this->safeAudit(null, 'register_rate_limited', null, null, ['ip' => $ip]);
            $this->flashError('Too many registration attempts from your IP. Please try again later.');
            $this->redirect('/register');
        }

        // ── CAPTCHA verification ─────────────────────────────────────────────
        if (!$this->verifyCaptcha()) {
            // A failed challenge counts against the limit; an honest typo in the
            // form below does not, so genuine users are never locked out for
            // correcting their own mistakes.
            $this->recordRegistrationAttempt($ip);
            $this->render('auth.register', [
                'title'       => 'Create Account',
                'errors'      => ['CAPTCHA verification failed. Please complete the challenge and try again.'],
                'inviteToken' => $this->post('invite_token'),
                'old'         => [],
            ]);
            return;
        }

        // ── Collect & validate input ──────────────────────────────────────────
        $username   = $this->post('username', '');
        $email      = \App\Helpers\EmailValidator::normalize((string) $this->post('email', ''));
        $realName   = $this->post('real_name', '');
        $dob        = $this->post('date_of_birth', '');
        $password   = (string) $this->post('password', '');
        $confirm    = (string) $this->post('password_confirm', '');
        $inviteToken = $this->post('invite_token');

        // Preserve input on validation failure
        $_SESSION['_old_input'] = compact('username', 'email', 'realName', 'dob');

        $errors = $this->validateRegistration(
            $username, $email, $realName, $dob, $password, $confirm
        );

        if (!empty($errors)) {
            $_SESSION['_old_input'] = [
                'username'  => $username,
                'email'     => $email,
                'real_name' => $realName,
                'dob'       => $dob,
            ];
            $this->render('auth.register', [
                'title'       => 'Create Account',
                'errors'      => $errors,
                'inviteToken' => $inviteToken,
                'old'         => $_SESSION['_old_input'],
            ]);
            return;
        }

        // ── Create user + verification token atomically ───────────────────────
        // Both rows are written in one transaction: a failure part-way through no
        // longer leaves an account that can never be verified but still holds the
        // username and email address.
        $hash  = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $token = bin2hex(random_bytes(64));

        // The submission is well-formed and about to create a row: count it.
        $this->recordRegistrationAttempt($ip);

        try {
            $userId = $this->users->createWithVerificationToken(
                [
                    'username'      => $username,
                    'email'         => $email,
                    'password_hash' => $hash,
                    'real_name'     => $realName,
                    'date_of_birth' => $dob,
                ],
                $token,
                86400
            );
        } catch (\App\Models\DuplicateUserException $e) {
            // Lost the race against a concurrent or double-submitted signup.
            $this->render('auth.register', [
                'title'       => 'Create Account',
                'errors'      => [$e->getMessage()],
                'inviteToken' => $inviteToken,
                'old'         => $_SESSION['_old_input'],
            ]);
            return;
        } catch (\Throwable $e) {
            $this->logRegistrationEvent('account creation failed: ' . $e->getMessage());
            $this->render('auth.register', [
                'title'       => 'Create Account',
                'errors'      => ['We could not create your account just now. Please try again in a few minutes.'],
                'inviteToken' => $inviteToken,
                'old'         => $_SESSION['_old_input'],
            ]);
            return;
        }

        // ── Send verification email ───────────────────────────────────────────
        // If the message cannot be sent the account is unusable, so the whole
        // registration is undone rather than left stranded in the users table.
        $this->logRegistrationEvent("sendNow called: to={$email} template=emails.verify_email");
        $sendResult = false;

        try {
            $sendResult = $this->email->sendNow(
                $email,
                'Verify your Santa Paravia account',
                'emails.verify_email',
                ['token' => $token, 'username' => $username]
            );
            $this->logRegistrationEvent('sendNow result=' . ($sendResult ? 'true' : 'false'));
        } catch (\Throwable $e) {
            $this->logRegistrationEvent(
                'sendNow EXCEPTION: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
            );
        }

        if (!$sendResult) {
            try {
                $this->users->deleteUnverified($userId);
                $this->logRegistrationEvent("rolled back unverified account #{$userId} ({$username}) after mail failure");
            } catch (\Throwable $e) {
                $this->logRegistrationEvent("rollback of account #{$userId} FAILED: " . $e->getMessage());
            }

            $this->safeAudit(null, 'register_failed_email', null, null, [
                'username' => $username,
                'email'    => $email,
                'ip'       => $ip,
            ]);

            $this->render('auth.register', [
                'title'       => 'Create Account',
                'errors'      => [
                    'We could not send your verification email, so your account was not created. '
                    . 'Please check the address and try again, or contact support if the problem continues.',
                ],
                'inviteToken' => $inviteToken,
                'old'         => $_SESSION['_old_input'],
            ]);
            return;
        }

        // ── Mark invite as accepted if applicable ─────────────────────────────
        // Non-fatal: the account already exists and is verifiable.
        if ($inviteToken) {
            try {
                (new \App\Models\InvitationModel())->accept($inviteToken);
            } catch (\Throwable $e) {
                $this->logRegistrationEvent('invite accept failed: ' . $e->getMessage());
            }
        }

        // ── Notify admins of new registration (if enabled in settings) ────────
        try {
            $settings = (new \App\Models\GameSettingsModel())->get();
            if (!empty($settings['notify_admin_on_register'])) {
                $admins = $this->users->getAdmins();
                $registeredAt = date('Y-m-d H:i:s T');
                foreach ($admins as $admin) {
                    $this->email->sendNow(
                        $admin['email'],
                        "New player registration: {$username}",
                        'emails.admin_new_registration',
                        [
                            'username'     => $username,
                            'email'        => $email,
                            'realName'     => $realName,
                            'userId'       => $userId,
                            'registeredAt' => $registeredAt,
                        ]
                    );
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal — log but don't block registration
            file_put_contents(
                BASE_PATH . '/logs/sp_errors.log',
                '[' . date('Y-m-d H:i:s') . '] [admin notify] ' . $e->getMessage() . "\n",
                FILE_APPEND
            );
        }

        // Audit logging must never take the request down after the account has
        // been successfully created (a dropped DB connection here previously
        // produced a 500 for a user whose signup had actually worked).
        $this->safeAudit(null, 'register', 'user', $userId, ['username' => $username, 'ip' => $ip]);

        unset($_SESSION['_old_input']);

        $this->render('auth.register_confirm', [
            'title' => 'Check Your Email',
            'email' => $email,
        ]);
    }

    /**
     * Write an audit entry without ever letting a logging failure abort the
     * surrounding request.
     *
     * @param array<string,mixed> $meta
     */
    private function safeAudit(
        ?int    $userId,
        string  $action,
        ?string $entityType = null,
        ?int    $entityId   = null,
        array   $meta       = []
    ): void {
        try {
            $this->audit->log($userId, $action, $entityType, $entityId, $meta);
        } catch (\Throwable $e) {
            $this->logRegistrationEvent("audit log failed for '{$action}': " . $e->getMessage());
        }
    }

    /**
     * Append a diagnostic line to the registration log.
     */
    private function logRegistrationEvent(string $message): void
    {
        @file_put_contents(
            BASE_PATH . '/logs/sp_errors.log',
            '[' . date('Y-m-d H:i:s') . '] [register] ' . $message . "\n",
            FILE_APPEND
        );
    }

    // ── Email verification ────────────────────────────────────────────────────

    public function verifyEmail(array $params = []): void
    {
        $token = $params['token'] ?? '';

        $record = $this->users->findVerificationToken($token, 'register');

        if ($record === null) {
            $this->flashError('This verification link is invalid or has expired. Please register again.');
            $this->redirect('/register');
        }

        // Activate account
        $this->users->verifyEmail((int) $record['user_id']);
        $this->users->consumeVerificationToken($token);

        // Auto-login
        $user = $this->users->findById((int) $record['user_id']);
        SessionHelper::login($user);
        $this->users->recordLogin((int) $user['id']);
        $this->audit->log((int) $user['id'], 'email_verified', 'user', (int) $user['id']);

        $this->flashSuccess('Your email has been verified. Welcome to Santa Paravia!');
        $this->redirect('/dashboard');
    }

    // ── Resend verification email ─────────────────────────────────────────────

    public function resendVerificationForm(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        $this->render('auth.resend_verification', [
            'title' => 'Resend Verification Email',
            'email' => $_SESSION['_resend_email'] ?? '',
        ]);

        unset($_SESSION['_resend_email']);
    }

    public function resendVerification(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        $email = trim($this->post('email', ''));

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flashError('Please enter a valid email address.');
            $_SESSION['_resend_email'] = $email;
            $this->redirect('/resend-verification');
        }

        // Always show the same message to prevent email enumeration
        $successMsg = 'If that address belongs to an unverified account, '
                    . 'a new verification link is on its way.';

        $user = $this->users->findByEmail($email);

        // Only act if the account exists and is NOT yet verified
        if ($user && !$user['is_active']) {

            // Rate-limit: one resend per 5 minutes per email address
            $cacheKey = 'resend_' . md5($email);
            if (!empty($_SESSION[$cacheKey]) && (time() - $_SESSION[$cacheKey]) < 300) {
                $this->flashInfo($successMsg);
                $this->redirect('/resend-verification');
            }
            $_SESSION[$cacheKey] = time();

            // Invalidate any existing register tokens for this user
            $this->users->deleteVerificationTokensByUser((int) $user['id'], 'register');

            // Issue a fresh 24-hour token
            $token = bin2hex(random_bytes(64));
            $this->users->createVerificationToken((int) $user['id'], $token, 'register', 86400);

            // Send the email immediately
            $this->email->sendNow(
                $email,
                'Verify your Santa Paravia account',
                'emails.verify_email',
                ['token' => $token, 'username' => $user['username']]
            );

            $this->audit->log(
                null,
                'resend_verification',
                'user',
                (int) $user['id'],
                ['email' => $email, 'ip' => $this->getClientIp()]
            );
        }

        $this->flashInfo($successMsg);
        $this->redirect('/resend-verification');
    }

    // ── Login ─────────────────────────────────────────────────────────────────

    public function loginForm(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        $this->render('auth.login', [
            'title' => 'Sign In',
        ], 'auth');
    }

    public function login(array $params = []): void
    {
        if (SessionHelper::isAuthenticated()) {
            $this->redirect('/dashboard');
        }

        $identifier = $this->post('identifier', '');
        $password   = $this->post('password', '');
        $ip         = $this->getClientIp();

        // ── Rate limiting (R3.3 step 12) ──────────────────────────────────────
        $attempts = $this->users->countRecentLoginAttempts($ip, RATE_LOGIN_WINDOW);
        if ($attempts >= RATE_LOGIN_MAX) {
            $this->render('auth.login', [
                'title' => 'Sign In',
                'error' => 'Too many failed login attempts. Please try again in 15 minutes.',
            ], 'auth');
            return;
        }

        // ── CAPTCHA verification ─────────────────────────────────────────────
        if (!$this->verifyCaptcha()) {
            $this->render('auth.login', [
                'title' => 'Sign In',
                'error' => 'Please complete the CAPTCHA verification.',
            ], 'auth');
            return;
        }

        // ── Look up user ──────────────────────────────────────────────────────
        $user = $this->users->findByUsernameOrEmail($identifier);

        if ($user === null) {
            $this->recordFailedAttempt($ip, $identifier);
            $this->renderLoginError('Invalid username/email or password.');
            return;
        }

        // ── Check account is active & verified ───────────────────────────────
        if (!$user['is_active'] || $user['email_verified_at'] === null) {
            $this->renderLoginError('Your account has not been verified yet. Please check your email, or <a href="/resend-verification">resend the verification link</a>.');
            return;
        }

        // ── Verify password ───────────────────────────────────────────────────
        if (!password_verify($password, $user['password_hash'])) {
            $this->recordFailedAttempt($ip, $identifier);
            $this->renderLoginError('Invalid username/email or password.');
            return;
        }

        // ── Vacation notice ───────────────────────────────────────────────────
        $vacationNotice = null;
        if ($user['on_vacation']) {
            $vacationNotice = 'Your account is currently in vacation mode.';
        }

        // ── MFA check ─────────────────────────────────────────────────────────
        $mfaRequired = (bool) $user['mfa_enabled'];
        SessionHelper::login($user, $mfaRequired);

        if ($mfaRequired) {
            $this->redirect('/login/mfa');
        }

        // ── Complete login ────────────────────────────────────────────────────
        $this->users->recordLogin((int) $user['id']);
        $this->audit->log((int) $user['id'], 'login_success', 'user', (int) $user['id'], ['ip' => $ip]);

        if ($vacationNotice) {
            $this->flashInfo($vacationNotice);
        }

        $this->redirect(SessionHelper::pullIntendedUrl('/dashboard'));
    }

    // ── MFA ───────────────────────────────────────────────────────────────────

    public function mfaForm(array $params = []): void
    {
        // Must have a partially-authenticated session
        if (empty($_SESSION['user_id']) || empty($_SESSION['mfa_required'])) {
            $this->redirect('/login');
        }

        $this->render('auth.mfa', [
            'title' => 'Two-Factor Authentication',
        ], 'auth');
    }

    public function mfa(array $params = []): void
    {
        if (empty($_SESSION['user_id']) || empty($_SESSION['mfa_required'])) {
            $this->redirect('/login');
        }

        $userId = (int) $_SESSION['user_id'];
        $code   = trim($this->post('code', ''));

        // Track consecutive MFA failures in session
        $_SESSION['mfa_failures'] = ($_SESSION['mfa_failures'] ?? 0);

        if ($_SESSION['mfa_failures'] >= 5) {
            SessionHelper::destroy();
            SessionHelper::start();
            $this->flashError('Too many failed MFA attempts. Please log in again.');
            $this->redirect('/login');
        }

        $user = $this->users->findById($userId);
        if ($user === null) {
            SessionHelper::destroy();
            $this->redirect('/login');
        }

        // ── Try TOTP code ─────────────────────────────────────────────────────
        $secret        = $this->mfa->decryptSecret($user['mfa_secret'] ?? '');
        $usingBackup   = false;

        if ($this->mfa->verifyCode($secret, $code)) {
            // TOTP valid
        } elseif ($this->post('use_backup') && strlen($code) === 8) {
            // Try backup code
            $backupRow = $this->users->findBackupCode($userId, $code);
            if ($backupRow !== null) {
                $this->users->consumeBackupCode((int) $backupRow['id']);
                $usingBackup = true;
                $this->flashWarning('Backup code used. Please generate new backup codes in your profile.');
            } else {
                $this->mfaFailure($userId);
                return;
            }
        } else {
            $this->mfaFailure($userId);
            return;
        }

        // ── Success ───────────────────────────────────────────────────────────
        unset($_SESSION['mfa_failures']);
        SessionHelper::completeMfa();
        $this->users->recordLogin($userId);
        $this->audit->log($userId, 'login_mfa_success', 'user', $userId, ['backup' => $usingBackup]);

        $this->redirect(SessionHelper::pullIntendedUrl('/dashboard'));
    }

    // ── Password Reset ────────────────────────────────────────────────────────

    public function passwordResetForm(array $params = []): void
    {
        $this->render('auth.password_reset_request', [
            'title' => 'Reset Password',
        ], 'auth');
    }

    public function passwordReset(array $params = []): void
    {
        $email = $this->post('email', '');
        $dob   = $this->post('date_of_birth', '');

        if (empty($email) || empty($dob)) {
            $this->render('auth.password_reset_request', [
                'title' => 'Reset Password',
                'error' => 'Please provide your email address and date of birth.',
            ], 'auth');
            return;
        }

        // Always show success to prevent email enumeration
        $successMsg = 'If an account with that email and date of birth exists, a reset link has been sent.';

        $user = $this->users->findByEmail($email);

        if ($user && $user['date_of_birth'] === $dob && $user['is_active']) {
            // Rate limit: 3 resets per email per hour
            // (simplified: just generate token)
            $token = bin2hex(random_bytes(64));
            $this->users->createVerificationToken((int) $user['id'], $token, 'password_reset', 3600);

            $this->email->sendNow(
                $email,
                'Reset your Santa Paravia password',
                'emails.password_reset',
                ['token' => $token, 'username' => $user['username']]
            );

            $this->audit->log((int) $user['id'], 'password_reset_requested', 'user', (int) $user['id']);
        }

        $this->render('auth.password_reset_request', [
            'title'   => 'Reset Password',
            'success' => $successMsg,
        ], 'auth');
    }

    public function passwordResetNewForm(array $params = []): void
    {
        $token  = $params['token'] ?? '';
        $record = $this->users->findVerificationToken($token, 'password_reset');

        if ($record === null) {
            $this->flashError('This password reset link is invalid or has expired.');
            $this->redirect('/password-reset');
        }

        $this->render('auth.password_reset_new', [
            'title' => 'Choose New Password',
            'token' => $token,
        ], 'auth');
    }

    public function passwordResetNew(array $params = []): void
    {
        $token    = $params['token'] ?? '';
        $record   = $this->users->findVerificationToken($token, 'password_reset');

        if ($record === null) {
            $this->flashError('This password reset link is invalid or has expired.');
            $this->redirect('/password-reset');
        }

        $password = $this->post('password', '');
        $confirm  = $this->post('password_confirm', '');

        $errors = $this->validatePasswordStrength($password);
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match. Please ensure both fields are identical. '
                      . 'Password requirements: at least 12 characters, one uppercase letter, '
                      . 'one lowercase letter, one number, and one special character.';
        }

        if (!empty($errors)) {
            $this->render('auth.password_reset_new', [
                'title'  => 'Choose New Password',
                'token'  => $token,
                'errors' => $errors,
            ], 'auth');
            return;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $this->users->updatePassword((int) $record['user_id'], $hash);
        $this->users->consumeVerificationToken($token);

        $this->audit->log((int) $record['user_id'], 'password_reset_completed', 'user', (int) $record['user_id']);

        $this->flashSuccess('Password updated successfully. Please log in with your new password.');
        $this->redirect('/login');
    }

    // ── Logout ────────────────────────────────────────────────────────────────

    public function logout(array $params = []): void
    {
        $userId = SessionHelper::userId();
        if ($userId) {
            $this->audit->log($userId, 'logout', 'user', $userId);
        }

        SessionHelper::destroy();
        $this->redirect('/login');
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Validate all registration fields. Returns array of error messages.
     *
     * @return string[]
     */
    private function validateRegistration(
        string $username,
        string $email,
        string $realName,
        string $dob,
        string $password,
        string $confirm
    ): array {
        $errors = [];

        // Reject malformed UTF-8 outright: it breaks the character-based checks
        // below and can be stored in a mangled form.
        foreach (['username' => $username, 'real name' => $realName, 'email' => $email] as $label => $value) {
            if ($value !== '' && !mb_check_encoding($value, 'UTF-8')) {
                $errors[] = "Your {$label} contains characters we can't read. Please re-type it.";
                return $errors;
            }
        }

        // Username — counted in characters, not bytes
        $usernameLength = mb_strlen($username, 'UTF-8');
        if ($usernameLength < 3 || $usernameLength > 50) {
            $errors[] = 'Username must be 3–50 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'Username may only contain letters, numbers, and underscores.';
        } elseif ($this->users->usernameExists($username)) {
            $errors[] = 'That username is already taken.';
        }

        // Email — syntax, real public domain, deliverability, disposable check
        $emailError = \App\Helpers\EmailValidator::validate($email, REGISTER_CHECK_EMAIL_DNS);
        if ($emailError !== null) {
            $errors[] = $emailError;
        } elseif ($this->users->emailExists($email) || $this->emailAliasExists($email)) {
            $errors[] = 'An account with that email address already exists.';
        }

        // Real name — counted in characters, not bytes; periods allowed so that
        // names such as "J. R. Smith" are accepted
        $realNameLength = mb_strlen($realName, 'UTF-8');
        if ($realNameLength < 2 || $realNameLength > 100) {
            $errors[] = 'Real name must be 2–100 characters.';
        } elseif (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\x{2019}-]*$/u', $realName)) {
            $errors[] = 'Real name may only contain letters, spaces, hyphens, apostrophes, and periods.';
        } elseif (!preg_match('/\p{L}{2,}/u', $realName)) {
            $errors[] = 'Please enter your real name.';
        }

        // Date of birth (must be 13+) — parsed strictly so that impossible dates
        // such as 2011-02-31 are rejected instead of silently rolling over to
        // 2011-03-03, and bounded so 0001-01-01 cannot be stored
        $dobErrors = $this->validateDateOfBirth($dob);
        $errors    = array_merge($errors, $dobErrors);

        // Password
        $pwErrors = $this->validatePasswordStrength($password);
        $errors   = array_merge($errors, $pwErrors);

        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match. Please ensure both fields are identical. '
                      . 'Password requirements: at least 12 characters, one uppercase letter, '
                      . 'one lowercase letter, one number, and one special character.';
        }

        return $errors;
    }

    /**
     * Record a registration attempt for rate-limiting purposes.
     *
     * Never allowed to break the request: if the write fails the signup still
     * proceeds, and the failure is logged for follow-up.
     */
    private function recordRegistrationAttempt(string $ip): void
    {
        try {
            $this->users->recordRegistrationAttempt($ip);
        } catch (\Throwable $e) {
            $this->logRegistrationEvent('failed to record registration attempt: ' . $e->getMessage());
        }
    }

    /**
     * Strictly validate a date of birth and enforce the minimum age.
     *
     * DateTimeImmutable::createFromFormat() is lenient by default: '2011-02-31'
     * parses to 2011-03-03, and omitting the '!' prefix leaves the time fields
     * set to "now", which made the exact 13th-birthday boundary depend on the
     * hour of submission. Both are handled here.
     *
     * @return string[]
     */
    private function validateDateOfBirth(string $dob): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            return ['Please enter a valid date of birth (YYYY-MM-DD).'];
        }

        $dobDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $dob);
        $parse   = \DateTimeImmutable::getLastErrors();

        // getLastErrors() returns false in PHP 8.2+ when parsing was clean.
        $hasProblems = is_array($parse)
            && (($parse['warning_count'] ?? 0) > 0 || ($parse['error_count'] ?? 0) > 0);

        if (!$dobDate || $hasProblems) {
            return ['That date does not exist. Please check your date of birth.'];
        }

        // Guard against typos and placeholder dates well outside a human lifespan.
        $year = (int) $dobDate->format('Y');
        if ($year < MIN_BIRTH_YEAR) {
            return ['Please enter a valid date of birth.'];
        }

        $today = (new \DateTimeImmutable('today'));

        if ($dobDate > $today) {
            return ['Your date of birth cannot be in the future.'];
        }

        if ($dobDate > $today->modify('-' . MIN_REGISTRATION_AGE . ' years')) {
            return ['You must be at least ' . MIN_REGISTRATION_AGE . ' years old to register.'];
        }

        return [];
    }

    /**
     * Detect an address that resolves to a mailbox which already has an account
     * but is written differently ("user+tag@", or dotted Gmail variants).
     */
    private function emailAliasExists(string $email): bool
    {
        $canonical = \App\Helpers\EmailValidator::canonicalize($email);
        $domain    = \App\Helpers\EmailValidator::domain($email);

        if ($domain === '') {
            return false;
        }

        foreach ($this->users->getEmailsForDomain($domain) as $existing) {
            if (\App\Helpers\EmailValidator::canonicalize($existing) === $canonical) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate password meets complexity requirements.
     *
     * @return string[]
     */
    private function validatePasswordStrength(string $password): array
    {
        $errors = [];

        // Length in characters, so multi-byte passphrases are measured fairly.
        if (mb_strlen($password, 'UTF-8') < 12) {
            $errors[] = 'Password must be at least 12 characters.';
        }

        // bcrypt silently ignores everything past 72 bytes, which would make the
        // tail of a long password meaningless. Reject rather than truncate.
        if (strlen($password) > 72) {
            $errors[] = 'Password is too long (maximum 72 bytes). Please choose a shorter one.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number.';
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character.';
        }

        return $errors;
    }

    private function renderLoginError(string $error): void
    {
        $this->render('auth.login', [
            'title' => 'Sign In',
            'error' => $error,
        ], 'auth');
    }

    private function recordFailedAttempt(string $ip, string $identifier): void
    {
        $this->users->recordLoginAttempt($ip);
        $this->audit->log(null, 'login_failed', null, null, ['ip' => $ip, 'identifier' => $identifier]);
    }

    private function mfaFailure(int $userId): void
    {
        $_SESSION['mfa_failures'] = ($_SESSION['mfa_failures'] ?? 0) + 1;
        $remaining = 5 - $_SESSION['mfa_failures'];

        $this->audit->log($userId, 'login_mfa_failed', 'user', $userId);

        $this->render('auth.mfa', [
            'title' => 'Two-Factor Authentication',
            'error' => "Invalid code. {$remaining} attempt(s) remaining.",
        ], 'auth');
    }

}

