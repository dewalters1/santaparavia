<?php
/**
 * app/Views/game/show.php  — Multi-phase turn flow
 * Phases: Harvest → Births/Deaths → Tax → Map → Public Works
 * Injected: $game, $players, $currentPlayer, $isMyTurn,
 *           $grainPrice, $landPrice, $taxPreview, $justiceLevels
 */
use App\Helpers\ViewHelper;
$cp  = $currentPlayer;
$gid = (int)$game['id'];
$yr  = (int)$game['current_year'];

// ── City-state → coat-of-arms filename mapping ─────────────────────────────
$blazonMap = [
    'santa paravia' => 'blazon_santaparavia.webp',
    'fiumaccio'     => 'blazon_fiumaccio.webp',
    'torricello'    => 'blazon_torricella.webp',
    'molinetto'     => 'blazon_molinetto.webp',
    'fontanile'     => 'blazon_fontanile.webp',
    'romagna'       => 'blazon_romagna.webp',
];
$imgBase = '/img/game/';

function blazonImg(string $cityName, array $map, string $base, int $h = 40, string $cls = ''): string {
    $key  = strtolower(trim($cityName));
    $file = $map[$key] ?? null;
    if (!$file) { return ''; }
    $src  = htmlspecialchars($base . $file, ENT_QUOTES);
    $alt  = htmlspecialchars($cityName . ' coat of arms', ENT_QUOTES);
    $c    = $cls ? ' class="' . htmlspecialchars($cls, ENT_QUOTES) . '"' : '';
    return "<img src=\"{$src}\" alt=\"{$alt}\" height=\"{$h}\"{$c} style=\"image-rendering:pixelated\">";
}
?>
<?php
// Can this player leave? Only active participants in active/pending games.
$canLeave = $cp && $cp['status'] === 'active'
         && in_array($game['status'], ['active', 'pending'], true);
// Count OTHER active humans to show the correct warning
$otherActiveHumans = array_filter(
    $players,
    fn($p) => !$p['is_computer'] && $p['status'] === 'active' 
              && (int)$p['slot'] !== ($cp ? (int)$cp['slot'] : -1)
);
$isSoloVsAiLeave = count($otherActiveHumans) === 0;
?>
<!-- Global CSRF meta — available to all JS on this page regardless of turn state -->
<meta name="csrf-token" content="<?= h(\App\Middleware\CsrfMiddleware::token()) ?>">
<!-- PAGE HEADER -->
<div class="page-header">
    <div>
        <h1 class="page-title"><?= h($game['name']) ?></h1>
        <p class="page-subtitle">Year <?= $yr ?> &middot; <?= $game['status'] === 'active' ? 'In Progress' : ucfirst(h($game['status'])) ?></p>
    </div>
    <div class="page-header-actions">
        <a href="/game/<?= $gid ?>/history" class="btn btn-ghost btn-sm">Turn History</a>
        <?php if ($canLeave): ?>
        <button class="btn btn-ghost btn-sm btn-danger-ghost" id="btn-leave-game"
                data-game-id="<?= $gid ?>"
                data-solo="<?= $isSoloVsAiLeave ? '1' : '0' ?>"
                data-abandon-count="<?= (int)($abandonCount ?? 0) ?>"
                data-warn-threshold="<?= (int)($abandonWarnThreshold ?? 2) ?>"
                data-penalty-threshold="<?= (int)($abandonPenaltyThreshold ?? 3) ?>">
            &#x1F6AA; Leave Game
        </button>
        <?php endif; ?>
        <a href="/dashboard" class="btn btn-ghost btn-sm">&#8592; Dashboard</a>
    </div>
</div>

<!-- STANDINGS -->
<section class="game-section">
    <h2 class="section-title">City-State Standings</h2>
    <div class="table-scroll">
    <table class="data-table standings-table">
        <thead><tr>
            <th>City-State</th><th>Ruler</th><th>Title</th>
            <th class="num">Treasury</th><th class="num">Land</th>
            <th class="num">Serfs</th><th class="num">Soldiers</th><th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($players as $p):
            $isCurrent = $cp && (int)$p['slot'] === (int)$cp['slot'];
            $isTurn    = (int)$game['current_player_slot'] === (int)$p['slot'] && $game['status'] === 'active';
            $alive     = $p['status'] === 'active';
            $stMap = ['active'=>['Active','badge-success'],'winner'=>['Winner','badge-success'],'bankrupt'=>['Bankrupt','badge-error'],'dead'=>['Dead','badge-neutral'],'conquered'=>['Conquered','badge-error'],'left'=>['Left','badge-neutral']];
            [$stLabel,$stClass] = $stMap[$p['status']] ?? [ucfirst(h($p['status'])),'badge-neutral'];
        ?>
            <tr class="<?= $isCurrent?'row-highlight':'' ?> <?= !$alive?'row-eliminated':'' ?>">
                <td class="city-name-cell"><?php if($isTurn&&$alive):?><span class="turn-indicator">&#9654;</span><?php endif;?><?= blazonImg((string)$p['city_state_name'], $blazonMap, $imgBase, 32, 'blazon-sm') ?><?= h($p['city_state_name']) ?><?php if($isCurrent):?><span class="badge badge-info badge-xs">You</span><?php endif;?></td>
                <td><?= h($p['player_name']) ?><?= $p['is_computer']?' &#129302;':'' ?></td>
                <td><?= h($p['title']) ?></td>
                <?php if($alive):?>
                    <td class="num"><?= ViewHelper::florins((int)$p['treasury']) ?></td>
                    <td class="num"><?= ViewHelper::number((int)$p['land']) ?></td>
                    <td class="num"><?= ViewHelper::number((int)$p['serfs']) ?></td>
                    <td class="num"><?= ViewHelper::number((int)$p['soldiers']) ?></td>
                <?php else:?><td class="num muted" colspan="4">&#8212;</td><?php endif;?>
                <td><span class="badge <?= $stClass ?>"><?= $stLabel ?></span></td>
            </tr>
        <?php endforeach;?>
        </tbody>
    </table>
    </div>
</section>

<?php if(!$isMyTurn || !$cp || $cp['status']!=='active'): ?>
<!-- NOT YOUR TURN -->
<?php if(in_array($game['status'],['completed','abandoned'])):
    $winnerSlot=$game['winner_slot']??null; $winner=null;
    if($winnerSlot){foreach($players as $p){if((int)$p['slot']===(int)$winnerSlot){$winner=$p;break;}}}
?>
<div class="game-over-banner <?= $winner?'game-over-winner':'game-over-abandoned' ?>">
    <?php if($winner):?><p class="game-over-title">&#127942; Game Over &mdash; <?= h($winner['title']) ?> <?= h($winner['player_name']) ?> of <?= h($winner['city_state_name']) ?> has won!</p>
    <?php else:?><p class="game-over-title">Game ended with no winner.</p><?php endif;?>
    <a href="/game/<?= $gid ?>/history" class="btn btn-ghost btn-sm">View Full History</a>
</div>
<?php endif; ?>

<?php else: /* IT IS THIS PLAYER'S TURN */?>

<input type="hidden" id="csrf-token" value="<?= h(\App\Middleware\CsrfMiddleware::token()) ?>">
<input type="hidden" id="game-id"   value="<?= $gid ?>">

<!-- PHASE PROGRESS BAR -->
<div class="phase-progress">
    <div class="phase-step active" id="step-harvest"><span class="phase-step-icon">&#127806;</span><span class="phase-step-label">Harvest</span></div>
    <div class="phase-step" id="step-tax"><span class="phase-step-icon">&#9878;&#65039;</span><span class="phase-step-label">Taxes</span></div>
    <div class="phase-step" id="step-map"><span class="phase-step-icon">&#128506;&#65039;</span><span class="phase-step-label">Map</span></div>
    <div class="phase-step" id="step-works"><span class="phase-step-icon">&#127959;&#65039;</span><span class="phase-step-label">Public Works</span></div>
</div>

<!-- PHASE 1: HARVEST -->
<section class="phase-panel active" id="phase-harvest">
    <div class="phase-header phase-header-flex">
        <?= blazonImg((string)$cp['city_state_name'], $blazonMap, $imgBase, 56, 'blazon-phase') ?>
        <div>
            <h2 class="phase-title">Harvest Phase &mdash; Year <?= $yr ?></h2>
            <p class="phase-subtitle"><?= h($cp['title']) ?> <?= h($cp['player_name']) ?> of <?= h($cp['city_state_name']) ?></p>
        </div>
    </div>
    <div class="harvest-banner" id="harvest-banner"><div class="harvest-loading">Consulting the Grain Steward&hellip;</div></div>
    <div id="harvest-stats" class="harvest-stats-table js-hidden">
        <table class="phase-data-table">
            <thead><tr><th>Grain Reserve</th><th>Grain Demand</th><th>Grain Price / 1000 st.</th><th>Land Price / hectare</th><th>Treasury</th></tr></thead>
            <tbody><tr>
                <td id="hs-reserve" class="num-cell">-</td>
                <td id="hs-demand"  class="num-cell">-</td>
                <td id="hs-gprice"  class="num-cell">-</td>
                <td id="hs-lprice"  class="num-cell">-</td>
                <td id="hs-gold"    class="num-cell">-</td>
            </tr></tbody>
        </table>
    </div>
    <div class="gold-tracker js-hidden" id="harvest-gold-tracker">
        <span class="gold-tracker-label">&#128176; Gold Remaining:</span>
        <span class="gold-tracker-val" id="harvest-gold-display">-</span>
    </div>
    <div class="phase-actions js-hidden" id="harvest-actions">
        <button class="phase-btn" id="btn-buy-grain" data-action="open-popup" data-popup="buy-grain">Buy Grain</button>
        <button class="phase-btn" id="btn-sell-grain" data-action="open-popup" data-popup="sell-grain">Sell Grain</button>
        <button class="phase-btn" data-action="open-popup" data-popup="buy-land">Buy Land</button>
        <button class="phase-btn" data-action="open-popup" data-popup="sell-land">Sell Land</button>
        <button class="phase-btn phase-btn-primary" data-action="open-popup" data-popup="release-grain">Release Grain &amp; Continue &#8594;</button>
    </div>
