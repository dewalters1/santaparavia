<?php
/**
 * app/Views/game/create_step3.php
 * Wizard step 3 – each human player sets display name, sex, city-state.
 */
use App\Helpers\ViewHelper;

$humanPlayers = $wizard['human_players'] ?? [];
$usedStates   = [];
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

<p class="page-intro">
    Configure how each player will appear in the game.
    AI players will fill the remaining <?= GAME_MAX_PLAYERS - count($humanPlayers) ?> slot(s) automatically.
<?php if (count($humanPlayers) == 1) { ?>
    <br/>
    <b>*** NOTE:</b> Games with only one human player will not send turn notification emails.
<?php } ?>    
</p>

<form method="POST" action="/game/new" class="wizard-form" novalidate>
    <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>
    <input type="hidden" name="step" value="3">

    <?php foreach ($humanPlayers as $index => $hp): ?>
        <?php
        $slot          = $index + 1;
        $defaultState  = $cityStates[$index] ?? $cityStates[0];
        $usedStates[]  = $defaultState;
        ?>

        <fieldset class="turn-fieldset player-config-fieldset">
            <legend class="turn-legend">
                Slot <?= $slot ?>:
                <span class="player-config-username"><?= h($hp['username']) ?></span>
                <?php if (!empty($hp['is_creator'])): ?>
                    <span class="badge badge-info badge-xs">You</span>
                <?php endif; ?>
                <?php if (!empty($hp['auto_added'])): ?>
                    <span class="badge badge-neutral badge-xs">Auto-added</span>
                <?php endif; ?>
            </legend>

            <div class="form-row">
                <div class="form-group">
                    <label for="name_<?= $slot ?>" class="form-label">
                        Display Name <span class="form-required">*</span>
                    </label>
                    <input
                        type="text"
                        id="name_<?= $slot ?>"
                        name="name_<?= $slot ?>"
                        class="form-input"
                        required
                        minlength="1"
                        maxlength="100"
                        value="<?= h($hp['username']) ?>"
                    >
                    <p class="form-hint">The name shown in-game (your ruler's name).</p>
                </div>

                <div class="form-group">
                    <label class="form-label">Ruler Sex <span class="form-required">*</span></label>
                    <div class="radio-group">
                        <label class="form-radio">
                            <input type="radio" name="sex_<?= $slot ?>" value="male"
                                   <?= $index % 2 === 0 ? 'checked' : '' ?>>
                            <span>Male (Sir → King)</span>
                        </label>
                        <label class="form-radio">
                            <input type="radio" name="sex_<?= $slot ?>" value="female"
                                   <?= $index % 2 !== 0 ? 'checked' : '' ?>>
                            <span>Female (Lady → Queen)</span>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label for="city_state_<?= $slot ?>" class="form-label">
                        City-State <span class="form-required">*</span>
                    </label>
                    <select id="city_state_<?= $slot ?>" name="city_state_<?= $slot ?>"
                            class="form-input city-state-select">
                        <?php foreach ($cityStates as $stateName): ?>
                            <option value="<?= h($stateName) ?>"
                                <?= $stateName === $defaultState ? 'selected' : '' ?>>
                                <?= h($stateName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint">Each player must choose a different city-state.</p>
                </div>
            </div>
        </fieldset>
    <?php endforeach; ?>

    <div class="wizard-confirm">
        <h3 class="wizard-confirm-title">AI Players</h3>
        <p>
            <?= GAME_MAX_PLAYERS - count($humanPlayers) ?> slot(s) will be filled by AI opponents with Italian-themed names.
            <!-- They follow the original game AI decision rules (R028–R035). -->
        </p>
    </div>

    <div class="wizard-actions">
        <a href="/game/new?step=2" class="btn btn-outline">← Back</a>
        <button type="submit" class="btn btn-primary btn-lg">⚔ Create Game</button>
    </div>
</form>

<script>
// Prevent two human players from choosing the same city-state
(function () {
    const selects = Array.from(document.querySelectorAll('.city-state-select'));

    function updateOptions() {
        const chosen = selects.map(s => s.value);
        selects.forEach((sel, idx) => {
            Array.from(sel.options).forEach(opt => {
                const takenByOther = chosen.some((v, i) => i !== idx && v === opt.value);
                opt.disabled = takenByOther;
                opt.textContent = opt.value + (takenByOther ? ' (taken)' : '');
            });
        });
    }

    selects.forEach(s => s.addEventListener('change', updateOptions));
    updateOptions();
})();
</script>
