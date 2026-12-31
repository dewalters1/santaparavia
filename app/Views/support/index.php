<?php
/**
 * app/Views/support/index.php
 * Variables: $user (array|null), $prefill (array)
 */
use App\Helpers\ViewHelper;
?>

<h1 class="page-title">Contact Support</h1>
<p class="page-subtitle">
    Having trouble? We're here to help. Fill in the form below and we'll reply
    to your email address as soon as possible.
</p>

<div class="support-layout">

    <div class="support-form-wrap">
        <div class="folio-card">

            <form method="POST" action="/support/submit" class="support-form"
                  enctype="multipart/form-data">
                <?= \App\Middleware\CsrfMiddleware::field() ?>

                <?php if (!$user): ?>
                    <!-- Guest: ask for name + email -->
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="sup-name">
                                Your Name <span class="form-required">*</span>
                            </label>
                            <input type="text" id="sup-name" name="name"
                                   class="form-input"
                                   value="<?= h($prefill['name']) ?>"
                                   placeholder="How shall we address you?"
                                   required maxlength="120">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="sup-email">
                                Your Email <span class="form-required">*</span>
                            </label>
                            <input type="email" id="sup-email" name="email"
                                   class="form-input"
                                   value="<?= h($prefill['email']) ?>"
                                   placeholder="We'll reply here"
                                   required maxlength="254">
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Logged-in: pre-fill silently -->
                    <input type="hidden" name="name"  value="<?= h($user['username']) ?>">
                    <input type="hidden" name="email" value="<?= h($user['email']) ?>">
                    <p class="support-autofill-note">
                        ✦ Sending as <strong><?= h($user['username']) ?></strong>
                        &nbsp;·&nbsp;
                        Reply to <strong><?= h($user['email']) ?></strong>
                    </p>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label" for="sup-category">Category</label>
                    <select id="sup-category" name="category" class="form-input">
                        <option value="General"        <?= ($prefill['subject'] === '') ? 'selected' : '' ?>>General Question</option>
                        <option value="Bug Report">Bug Report</option>
                        <option value="Account Issue">Account Issue</option>
                        <option value="Game Rules">Game Rules</option>
                        <option value="Feature Request">Feature Request</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="sup-subject">
                        Subject <span class="form-required">*</span>
                    </label>
                    <input type="text" id="sup-subject" name="subject"
                           class="form-input"
                           value="<?= h($prefill['subject']) ?>"
                           placeholder="Brief summary of your issue"
                           required maxlength="200">
                </div>

                <div class="form-group">
                    <label class="form-label" for="sup-message">
                        Message <span class="form-required">*</span>
                    </label>
                    <textarea id="sup-message" name="message"
                              class="form-input support-textarea"
                              placeholder="Describe your issue in as much detail as you can…"
                              required minlength="10" maxlength="4000"
                              rows="8"></textarea>
                    <span class="form-hint support-char-count">
                        <span id="sup-char-remaining">4000</span> characters remaining
                    </span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="sup-screenshot">
                        Screenshot <span class="form-hint">(optional — PNG, JPG, GIF or WEBP, max 5 MB)</span>
                    </label>
                    <input type="file" id="sup-screenshot" name="screenshot"
                           class="form-input support-file-input"
                           accept="image/png,image/jpeg,image/gif,image/webp">
                    <span class="form-hint" id="sup-file-name">No file chosen</span>
                </div>

                <?php if (!empty(TURNSTILE_SITE_KEY)): ?>
                <div class="form-group">
                    <div class="cf-turnstile" data-sitekey="<?= h(TURNSTILE_SITE_KEY) ?>" data-theme="light"></div>
                </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        ✉ Send Message
                    </button>
                    <a href="/dashboard" class="btn btn-outline">Cancel</a>
                </div>

            </form>
        </div>
    </div>

    <aside class="support-sidebar">

        <div class="support-info-card">
            <h3>✦ Before You Write</h3>
            <p>
                Check the <a href="/how-to-play">How to Play</a> page — many
                common questions about game rules and mechanics are answered there.
            </p>
        </div>

        <div class="support-info-card">
            <h3>⚔ Reporting a Bug</h3>
            <p>
                Please include the game name or ID, the year you were in,
                and what you were trying to do when the problem occurred.
                Screenshots are very helpful.
            </p>
        </div>

        <div class="support-info-card">
            <h3>⏳ Response Time</h3>
            <p>
                We aim to respond within 24–48 hours.
                You can also email us directly at
                <a href="mailto:support@santaparavia.online">support@santaparavia.online</a>.
            </p>
        </div>

    </aside>

</div>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
(function () {
    var textarea  = document.getElementById('sup-message');
    var remaining = document.getElementById('sup-char-remaining');
    if (textarea && remaining) {
        textarea.addEventListener('input', function () {
            var left = 4000 - this.value.length;
            remaining.textContent = left;
            remaining.style.color = left < 100 ? '#9b2335' : '';
        });
    }

    // Show selected filename next to file input
    var fileInput = document.getElementById('sup-screenshot');
    var fileName  = document.getElementById('sup-file-name');
    if (fileInput && fileName) {
        fileInput.addEventListener('change', function () {
            fileName.textContent = this.files.length ? this.files[0].name : 'No file chosen';
        });
    }
})();
</script>

<?php if (!empty(TURNSTILE_SITE_KEY)): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer
    <?= defined('CSP_NONCE') ? 'nonce="'.CSP_NONCE.'"' : '' ?>></script>
<?php endif; ?>

<!-- ── Known Issues ──────────────────────────────────────────────────────── -->
<?php if (!empty($knownIssues)): ?>
<section class="known-issues-section">
    <h2 class="section-title">Known Issues</h2>
    <p class="page-intro" style="margin-bottom:var(--sp-lg)">
        The following issues are currently known. Check here before submitting
        a support request — your problem may already be tracked.
    </p>
    <div class="known-issues-list">
        <?php foreach ($knownIssues as $issue): ?>
            <div class="known-issue-card known-issue--<?= h($issue['severity']) ?> known-issue-status--<?= h($issue['status']) ?>">
                <div class="known-issue-header">
                    <span class="known-issue-title"><?= h($issue['title']) ?></span>
                    <div class="known-issue-badges">
                        <span class="badge known-issue-severity-badge known-issue-severity--<?= h($issue['severity']) ?>">
                            <?= h(ucfirst($issue['severity'])) ?>
                        </span>
                        <span class="badge known-issue-status-badge known-issue-status--<?= h($issue['status']) ?>">
                            <?= h(ucfirst($issue['status'])) ?>
                        </span>
                    </div>
                </div>
                <?php if (!empty($issue['description'])): ?>
                    <p class="known-issue-desc"><?= nl2br(h($issue['description'])) ?></p>
                <?php endif; ?>
                <div class="known-issue-meta">
                    Reported <?= ViewHelper::timeAgo($issue['created_at']) ?>
                    <?php if ($issue['status'] === 'investigating'): ?>
                        &nbsp;·&nbsp; <em>We are actively investigating this.</em>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