</section>

<!-- PHASE 1b: BIRTHS/DEATHS -->
<section class="phase-panel" id="phase-births">
    <div class="phase-header phase-header-flex">
        <?= blazonImg((string)$cp['city_state_name'], $blazonMap, $imgBase, 56, 'blazon-phase') ?>
        <div>
            <h2 class="phase-title">Year-End Report</h2>
            <p class="phase-subtitle"><?= h($cp['title']) ?> <?= h($cp['player_name']) ?> of <?= h($cp['city_state_name']) ?></p>
        </div>
    </div>
    <div class="births-report" id="births-report"></div>
    <div class="phase-actions">
        <button class="phase-btn phase-btn-primary" data-action="advance-phase" data-phase="tax">Continue to Tax Phase &#8594;</button>
    </div>
</section>

<!-- PHASE 2: TAX -->
<section class="phase-panel" id="phase-tax">
    <div class="phase-header phase-header-flex">
        <?= blazonImg((string)$cp['city_state_name'], $blazonMap, $imgBase, 56, 'blazon-phase') ?>
        <div>
            <h2 class="phase-title">Tax Phase &mdash; Year <?= $yr ?></h2>
            <p class="phase-subtitle"><?= h($cp['title']) ?> <?= h($cp['player_name']) ?> of <?= h($cp['city_state_name']) ?></p>
        </div>
    </div>
    <div class="harvest-stats-table">
        <table class="phase-data-table">
            <thead><tr><th>Customs Duty</th><th>Sales Tax</th><th>Income Tax</th><th>Justice</th></tr></thead>
            <tbody><tr>
                <td id="tax-customs-disp" class="num-cell"><?= (int)$cp['customs_tax'] ?>%</td>
                <td id="tax-sales-disp"   class="num-cell"><?= (int)$cp['sales_tax'] ?>%</td>
                <td id="tax-income-disp"  class="num-cell"><?= (int)$cp['income_tax'] ?>%</td>
                <td id="tax-justice-disp" class="num-cell"><?= h($justiceLevels[(int)$cp['justice_level']] ?? 'Moderate') ?></td>
            </tr></tbody>
        </table>
    </div>
    <div class="tax-preview-box">
        <p class="tax-preview-label">Estimated Tax Revenue</p>
        <div class="tax-preview-row">
            <span>Customs:</span><span id="tp-customs">-</span>
            <span>Sales:</span><span id="tp-sales">-</span>
            <span>Income:</span><span id="tp-income">-</span>
            <span>Fines:</span><span id="tp-fines">-</span>
            <span class="tp-total-label">Total:</span><span id="tp-total" class="tp-total-val">-</span>
        </div>
    </div>
    <div class="phase-actions">
        <button class="phase-btn" data-action="open-popup" data-popup="customs-tax">Customs Duty</button>
        <button class="phase-btn" data-action="open-popup" data-popup="sales-tax">Sales Tax</button>
        <button class="phase-btn" data-action="open-popup" data-popup="income-tax">Income Tax</button>
        <button class="phase-btn" data-action="open-popup" data-popup="justice">Justice</button>
        <button class="phase-btn phase-btn-primary" data-action="advance-phase" data-phase="map">Continue to Map &#8594;</button>
    </div>
</section>

<!-- PHASE 3: MAP -->
<section class="phase-panel" id="phase-map">
    <div class="phase-header phase-header-flex">
        <?= blazonImg((string)$cp['city_state_name'], $blazonMap, $imgBase, 56, 'blazon-phase') ?>
        <div>
            <h2 class="phase-title">Map of <?= h($cp['city_state_name']) ?></h2>
            <p class="phase-subtitle">Survey your domain, <?= h($cp['title']) ?> <?= h($cp['player_name']) ?></p>
        </div>
    </div>
    <div class="kingdom-map-wrap">
        <canvas id="kingdom-canvas" width="560" height="420"></canvas>
        <div class="map-legend">
            <div class="map-legend-item" id="legend-defense">&#8212;</div>
            <div class="map-legend-item" id="legend-farming">&#8212;</div>
            <div class="map-legend-item" id="legend-buildings">&#8212;</div>
        </div>
    </div>
    <div class="phase-actions">
        <button class="phase-btn phase-btn-primary" data-action="advance-phase" data-phase="works">Continue to Public Works &#8594;</button>
    </div>
</section>

<!-- PHASE 4: PUBLIC WORKS -->
<section class="phase-panel" id="phase-works">
    <div class="phase-header phase-header-flex">
        <?= blazonImg((string)$cp['city_state_name'], $blazonMap, $imgBase, 56, 'blazon-phase') ?>
        <div>
            <h2 class="phase-title">Public Works &mdash; Year <?= $yr ?></h2>
            <div class="works-header-stats">
                <span>Treasury: <strong id="works-treasury"><?= ViewHelper::florins((int)$cp['treasury']) ?></strong></span>
            </div>
        </div>
    </div>
    <div class="gold-tracker" id="works-gold-tracker">
        <span class="gold-tracker-label">&#128176; Gold Remaining this Phase:</span>
        <span class="gold-tracker-val" id="works-gold-display">-</span>
    </div>
    <div class="works-grid works-stats-grid">
        <div class="works-stat-box"><div class="works-stat-label">Cathedral</div><div class="works-stat-val" id="works-cathedral">Level <?= (int)round((float)$cp['cathedral_level_pct'] / (100.0/7.0)) ?> / 8</div></div>
        <div class="works-stat-box"><div class="works-stat-label">Palace</div><div class="works-stat-val" id="works-palace">Level <?= (int)round((float)$cp['palace_level_pct'] / (100.0/7.0)) ?> / 8</div></div>
        <div class="works-stat-box"><div class="works-stat-label">Marketplaces</div><div class="works-stat-val" id="works-markets"><?= (int)$cp['markets'] ?></div></div>
        <div class="works-stat-box"><div class="works-stat-label">Woolen Mills</div><div class="works-stat-val" id="works-mills"><?= (int)floor((float)$cp['woolen_mills_pct'] / 5.0) ?></div></div>
        <div class="works-stat-box"><div class="works-stat-label">Soldiers</div><div class="works-stat-val" id="works-soldiers"><?= (int)$cp['soldiers'] ?></div></div>
    </div>
    <div class="works-purchases">
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Expand Palace</span><span class="works-item-note">+1 level &middot; +1 noble &middot; <?= ViewHelper::florins(\App\Services\GameEngineService::COST_PALACE_ADD) ?></span></div><button class="phase-btn works-buy-btn" data-purchase="buy_palace" data-cost="<?= \App\Services\GameEngineService::COST_PALACE_ADD ?>">Purchase</button></div>
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Expand Cathedral</span><span class="works-item-note">+1 level &middot; 2 serfs to clergy &middot; <?= ViewHelper::florins(\App\Services\GameEngineService::COST_CATHEDRAL_ADD) ?></span></div><button class="phase-btn works-buy-btn" data-purchase="buy_cathedral" data-cost="<?= \App\Services\GameEngineService::COST_CATHEDRAL_ADD ?>">Purchase</button></div>
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Build Woolen Mill</span><span class="works-item-note">+1 mill &middot; 100 serfs earn hard cash &middot; <?= ViewHelper::florins(\App\Services\GameEngineService::COST_WOOLEN_MILL) ?></span></div><button class="phase-btn works-buy-btn" data-purchase="buy_woolen_mill" data-cost="<?= \App\Services\GameEngineService::COST_WOOLEN_MILL ?>">Purchase</button></div>
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Build Marketplace</span><span class="works-item-note">3 serfs become merchants &middot; <?= ViewHelper::florins(\App\Services\GameEngineService::COST_MARKET) ?></span></div><button class="phase-btn works-buy-btn" data-purchase="buy_market" data-cost="<?= \App\Services\GameEngineService::COST_MARKET ?>">Purchase</button></div>
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Equip Soldier Platoon</span><span class="works-item-note">20 serfs become soldiers &middot; <?= ViewHelper::florins(\App\Services\GameEngineService::COST_PLATOON) ?></span></div><button class="phase-btn works-buy-btn" data-purchase="buy_platoons" data-cost="<?= \App\Services\GameEngineService::COST_PLATOON ?>" data-multi="1">Purchase</button></div>
        <div class="works-item"><div class="works-item-info"><span class="works-item-name">Player Standings</span><span class="works-item-note">Compare your realm with rivals</span></div><button class="phase-btn" data-action="open-popup" data-popup="standings">View</button></div>
    </div>
    <div class="phase-actions">
        <button class="phase-btn phase-btn-primary phase-btn-endturn" id="btn-end-turn">&#9876; End Turn</button>
        <span class="turn-submit-note">Decisions are processed immediately and cannot be undone.</span>
    </div>
    <div id="turn-messages" class="turn-messages" hidden aria-live="polite">
        <div id="turn-msg-list"></div>
        <div id="turn-continue-wrap" class="turn-continue-wrap" hidden>
            <button class="phase-btn phase-btn-primary phase-btn-endturn" id="btn-continue-turn">Continue to Next Turn &#8594;</button>
        </div>
    </div>
</section>

<!-- POPUPS -->
<div class="popup-overlay" id="popup-overlay"></div>

<div class="popup" id="popup-buy-grain">
    <div class="popup-header"><h3>Buy Grain</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>You have <strong id="bg-treasury">-</strong> florins.</p>
        <p>Grain price is <strong id="bg-price">-</strong> florins per 1,000 steres.</p>
        <div class="popup-field">
            <label for="input-buy-grain">Amount to buy (steres):</label>
            <input type="number" id="input-buy-grain" class="popup-input" min="0" value="0">
            <div id="bg-cost-preview" class="popup-cost-preview" hidden></div>
            <div id="bg-error" class="popup-inline-error" hidden></div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="transaction" data-type="buy_grain">Buy</button></div>
