<?php

/**
 * app/Services/EmailService.php
 *
 * Handles all email operations:
 *   - queue()          : Add an email to email_queue for async delivery
 *   - queueScheduled() : Queue with a future scheduled_at timestamp
 *   - sendDue()        : Process pending emails from the queue (called by cron)
 *   - renderTemplate() : Render an HTML email template
 *
 * All email is queued to the database and sent by cron/send_email.php.
 * This prevents HTTP requests from blocking on SMTP delivery.
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailQueueModel;

class EmailService
{
    private EmailQueueModel $queue;

    public function __construct()
    {
        $this->queue = new EmailQueueModel();
    }

    // ── Immediate delivery (bypasses queue) ──────────────────────────────────

    /**
     * Render a template and send immediately — no queue, no cron required.
     * Use this for time-sensitive emails (verification, password reset, MFA).
     *
     * Returns true on success, false on failure (errors logged).
     *
     * @param array<string,mixed> $data
     */
    public function sendNow(
        string  $to,
        string  $subject,
        string  $templateName,
        array   $data   = [],
        ?string $toName = null
    ): bool {
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log("[EmailService::sendNow] Invalid address: '{$to}'");
            return false;
        }

        try {
            [$htmlBody, $textBody] = $this->renderTemplate($templateName, $data);
            $result = $this->sendViaSMTP($to, $toName ?? '', $subject, $htmlBody, $textBody);
            if ($result) {
                error_log("[EmailService::sendNow] OK: to='{$to}' subject='{$subject}'");
            } else {
                error_log("[EmailService::sendNow] FAILED (returned false): to='{$to}' subject='{$subject}'");
            }
            return $result;
        } catch (\Throwable $e) {
            error_log("[EmailService::sendNow] EXCEPTION to='{$to}': " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            return false;
        }
    }

    // ── Queuing ───────────────────────────────────────────────────────────────

    /**
     * Queue an email for immediate delivery.
     *
     * @param string               $to           Recipient email address
     * @param string               $subject      Email subject line
     * @param string               $templateName Dot-notation template path under /app/Views/
     *                                           e.g. 'emails.verify_email'
     * @param array<string,mixed>  $data         Variables injected into the template
     * @param string|null          $toName       Optional recipient display name
     */
    public function queue(
        string  $to,
        string  $subject,
        string  $templateName,
        array   $data    = [],
        ?string $toName  = null
    ): void {
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            // Silently skip invalid addresses to avoid crashing callers
            error_log("[EmailService] Skipped invalid address: '{$to}' subject='{$subject}'");
            return;
        }

        [$htmlBody, $textBody] = $this->renderTemplate($templateName, $data);

        $this->queue->enqueue([
            'to_email'     => $to,
            'to_name'      => $toName,
            'subject'      => $subject,
            'body_html'    => $htmlBody,
            'body_text'    => $textBody,
            'scheduled_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Queue an email with a specific future delivery time.
     * Used for daily/weekly digest scheduling.
     *
     * @param array<string,mixed> $data
     */
    public function queueScheduled(
        string  $to,
        string  $subject,
        string  $templateName,
        array   $data        = [],
        string  $scheduledAt = '',
        ?string $toName      = null
    ): void {
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if (empty($scheduledAt)) {
            $scheduledAt = date('Y-m-d H:i:s');
        }

        [$htmlBody, $textBody] = $this->renderTemplate($templateName, $data);

        $this->queue->enqueue([
            'to_email'     => $to,
            'to_name'      => $toName,
            'subject'      => $subject,
            'body_html'    => $htmlBody,
            'body_text'    => $textBody,
            'scheduled_at' => $scheduledAt,
        ]);
    }

    // ── Processing (called by cron) ───────────────────────────────────────────

    /**
     * Process all emails due for delivery.
     * Returns the number of emails successfully sent.
     */
    public function sendDue(): int
    {
        $pending = $this->queue->getDue(50); // process up to 50 per run
        $sent    = 0;

        foreach ($pending as $item) {
            try {
                $success = $this->sendViaSMTP(
                    (string) $item['to_email'],
                    (string) ($item['to_name'] ?? ''),
                    (string) $item['subject'],
                    (string) $item['body_html'],
                    (string) ($item['body_text'] ?? '')
                );

                if ($success) {
                    $this->queue->markSent((int) $item['id']);
                    $sent++;
                } else {
                    $this->queue->markFailed((int) $item['id'], 'SMTP send returned false');
                }
            } catch (\Throwable $e) {
                $this->queue->markFailed((int) $item['id'], $e->getMessage());
                error_log("[EmailService] Failed to send id={$item['id']}: " . $e->getMessage());
            }
        }

        return $sent;
    }

    // ── Template rendering ────────────────────────────────────────────────────

    /**
     * Render an email template and return [html, plaintext].
     *
     * Looks for:
     *   /app/Views/{path}.php      (HTML version)
     *   /app/Views/{path}_text.php (plain-text version, optional)
     *
     * @param  array<string,mixed> $data
     * @return array{0:string, 1:string}  [htmlBody, textBody]
     */
    public function renderTemplate(string $templateName, array $data = []): array
    {
        $path     = str_replace('.', '/', $templateName);
        $htmlFile = \BASE_PATH . "/app/Views/{$path}.php";
        $textFile = \BASE_PATH . "/app/Views/{$path}_text.php";

        if (!file_exists($htmlFile)) {
            // Fallback: plain subject line as body
            $subject  = $data['subject'] ?? $templateName;
            $htmlBody = "<p>" . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . "</p>";
            $textBody = $subject;
            return [$htmlBody, $textBody];
        }

        // Inject standard variables
        $data['appName'] = \APP_NAME;
        $data['appUrl']  = \APP_URL;

        extract($data, EXTR_SKIP);

        // Render HTML
        ob_start();
        include $htmlFile;
        $htmlBody = ob_get_clean();

        // If the template defined a custom $footerText variable, pass it into
        // the layout data so wrapInEmailLayout() can use it.
        if (isset($footerText)) {
            $data['footerText'] = $footerText;
        }

        // Wrap in email layout
        $htmlBody = $this->wrapInEmailLayout($htmlBody, $data);

        // Render plain text (optional)
        $textBody = '';
        if (file_exists($textFile)) {
            ob_start();
            include $textFile;
            $textBody = ob_get_clean();
        } else {
            // Strip <head>, <style>, and <script> blocks entirely before converting to plain text,
            // otherwise CSS rules leak into the AltBody and trigger spam filters.
            $plainText = preg_replace('/<head\b[^>]*>.*?<\/head>/is', '', $htmlBody);
            $plainText = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $plainText ?? '');
            $plainText = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $plainText ?? '');
            // Convert common block elements to single newlines
            $plainText = preg_replace('/<(p|div|h[1-6]|li|tr)[^>]*>/i', "\n", $plainText ?? '');
            $plainText = preg_replace('/<br\s*\/?>/i', "\n", $plainText ?? '');
            $plainText = strip_tags($plainText ?? '');
            $plainText = html_entity_decode($plainText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Collapse runs of whitespace-only lines down to a single blank line
            $plainText = preg_replace('/(\s*\n){3,}/', "\n\n", $plainText ?? '');
            $textBody  = trim($plainText ?? '');
        }

        return [$htmlBody, $textBody];
    }

    // ── Mail dispatch ─────────────────────────────────────────────────────────

    /**
     * Send via the best available transport:
     *   1. Brevo HTTP API    (if BREVO_API_KEY is set)
     *   2. Mailgun HTTP API  (if MAILGUN_API_KEY + MAILGUN_DOMAIN are set)
     *   3. PHPMailer SMTP    (if MAIL_SMTP_AUTH is true)
     *   4. PHP mail()        (last resort)
     */
    protected function sendViaSMTP(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        if (\BREVO_API_KEY !== '') {
            return $this->sendViaBrevo($toEmail, $toName, $subject, $htmlBody, $textBody);
        }

        if (\MAILGUN_API_KEY !== '' && \MAILGUN_DOMAIN !== '') {
            return $this->sendViaMailgun($toEmail, $toName, $subject, $htmlBody, $textBody);
        }
        
        // if (\SMTP_API_KEY !== '') {
        //     return $this->sendViaSmtp2Go($toEmail, $toName, $subject, $htmlBody, $textBody);
        // }

        // if (\MAIL_SMTP_AUTH && class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        //     return $this->sendWithPhpMailer($toEmail, $toName, $subject, $htmlBody, $textBody);
        // }

        //return $this->sendViaPhpMail($toEmail, $toName, $subject, $htmlBody, $textBody);
        return $this->sendViaSmtp2Go($toEmail, $toName, $subject, $htmlBody, $textBody);
    }

    /**
     * Send via Brevo (formerly Sendinblue) Transactional Email HTTP API.
     * Uses HTTPS port 443 — never blocked by GoDaddy shared hosting firewalls.
     *
     * API docs: https://developers.brevo.com/reference/sendtransacemail
     */
    protected function sendViaBrevo(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        $endpoint  = 'https://api.brevo.com/v3/smtp/email';
        $apiKey    = \BREVO_API_KEY;
        $fromEmail = \MAIL_FROM_ADDR;
        $fromName  = \MAIL_FROM_NAME;

        $payload = [
            'sender'      => ['name' => $fromName, 'email' => $fromEmail],
            'to'          => [['email' => $toEmail, 'name' => $toName ?: $toEmail]],
            'subject'     => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $textBody ?: strip_tags($htmlBody),
        ];

        $jsonPayload = json_encode($payload);

        error_log("[EmailService::sendViaBrevo] to='{$toEmail}' subject='{$subject}'");

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $endpoint,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'api-key: ' . $apiKey,
                'content-type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("[EmailService::sendViaBrevo] curl error: {$curlError}");
            return false;
        }

        $success = ($httpCode >= 200 && $httpCode < 300);

        if ($success) {
            error_log("[EmailService::sendViaBrevo] OK: to='{$toEmail}' subject='{$subject}' http={$httpCode}");
        } else {
            error_log("[EmailService::sendViaBrevo] FAILED: to='{$toEmail}' http={$httpCode} response={$response}");
        }

        return $success;
    }

    /**
     * Send via Mailgun HTTP API using curl.
     * Uses HTTPS port 443 — never blocked by GoDaddy shared hosting firewalls.
     */
    protected function sendViaMailgun(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        $domain   = \MAILGUN_DOMAIN;
        $apiKey   = \MAILGUN_API_KEY;
        $apiHost  = \MAILGUN_REGION === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
        $endpoint = "https://{$apiHost}/v3/{$domain}/messages";

        $fromEmail = \MAIL_FROM_ADDR;
        $fromName  = \MAIL_FROM_NAME;
        $from      = $fromName ? "{$fromName} <{$fromEmail}>" : $fromEmail;
        $to        = $toName   ? "{$toName} <{$toEmail}>"     : $toEmail;

        $postFields = [
            'from'               => $from,
            'to'                 => $to,
            'subject'            => $subject,
            'html'               => $htmlBody,
            'text'               => $textBody ?: strip_tags($htmlBody),
            'h:List-Unsubscribe' => "<mailto:{$fromEmail}?subject=unsubscribe>",
        ];

        error_log("[EmailService::sendViaMailgun] endpoint={$endpoint} to='{$toEmail}'");

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $endpoint,
            CURLOPT_HTTPHEADER     => ['Authorization: Basic ' . base64_encode('api:' . $apiKey)],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("[EmailService::sendViaMailgun] curl error: {$curlError}");
            return false;
        }

        $success = ($httpCode >= 200 && $httpCode < 300);

        if ($success) {
            error_log("[EmailService::sendViaMailgun] OK: to='{$toEmail}' subject='{$subject}' http={$httpCode}");
        } else {
            error_log("[EmailService::sendViaMailgun] FAILED: to='{$toEmail}' http={$httpCode} response={$response}");
            return false;
        }

        return $success;
    }
    
        /**
     * Send via SMTP2GO HTTP API using curl.
     * Uses HTTPS port 443 — never blocked by GoDaddy shared hosting firewalls.
     */
    protected function sendViaSmtp2Go(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
		if (($apiKey = \SMTP_API_KEY) === '') {
			error_log('[EmailService::sendViaSmtp2Go] SMTP_API_KEY is not set');
			return false;
		}
        $apiHost  = \SMTP_API_HOST;
        $endpoint = "https://{$apiHost}/v3/email/send";

        $fromEmail = \MAIL_FROM_ADDR;
        $fromName  = \MAIL_FROM_NAME;
        $from      = $fromName ? "{$fromName} <{$fromEmail}>" : $fromEmail;
        $to        = $toName   ? "{$toName} <{$toEmail}>"     : $toEmail;

        $postFields = array_filter([
            'to'                    => [$to],
            'sender'                => $from,
            'subject'               => $subject,
            'html_body'             => $htmlBody,
            'text_body'             => $textBody ?: strip_tags($htmlBody),
            'h:List-Unsubscribe'    => "<mailto:{$fromEmail}?subject=unsubscribe>",
            'schedule'              => date('Y-m-d H:i:s', strtotime('+60 seconds')),
            'fastaccept'            => true,
        ]);
        
        $json = json_encode($postFields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        error_log("[EmailService::sendViaSmtp2Go] endpoint={$endpoint} to='{$toEmail}'");
        
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Smtp2go-Api-Key: ' . $apiKey,   // key travels in the header, not the body
            ],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION     => CURL_SSLVERSION_TLSv1_2,
            ]);

        $response  = curl_exec($ch);
        $curlErrNo = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($curlError) {
            error_log("[EmailService::sendViaSmtp2Go] curl error: {$curlErrNo} : {$curlError}");
            return false;
        }

        $success = ($httpCode >= 200 && $httpCode < 300);

        if ($success) {
            error_log("[EmailService::sendViaSmtp2Go] OK: to='{$toEmail}' subject='{$subject}' http={$httpCode}");
        } else {
            error_log("[EmailService::sendViaSmtp2Go] FAILED: to='{$toEmail}' http={$httpCode} response={$response}");
			return false;
        }

        return $success;
    }

    /**
     * Send via PHPMailer over SMTP (fallback when Mailgun is not configured).
     */
    protected function sendWithPhpMailer(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        error_log("[EmailService::sendWithPhpMailer] To: ".$toName." [".$toEmail."], Subject: ".$subject.", textBody: ".$textBody);
        $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mailer->isSMTP();
            $mailer->Host       = \MAIL_HOST;
            $mailer->Port       = \MAIL_PORT;
            $mailer->CharSet    = 'UTF-8';
            $mailer->Timeout    = 15;
            // $mailer->SMTPDebug  = (\APP_ENV === 'production') ? 0 : 2;
            $mailer->SMTPDebug  = 3;
            $mailer->Debugoutput = function(string $msg, int $level): void {
                error_log("[PHPMailer SMTP] " . trim($msg));
            };

            if (\MAIL_SMTP_AUTH) {
                $mailer->SMTPAuth   = true;
                $mailer->Username   = \MAIL_USER;
                $mailer->Password   = \MAIL_PASS;
                $mailer->SMTPSecure = (\MAIL_PORT === 465)
                    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                    : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mailer->SMTPAuth    = false;
                $mailer->SMTPSecure  = '';
                $mailer->SMTPAutoTLS = false;
            }

            $mailer->setFrom(\MAIL_FROM_ADDR, \MAIL_FROM_NAME);
            $mailer->addAddress($toEmail, $toName);
            $mailer->addReplyTo(\MAIL_FROM_ADDR, \MAIL_FROM_NAME);
            $mailer->addCustomHeader('List-Unsubscribe',
                '<mailto:' . \MAIL_FROM_ADDR . '?subject=unsubscribe>');
            $mailer->isHTML(true);
            $mailer->Subject = $subject;
            $mailer->Body    = $htmlBody;
            $mailer->AltBody = $textBody ?: strip_tags($htmlBody);

            return $mailer->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log("[EmailService::sendWithPhpMailer] " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Last-resort fallback: PHP's built-in mail() function.
     */
    // protected function sendViaPhpMail(
    //     string $toEmail,
    //     string $toName,
    //     string $subject,
    //     string $htmlBody,
    //     string $textBody
    // ): bool {
    //     $fromName  = \MAIL_FROM_NAME;
    //     $fromEmail = \MAIL_FROM_ADDR;
    //     $boundary  = md5(uniqid((string) mt_rand(), true));
    //     $messageId = '<' . uniqid('sp', true) . '@' . \APP_DOMAIN . '>';
    //     $date      = date('r');

    //     $headers  = "MIME-Version: 1.0\r\n";
    //     $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
    //     $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
    //     $headers .= "Reply-To: {$fromEmail}\r\n";
    //     $headers .= "Message-ID: {$messageId}\r\n";
    //     $headers .= "Date: {$date}\r\n";
    //     $headers .= "List-Unsubscribe: <mailto:{$fromEmail}?subject=unsubscribe>\r\n";

    //     $body  = "--{$boundary}\r\n";
    //     $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    //     $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
    //     $body .= quoted_printable_encode($textBody) . "\r\n\r\n";
    //     $body .= "--{$boundary}\r\n";
    //     $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    //     $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
    //     $body .= quoted_printable_encode($htmlBody) . "\r\n\r\n";
    //     $body .= "--{$boundary}--";

    //     $to = $toName ? "{$toName} <{$toEmail}>" : $toEmail;
    //     error_log("[EmailService::sendViaPhpMail] to='{$to}' subject='{$subject}'");
    //     $result = mail($to, $subject, $body, $headers, "-f{$fromEmail}");
    //     error_log("[EmailService::sendViaPhpMail] result=" . ($result ? 'true' : 'false'));
    //     return $result;
    // }
    
    /**
     * Last-resort fallback: PHP's built-in mail() function.
     */
    protected function sendViaPhpMail(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        $fromName  = \MAIL_FROM_NAME;
        $fromEmail = \MAIL_FROM_ADDR;
        $boundary  = md5(uniqid((string) mt_rand(), true));
        $messageId = '<' . uniqid('sp', true) . '@' . \APP_DOMAIN . '>';
        $date      = date('r');

        // Correlation id so the pre/post lines for one send can be grepped together.
        $cid = bin2hex(random_bytes(4));
        $log = static function (string $level, string $msg, array $ctx = []) use ($cid): void {
            $out = '';
            foreach ($ctx as $k => $v) {
                if (is_bool($v))      { $v = $v ? 'true' : 'false'; }
                elseif ($v === null)  { $v = 'null'; }
                elseif (is_array($v)) { $v = json_encode($v, JSON_UNESCAPED_SLASHES); }
                $v = str_replace(["\r", "\n"], ['\r', '\n'], (string) $v);
                if (strlen($v) > 400) {
                    $v = substr($v, 0, 400) . '…[' . strlen($v) . 'B]';
                }
                $out .= ' ' . $k . '="' . str_replace('"', "'", $v) . '"';
            }
            error_log(sprintf('[EmailService::sendViaPhpMail][%s][%s] %s%s', $cid, $level, $msg, $out));
        };

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "Reply-To: {$fromEmail}\r\n";
        $headers .= "Message-ID: {$messageId}\r\n";
        $headers .= "Date: {$date}\r\n";
        $headers .= "List-Unsubscribe: <mailto:{$fromEmail}?subject=unsubscribe>\r\n";

        $body  = "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $body .= quoted_printable_encode($textBody) . "\r\n\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
        $body .= quoted_printable_encode($htmlBody) . "\r\n\r\n";
        $body .= "--{$boundary}--";

        $to = $toName ? "{$toName} <{$toEmail}>" : $toEmail;

        // Pre-flight validation: these are the silent killers of mail(), and each
        // one produces a false return with no warning at all.
        $problems = [];
        if (preg_match('/[\r\n]/', $to . $subject . $fromEmail . $fromName)) {
            $problems[] = 'crlf_in_envelope_or_subject';
        }
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL))   { $problems[] = 'invalid_to_addr'; }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { $problems[] = 'invalid_from_addr'; }
        if (trim($subject) === '')                          { $problems[] = 'empty_subject'; }
        if ($problems) {
            $log('ERROR', 'pre-flight validation failed', [
                'problems' => $problems,
                'to'       => $to,
                'from'     => $fromEmail,
                'subject'  => $subject,
            ]);
            return false;
        }

        $log('INFO', 'dispatching', [
            'to'            => $to,
            'to_domain'     => substr(strrchr($toEmail, '@') ?: '', 1),
            'from'          => "{$fromName} <{$fromEmail}>",
            'subject'       => $subject,
            'message_id'    => $messageId,
            'boundary'      => $boundary,
            'header_bytes'  => strlen($headers),
            'body_bytes'    => strlen($body),
            'html_bytes'    => strlen($htmlBody),
            'text_bytes'    => strlen($textBody),
            'sendmail_path' => ini_get('sendmail_path') ?: '(unset)',
            'smtp_host'     => ini_get('SMTP') ?: '(unset)',
            'smtp_port'     => ini_get('smtp_port') ?: '(unset)',
            'mail_func'     => function_exists('mail') ? 'available' : 'DISABLED',
        ]);

        // mail() reports the real cause (bad sendmail_path, MTA non-zero exit,
        // "Could not execute mail delivery program") as an E_WARNING, which is
        // usually discarded. Capture it for the duration of the call only.
        $warnings = [];
        set_error_handler(
            static function (int $no, string $str, string $file = '', int $line = 0) use (&$warnings): bool {
                $warnings[] = "[{$no}] {$str} ({$file}:{$line})";
                return true; // handled; we emit it ourselves below
            }
        );

        $startedAt = microtime(true);
        try {
            $result = mail($to, $subject, $body, $headers, '-f' . $fromEmail);
        } catch (\Throwable $e) {
            restore_error_handler();
            $log('ERROR', 'mail() threw', [
                'exception' => get_class($e),
                'message'   => $e->getMessage(),
                'at'        => $e->getFile() . ':' . $e->getLine(),
                'elapsed_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ]);
            return false;
        }
        $elapsedMs = round((microtime(true) - $startedAt) * 1000, 2);
        restore_error_handler();

        if ($result === false) {
            $last = error_get_last();
            $log('ERROR', 'mail() returned false', [
                'elapsed_ms'    => $elapsedMs,
                'warnings'      => $warnings ?: '(none captured)',
                'last_php_error' => $last['message'] ?? '(none)',
                'to'            => $to,
                'subject'       => $subject,
                'message_id'    => $messageId,
                'return_path'   => '-f' . $fromEmail,
                'sendmail_path' => ini_get('sendmail_path') ?: '(unset)',
                'headers'       => $headers,
                'open_basedir'  => ini_get('open_basedir') ?: '(unset)',
                'disabled_fns'  => ini_get('disable_functions') ?: '(none)',
            ]);
            return false;
        }

        // True only means the MTA accepted the message for delivery — it is not
        // proof of delivery. Warnings can still be present on a true return.
        $log('INFO', 'accepted by MTA', [
            'elapsed_ms' => $elapsedMs,
            'message_id' => $messageId,
            'to'         => $to,
            'warnings'   => $warnings ?: '(none)',
        ]);

        return $result;
    }

    // ── Layout wrapper ────────────────────────────────────────────────────────


    /**
     * Wrap rendered email body in the standard HTML email shell.
     * Dynamic values are injected via str_replace on a nowdoc template,
     * which avoids PHP mis-parsing CSS curly-braces as variable expressions.
     *
     * Templates may set $footerText before their ob_get_clean() to override
     * the default "you have an account here" footer line.
     *
     * @param array<string,mixed> $data
     */
    private function wrapInEmailLayout(string $content, array $data): string
    {
        $appName = htmlspecialchars(\APP_NAME, ENT_QUOTES, 'UTF-8');
        $appUrl  = htmlspecialchars(\APP_URL,  ENT_QUOTES, 'UTF-8');
        $year    = date('Y');

        $footerText = !empty($data['footerText'])
            ? $data['footerText']
            : 'You are receiving this email because you have an account at '
              . $appName . '.<br>'
              . 'To manage your email preferences, '
              . '<a href="' . $appUrl . '/profile">visit your profile</a>.';

        // Nowdoc — no variable interpolation, so CSS braces are safe.
        $template = <<<'EMAILHTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>[[APP_NAME]]</title>
    <style>
        body { font-family: Georgia, 'Times New Roman', serif; background:#f4f0e8; margin:0; padding:0; }
        .wrapper { max-width:600px; margin:40px auto; background:#fff; border:1px solid #c8b89a; border-radius:4px; overflow:hidden; }
        .header { background:#3d1f0a; color:#f4d58d; padding:24px 32px; text-align:center; }
        .header h1 { margin:0; font-size:22px; letter-spacing:1px; }
        .body { padding:32px; color:#2c1810; line-height:1.7; font-size:15px; }
        .body a { color:#8b3a0f; }
        .button { display:inline-block; background:#8b3a0f; color:#fff!important; padding:12px 28px; border-radius:3px; text-decoration:none; font-size:15px; margin:16px 0; }
        .footer { background:#f4f0e8; border-top:1px solid #c8b89a; padding:16px 32px; font-size:12px; color:#7a6a5a; text-align:center; }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="header">
            <h1>[[APP_NAME]]</h1>
        </div>
        <div class="body">
            [[CONTENT]]
        </div>
        <div class="footer">
            <p>&copy; [[YEAR]] [[APP_NAME]] &nbsp;|&nbsp; <a href="[[APP_URL]]">[[APP_URL]]</a></p>
            <p>[[FOOTER_TEXT]]</p>
        </div>
    </div>
</body>
</html>
EMAILHTML;

        return str_replace(
            ['[[APP_NAME]]', '[[APP_URL]]', '[[YEAR]]', '[[CONTENT]]', '[[FOOTER_TEXT]]'],
            [$appName,       $appUrl,       $year,      $content,      $footerText],
            $template
        );
    }
}
