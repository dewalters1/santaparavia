<?php
/**
 * app/Views/profile/mfa_backup_codes.php
 * One-time display of newly generated backup codes.
 */
?>

<h1 class="page-title">Your Backup Codes</h1>

<div class="alert alert-warning">
    <span class="alert-icon">⚠</span>
    <span class="alert-message">
        <strong>Save these codes now.</strong> They will not be shown again.
        Each code can only be used once.
    </span>
</div>

<div class="backup-codes-card">
    <h2 class="backup-codes-title">One-Time Backup Codes</h2>
    <p class="backup-codes-intro">
        Use a backup code to sign in if you lose access to your authenticator app.
        Store these somewhere safe &mdash; a password manager, printed and secured, etc.
    </p>

    <ul class="backup-codes-list" id="backup-codes-list">
        <?php foreach ($codes as $code): ?>
            <li class="backup-code"><code><?= h($code) ?></code></li>
        <?php endforeach; ?>
    </ul>

    <div class="backup-codes-actions">
        <button type="button" class="btn btn-outline btn-sm" id="btn-copy-codes">
            Copy All Codes
        </button>
        <button type="button" class="btn btn-outline btn-sm" id="btn-print-codes">
            Print
        </button>
    </div>
</div>

<div class="backup-codes-confirm">
    <p>Once you have saved your backup codes, continue to your profile.</p>
    <a href="/profile" class="btn btn-primary">I've Saved My Codes &rarr; Go to Profile</a>
</div>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
document.addEventListener('DOMContentLoaded', function () {

    // ── Copy All Codes ─────────────────────────────────────────────────────
    var copyBtn = document.getElementById('btn-copy-codes');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var items = document.querySelectorAll('#backup-codes-list .backup-code code');
            var text  = Array.prototype.map.call(items, function (el) {
                return el.textContent.trim();
            }).join('\n');

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    copyBtn.textContent = 'Copied!';
                    setTimeout(function () { copyBtn.textContent = 'Copy All Codes'; }, 2000);
                }).catch(function () {
                    fallbackCopy(text);
                });
            } else {
                fallbackCopy(text);
            }
        });
    }

    // ── Print ──────────────────────────────────────────────────────────────
    var printBtn = document.getElementById('btn-print-codes');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }

    // ── Fallback copy (textarea trick) ────────────────────────────────────
    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity  = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try {
            document.execCommand('copy');
            copyBtn.textContent = 'Copied!';
            setTimeout(function () { copyBtn.textContent = 'Copy All Codes'; }, 2000);
        } catch (e) {
            copyBtn.textContent = 'Copy failed — select manually';
        }
        document.body.removeChild(ta);
    }

});
</script>