</div>

<div class="popup" id="popup-sell-grain">
    <div class="popup-header"><h3>Sell Grain</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>You have <strong id="sg-treasury">-</strong> florins.</p>
        <p>Grain price is <strong id="sg-price">-</strong> florins per 1,000 steres.</p>
        <div class="popup-field">
            <label for="input-sell-grain">Amount to sell (steres):</label>
            <input type="number" id="input-sell-grain" class="popup-input" min="0" value="0">
            <div id="sg-error" class="popup-inline-error" hidden></div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="transaction" data-type="sell_grain">Sell</button></div>
</div>

<div class="popup" id="popup-buy-land">
    <div class="popup-header"><h3>Buy Land</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>You have <strong id="bl-treasury">-</strong> florins.</p>
        <p>Land price is <strong id="bl-price">-</strong> florins per hectare.</p>
        <div class="popup-field">
            <label for="input-buy-land">Hectares to buy:</label>
            <input type="number" id="input-buy-land" class="popup-input" min="0" value="0">
            <div id="bl-cost-preview" class="popup-cost-preview" hidden></div>
            <div id="bl-error" class="popup-inline-error" hidden></div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="transaction" data-type="buy_land">Buy</button></div>
</div>

<div class="popup" id="popup-sell-land">
    <div class="popup-header"><h3>Sell Land</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>You have <strong id="sl-treasury">-</strong> florins.</p>
        <p>Land price is <strong id="sl-price">-</strong> florins per hectare.</p>
        <div class="popup-field">
            <label for="input-sell-land">Hectares to sell:</label>
            <input type="number" id="input-sell-land" class="popup-input" min="0" value="0">
            <div id="sl-error" class="popup-inline-error" hidden></div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="transaction" data-type="sell_land">Sell</button></div>
</div>

<div class="popup" id="popup-release-grain">
    <div class="popup-header"><h3>Release Grain for Consumption</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p class="popup-year">Year: <?= $yr ?></p>
        <p><?= h($cp['title']) ?> <?= h($cp['player_name']) ?> of <?= h($cp['city_state_name']) ?></p>
        <p>You have <strong id="rg-reserve">-</strong> steres of grain. Grain demand is <strong id="rg-demand">-</strong> steres.</p>
        <p class="popup-hint">You must release between 20% and 80% of your reserves.<br>Releasing more than demand grows your population.<br>A 35%+ surplus attracts in-migration from other kingdoms.</p>
        <div class="popup-field">
            <label for="input-release-grain">Steres to release:</label>
            <input type="number" id="input-release-grain" class="popup-input" min="0" value="0">
            <div class="release-pct-display">= <span id="release-pct">0</span>% of reserves</div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="release-grain">Release &amp; Continue &#8594;</button></div>
</div>

<div class="popup" id="popup-customs-tax">
    <div class="popup-header"><h3>Customs Duty</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>Current Customs Duty: <strong id="ct-current">-</strong></p>
        <div class="popup-field"><label for="input-customs">New customs duty (0 to 100):</label><input type="number" id="input-customs" class="popup-input" min="0" max="100" value="0"></div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="set-tax" data-field="customs_tax" data-input="input-customs" data-disp="tax-customs-disp" data-cur="ct-current">Apply</button></div>
</div>

<div class="popup" id="popup-sales-tax">
    <div class="popup-header"><h3>Sales Tax</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>Current Sales Tax: <strong id="st-current">-</strong></p>
        <div class="popup-field"><label for="input-sales">New sales tax (0 to 50):</label><input type="number" id="input-sales" class="popup-input" min="0" max="50" value="0"></div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="set-tax" data-field="sales_tax" data-input="input-sales" data-disp="tax-sales-disp" data-cur="st-current">Apply</button></div>
</div>

<div class="popup" id="popup-income-tax">
    <div class="popup-header"><h3>Income Tax</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>Current Income Tax: <strong id="it-current">-</strong></p>
        <div class="popup-field"><label for="input-income">New income tax (0 to 25):</label><input type="number" id="input-income" class="popup-input" min="0" max="25" value="0"></div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="set-tax" data-field="income_tax" data-input="input-income" data-disp="tax-income-disp" data-cur="it-current">Apply</button></div>
</div>

<div class="popup" id="popup-justice">
    <div class="popup-header"><h3>Justice</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body">
        <p>Current Justice: <strong id="jt-current">-</strong></p>
        <p class="popup-hint">Very Fair justice costs money but grows your economy. Outrageous justice earns bribes but drives serfs away.</p>
        <div class="popup-field">
            <label>Select justice level:</label>
            <div class="justice-options">
                <label class="justice-opt"><input type="radio" name="justice-radio" value="0"> Very Fair</label>
                <label class="justice-opt"><input type="radio" name="justice-radio" value="1"> Moderate</label>
                <label class="justice-opt"><input type="radio" name="justice-radio" value="2"> Harsh</label>
                <label class="justice-opt"><input type="radio" name="justice-radio" value="3"> Outrageous</label>
            </div>
        </div>
    </div>
    <div class="popup-footer"><button class="phase-btn" data-action="close-popup">Cancel</button><button class="phase-btn phase-btn-primary" data-action="set-justice">Apply</button></div>
</div>

