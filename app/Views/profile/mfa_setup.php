<?php
/**
 * app/Views/profile/mfa_setup.php
 * QR code rendered client-side via qrcode.js — bypasses PHP QR generation entirely.
 */
?>

<h1 class="page-title">Enable Two-Factor Authentication</h1>

<?php if (!empty($error)): ?>
    <div class="alert alert-error">
        <span class="alert-icon">✕</span>
        <span class="alert-message"><?= h($error) ?></span>
    </div>
<?php endif; ?>

<div class="mfa-setup-layout">

    <div class="mfa-setup-step">
        <div class="mfa-step-number">1</div>
        <div class="mfa-step-body">
            <h2 class="mfa-step-title">Scan with your authenticator app</h2>
            <p>Use <strong>Google Authenticator</strong>, <strong>Authy</strong>, or any TOTP-compatible app.</p>

            <div class="mfa-qr-wrapper">
                <div id="mfa-qr-canvas"></div>
            </div>

            <details class="mfa-manual-entry">
                <summary>Can't scan? Enter the key manually</summary>
                <div class="mfa-manual-key">
                    <code id="mfa-secret"><?= h(implode(' ', str_split(str_replace('=', '', $secret), 4))) ?></code>
                    <button type="button" class="btn-copy btn-link"
                            data-clipboard-target="#mfa-secret">Copy</button>
                </div>
                <p class="form-hint">Time-based (TOTP) &middot; SHA1 &middot; 6 digits &middot; 30-second period</p>
            </details>
        </div>
    </div>

    <div class="mfa-setup-step">
        <div class="mfa-step-number">2</div>
        <div class="mfa-step-body">
            <h2 class="mfa-step-title">Enter the 6-digit code to confirm</h2>
            <p>This verifies your authenticator is correctly configured.</p>

            <form method="POST" action="/profile/mfa/setup/verify" class="mfa-verify-form" novalidate>
                <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
                <div class="form-group">
                    <label for="code" class="form-label">Verification Code</label>
                    <input type="text" id="code" name="code"
                           class="form-input form-input-otp"
                           inputmode="numeric" pattern="\d{6}" maxlength="6"
                           autocomplete="one-time-code" placeholder="000000"
                           required autofocus>
                </div>
                <div class="form-actions">
                    <a href="/profile" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">Verify &amp; Enable MFA</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"
        integrity="sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA=="
        crossorigin="anonymous" referrerpolicy="no-referrer"<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>></script>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
(function () {
    var uri = <?= json_encode($otpauthUri ?? '') ?>;
    var el  = document.getElementById('mfa-qr-canvas');
    if (el && typeof QRCode !== 'undefined' && uri) {
        new QRCode(el, {
            text:         uri,
            width:        256,
            height:       256,
            colorDark:    '#000000',
            colorLight:   '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    }
    document.querySelector('.btn-copy')?.addEventListener('click', function () {
        var t = document.querySelector(this.dataset.clipboardTarget);
        if (t) {
            navigator.clipboard.writeText(t.textContent.replace(/\s/g, '')).then(function () {
                this.textContent = 'Copied!';
                setTimeout(function () { this.textContent = 'Copy'; }.bind(this), 2000);
            }.bind(this));
        }
    });
}());
</script>
