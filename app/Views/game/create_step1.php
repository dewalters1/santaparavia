<?php
/**
 * app/Views/game/create_step1.php
 * Wizard step 1 – name the game and choose number of human players.
 */
use App\Helpers\ViewHelper;
?>

<div class="wizard-header">
    <h1 class="page-title">New Game</h1>
    <?php require BASE_PATH . '/app/Views/partials/wizard_steps.php'; ?>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <span class="alert-icon">✕</span>
        <ul class="alert-list">
            <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="/game/new" class="wizard-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
    <input type="hidden" name="step" value="1">

    <fieldset class="turn-fieldset">
        <legend class="turn-legend">Game Settings</legend>

        <div class="form-group">
            <label for="game_name" class="form-label">
                Game Name <span class="form-required">*</span>
            </label>
            <input
                type="text"
                id="game_name"
                name="game_name"
                class="form-input"
                required
                minlength="1"
                maxlength="100"
                value="<?= h($wizard['game_name'] ?? '') ?>"
                autofocus
            >
            <p class="form-hint">Visible to all players. Keep it memorable.</p>
        </div>

        <div class="form-group">
            <label for="num_humans" class="form-label">
                Number of Human Players <span class="form-required">*</span>
            </label>
            <select id="num_humans" name="num_humans" class="form-input">
                <?php
                $min = (int)($settings['min_human_players'] ?? 1);
                $max = GAME_MAX_PLAYERS;
                for ($i = $min; $i <= $max; $i++):
                    $selected = (int)($wizard['num_humans'] ?? 1) === $i ? 'selected' : '';
                ?>
                    <option value="<?= $i ?>" <?= $selected ?>><?= $i ?></option>
                <?php endfor; ?>
            </select>
            <p class="form-hint">
                Remaining slots (up to <?= GAME_MAX_PLAYERS ?> total) will be filled by AI players.
                Minimum: <?= $min ?>.
            </p>
        </div>
    </fieldset>

    <div class="wizard-actions">
        <a href="/dashboard" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary">Next: Add Players →</button>
    </div>
</form>
