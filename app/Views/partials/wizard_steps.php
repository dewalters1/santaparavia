<?php
/**
 * app/Views/partials/wizard_steps.php
 * Progress indicator for the 3-step game creation wizard.
 * Reads current step from URL query string.
 */
$currentStep = max(1, min(3, (int)($_GET['step'] ?? 1)));
$steps = [1 => 'Settings', 2 => 'Players', 3 => 'Configure'];
?>
<ol class="wizard-steps" aria-label="Game creation steps">
    <?php foreach ($steps as $n => $label): ?>
        <li class="wizard-step <?= $n < $currentStep ? 'wizard-step--done' : ($n === $currentStep ? 'wizard-step--active' : '') ?>">
            <span class="wizard-step-num"><?= $n < $currentStep ? '✓' : $n ?></span>
            <span class="wizard-step-label"><?= h($label) ?></span>
        </li>
    <?php endforeach; ?>
</ol>
