<?php
/**
 * app/Views/admin/settings.php
 */
?>
<h1 class="page-title">Game Settings</h1>

<div class="admin-card admin-card-narrow">
    <form method="POST" action="/admin/settings" class="admin-form" novalidate>
        <?php require BASE_PATH . '/app/Views/partials/csrf.php'; ?>

        <div class="form-group">
            <label for="max_active" class="form-label">Max Active Games Per Player</label>
            <input type="number" id="max_active" name="max_active_games_per_player"
                   class="form-input form-input-sm" min="1" max="20"
                   value="<?= (int)$settings['max_active_games_per_player'] ?>">
            <p class="form-hint">Players cannot create or join more than this many active games simultaneously.</p>
        </div>

        <div class="form-group">
            <label for="turn_start_timeout" class="form-label">Days Before Turn Start Timeout</label>
            <input type="number" id="turn_start_timeout" name="days_before_turn_start_timeout"
                   class="form-input form-input-sm" min="1" max="30"
                   value="<?= (int)$settings['days_before_turn_start_timeout'] ?>">
            <p class="form-hint">Days a player has to begin their turn before being eliminated.</p>
        </div>

        <div class="form-group">
            <label for="turn_complete_timeout" class="form-label">Days to Complete Turn Timeout</label>
            <input type="number" id="turn_complete_timeout" name="days_to_complete_turn_timeout"
                   class="form-input form-input-sm" min="1" max="14"
                   value="<?= (int)$settings['days_to_complete_turn_timeout'] ?>">
            <p class="form-hint">Days to complete a started turn. (Currently enforced as a single deadline.)</p>
        </div>

        <div class="form-group">
            <label for="min_humans" class="form-label">Minimum Human Players Per Game</label>
            <input type="number" id="min_humans" name="min_human_players"
                   class="form-input form-input-sm" min="1" max="<?= GAME_MAX_PLAYERS ?>"
                   value="<?= (int)$settings['min_human_players'] ?>">
            <p class="form-hint">Minimum number of human players required when creating a new game.</p>
        </div>

        <hr class="form-divider">
        <h2 class="form-section-title">Early-Leave Penalty</h2>
        <p class="form-hint" style="margin-bottom:1rem">Controls penalties for players who leave multiplayer games before completion. Solo vs. AI games are never penalised.</p>

        <div class="form-group">
            <label for="abandon_warn" class="form-label">Warning Threshold (abandons)</label>
            <input type="number" id="abandon_warn" name="abandon_warn_threshold"
                   class="form-input form-input-sm" min="1" max="10"
                   value="<?= (int)($settings['abandon_warn_threshold'] ?? 2) ?>">
            <p class="form-hint">Show a warning to the player once their early-leave count reaches this number.</p>
        </div>

        <div class="form-group">
            <label for="abandon_penalty" class="form-label">Penalty Threshold (abandons)</label>
            <input type="number" id="abandon_penalty" name="abandon_penalty_threshold"
                   class="form-input form-input-sm" min="1" max="10"
                   value="<?= (int)($settings['abandon_penalty_threshold'] ?? 3) ?>">
            <p class="form-hint">Apply a penalty once the player's early-leave count reaches this number.</p>
        </div>

        <div class="form-group">
            <label for="abandon_days" class="form-label">Penalty Duration (days)</label>
            <input type="number" id="abandon_days" name="abandon_penalty_days"
                   class="form-input form-input-sm" min="1" max="365"
                   value="<?= (int)($settings['abandon_penalty_days'] ?? 30) ?>">
            <p class="form-hint">How long the penalty remains active.</p>
        </div>

        <div class="form-group">
            <label for="abandon_max_active" class="form-label">Penalty: Max Active Games</label>
            <input type="number" id="abandon_max_active" name="abandon_penalty_max_active"
                   class="form-input form-input-sm" min="0" max="20"
                   value="<?= (int)($settings['abandon_penalty_max_active'] ?? 2) ?>">
            <p class="form-hint">Penalised players may not be in more than this many active games simultaneously.</p>
        </div>

        <div class="form-group">
            <label for="abandon_max_create" class="form-label">Penalty: Max Games Created</label>
            <input type="number" id="abandon_max_create" name="abandon_penalty_max_create"
                   class="form-input form-input-sm" min="0" max="20"
                   value="<?= (int)($settings['abandon_penalty_max_create'] ?? 1) ?>">
            <p class="form-hint">Penalised players may not create more than this many active games.</p>
        </div>

        <hr class="form-divider">
        <h2 class="form-section-title">Notifications</h2>

        <div class="form-group">
            <label class="form-label form-label-checkbox">
                <input type="checkbox"
                       name="notify_admin_on_register"
                       value="1"
                       <?= !empty($settings['notify_admin_on_register']) ? 'checked' : '' ?>>
                Email admins when a new player registers
            </label>
            <p class="form-hint">
                When enabled, all active admin accounts with verified email addresses will
                receive a notification each time a new player completes registration.
            </p>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>
    </form>
</div>
