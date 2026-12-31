<?php

/**
 * app/Services/MfaService.php
 *
 * TOTP-based Multi-Factor Authentication (RFC 6238).
 *
 * Compatible with Google Authenticator, Authy, Microsoft Authenticator.
 *
 * Responsibilities:
 *   - Generate and encode TOTP secrets
 *   - Build otpauth:// URIs for QR codes
 *   - Verify TOTP codes with configurable time window
 *   - Generate and hash one-time backup codes
 *   - AES-256-CBC encryption/decryption of secrets at rest
 */

declare(strict_types=1);

namespace App\Services;

class MfaService
{
    // RFC 6238 constants
    private const TOTP_DIGITS   = 6;
    private const TOTP_PERIOD   = 30;  // seconds
    private const TOTP_ALGO     = 'sha1';

    // Base32 alphabet (RFC 4648)
    private const BASE32_CHARS  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    // Encryption
    private const CIPHER        = 'AES-256-CBC';
    private const IV_LENGTH     = 16;

    // ── Secret management ─────────────────────────────────────────────────────

    /**
     * Generate a random 20-byte base32-encoded TOTP secret.
     * 20 bytes = 160 bits, recommended by RFC 4226.
     */
    public function generateSecret(): string
    {
        $randomBytes = random_bytes(20);
        return $this->base32Encode($randomBytes);
    }

    /**
     * Build the otpauth:// URI used to generate a QR code.
     *
     * @param string $secret    Base32-encoded secret
     * @param string $username  Account identifier shown in authenticator app
     */
    public function generateQrCodeUri(string $secret, string $username): string
    {
        $issuer  = rawurlencode(MFA_ISSUER);
        $account = rawurlencode(MFA_ISSUER . ':' . $username);

        return "otpauth://totp/{$account}"
             . "?secret=" . rawurlencode($secret)
             . "&issuer={$issuer}"
             . "&algorithm=SHA1"
             . "&digits=" . self::TOTP_DIGITS
             . "&period=" . self::TOTP_PERIOD;
    }

    /**
     * Generate a data URI containing a QR code PNG for the given otpauth URI.
     *
     * Uses QrCodeService (pure-PHP, GD PNG output) — proven correct by matrix
     * comparison against ISO 18004 reference implementation.
     *
     * @return string  data:image/png;base64,... URI
     */
    public function generateQrCodeDataUri(string $otpauthUri): string
    {
        // Try endroid/qr-code if installed via Composer
        if (class_exists('Endroid\QrCode\QrCode')) {
            try {
                $qr     = \Endroid\QrCode\QrCode::create($otpauthUri)
                            ->setSize(300)
                            ->setMargin(10);
                $writer = new \Endroid\QrCode\Writer\PngWriter();
                $result = $writer->write($qr);
                return $result->getDataUri();
            } catch (\Exception $e) {
                // fall through
            }
        }

        // Pure-PHP QrCodeService with GD PNG output — no network, no external libs
        return QrCodeService::generateDataUri($otpauthUri, 8);
    }

    // ── Code verification ─────────────────────────────────────────────────────