<div class="popup popup-standings-wide" id="popup-standings">
    <div class="popup-header"><h3>&#9876; Player Standings</h3><button class="popup-close" data-action="close-popup">&#10005;</button></div>
    <div class="popup-body popup-body-scroll">
        <table class="phase-data-table standings-detail-table">
            <thead>
                <tr>
                    <th>Ruler</th>
                    <th>City-State</th>
                    <th>Title</th>
                    <th class="num-cell" title="Treasury">&#128176; Treasury</th>
                    <th class="num-cell" title="Land (hectares)">&#127807; Land</th>
                    <th class="num-cell" title="Serfs">&#128692; Serfs</th>
                    <th class="num-cell" title="Soldiers">&#9876; Soldiers</th>
                    <th class="num-cell" title="Nobles">&#128081; Nobles</th>
                    <th class="num-cell" title="Clergy">&#9962; Clergy</th>
                    <th class="num-cell" title="Merchants">&#128722; Merchants</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($players as $p): if($p['status']!=='active') continue; ?>
                <tr <?= ($cp&&(int)$p['slot']===(int)$cp['slot'])?'class="row-highlight"':'' ?>>
                    <td><?= h($p['player_name']) ?><?= $p['is_computer'] ? ' &#129302;' : '' ?></td>
                    <td><?= blazonImg((string)$p['city_state_name'], $blazonMap, $imgBase, 20, 'blazon-sm') ?><?= h($p['city_state_name']) ?></td>
                    <td><?= h($p['title']) ?></td>
                    <td class="num-cell"><?= ViewHelper::florins((int)$p['treasury']) ?></td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['land']) ?> ha</td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['serfs']) ?></td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['soldiers']) ?></td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['nobles']) ?></td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['clergy']) ?></td>
                    <td class="num-cell"><?= ViewHelper::number((int)$p['merchants']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="popup-footer"><button class="phase-btn phase-btn-primary" data-action="close-popup">Close</button></div>
</div>

<!-- LEAVE GAME MODAL (shown outside the popup-overlay flow, uses its own overlay) -->
<div id="leave-game-modal" class="leave-modal-overlay" hidden aria-modal="true" role="dialog" aria-labelledby="leave-modal-title">
    <div class="leave-modal">
        <h2 class="leave-modal-title" id="leave-modal-title">&#x1F6AA; Leave Game?</h2>
        <div id="leave-modal-body" class="leave-modal-body"></div>
        <div class="leave-modal-actions">
            <button class="phase-btn" id="btn-leave-cancel">Cancel</button>
            <button class="phase-btn phase-btn-danger" id="btn-leave-confirm">Yes, Leave Game</button>
        </div>
        <div id="leave-modal-result" class="leave-modal-result" hidden></div>
    </div>
</div>

<style<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
/* ── Phase progress bar ── */
.js-hidden{display:none!important}
.phase-progress{display:flex;justify-content:center;margin:0 0 2rem;background:#2a1e0e;border:2px solid #8b6a3a;border-radius:6px;overflow:hidden}
.phase-step{flex:1;display:flex;flex-direction:column;align-items:center;padding:.8rem .5rem;gap:.25rem;border-right:1px solid #4a3a1a;color:#8a7a60;transition:background .25s,color .25s}
.phase-step:last-child{border-right:none}
.phase-step.active{background:#8b1a1a;color:#ffffff;box-shadow:inset 0 -3px 0 #ff6060}
.phase-step.active .phase-step-label{color:#ffffff;font-weight:bold}
.phase-step.done{background:#1a2e1a;color:#6abf6a}
.phase-step.done .phase-step-label{color:#6abf6a}
.phase-step-icon{font-size:1.4rem;line-height:1}
.phase-step-label{font-size:.7rem;letter-spacing:.07em;text-transform:uppercase;font-family:Georgia,serif;margin-top:.1rem}
/* ── Phase panels ── */
.phase-panel{display:none}.phase-panel.active{display:block}
.phase-header{margin-bottom:1.5rem;padding-bottom:.75rem;border-bottom:1px solid #8b6a3a}
.phase-title{font-size:1.35rem;margin:0 0 .3rem;color:#8b1a1a;font-family:Georgia,serif}
.phase-subtitle{color:#5a4a30;margin:0;font-size:.9rem}
.works-header-stats{display:flex;gap:1.5rem;margin-top:.5rem;font-size:.9rem;color:#3a2a10}
/* ── Harvest banner ── */
.harvest-banner{background:#2a1e0e;border:1px solid #8b6a3a;border-left:5px solid #8b1a1a;border-radius:4px;padding:1.1rem 1.5rem;margin-bottom:1.5rem;min-height:3.5rem}
.harvest-loading{color:#8a7a60;font-style:italic}
.harvest-banner-content{display:flex;flex-wrap:wrap;gap:1.25rem;align-items:center}
.harvest-weather{font-size:1.1rem;font-weight:bold;color:#f4d58d;text-shadow:0 1px 2px rgba(0,0,0,.8)}
.harvest-rats{color:#ff9966;font-size:.92rem;font-weight:bold}
.harvest-yield{color:#90ee90;font-size:.92rem;font-weight:bold}
/* ── Stats table ── */
.harvest-stats-table{margin-bottom:1.5rem;overflow-x:auto}
.phase-data-table{width:100%;border-collapse:collapse;font-size:.9rem}
.phase-data-table th{background:#1a0e04;color:#d4b896;padding:.6rem .75rem;text-align:center;border:2px solid #6b4c2a;font-size:.74rem;letter-spacing:.07em;text-transform:uppercase;font-weight:bold}
.phase-data-table td{background:#2a1e0e;padding:.7rem .75rem;border:1px solid #6b4c2a;text-align:center;color:#f0e0c0}
.phase-data-table td.num-cell{background:#1a0e04;color:#ffe090;font-family:'Courier New',monospace;font-weight:bold;font-size:1rem;letter-spacing:.03em}
.phase-actions{display:flex;flex-wrap:wrap;gap:.75rem;margin-top:1.5rem;align-items:center}
.phase-btn{background:#2a1e0e;color:#d4b896;border:2px solid #8b6a3a;border-radius:3px;padding:.6rem 1.2rem;font-family:Georgia,serif;font-size:.85rem;cursor:pointer;transition:background .2s,color .2s,border-color .2s;letter-spacing:.04em}
.phase-btn:hover{background:#3d2a10;color:#ffe090;border-color:#c8a060}
.phase-btn-primary{background:#8b1a1a!important;color:#ffffff!important;border-color:#c03030!important;font-weight:bold;text-shadow:0 1px 2px rgba(0,0,0,.5)}
.phase-btn-primary:hover{background:#b02020!important;border-color:#e04040!important}
.phase-btn-endturn{font-size:1rem;padding:.8rem 2.2rem}
.turn-submit-note{color:#6a5a40;font-size:.75rem;font-style:italic}
.tax-preview-box{background:#2a1e0e;border:2px solid #8b6a3a;border-radius:4px;padding:1rem 1.5rem;margin:1rem 0}
.tax-preview-label{color:#d4b896;font-size:.74rem;letter-spacing:.07em;text-transform:uppercase;margin:0 0 .6rem;font-weight:bold}
.tax-preview-row{display:grid;grid-template-columns:auto 1fr auto 1fr auto 1fr auto 1fr auto 1fr;gap:.25rem .75rem;align-items:center;font-size:.88rem;color:#d4b896}
.tp-total-label{font-weight:bold;color:#ffe090}
.tp-total-val{font-weight:bold;color:#90ee90;font-size:1.05rem}
.births-report{background:#2a1e0e;border:2px solid #8b6a3a;border-radius:4px;padding:1.75rem 2rem;max-width:500px;margin:0 auto 1.5rem;text-align:center}
.births-report p{margin:.5rem 0;color:#f0e0c0;line-height:1.8;font-size:.95rem}
.births-report hr{border:none;border-top:1px solid #4a3a1a;margin:.9rem 0}
.births-born{color:#90ee90;font-weight:bold;font-size:1rem}
.births-dead{color:#ff9966;font-weight:bold;font-size:1rem}
.births-money{color:#ffe090}
.blazon-sm{vertical-align:middle;margin-right:6px;image-rendering:pixelated}
.blazon-phase{image-rendering:pixelated;flex-shrink:0;opacity:.92}
.phase-header-flex{display:flex;align-items:center;gap:1rem}
.city-name-cell{display:flex;align-items:center;gap:0;white-space:nowrap}
.kingdom-map-wrap{display:flex;gap:1.5rem;flex-wrap:wrap;align-items:flex-start;margin-bottom:1rem}
#kingdom-canvas{border:2px solid #8b6a3a;border-radius:4px;background:#0e0804;max-width:100%}
.map-legend{min-width:180px;padding:.5rem 0}
.map-legend-item{color:#3a2a10;font-size:.85rem;padding:.4rem 0;border-bottom:1px solid #c8a870}
.map-legend-item:last-child{border-bottom:none}
.works-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.75rem;margin-bottom:1.5rem}
.works-stat-box{background:#2a1e0e;border:2px solid #8b6a3a;border-radius:4px;padding:.75rem 1rem;text-align:center}
.works-stat-label{color:#a89060;font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.3rem}
.works-stat-val{color:#ffe090;font-size:1.3rem;font-weight:bold;text-shadow:0 1px 2px rgba(0,0,0,.5)}
.works-purchases{display:flex;flex-direction:column;gap:.5rem;margin-bottom:1.5rem}
.works-item{display:flex;justify-content:space-between;align-items:center;background:#2a1e0e;border:1px solid #8b6a3a;border-radius:4px;padding:.8rem 1rem}
.works-item-info{display:flex;flex-direction:column;gap:.15rem}
.works-item-name{color:#f0e0c0;font-size:.95rem;font-weight:bold}
.works-item-note{color:#a89060;font-size:.78rem}
.works-buy-btn{min-width:100px}
.works-buy-btn.purchased{background:#1a2e1a!important;color:#6abf6a!important;border-color:#3a6a3a!important;cursor:default}
.popup-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:1000;backdrop-filter:blur(2px)}
.popup-overlay.open{display:block}
.popup{display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:1001;background:#1a1006;border:2px solid #8b6a3a;border-top:4px solid #8b1a1a;border-radius:6px;width:min(480px,95vw);box-shadow:0 8px 40px rgba(0,0,0,.85)}
.popup.popup-wide{width:min(680px,95vw)}
.popup.popup-standings-wide{width:min(960px,96vw)}
.popup-body-scroll{overflow-x:auto}
.standings-detail-table{min-width:820px}
.standings-detail-table th{font-size:.68rem;padding:.5rem .55rem;white-space:nowrap}
.standings-detail-table td{padding:.6rem .55rem;white-space:nowrap}
.popup.open{display:block;animation:popIn .18s ease}
@keyframes popIn{from{opacity:0;transform:translate(-50%,-47%)}to{opacity:1;transform:translate(-50%,-50%)}}
.popup-header{display:flex;justify-content:space-between;align-items:center;padding:.9rem 1.25rem;border-bottom:1px solid #4a3a1a;background:#0e0804;border-radius:4px 4px 0 0}
.popup-header h3{margin:0;color:#ffe090;font-size:1rem;font-family:Georgia,serif}
.popup-close{background:none;border:none;color:#8a7a60;font-size:1.1rem;cursor:pointer;padding:0;line-height:1}
.popup-close:hover{color:#ffe090}
.popup-body{padding:1.25rem;color:#d4b896;line-height:1.65;background:#1a1006}
.popup-body p{margin:.4rem 0}
.popup-body strong{color:#ffe090}
.popup-year{color:#ffe090;font-weight:bold}
.popup-hint{color:#8a7a60;font-size:.82rem;font-style:italic;margin-top:.5rem!important}
.popup-footer{display:flex;justify-content:flex-end;gap:.75rem;padding:.9rem 1.25rem;border-top:1px solid #4a3a1a;background:#0e0804;border-radius:0 0 4px 4px}
.popup-field{margin-top:.9rem}
.popup-field label{display:block;color:#d4b896;font-size:.85rem;margin-bottom:.4rem;font-weight:bold}
.popup-input{width:100%;padding:.55rem .75rem;background:#0a0602;color:#ffe090;border:2px solid #6b4c2a;border-radius:3px;font-size:1.05rem;font-family:'Courier New',monospace;box-sizing:border-box}
.popup-input:focus{outline:none;border-color:#c8a060;background:#120e06}
.release-pct-display{color:#d4b896;font-size:.88rem;margin-top:.4rem}
.justice-options{display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-top:.25rem}
.justice-opt{display:flex;align-items:center;gap:.5rem;color:#d4b896;cursor:pointer;padding:.5rem .75rem;border:1px solid #4a3a1a;border-radius:3px;background:#0e0804}
.justice-opt:hover{background:#1a1006;border-color:#8b6a3a;color:#ffe090}
.justice-opt input{accent-color:#8b1a1a}
.turn-messages{margin-top:1rem}
.turn-continue-wrap{margin-top:1.25rem;padding-top:1rem;border-top:1px solid #4a3a1a;display:flex;justify-content:flex-end}
.turn-msg{padding:.75rem 1rem;border-radius:4px;margin-bottom:.5rem;font-size:.9rem;font-weight:bold}
.turn-msg-error{background:#3a0808;border:2px solid #cc2020;color:#ff8080}
.turn-msg-success{background:#0a2a0a;border:2px solid #3a8a3a;color:#90ee90}
.turn-msg-info{background:#1a1206;border:1px solid #6b4c2a;color:#d4b896}
/* ── Leave Game button ── */
.btn-danger-ghost{border-color:#8b2020;color:#cc6060}
.btn-danger-ghost:hover{background:#2a0808;border-color:#cc2020;color:#ff8080}
/* ── Leave Game modal ── */
.leave-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:3000;display:flex;align-items:center;justify-content:center;padding:1rem}
.leave-modal-overlay[hidden]{display:none!important}
.leave-modal{background:#1a0e00;border:2px solid #8b2020;border-radius:8px;padding:2rem;max-width:480px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.7)}
.leave-modal-title{font-family:Georgia,serif;color:#cc6060;margin:0 0 1rem;font-size:1.3rem}
.leave-modal-body{color:#d4b896;font-size:.95rem;line-height:1.6;margin-bottom:1.5rem}
.leave-modal-body p{margin:.5rem 0}
.leave-modal-body .leave-warn{background:#2a1000;border:1px solid #8b4a00;border-radius:4px;padding:.75rem;color:#ffb060;margin-top:.75rem}
.leave-modal-actions{display:flex;gap:.75rem;justify-content:flex-end}
.phase-btn-danger{background:#8b1a1a;color:#fff;border-color:#cc2020}
.phase-btn-danger:hover{background:#aa2020}
.phase-btn-danger:disabled{opacity:.5;cursor:not-allowed}
.leave-modal-result{margin-top:1rem;padding:.75rem 1rem;border-radius:4px;font-size:.9rem;font-weight:bold}
.leave-modal-result.lmr-error{background:#3a0808;border:2px solid #cc2020;color:#ff8080}
.leave-modal-result.lmr-warn{background:#2a1000;border:1px solid #cc7a00;color:#ffb060}
/* ── Gold tracker bar ── */
.gold-tracker{display:flex;align-items:center;gap:.75rem;background:#1a1006;border:2px solid #c8a060;border-radius:4px;padding:.6rem 1.1rem;margin-bottom:1rem;font-size:.92rem}
.gold-tracker-label{color:#a89060;font-family:Georgia,serif;letter-spacing:.04em}
.gold-tracker-val{color:#ffe090;font-weight:bold;font-size:1.05rem;font-family:'Courier New',monospace}
.gold-tracker-val.gold-warn{color:#ff9966}
.gold-tracker-val.gold-danger{color:#ff4444}
/* ── Popup inline errors and cost preview ── */
.popup-inline-error{background:#3a0808;border:2px solid #cc2020;border-radius:3px;color:#ff8080;font-size:.85rem;padding:.5rem .75rem;margin-top:.4rem;font-weight:bold}
.popup-cost-preview{background:#1a1206;border:1px solid #6b4c2a;border-radius:3px;color:#ffe090;font-size:.85rem;padding:.45rem .75rem;margin-top:.4rem}
.works-inline-error{background:#3a0808;border:1px solid #cc2020;border-radius:3px;color:#ff8080;font-size:.8rem;padding:.35rem .65rem;margin-top:.35rem;font-weight:bold}
</style>

<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
(function(){
'use strict';
var state={
    phase:'harvest',
    treasury:<?= (int)$cp['treasury'] ?>,
    grain:<?= (int)$cp['grain'] ?>,
    grainReserve:<?= (int)$cp['grain_reserve'] ?>,
    grainDemand:0,grainPrice:<?= number_format((float)$grainPrice, 2, '.', '') ?>,landPrice:<?= (int)$landPrice ?>,
    land:<?= (int)$cp['land'] ?>,serfs:<?= (int)$cp['serfs'] ?>,soldiers:<?= (int)$cp['soldiers'] ?>,
    markets:<?= (int)$cp['markets'] ?>,woolenMills:<?= number_format((float)$cp['woolen_mills_pct'], 4, '.', '') ?>,
    palace:<?= number_format((float)$cp['palace_level_pct'], 4, '.', '') ?>,cathedral:<?= number_format((float)$cp['cathedral_level_pct'], 4, '.', '') ?>,
    palaceMax:<?= isset($promotionReqs['palace'])  ? (int)$promotionReqs['palace']  : 7 ?>,
    cathedralMax:<?= isset($promotionReqs['cathedral']) ? (int)$promotionReqs['cathedral'] : 7 ?>,
    customs:<?= (int)$cp['customs_tax'] ?>,sales:<?= (int)$cp['sales_tax'] ?>,
    income:<?= (int)$cp['income_tax'] ?>,justice:<?= (int)$cp['justice_level'] ?>,
    justiceLabels:<?= json_encode(array_values($justiceLevels)) ?>,
    p:{net_grain:0,net_land:0,release_grain:0,
       customs_tax:<?= (int)$cp['customs_tax'] ?>,sales_tax:<?= (int)$cp['sales_tax'] ?>,
       income_tax:<?= (int)$cp['income_tax'] ?>,justice_level:<?= (int)$cp['justice_level'] ?>,
       buy_market:0,buy_woolen_mill:0,buy_palace:0,buy_cathedral:0,buy_platoons:0}
};
function fmt(n){return Number(n).toLocaleString();}
var _florinIconHTML='<img src="/img/game/florin.webp" alt="fl" height="14" style="vertical-align:middle;margin-left:2px;image-rendering:pixelated">';
function fmtF(n){return fmt(Math.round(n))+' fl'+_florinIconHTML;}

function advancePhase(to){
    var stepMap={harvest:'harvest',births:'harvest',tax:'tax',map:'map',works:'works'};
    var oldStep=document.getElementById('step-'+stepMap[state.phase]);
    // Only mark old step as done when actually leaving it for a different step
    if(oldStep && stepMap[state.phase]!==stepMap[to]){
        oldStep.classList.remove('active');
        oldStep.classList.add('done');
    }
    document.getElementById('phase-'+state.phase).classList.remove('active');
    state.phase=to;
    var ns=document.getElementById('step-'+stepMap[to]);
    if(ns){ns.classList.add('active');}
    var panel=document.getElementById('phase-'+to);
    panel.classList.add('active');
    if(to==='tax')initTaxPhase();
    if(to==='map')drawMap();
    if(to==='works')initWorksPhase();
}

function initHarvest(){
    try {
    var tbl=[['Bumper Crop',1.4],['Good Harvest',1.2],['Average Harvest',1.0],
             ['Average Harvest',1.0],['Average Harvest',1.0],['Poor Harvest',0.8],
             ['Poor Harvest',0.8],['Drought',0.5],['Famine',0.25]];

    // Weather index and rat percentage are generated server-side on first page load
    // and stored in the database. They remain fixed for the entire turn regardless
    // of refreshes, tab closures, or returning to the page later.
    var wi=<?= (int)$harvestWi ?>,rp=<?= (int)$harvestRp ?>;
    var w=tbl[wi];
    state.grainReserve=Math.max(0,state.grainReserve-Math.round(state.grainReserve*rp/100));
    state.harvestAmt=Math.round(state.land*2.5*w[1]);
    state.grain=state.grainReserve+state.harvestAmt;
    state.grainDemand=Math.max(1,Math.round(state.serfs*5));
    var ratsImg='<img src="/img/game/rats.webp" alt="rats" height="32" style="image-rendering:pixelated;vertical-align:middle;margin-right:4px">';
    document.getElementById('harvest-banner').innerHTML=
        '<div class="harvest-banner-content">'+
        '<span class="harvest-weather">'+w[0]+'</span>'+
        (rp>0?'<span class="harvest-rats">'+ratsImg+'Rats ate '+rp+'% of your grain reserves!</span>':'<span class="harvest-yield">No rats this season.</span>')+
        '<span class="harvest-yield">Harvest: '+fmt(state.harvestAmt)+' steres</span>'+
        '</div>';
    document.getElementById('hs-reserve').textContent=fmt(state.grain)+' st';
    document.getElementById('hs-demand').textContent=fmt(state.grainDemand)+' st';
    document.getElementById('hs-gprice').innerHTML=fmtF(state.grainPrice);
    document.getElementById('hs-lprice').innerHTML=fmtF(state.landPrice);
    document.getElementById('hs-gold').innerHTML=fmtF(state.treasury);
    document.getElementById('harvest-stats').classList.remove('js-hidden');
    document.getElementById('harvest-actions').classList.remove('js-hidden');
    document.getElementById('harvest-gold-tracker').classList.remove('js-hidden');
    updateHarvestGoldTracker();
    // Wire up live cost preview on buy-grain and buy-land inputs
    document.getElementById('input-buy-grain').addEventListener('input', updateBuyGrainPreview);
    document.getElementById('input-buy-land').addEventListener('input', updateBuyLandPreview);
    var releaseInput=document.getElementById('input-release-grain');
    releaseInput.value=Math.min(state.grainDemand,Math.round(state.grain*.5));
    releaseInput.addEventListener('input',updateReleasePct);
    updateReleasePct();
    } catch(e) {
        document.getElementById('harvest-banner').innerHTML='<div style="color:#e87070">Error initialising harvest: '+e.message+'</div>';
    }
}

function updateHarvestGoldTracker(){
    var el=document.getElementById('harvest-gold-display');
    if(!el)return;
    el.innerHTML=fmtF(state.treasury);
    el.className='gold-tracker-val'+(state.treasury<0?' gold-danger':state.treasury<500?' gold-warn':'');
}
function updateWorksGoldTracker(){
    var el=document.getElementById('works-gold-display');
    if(!el)return;
    el.innerHTML=fmtF(state.treasury);
    el.className='gold-tracker-val'+(state.treasury<0?' gold-danger':state.treasury<500?' gold-warn':'');
}
function updateBuyGrainPreview(){
    var amt=parseInt(document.getElementById('input-buy-grain').value)||0;
    var cost=Math.round(amt*state.grainPrice/1000);
    var previewEl=document.getElementById('bg-cost-preview');
    var errorEl=document.getElementById('bg-error');
    if(amt<=0){previewEl.hidden=true;errorEl.hidden=true;return;}
    previewEl.innerHTML='Cost: '+Math.round(cost).toLocaleString()+' fl  |  Gold after: '+(state.treasury-cost).toLocaleString()+' fl';
    previewEl.hidden=false;
    if(cost>state.treasury){errorEl.innerHTML='&#9888; You cannot afford this! You need '+Math.round(cost-state.treasury).toLocaleString()+' more florins.';errorEl.hidden=false;}
    else{errorEl.hidden=true;}
}
function updateBuyLandPreview(){
    var amt=parseInt(document.getElementById('input-buy-land').value)||0;
    var cost=amt*state.landPrice;
    var previewEl=document.getElementById('bl-cost-preview');
    var errorEl=document.getElementById('bl-error');
    if(amt<=0){previewEl.hidden=true;errorEl.hidden=true;return;}
    previewEl.innerHTML='Cost: '+cost.toLocaleString()+' fl  |  Gold after: '+(state.treasury-cost).toLocaleString()+' fl';
    previewEl.hidden=false;
    if(cost>state.treasury){errorEl.innerHTML='&#9888; You cannot afford this! You need '+(cost-state.treasury).toLocaleString()+' more florins.';errorEl.hidden=false;}
    else{errorEl.hidden=true;}
}
var currentPopup=null;
function openPopup(id){
    closePopup();
    if(id==='buy-grain'){document.getElementById('bg-treasury').innerHTML=fmtF(state.treasury);document.getElementById('bg-price').innerHTML=fmtF(state.grainPrice);document.getElementById('input-buy-grain').value=0;document.getElementById('bg-cost-preview').hidden=true;document.getElementById('bg-error').hidden=true;}
    if(id==='sell-grain'){document.getElementById('sg-treasury').innerHTML=fmtF(state.treasury);document.getElementById('sg-price').innerHTML=fmtF(state.grainPrice);document.getElementById('input-sell-grain').value=0;document.getElementById('sg-error').hidden=true;}
    if(id==='buy-land'){document.getElementById('bl-treasury').innerHTML=fmtF(state.treasury);document.getElementById('bl-price').innerHTML=fmtF(state.landPrice);document.getElementById('input-buy-land').value=0;document.getElementById('bl-cost-preview').hidden=true;document.getElementById('bl-error').hidden=true;}
    if(id==='sell-land'){document.getElementById('sl-treasury').innerHTML=fmtF(state.treasury);document.getElementById('sl-price').innerHTML=fmtF(state.landPrice);document.getElementById('input-sell-land').value=0;document.getElementById('sl-error').hidden=true;}
    if(id==='release-grain'){
        document.getElementById('rg-reserve').textContent=fmt(state.grain)+' steres';
        document.getElementById('rg-demand').textContent=fmt(state.grainDemand)+' steres';
        var sug=Math.max(Math.round(state.grain*.2),Math.min(state.grainDemand,Math.round(state.grain*.6)));
        document.getElementById('input-release-grain').value=sug;updateReleasePct();
    }
    if(id==='customs-tax'){document.getElementById('ct-current').textContent=state.customs+'%';document.getElementById('input-customs').value=state.customs;}
    if(id==='sales-tax'){document.getElementById('st-current').textContent=state.sales+'%';document.getElementById('input-sales').value=state.sales;}
    if(id==='income-tax'){document.getElementById('it-current').textContent=state.income+'%';document.getElementById('input-income').value=state.income;}
    if(id==='justice'){
        document.getElementById('jt-current').textContent=state.justiceLabels[state.justice]||'Moderate';
        document.querySelectorAll('[name="justice-radio"]').forEach(function(r){r.checked=parseInt(r.value)===state.justice;});
    }
    document.getElementById('popup-overlay').classList.add('open');
    var el=document.getElementById('popup-'+id);
    if(el){el.classList.add('open');currentPopup=id;}
}

function closePopup(){
    document.getElementById('popup-overlay').classList.remove('open');
    document.querySelectorAll('.popup.open').forEach(function(p){p.classList.remove('open');});
    currentPopup=null;
}
document.addEventListener('keydown',function(e){if(e.key==='Escape')closePopup();});

function showPopupError(errorId, msg){
    var el=document.getElementById(errorId);
    if(!el)return;
    el.innerHTML=msg;el.hidden=false;
}
function doTransaction(type){
    var ids={buy_grain:'input-buy-grain',sell_grain:'input-sell-grain',buy_land:'input-buy-land',sell_land:'input-sell-land'};
    var errorIds={buy_grain:'bg-error',sell_grain:'sg-error',buy_land:'bl-error',sell_land:'sl-error'};
    var amt=parseInt(document.getElementById(ids[type]).value)||0;
    if(amt<=0){closePopup();return;}
    // Affordability check
    if(type==='buy_grain'){
        var cost=Math.round(amt*state.grainPrice/1000);
        if(cost>state.treasury){showPopupError(errorIds[type],'&#9888; You cannot afford this! Cost: '+cost.toLocaleString()+' fl, but you only have '+Math.round(state.treasury).toLocaleString()+' fl.');return;}
        state.treasury-=cost;state.grain+=amt;state.p.net_grain+=amt;
    } else if(type==='sell_grain'){
        if(amt>state.grain){showPopupError(errorIds[type],'&#9888; You do not have enough grain! You only have '+fmt(state.grain)+' steres.');return;}
        state.treasury+=Math.round(amt*state.grainPrice/1000);state.grain-=amt;state.p.net_grain-=amt;
    } else if(type==='buy_land'){
        var landCost=amt*state.landPrice;
        if(landCost>state.treasury){showPopupError(errorIds[type],'&#9888; You cannot afford this! Cost: '+landCost.toLocaleString()+' fl, but you only have '+Math.round(state.treasury).toLocaleString()+' fl.');return;}
        state.treasury-=landCost;state.land+=amt;state.p.net_land+=amt;
    } else if(type==='sell_land'){
        if(amt>state.land){showPopupError(errorIds[type],'&#9888; You do not have that much land! You only have '+fmt(state.land)+' hectares.');return;}
        state.treasury+=amt*state.landPrice;state.land-=amt;state.p.net_land-=amt;
    }
    document.getElementById('hs-reserve').textContent=fmt(state.grain)+' st';
    document.getElementById('hs-gold').innerHTML=fmtF(state.treasury);
    updateHarvestGoldTracker();
    closePopup();
}

function updateReleasePct(){
    var amt=parseInt(document.getElementById('input-release-grain').value)||0;
    document.getElementById('release-pct').textContent=state.grain>0?Math.round(amt/state.grain*100):0;
}

function doReleaseGrain(){
    var amt=parseInt(document.getElementById('input-release-grain').value)||0;
    var min=Math.round(state.grain*.2),max=Math.round(state.grain*.8);
    if(amt<min){alert('You must release at least 20% ('+fmt(min)+' steres) of your reserves.');return;}
    if(amt>max){alert('You may not release more than 80% ('+fmt(max)+' steres) of your reserves.');return;}
    state.releaseGrain=amt;state.p.release_grain=amt;
    closePopup();
    var surplus=amt-state.grainDemand;
    var births=surplus>0?Math.round(state.serfs*.03*(1+surplus/state.grainDemand*.5)):Math.round(state.serfs*.01);
    var deaths=surplus<0?Math.round(Math.abs(surplus)/state.grainDemand*state.serfs*.15):Math.round(state.serfs*.005);
    // Image helpers
    var florinImg='<img src="/img/game/florin.webp" alt="florins" height="18" style="image-rendering:pixelated;vertical-align:middle;margin-left:3px">';
    var millImg  ='<img src="/img/game/mill.webp"    alt="mill"    height="23" style="image-rendering:pixelated;vertical-align:middle;margin-right:5px">';
    var mktImg   ='<img src="/img/game/market.webp"  alt="market"  height="16" style="image-rendering:pixelated;vertical-align:middle;margin-right:5px">';
    var html=
        '<p class="births-born">&#x1F476; '+fmt(births)+' serfs born this year</p>'+
        '<p class="births-dead">&#x2620;&#xFE0F; '+fmt(deaths)+' serfs died this year</p>';
    var millCount=Math.floor(state.woolenMills/5);
    var hasIncome=millCount>0||state.markets>0||state.soldiers>0;
    if(hasIncome){
        html+='<hr style="border-color:#2a1a08;margin:.75rem 0">';
        if(millCount>0){
            var millEarnings=Math.round(state.woolenMills*20);
            html+='<p class="births-money">'+millImg+'Woolen mills earned '+millEarnings.toLocaleString()+florinImg+'</p>';
        }
        if(state.markets>0){
            var mktInc=state.markets*75;
            html+='<p class="births-money">'+mktImg+'Marketplaces earned '+mktInc.toLocaleString()+florinImg+'</p>';
        }
        if(state.soldiers>0){
            var solPay=state.soldiers*3;
            html+='<p style="color:#ff9966">&#x2694;&#xFE0F; Soldiers cost '+solPay.toLocaleString()+florinImg+'</p>';
        }
    }
    document.getElementById('births-report').innerHTML=html;
    advancePhase('births');
}

function initTaxPhase(){refreshTax();}
function setTax(field,inputId,dispId,curId){
    var v=parseInt(document.getElementById(inputId).value);if(isNaN(v)){closePopup();return;}
    var lims={customs_tax:100,sales_tax:50,income_tax:25};
    v=Math.max(0,Math.min(v,lims[field]||100));
    var k=field.replace('_tax','');state[k]=v;state.p[field]=v;
    document.getElementById(dispId).textContent=v+'%';
    document.getElementById(curId).textContent=v+'%';
    closePopup();refreshTax();
}
function setJustice(){
    var sel=document.querySelector('[name="justice-radio"]:checked');if(!sel){closePopup();return;}
    var v=parseInt(sel.value);state.justice=v;state.p.justice_level=v;
    document.getElementById('tax-justice-disp').textContent=state.justiceLabels[v]||'Moderate';
    closePopup();refreshTax();
}
function refreshTax(){
    var base=state.serfs*2+state.markets*50+state.land*.5;
    var c=Math.round(base*state.customs/200),s=Math.round(base*state.sales/100),
        i=Math.round(base*state.income/80),f=state.justice===3?Math.round(base*.1):0;
    document.getElementById('tp-customs').innerHTML=fmtF(c);
    document.getElementById('tp-sales').innerHTML=fmtF(s);
    document.getElementById('tp-income').innerHTML=fmtF(i);
    document.getElementById('tp-fines').innerHTML=fmtF(f);
    document.getElementById('tp-total').innerHTML=fmtF(c+s+i+f);
}

// Pre-load map images; redraw canvas if map is active when they finish
var _mapImgs={};
(function(){
    var srcs={market:'/img/game/market.webp',mill:'/img/game/mill.webp'};
    // Load 8 levels each for palace and cathedral
    for(var lvl=1;lvl<=8;lvl++){
        srcs['palace'+lvl]='/img/game/palace_lvl'+lvl+'.webp';
        srcs['church'+lvl]='/img/game/church_lvl'+lvl+'.webp';
    }
    for(var k in srcs){
        (function(key){
            var i=new Image();
            i.onload=function(){if(state.phase==='map'){drawMap();}};
            i.src=srcs[key];
            _mapImgs[key]=i;
        })(k);
    }
})();

// Return the correct level image (1–8) for palace or cathedral
function _lvlImg(type, pct){
    var lvl=Math.max(1,Math.min(8,Math.round(pct/(100/7))));
    var img=_mapImgs[type+lvl];
    return (img&&img.complete&&img.naturalWidth>0)?img:null;
}

function drawMap(){
    var cv=document.getElementById('kingdom-canvas'),ctx=cv.getContext('2d'),W=cv.width,H=cv.height;
    ctx.clearRect(0,0,W,H);
    // Parchment background
    ctx.fillStyle='#2a1a06';ctx.fillRect(0,0,W,H);
    // Subtle grid
    ctx.strokeStyle='#3a2a0e';ctx.lineWidth=1;
    for(var gx=0;gx<W;gx+=20){ctx.beginPath();ctx.moveTo(gx,0);ctx.lineTo(gx,H);ctx.stroke();}
    for(var gy=0;gy<H;gy+=20){ctx.beginPath();ctx.moveTo(0,gy);ctx.lineTo(W,gy);ctx.stroke();}

    // Wall — size reflects land holdings
    var ws=Math.min(1,state.land/8000),ww=Math.round(200+ws*280),wh=Math.round(150+ws*200);
    var wx=Math.round((W-ww)/2),wy=Math.round((H-wh)/2);
    // Ground fill inside walls
    ctx.fillStyle='#3d2a10';ctx.fillRect(wx+2,wy+2,ww-4,wh-4);
    ctx.strokeStyle='#8b6a3a';ctx.lineWidth=4;ctx.strokeRect(wx,wy,ww,wh);
    // Battlements top
    ctx.fillStyle='#8b6a3a';
    for(var bx=wx;bx<wx+ww;bx+=14){ctx.fillRect(bx,wy-5,9,5);}
    // Battlements left/right
    for(var by=wy;by<wy+wh;by+=14){ctx.fillRect(wx-5,by,5,9);ctx.fillRect(wx+ww,by,5,9);}

    // Castle/tower (soldiers per hectare)
    var sr=state.land>0?state.soldiers/state.land:0;
    if(sr>=1/500){
        ctx.fillStyle='#c8a060';ctx.fillRect(wx+2,wy-16,44,20);
        ctx.fillStyle='#b89050';
        ctx.fillRect(wx+2,wy-26,12,12);ctx.fillRect(wx+18,wy-26,12,12);ctx.fillRect(wx+32,wy-26,12,12);
        // Flags on towers
        ctx.fillStyle='#cc2020';ctx.fillRect(wx+2,wy-34,6,8);ctx.fillRect(wx+38,wy-34,6,8);
        document.getElementById('legend-defense').textContent='\u2605 Strong defenses — 1 soldier per 500 ha';
    } else if(sr>=1/1000){
        ctx.fillStyle='#a08040';ctx.fillRect(wx+2,wy-12,28,16);
        ctx.fillRect(wx+2,wy-20,8,10);ctx.fillRect(wx+20,wy-20,8,10);
        document.getElementById('legend-defense').textContent='\u26A0 Adequate defenses — 1 soldier per 1000 ha';
    } else {
        // Broken wall marker
        ctx.fillStyle='#5a3a1a';ctx.fillRect(wx+2,wy-4,12,8);
        document.getElementById('legend-defense').textContent='\u2620 DANGER: Wall undefended! Equip soldiers.';
    }

    // Farming ratio — ploughman
    var fp=state.land>0?Math.min(1,(state.serfs/2)/(state.land/10)):0;
    var ploughY=wy+wh-12-Math.round(fp*(wh-30));
    ctx.font='22px serif';ctx.fillText('\uD83D\uDC34',wx+ww-60,ploughY);
    ctx.font='14px serif';ctx.fillText('\uD83D\uDC68\u200D\uD83C\uDF3E',wx+ww-38,ploughY+2);
    // Green crop strip proportional to farming
    if(fp>0){
        ctx.fillStyle='rgba(30,100,20,0.35)';
        ctx.fillRect(wx+4,ploughY,ww-8,wy+wh-ploughY-4);
    }
    document.getElementById('legend-farming').textContent=fp>=.95?'All land in production — consider buying more land':'Land in production: '+Math.round(fp*100)+'%';

    // ── Actual images ──────────────────────────────────────────────────────────

    // Markets (bottom row, left) — market.webp is 40×32
    var mc=Math.min(state.markets,8);
    for(var m=0;m<mc;m++){
        var mx2=wx+6+m*42, my2=wy+wh-36;
        if(_mapImgs.market.complete&&_mapImgs.market.naturalWidth>0){
            ctx.drawImage(_mapImgs.market,mx2,my2,40,32);
        } else {
            ctx.fillStyle='#7a5a2a';ctx.fillRect(mx2,my2,40,32);
            ctx.strokeStyle='#c8a060';ctx.lineWidth=1;ctx.strokeRect(mx2,my2,40,32);
        }
    }

    // Woolen mills (row above markets, right side) — mill.webp is 32×48
    var millCnt=Math.floor(state.woolenMills/5);
    for(var ml=0;ml<Math.min(millCnt,5);ml++){
        var mlx=wx+ww-10-(ml+1)*36, mly=wy+wh-92;
        if(_mapImgs.mill.complete&&_mapImgs.mill.naturalWidth>0){
            ctx.drawImage(_mapImgs.mill,mlx,mly,32,48);
        } else {
            ctx.fillStyle='#3a2a1a';ctx.fillRect(mlx,mly,32,48);
            ctx.strokeStyle='#8b6a3a';ctx.lineWidth=1;ctx.strokeRect(mlx,mly,32,48);
        }
    }

    // Palace (left side, upper-centre vertically) — palace_lvl1..8.webp, each 58×103
    if(state.palace>0){
        var palImg=_lvlImg('palace',state.palace);
        var palW=58,palH=103;
        var palX=wx+12,palY=Math.round(wy+wh*0.25-palH/2);
        if(palImg){
            ctx.drawImage(palImg,palX,palY,palW,palH);
        } else {
            ctx.fillStyle='#6a4a1a';ctx.fillRect(palX,palY,palW,palH);
            ctx.strokeStyle='#c8a060';ctx.lineWidth=1;ctx.strokeRect(palX,palY,palW,palH);
        }
    }

    // Cathedral (centre of map, upper half) — church_lvl1..8.webp, each 74×80
    if(state.cathedral>0){
        var catImg=_lvlImg('church',state.cathedral);
        var catW=74,catH=80;
        var catX=Math.round(wx+ww/2-catW/2),catY=Math.round(wy+wh*0.25-catH/2);
        if(catImg){
            ctx.drawImage(catImg,catX,catY,catW,catH);
        } else {
            ctx.fillStyle='#3a2a5a';ctx.fillRect(catX,catY,catW,catH);
            ctx.strokeStyle='#8a7aaa';ctx.lineWidth=1;ctx.strokeRect(catX,catY,catW,catH);
        }
    }

    // Legend
    var blds=[];
    if(state.markets>0)blds.push(state.markets+' market'+(state.markets!==1?'s':''));
    if(millCnt>0)blds.push(millCnt+' woolen mill'+(millCnt!==1?'s':''));
    if(state.palace>0)blds.push('palace (Level '+Math.round(state.palace/(100/7))+')');
    if(state.cathedral>0)blds.push('cathedral (Level '+Math.round(state.cathedral/(100/7))+')');
    document.getElementById('legend-buildings').textContent=blds.length?blds.join(', '):'No buildings yet';
}

function initWorksPhase(){
    document.getElementById('works-treasury').innerHTML=fmtF(state.treasury);
    updateWorksGoldTracker();

    // Hide palace/cathedral buttons when already at the cap for current title
    var palaceLvl=Math.round(state.palace/(100/7));
    var cathedralLvl=Math.round(state.cathedral/(100/7));
    document.querySelectorAll('.works-buy-btn').forEach(function(btn){
        var field=btn.dataset.purchase;
        if(field==='buy_palace' && palaceLvl>=state.palaceMax){
            btn.disabled=true;btn.textContent='At Max Level';
            btn.title='Requires promotion before building further.';
            btn.classList.add('purchased');
            return;
        }
        if(field==='buy_cathedral' && cathedralLvl>=state.cathedralMax){
            btn.disabled=true;btn.textContent='At Max Level';
            btn.title='Requires promotion before building further.';
            btn.classList.add('purchased');
            return;
        }

        btn.addEventListener('click',function(){
            var cost=parseInt(this.dataset.cost),isMulti=this.dataset.multi==='1';

            // Non-multi: toggle undo if already purchased
            if(!isMulti && this.classList.contains('purchased')){
                state.treasury+=cost;
                state.p[field]=Math.max(0,(state.p[field]||0)-1);
                document.getElementById('works-treasury').innerHTML=fmtF(state.treasury);
                updateWorksGoldTracker();
                this.textContent='Purchase';this.classList.remove('purchased');
                return;
            }

            if(state.treasury<cost){
                var errId='works-err-'+field;
                var existing=document.getElementById(errId);
                if(!existing){
                    existing=document.createElement('div');
                    existing.id=errId;
                    existing.className='works-inline-error';
                    this.parentNode.appendChild(existing);
                }
                existing.innerHTML='&#9888; Need '+fmtF(cost)+' &mdash; you only have '+fmtF(state.treasury);
                existing.hidden=false;
                setTimeout(function(){if(existing)existing.hidden=true;},4000);
                return;
            }
            // Clear any previous error for this item
            var prevErr=document.getElementById('works-err-'+field);
            if(prevErr)prevErr.hidden=true;
            state.treasury-=cost;
            state.p[field]=(state.p[field]||0)+1;
            document.getElementById('works-treasury').innerHTML=fmtF(state.treasury);
            updateWorksGoldTracker();
            if(!isMulti){this.textContent='Undo';this.classList.add('purchased');}
            else{this.textContent='Purchase Again';}
        });
    });
}

function submitTurn(){
    var btn=document.getElementById('btn-end-turn'),box=document.getElementById('turn-messages');
    btn.disabled=true;btn.textContent='Processing\u2026';
    box.hidden=true;
    document.getElementById('turn-msg-list').innerHTML='';
    document.getElementById('turn-continue-wrap').hidden=true;
    var csrf=document.getElementById('csrf-token').value;
    var gid=document.getElementById('game-id').value;
    fetch('/game/'+gid+'/turn',{
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':csrf,'X-Requested-With':'XMLHttpRequest'},
        body:new URLSearchParams(state.p).toString()
    }).then(function(r){
        return r.text().then(function(txt){
            var d;
            try { d=JSON.parse(txt); } catch(e){
                // Non-JSON response — most likely the session expired and PHP
                // redirected to the login page.
                if(r.status===200&&(txt.indexOf('<form')!==-1||txt.indexOf('/login')!==-1)){
                    throw new Error('SESSION_EXPIRED');
                }
                throw new Error('Server error (HTTP '+r.status+'): '+txt.substring(0,200));
            }
            // Refresh the CSRF token if the server rotated it
            if(d.csrf){
                var el=document.getElementById('csrf-token');
                if(el) el.value=d.csrf;
                var meta=document.querySelector('meta[name="csrf-token"]');
                if(meta) meta.setAttribute('content',d.csrf);
            }
            if(!r.ok && !d.error) d.error='Server error (HTTP '+r.status+').';
            return d;
        });
    }).then(function(d){
        if(d.error){
            if(d.code===419){
                showMsg([{t:'error',m:'Your form token expired. <a href="" onclick="location.reload();return false;" style="color:#ffe090;text-decoration:underline">Reload the page</a> and try again.'}],null);
                btn.disabled=false;btn.textContent='\u2694 End Turn';
                return;
            }
            showMsg([{t:'error',m:d.error}],null);
            btn.disabled=false;btn.textContent='\u2694 End Turn';
            return;
        }
        var msgs=(d.messages||[]).map(function(m){return{t:'info',m:m};});
        if(d.gameOver){
            msgs.unshift({t:'success',m:'&#127942; Game Over! '+(d.winnerName?'<strong>'+d.winnerName+'</strong> has won the realm!':'')});
        }
        showMsg(msgs, d.redirect||'/dashboard');
    }).catch(function(err){
        var msg=(err&&err.message==='SESSION_EXPIRED')
            ? 'Your session has expired. <a href="/login" style="color:#ffe090;text-decoration:underline">Please log in again</a> — your decisions up to this point have not been lost.'
            : 'Error: '+(err&&err.message?err.message:'Network error. Please try again.');
        showMsg([{t:'error',m:msg}],null);
        btn.disabled=false;btn.textContent='\u2694 End Turn';
    });
}

function showMsg(msgs,redirect){
    var box=document.getElementById('turn-messages');
    var list=document.getElementById('turn-msg-list');
    var contWrap=document.getElementById('turn-continue-wrap');
    var contBtn=document.getElementById('btn-continue-turn');
    list.innerHTML=msgs.map(function(m){
        return'<div class="turn-msg turn-msg-'+m.t+'">'+m.m+'</div>';
    }).join('');
    box.hidden=false;
    box.scrollIntoView({behavior:'smooth',block:'start'});
    if(redirect){
        contWrap.hidden=false;
        var fresh=contBtn.cloneNode(true);
        contBtn.parentNode.replaceChild(fresh,contBtn);
        fresh.addEventListener('click',function(){
            fresh.disabled=true;fresh.textContent='Loading\u2026';
            window.location.href=redirect;
        });
        fresh.focus();
    }
}

// ── Single delegated click handler (replaces all onclick= attributes) ──
document.addEventListener('click',function(e){
    var el=e.target.closest('[data-action]');
    if(!el)return;
    var action=el.dataset.action;
    if(action==='open-popup')  { openPopup(el.dataset.popup); }
    if(action==='close-popup') { closePopup(); }
    if(action==='advance-phase'){ advancePhase(el.dataset.phase); }
    if(action==='transaction')  { doTransaction(el.dataset.type); }
    if(action==='release-grain'){ doReleaseGrain(); }
    if(action==='set-tax')      { setTax(el.dataset.field,el.dataset.input,el.dataset.disp,el.dataset.cur); }
    if(action==='set-justice')  { setJustice(); }
    if(action==='end-turn')     { submitTurn(); }
});

// End-turn button (id-based, no onclick needed)
var endBtn=document.getElementById('btn-end-turn');
if(endBtn){ endBtn.addEventListener('click',submitTurn); }

// Overlay click to close
document.getElementById('popup-overlay').addEventListener('click',closePopup);

initHarvest();
})();
</script>

<?php endif; // isMyTurn ?>

<?php if ($canLeave ?? false): ?>
<script<?= defined('CSP_NONCE') ? ' nonce="'.CSP_NONCE.'"' : '' ?>>
(function(){
'use strict';
var leaveBtn    = document.getElementById('btn-leave-game');
var modal       = document.getElementById('leave-game-modal');
var cancelBtn   = document.getElementById('btn-leave-cancel');
var confirmBtn  = document.getElementById('btn-leave-confirm');
var modalBody   = document.getElementById('leave-modal-body');
var modalResult = document.getElementById('leave-modal-result');

if (!leaveBtn || !modal) { return; }

leaveBtn.addEventListener('click', function() {
    var isSolo          = leaveBtn.dataset.solo === '1';
    var abandonCount    = parseInt(leaveBtn.dataset.abandonCount)  || 0;
    var warnThreshold   = parseInt(leaveBtn.dataset.warnThreshold)  || 2;
    var penThreshold    = parseInt(leaveBtn.dataset.penaltyThreshold) || 3;
    var gameId          = leaveBtn.dataset.gameId;

    // Build the modal body message
    var html = '';
    if (isSolo) {
        html += '<p>You are the only human player in this game. Leaving will end the game against the computer players.</p>';
        html += '<p>No penalty will be applied.</p>';
    } else {
        html += '<p>Are you sure you want to leave this game? The game will continue without you.</p>';

        // Warn if they are approaching or at the penalty threshold
        var newCount = abandonCount + 1; // what it will be after this leave
        if (newCount >= penThreshold) {
            html += '<div class="leave-warn">&#9888; Warning: leaving this game will bring your early-leave count to <strong>' + newCount + '</strong>, '
                  + 'which meets the penalty threshold. Your active-game and game-creation limits will be reduced for a period of time.</div>';
        } else if (newCount >= warnThreshold) {
            var remaining = penThreshold - newCount;
            html += '<div class="leave-warn">&#9888; Note: you have left ' + abandonCount + ' multiplayer '
                  + (abandonCount === 1 ? 'game' : 'games') + ' early. Leaving <strong>'
                  + remaining + '</strong> more will result in a penalty.</div>';
        }
    }

    modalBody.innerHTML = html;
    modalResult.hidden  = true;
    modalResult.className = 'leave-modal-result';
    modalResult.textContent = '';
    confirmBtn.disabled = false;
    confirmBtn.textContent = 'Yes, Leave Game';
    modal.hidden = false;
    confirmBtn.focus();

    // Store gameId for the confirm handler
    confirmBtn.dataset.gameId = gameId;
});

cancelBtn.addEventListener('click', function() {
    modal.hidden = true;
});

// Close on Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && !modal.hidden) { modal.hidden = true; }
});

confirmBtn.addEventListener('click', function() {
    var gameId = confirmBtn.dataset.gameId;
    var csrf   = document.getElementById('csrf-token')
                 ? document.getElementById('csrf-token').value
                 : (document.querySelector('meta[name="csrf-token"]')
                    ? document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    : '');

    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Leaving\u2026';

    fetch('/game/' + gameId + '/leave', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-Token': csrf
        },
        body: ''
    }).then(function(r) {
        return r.text().then(function(txt) {
            var d;
            try { d = JSON.parse(txt); } catch(e) {
                if (r.status === 200 && (txt.indexOf('<form') !== -1 || txt.indexOf('/login') !== -1)) {
                    throw new Error('SESSION_EXPIRED');
                }
                throw new Error('Server error (HTTP ' + r.status + ')');
            }
            return d;
        });
    }).then(function(d) {
        if (d.error) {
            modalResult.className   = 'leave-modal-result lmr-error';
            modalResult.textContent = d.error;
            modalResult.hidden      = false;
            confirmBtn.disabled     = false;
            confirmBtn.textContent  = 'Yes, Leave Game';
            return;
        }
        if (d.warning) {
            modalResult.className   = 'leave-modal-result lmr-warn';
            modalResult.innerHTML   = '&#9888; ' + d.warning;
            modalResult.hidden      = false;
            // Brief pause so they see the warning, then redirect
            setTimeout(function() {
                window.location.href = d.redirect || '/dashboard';
            }, 3500);
        } else {
            window.location.href = d.redirect || '/dashboard';
        }
    }).catch(function(err) {
        var msg = (err && err.message === 'SESSION_EXPIRED')
            ? 'Your session has expired. Please <a href="/login" style="color:#ffb060">log in again</a>.'
            : 'Error: ' + (err && err.message ? err.message : 'Network error.');
        modalResult.className   = 'leave-modal-result lmr-error';
        modalResult.innerHTML   = msg;
        modalResult.hidden      = false;
        confirmBtn.disabled     = false;
        confirmBtn.textContent  = 'Yes, Leave Game';
    });
});

})();
</script>
<?php endif; ?>
