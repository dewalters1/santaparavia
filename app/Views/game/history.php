<?php
/**
 * app/Views/game/history.php
 * Rendered inside layouts/main.php
 *
 * Variables:
 *   $game     array   Full game row
 *   $players  array   All game_players rows
 *   $history  array   Turn history rows (decoded JSON, newest first)
 */
use App\Helpers\ViewHelper;

// Build player name lookup: slot → display info
$playerMap = [];
foreach ($players as $p) {
    $playerMap[(int)$p['slot']] = $p;
}

// Group history by game year for display
$byYear = [];
foreach ($history as $turn) {
    $yr = (int)$turn['game_year'];
    $byYear[$yr][] = $turn;
}
krsort($byYear); // most recent year first
?>

<div class="game-history-header">
    <div>
        <h1 class="page-title"><?= h($game['name']) ?> — History</h1>
        <p class="page-subtitle">
            Year <?= (int)$game['current_year'] ?>
            &nbsp;·&nbsp;
            <?= ucfirst(h($game['status'])) ?>
            <?php if ($game['status'] === 'completed' && $game['winner_slot']): ?>
                <?php $w = $playerMap[(int)$game['winner_slot']] ?? null; ?>
                &nbsp;·&nbsp; 🏆 <?= $w ? h($w['title'] . ' ' . $w['player_name']) : '' ?>
            <?php endif; ?>
        </p>
    </div>
    <a href="/game/<?= (int)$game['id'] ?>" class="btn btn-outline btn-sm">← Back to Game</a>
</div>

