<?php
/**
 * app/Views/dashboard.php
 * Rendered inside layouts/main.php
 */
use App\Helpers\ViewHelper;
?>

<div class="page-header">
    <h1 class="page-title">Dashboard</h1>
    <a href="/game/new" class="btn btn-primary">+ New Game</a>
</div>

<!-- ── Quick Actions ────────────────────────────────────────────────────── -->
<section class="dashboard-section" aria-labelledby="actions-heading">
    <h2 class="section-title" id="actions-heading">Quick Actions</h2>
    <div class="action-grid">
        <a href="/game/new"    class="action-card"><span class="action-icon">⚔</span><span class="action-label">New Game</span></a>
        <a href="/friends"     class="action-card"><span class="action-icon">👥</span><span class="action-label">Friends</span></a>
        <a href="/profile"     class="action-card"><span class="action-icon">⚙</span><span class="action-label">Profile</span></a>
        <a href="/invitations" class="action-card"><span class="action-icon">✉</span><span class="action-label">Invite</span></a>
    </div>
</section>

<!-- ── Active Games ─────────────────────────────────────────────────────── -->
<section class="dashboard-section" aria-labelledby="active-heading">
    <h2 class="section-title" id="active-heading">
        Active Games
        <?php if (!empty($activeGames)): ?>
            <span class="badge badge-neutral"><?= count($activeGames) ?></span>
        <?php endif; ?>
    </h2>

    <?php if (empty($activeGames)): ?>
        <div class="empty-state">
            <p class="empty-state-msg">You are not in any active games yet.</p>
            <a href="/game/new" class="btn btn-secondary">Start a Game</a>
        </div>
    <?php else: ?>
        <div class="game-card-grid">
        <?php foreach ($activeGames as $g):
            $isMyTurn = (int)$g['current_player_slot'] === (int)$g['slot'] && $g['status'] === 'active';
            $deadline = $g['turn_deadline'] ?? null;
            $urgent   = $deadline && (strtotime($deadline) - time()) < 86400;
        ?>
            <article class="game-card <?= $isMyTurn ? 'game-card-my-turn' : '' ?>">
                <header class="game-card-header">
                    <div class="game-card-name-row">
                        <h3 class="game-card-name">
                            <a href="/game/<?= (int)$g['id'] ?>"><?= h($g['name']) ?></a>
                        </h3>
                        <?php if ($isMyTurn): ?>
                            <span class="badge badge-warning pulse">Your Turn!</span>
                        <?php elseif ($g['status'] === 'pending'): ?>
                            <span class="badge badge-neutral">Pending</span>
                        <?php endif; ?>
                    </div>
                    <p class="game-card-meta">
                        <?= h($g['city_state_name']) ?> &middot;
                        <?= h($g['player_name']) ?> &middot;
                        <em><?= h($g['title']) ?></em>
                    </p>
                </header>

                <div class="game-card-stats">
                    <div class="stat">
                        <span class="stat-label">Year</span>
                        <span class="stat-value"><?= (int)$g['current_year'] ?></span>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Players</span>
                        <span class="stat-value"><?= (int)$g['human_count'] ?>H
                            <?= $g['ai_count'] > 0 ? '+ '.(int)$g['ai_count'].'AI' : '' ?>
                        </span>
                    </div>
                </div>

                <?php if ($deadline && $isMyTurn): ?>
                    <div class="game-card-deadline <?= $urgent ? 'deadline-urgent' : '' ?>">
                        Deadline: <span data-deadline="<?= h($deadline) ?>"><?= ViewHelper::timeAgo($deadline) ?></span>
                    </div>
                <?php endif; ?>

                <footer class="game-card-footer">
                    <a href="/game/<?= (int)$g['id'] ?>"
                       class="btn <?= $isMyTurn ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                        <?= $isMyTurn ? 'Take Turn' : 'View Game' ?>
                    </a>
                    <a href="/game/<?= (int)$g['id'] ?>/history" class="btn btn-ghost btn-sm">History</a>
                </footer>
            </article>
        <?php endforeach; ?>
        </div>

        <?php if (count($activeGames) >= (int)$settings['max_active_games_per_player']): ?>
            <p class="dashboard-limit-notice">
                You have reached the maximum of <?= (int)$settings['max_active_games_per_player'] ?> active games.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- ── Completed Games ──────────────────────────────────────────────────── -->
<?php if (!empty($completedGames)): ?>
<section class="dashboard-section" aria-labelledby="completed-heading">
    <h2 class="section-title" id="completed-heading">Recent Completed Games</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>Game</th><th>City-State</th><th>Final Title</th><th>Ended</th><th>Result</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($completedGames as $g):
            $statusMap = [
                'winner'    => ['🏆 Winner',    'badge-success'],
                'bankrupt'  => ['💸 Bankrupt',  'badge-error'],
                'dead'      => ['💀 Dead',      'badge-neutral'],
                'conquered' => ['⚔ Conquered', 'badge-error'],
            ];
            [$lbl, $cls] = $statusMap[$g['player_status'] ?? ''] ?? [ucfirst($g['player_status'] ?? ''), 'badge-neutral'];
        ?>
            <tr>
                <td><a href="/game/<?= (int)$g['id'] ?>/history"><?= h($g['name']) ?></a></td>
                <td><?= h($g['city_state_name'] ?? '–') ?></td>
                <td><?= h($g['final_title'] ?? '–') ?></td>
                <td><?= ViewHelper::formatDate($g['ended_at'] ?? null, 'M j, Y') ?></td>
                <td><span class="badge <?= $cls ?>"><?= $lbl ?></span></td>
                <td><a href="/game/<?= (int)$g['id'] ?>/history" class="btn btn-ghost btn-xs">History</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

