<?php
/**
 * app/Views/partials/alerts.php
 *
 * Renders flash messages (success, error, warning, info).
 * $flashMessages is injected by BaseController::render via SessionHelper::consumeAllFlash().
 */

$flashMessages = $flashMessages ?? \App\Helpers\SessionHelper::consumeAllFlash();

$icons = [
    'success' => '✓',
    'error'   => '✕',
    'warning' => '⚠',
    'info'    => 'ℹ',
];
?>

<?php foreach ($flashMessages as $type => $messages): ?>
    <?php foreach ((array) $messages as $message): ?>
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= h($type) ?>" role="alert">
                <span class="alert-icon"><?= $icons[$type] ?? '•' ?></span>
                <span class="alert-message"><?= h($message) ?></span>
                <button class="alert-close" aria-label="Dismiss" data-action="dismiss-alert">×</button>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endforeach; ?>

<?php
// Also render inline $errors array if passed to a view directly
if (!empty($errors)):
?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">✕</span>
        <ul class="alert-list">
            <?php foreach ((array)$errors as $err): ?>
                <li><?= h($err) ?></li>
            <?php endforeach; ?>
        </ul>
        <button class="alert-close" aria-label="Dismiss" data-action="dismiss-alert">×</button>
    </div>
<?php endif; ?>