<!-- ── Final standings ───────────────────────────────────────────────────── -->
<section class="game-section">
    <h2 class="section-title">Final Standings</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>Slot</th>
                <th>Ruler</th>
                <th>City-State</th>
                <th>Final Title</th>
                <th>Outcome</th>
                <th>Treasury</th>
                <th>Land</th>
                <th>Serfs</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($players as $p): ?>
                <?php
                $outcome = match($p['status']) {
                    'winner'    => ['label' => '🏆 Winner',   'class' => 'badge-success'],
                    'bankrupt'  => ['label' => 'Bankrupt',    'class' => 'badge-danger'],
                    'conquered' => ['label' => 'Conquered',   'class' => 'badge-danger'],
                    'dead'      => ['label' => 'Died',        'class' => 'badge-neutral'],
                    'active'    => ['label' => 'Active',      'class' => 'badge-info'],
                    default     => ['label' => ucfirst($p['status'] ?? '—'), 'class' => 'badge-neutral'],
                };
                ?>
                <tr class="<?= $p['status'] === 'winner' ? 'row-highlight' : '' ?>">
                    <td><?= (int)$p['slot'] ?><?= $p['is_computer'] ? ' <span class="badge badge-neutral badge-xs">AI</span>' : '' ?></td>
                    <td><?= h($p['title'] . ' ' . $p['player_name']) ?></td>
                    <td><?= h($p['city_state_name']) ?></td>
                    <td><?= h($p['title']) ?></td>
                    <td><span class="badge <?= $outcome['class'] ?>"><?= $outcome['label'] ?></span></td>
                    <td><?= ViewHelper::florins((int)$p['treasury']) ?></td>
                    <td><?= ViewHelper::number((int)$p['land']) ?> ha</td>
                    <td><?= ViewHelper::number((int)$p['serfs']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<!-- ── Turn Chronicle ────────────────────────────────────────────────────── -->
<section class="game-section">
    <h2 class="section-title">Turn Chronicle</h2>

    <?php if (empty($history)): ?>
        <p class="empty-state-msg">No turns have been played yet.</p>
    <?php else: ?>

        <?php foreach ($byYear as $year => $turns): ?>
            <details class="history-year" <?= $year === array_key_first($byYear) ? 'open' : '' ?>>
                <summary class="history-year-summary">
                    <span class="history-year-label">Year <?= $year ?></span>
                    <span class="history-year-count"><?= count($turns) ?> turn(s)</span>
                </summary>

                <div class="history-turns">
                    <?php foreach ($turns as $turn): ?>
                        <?php
                        $slot    = (int)$turn['player_slot'];
                        $pData   = $playerMap[$slot] ?? null;
                        $isAi    = !empty($turn['turn_data']['ai']);
                        $timedOut= !empty($turn['timed_out']);
                        $msgs    = $turn['outcomes']['messages'] ?? [];
                        ?>

                        <div class="history-turn <?= $timedOut ? 'history-turn--timeout' : '' ?>">
                            <div class="history-turn-header">
                                <span class="history-turn-player">
                                    <?php if ($pData): ?>
                                        <strong><?= h($pData['title'] . ' ' . $pData['player_name']) ?></strong>
                                        <span class="history-turn-city">(<?= h($pData['city_state_name']) ?>)</span>
                                    <?php else: ?>
                                        Slot <?= $slot ?>
                                    <?php endif; ?>
                                    <?php if ($isAi): ?>
                                        <span class="badge badge-neutral badge-xs">AI</span>
                                    <?php endif; ?>
                                    <?php if ($timedOut): ?>
                                        <span class="badge badge-danger badge-xs">Timed Out</span>
                                    <?php endif; ?>
                                </span>
                                <span class="history-turn-time">
                                    <?= ViewHelper::formatDate($turn['completed_at'] ?? $turn['started_at'], 'M j, Y H:i') ?>
                                </span>
                            </div>

                            <?php if (!$isAi && !$timedOut && !empty($turn['turn_data'])): ?>
                                <div class="history-turn-decisions">
                                    <?php $d = $turn['turn_data']; ?>
                                    <ul class="history-decisions-list">
                                        <?php if (!empty($d['buy_grain']) && (int)$d['buy_grain'] > 0): ?>
                                            <li>Bought <?= ViewHelper::number((int)$d['buy_grain']) ?> steres of grain</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['sell_grain']) && (int)$d['sell_grain'] > 0): ?>
                                            <li>Sold <?= ViewHelper::number((int)$d['sell_grain']) ?> steres of grain</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_land']) && (int)$d['buy_land'] > 0): ?>
                                            <li>Bought <?= ViewHelper::number((int)$d['buy_land']) ?> ha of land</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['sell_land']) && (int)$d['sell_land'] > 0): ?>
                                            <li>Sold <?= ViewHelper::number((int)$d['sell_land']) ?> ha of land</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_market'])): ?>
                                            <li>Built a Market</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_woolen_mill'])): ?>
                                            <li>Expanded Woolen Mill</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_palace'])): ?>
                                            <li>Extended Palace</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_cathedral'])): ?>
                                            <li>Extended Cathedral</li>
                                        <?php endif; ?>
                                        <?php if (!empty($d['buy_platoons']) && (int)$d['buy_platoons'] > 0): ?>
                                            <li>Equipped <?= (int)$d['buy_platoons'] ?> platoon(s) of soldiers</li>
                                        <?php endif; ?>
                                        <li>
                                            Tax rates: Customs <?= (int)($d['customs_tax'] ?? 0) ?>%,
                                            Sales <?= (int)($d['sales_tax'] ?? 0) ?>%,
                                            Income <?= (int)($d['income_tax'] ?? 0) ?>%,
                                            Justice: <?= h(\App\Services\GameEngineService::JUSTICE_LABELS[(int)($d['justice_level'] ?? 2)] ?? '—') ?>
                                        </li>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($msgs)): ?>
                                <ul class="history-messages-list">
                                    <?php foreach ($msgs as $msg): ?>
                                        <li class="history-msg"><?= h($msg) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div><!-- /.history-turn -->

                    <?php endforeach; ?>
                </div><!-- /.history-turns -->
            </details><!-- /.history-year -->
        <?php endforeach; ?>

    <?php endif; ?>
</section>