    /**
     * Verify a 6-digit TOTP code.
     *
     * @param string $secret  Base32-encoded secret
     * @param string $code    User-submitted 6-digit code
     * @param int    $window  Number of 30-second steps to check either side (default 1)
     */
    public function verifyCode(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $keyBytes  = $this->base32Decode($secret);
        $timestamp = (int) floor(time() / self::TOTP_PERIOD);

        for ($i = -$window; $i <= $window; $i++) {
            $expected = $this->generateCode($keyBytes, $timestamp + $i);
            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    // ── Backup codes ──────────────────────────────────────────────────────────

    /**
     * Generate $count plaintext backup codes.
     * Each code is 8 alphanumeric characters (4 + 4 with hyphen for display).
     *
     * @return array{plain: string[], hashed: string[]}
     */
    public function generateBackupCodes(int $count = 10): array
    {
        $plain  = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $raw     = strtoupper(bin2hex(random_bytes(4)));
            $display = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $plain[]  = $display;
            $hashed[] = password_hash($raw, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Verify a user-entered backup code against stored hashes.
     * Normalises the code by stripping hyphens and upper-casing.
     *
     * @param string   $plainCode    User input (e.g. "ABCD-1234")
     * @param string[] $storedHashes Array of bcrypt hashes from the DB
     * @return int|null              Index of matching hash, or null if none match
     */
    public function verifyBackupCode(string $plainCode, array $storedHashes): ?int
    {
        $normalised = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $plainCode));

        foreach ($storedHashes as $index => $hash) {
            if (password_verify($normalised, $hash)) {
                return $index;
            }
        }

        return null;
    }

    // ── Encryption at rest ────────────────────────────────────────────────────

    /**
     * Encrypt a TOTP secret for storage in the database.
     * Uses AES-256-CBC with a random IV prepended to the ciphertext.
     *
     * The encryption key is read from the MFA_ENCRYPTION_KEY constant
     * (a 32-byte hex string from .env).
     */
    public function encryptSecret(string $plainSecret): string
    {
        $key = $this->getEncryptionKey();
        $iv  = random_bytes(self::IV_LENGTH);

        $encrypted = openssl_encrypt(
            $plainSecret,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($encrypted === false) {
            throw new \RuntimeException('MFA secret encryption failed.');
        }

        // Store as base64(iv + ciphertext)
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt a stored TOTP secret.
     */
    public function decryptSecret(string $encryptedSecret): string
    {
        if (empty($encryptedSecret)) {
            return '';
        }

        $key     = $this->getEncryptionKey();
        $decoded = base64_decode($encryptedSecret, true);

        if ($decoded === false || strlen($decoded) <= self::IV_LENGTH) {
            throw new \RuntimeException('MFA secret decryption failed: invalid data.');
        }

        $iv         = substr($decoded, 0, self::IV_LENGTH);
        $ciphertext = substr($decoded, self::IV_LENGTH);

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($plain === false) {
            throw new \RuntimeException('MFA secret decryption failed: bad key or corrupted data.');
        }

        return $plain;
    }

    // ── Private TOTP helpers ──────────────────────────────────────────────────

    /**
     * Generate a TOTP code for a given key and timestamp counter.
     *
     * Implements RFC 6238 / HOTP (RFC 4226):
     *   1. Pack counter as 8-byte big-endian
     *   2. HMAC-SHA1 with key
     *   3. Dynamic truncation
     *   4. Modulo 10^digits
     */
    private function generateCode(string $keyBytes, int $counter): string
    {
        // Step 1: pack counter as 8-byte big-endian
        $counterBytes = pack('N*', 0) . pack('N*', $counter);

        // Step 2: HMAC-SHA1
        $hmac = hash_hmac(self::TOTP_ALGO, $counterBytes, $keyBytes, true);

        // Step 3: dynamic truncation
        $offset = ord($hmac[strlen($hmac) - 1]) & 0x0F;
        $code   = (
            ((ord($hmac[$offset])     & 0x7F) << 24) |
            ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
            ((ord($hmac[$offset + 2]) & 0xFF) << 8)  |
            ( ord($hmac[$offset + 3]) & 0xFF)
        );

        // Step 4: modulo and zero-pad
        $otp = $code % (10 ** self::TOTP_DIGITS);
        return str_pad((string) $otp, self::TOTP_DIGITS, '0', STR_PAD_LEFT);
    }

    // ── Base32 encoding/decoding ──────────────────────────────────────────────

    private function base32Encode(string $data): string
    {
        $alphabet = self::BASE32_CHARS;
        $output   = '';
        $v        = 0;
        $vbits    = 0;

        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $v     = ($v << 8) | ord($data[$i]);
            $vbits += 8;

            while ($vbits >= 5) {
                $vbits  -= 5;
                $output .= $alphabet[($v >> $vbits) & 0x1F];
            }
        }

        if ($vbits > 0) {
            $output .= $alphabet[($v << (5 - $vbits)) & 0x1F];
        }

        // Pad to multiple of 8
        while (strlen($output) % 8 !== 0) {
            $output .= '=';
        }

        return $output;
    }

    private function base32Decode(string $data): string
    {
        $alphabet = self::BASE32_CHARS;
        $data     = strtoupper(rtrim($data, '='));
        $output   = '';
        $v        = 0;
        $vbits    = 0;

        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $pos = strpos($alphabet, $data[$i]);
            if ($pos === false) {
                continue; // skip invalid characters
            }

            $v     = ($v << 5) | $pos;
            $vbits += 5;

            if ($vbits >= 8) {
                $vbits  -= 8;
                $output .= chr(($v >> $vbits) & 0xFF);
            }
        }

        return $output;
    }

    // ── Key derivation ────────────────────────────────────────────────────────

    /**
     * Derive a 32-byte binary key from the MFA_ENCRYPTION_KEY env variable.
     */
    private function getEncryptionKey(): string
    {
        $hexKey = MFA_ENCRYPTION_KEY;

        if (empty($hexKey)) {
            throw new \RuntimeException('MFA_ENCRYPTION_KEY is not set in environment.');
        }

        // If already 32 bytes binary, use as-is; otherwise treat as hex or hash it
        if (strlen($hexKey) === 64 && ctype_xdigit($hexKey)) {
            return hex2bin($hexKey);
        }

        // Hash to produce 32 bytes (allows arbitrary key strings)
        return hash('sha256', $hexKey, true);
    }
}
