<?php
/**
 * app/Views/game/create_step2.php
 * Wizard step 2 – add human players by username or email.
 */
use App\Helpers\ViewHelper;

$numHumans = (int)($wizard['num_humans'] ?? 1);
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
    <input type="hidden" name="step" value="2">

    <fieldset class="turn-fieldset">
        <legend class="turn-legend">Human Players</legend>

        <!-- Slot 1: always the creator (read-only) -->
        <div class="player-slot player-slot--creator">
            <div class="player-slot-number">Slot 1</div>
            <div class="player-slot-info">
                <strong><?= h($wizard['human_players'][0]['username'] ?? 'You') ?></strong>
                <span class="badge badge-info badge-xs">Game Creator</span>
            </div>
        </div>

        <!-- Slots 2…N: editable -->
        <?php for ($i = 2; $i <= $numHumans; $i++): ?>
            <div class="player-slot">
                <div class="player-slot-number">Slot <?= $i ?></div>
                <div class="form-group form-group-inline">
                    <label for="player_<?= $i ?>" class="form-label">Username or Email</label>
                    <input
                        type="text"
                        id="player_<?= $i ?>"
                        name="player_<?= $i ?>"
                        class="form-input player-search"
                        placeholder="Search by username or email…"
                        autocomplete="off"
                        maxlength="255"
                        value="<?= h($wizard['human_players'][$i - 1]['username'] ?? '') ?>"
                    >
                </div>
            </div>
        <?php endfor; ?>

        <?php if ($numHumans > 1): ?>
            <div class="auto-fill-row">
                <label class="form-check">
                    <input type="checkbox" name="auto_fill" value="1" class="form-check-input">
                    <span class="form-check-label">
                        Auto-fill empty slots from the opted-in player pool
                    </span>
                </label>
                <p class="form-hint">
                    Players who have enabled "Auto-add to games" in their profile
                    will be added to fill any empty slots above.
                </p>
            </div>
        <?php endif; ?>
    </fieldset>

    <div class="wizard-actions">
        <a href="/game/new?step=1" class="btn btn-outline">← Back</a>
        <button type="submit" class="btn btn-primary">Next: Configure Players →</button>
    </div>
</form>

<script>
// Lightweight username autocomplete
document.querySelectorAll('.player-search').forEach(function (input) {
    let timer;
    const list = document.createElement('ul');
    list.className = 'autocomplete-list';
    list.hidden = true;
    input.parentNode.style.position = 'relative';
    input.parentNode.appendChild(list);

    input.addEventListener('input', function () {
        clearTimeout(timer);
        const q = this.value.trim();
        if (q.length < 2) { list.hidden = true; return; }

        timer = setTimeout(async () => {
            try {
                const resp = await fetch('/api/users/search?q=' + encodeURIComponent(q), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!resp.ok) return;
                const users = (await resp.json()).users || [];
                list.innerHTML = '';
                if (!users.length) { list.hidden = true; return; }
                users.forEach(u => {
                    const li = document.createElement('li');
                    li.className = 'autocomplete-item';
                    li.textContent = u.username;
                    li.addEventListener('mousedown', () => {
                        input.value = u.username;
                        list.hidden = true;
                    });
                    list.appendChild(li);
                });
                list.hidden = false;
            } catch (e) { /* silently ignore */ }
        }, 300);
    });

    input.addEventListener('blur', () => setTimeout(() => list.hidden = true, 200));
});
</script>
