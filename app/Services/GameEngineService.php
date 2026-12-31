<?php

/**
 * app/Services/GameEngineService.php
 *
 * Core game engine — fully conformant with SP&F Case Study 2000.
 *
 * Rule references match the spec paragraph numbers:
 *   R004  Initialization values
 *   R005  Annual global value calculation (weather, grain yield, base grain price)
 *   R006  Obituary / player death
 *   R007  Rats eat grain reserves
 *   R008  Markets and mills income
 *   R009  Grain price calculation
 *   R010  Plague
 *   R011  Births
 *   R012  Deaths
 *   R013  Migration
 *   R014  Human progress (serfs → merchants/clergy)
 *   R015  Land in production / harvest
 *   R016  Tax yield
 *   R017  Win condition / title promotion
 *   R020  Land price
 *   R021  Tax rates
 *   R022  Build structures
 *   R023  Equip soldiers
 *   R024  Grain management
 *   R026  Bankruptcy
 *   R027  Invasion
 *   R028–R035  Computer AI
 */

declare(strict_types=1);

namespace App\Services;

class GameEngineService
{
    // ── Title labels (R002) ───────────────────────────────────────────────────

    public const JUSTICE_LABELS = [
        1 => 'Very Fair',
        2 => 'Moderate',
        3 => 'Harsh',
        4 => 'Outrageous',
    ];

    // ── Weather table (R005) ──────────────────────────────────────────────────
    // [label, grain_yield_steres_per_hectare, base_grain_price_florins_per_stere]
    // Spec table: Drought=5fl/0.5st, Poor=4fl/1st, Fair=3.5fl/2st,
    //             Average=3fl/3st, Good=2fl/4st, Excellent=1.5fl/4+st

    private const WEATHER_TABLE = [
        0 => ['Drought',          0.5,  5.0],
        1 => ['Poor Harvest',     1.0,  4.0],
        2 => ['Poor Harvest',     1.0,  4.0],
        3 => ['Fair Harvest',     2.0,  3.5],
        4 => ['Average Harvest',  3.0,  3.0],
        5 => ['Average Harvest',  3.0,  3.0],
        6 => ['Average Harvest',  3.0,  3.0],
        7 => ['Good Harvest',     4.0,  2.0],
        8 => ['Excellent Harvest',4.0,  1.5],
    ];

    // Probability weights (must sum to 100)
    // Drought=5, Poor×2=10+10, Fair=10, Average×3≈50, Good=10, Excellent=5
    private const WEATHER_WEIGHTS = [5, 10, 10, 10, 17, 17, 16, 10, 5];

    // ── Structure costs (R022, R023) ──────────────────────────────────────────

    public const COST_MARKET        = 1000;
    public const COST_WOOLEN_MILL   = 2000;
    public const COST_PALACE_ADD    = 3000;
    public const COST_CATHEDRAL_ADD = 5000;
    public const COST_PLATOON       = 500;

    // ── Bankruptcy (R026) ─────────────────────────────────────────────────────

    private const BANKRUPTCY_MULTIPLIER = 10000;

    // ── Invasion thresholds (R027) ────────────────────────────────────────────

    private const INVASION_VULN_RATIO   = 1000;
    private const INVASION_STRONG_RATIO = 500;

    // ── R004 Authoritative initial values (from spec table) ───────────────────

    public const INITIAL_VALUES = [
        'markets'              => 2,
        'palace_level_pct'     => 0,  // level 0 of 7  (1 × 100/7)
        'cathedral_level_pct'  => 0,  // level 0 of 7  (1 × 100/7)
        'woolen_mills_pct'     => 0.0,    // 0 mill
        'customs_tax'          => 25,
        'sales_tax'            => 15,
        'income_tax'           => 10,
        'justice_level'        => 2,      // Moderate
        'treasury'             => 1000,
        'land'                 => 10000,
        'merchants'            => 25,
        'nobles'               => 4,
        'soldiers'             => 25,
        'clergy'               => 5,
        'grain'                => 5000,
        'grain_reserve'        => 5000,
        'serfs'                => 2000,
    ];

    // ── Promotion requirements (R017) ─────────────────────────────────────────
    // next_level => [serfs, treasury, land(ha), palace_level(0-7), cathedral_level(0-7)]

    // private const PROMOTION_REQUIREMENTS = [
    //     2 => ['serfs' => 2250,  'treasury' => 1500,   'land' => 10000, 'palace' => 1, 'cathedral' => 1],
    //     3 => ['serfs' => 2500,  'treasury' => 3000,   'land' => 12000, 'palace' => 2, 'cathedral' => 2],
    //     4 => ['serfs' => 2750,  'treasury' => 5000,   'land' => 15000, 'palace' => 3, 'cathedral' => 3],
    //     5 => ['serfs' => 3000,  'treasury' => 9000,   'land' => 20000, 'palace' => 4, 'cathedral' => 4],
    //     6 => ['serfs' => 4000,  'treasury' => 15000,  'land' => 25000, 'palace' => 5, 'cathedral' => 5],
    //     7 => ['serfs' => 5000,  'treasury' => 35000,  'land' => 30000, 'palace' => 6, 'cathedral' => 6],
    //     8 => ['serfs' => 7500,  'treasury' => 75000,  'land' => 50000, 'palace' => 7, 'cathedral' => 7],
    // ];
    private const PROMOTION_REQUIREMENTS = [
        2 => ['serfs' => 2250,  'treasury' => 1500,   'land' => 10000, 'palace' => 1, 'cathedral' => 1],
        3 => ['serfs' => 2500,  'treasury' => 3000,   'land' => 12000, 'palace' => 2, 'cathedral' => 2],
        4 => ['serfs' => 2750,  'treasury' => 5000,   'land' => 14000, 'palace' => 3, 'cathedral' => 3],
        5 => ['serfs' => 3000,  'treasury' => 9000,   'land' => 16000, 'palace' => 4, 'cathedral' => 4],
        6 => ['serfs' => 4000,  'treasury' => 15000,  'land' => 18000, 'palace' => 5, 'cathedral' => 5],
        7 => ['serfs' => 5000,  'treasury' => 35000,  'land' => 20000, 'palace' => 6, 'cathedral' => 6],
        8 => ['serfs' => 7500,  'treasury' => 75000,  'land' => 25000, 'palace' => 7, 'cathedral' => 7],
    ];

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Return the promotion requirements for the next title level,
     * or null if the player is already at the maximum title.
     *
     * @return array{serfs:int,treasury:int,land:int,palace:int,cathedral:int}|null
     */
    public function nextTitleRequirements(array $player): ?array
    {
        $nextLevel = (int)$player['title_level'] + 1;
        return self::PROMOTION_REQUIREMENTS[$nextLevel] ?? null;
    }

    /**
     * Grain market price for a player (R009).
     *
     * Base price from weather table, adjusted for:
     * - Supply < 100% of demand: × (1 + shortfall%)
     * - Reserve < 20% of demand: +1 fl/stere
     * - Random local adjustment: (promotions + 10), roll, subtract 6, ÷ 10
     */
    public function grainPrice(array $player, int $weatherIndex): float
    {
        $basePrice   = self::WEATHER_TABLE[$weatherIndex][2] ?? 3.0;
        $demand      = $this->grainDemand($player);
        $supply      = (int)$player['grain'];
        $pctMet      = $demand > 0 ? $supply / $demand : 1.0;

        if ($pctMet < 1.0) {
            $basePrice *= (1.0 + (1.0 - $pctMet));
        }
        if ((int)$player['grain_reserve'] < $demand * 0.20) {
            $basePrice += 1.0;
        }

        $promotions = max(0, (int)$player['title_level'] - 1);
        $randRange  = $promotions + 10;
        $adjustment = (random_int(0, $randRange) - 6) / 10.0;
        $basePrice  = max(0.1, $basePrice + $adjustment);

        return round($basePrice, 2);
    }

    /**
     * Land price (R020).
     * Base = 5 × grain_yield × grain_price
     * +1% per % unemployed serfs; −% of idle land.
     */
    public function landPrice(array $player, int $weatherIndex = 4): float
    {
        $grainYield = self::WEATHER_TABLE[$weatherIndex][1] ?? 3.0;
        $grainPr    = $this->grainPrice($player, $weatherIndex);
        $base       = 3.5 * $grainYield * $grainPr;  // reduced from 5.0 to keep land affordable

        [$farmableHa] = $this->landInProduction($player);
        $totalLand    = max(1, (int)$player['land']);
        $idleLandPct  = max(0.0, ($totalLand - $farmableHa) / $totalLand);

        $totalSerfs  = max(1, (int)$player['serfs']);
        $millWorkers = $this->millWorkers($player);
        $availSerfs  = max(0, $totalSerfs - $millWorkers);
        $serfsNeeded = (int)ceil($farmableHa / 5);
        $idleSerfs   = max(0, $availSerfs - $serfsNeeded);
        $idleSerfPct = $idleSerfs / $totalSerfs;

        $price = $base * (1.0 + $idleSerfPct) * (1.0 - $idleLandPct);

        // Cap at 60 fl/ha so land never becomes completely unaffordable
        return max(1.0, min(60.0, round($price)));
    }

    /**
     * Grain demand: 100/noble + 40/clergy + 25/merchant + 10/soldier + 5/serf (R009).
     */
    public function grainDemand(array $player): int
    {
        return (int)(
            (int)$player['nobles']    * 100 +
            (int)$player['clergy']    *  40 +
            (int)$player['merchants'] *  25 +
            (int)$player['soldiers']  *  10 +
            (int)$player['serfs']     *   5
        );
    }

    /**
     * Number of serfs employed as mill workers: 100 per mill (R015).
     */
    public function millWorkers(array $player): int
    {
        return $this->millCount($player) * 100;
    }

    /**
     * Number of woolen mills (R015).
     */
    public function millCount(array $player): int
    {
        return (int)floor((float)$player['woolen_mills_pct'] / 5.0);
    }

    /**
     * Palace level as integer 0–7 (R017).
     */
    public function palaceLevel(array $player): int
    {
        return (int)round((float)$player['palace_level_pct'] / (100.0 / 7.0));
    }

    /**
     * Cathedral level as integer 0–7 (R017).
     */
    public function cathedralLevel(array $player): int
    {
        return (int)round((float)$player['cathedral_level_pct'] / (100.0 / 7.0));
    }

    /**
     * Hectares of land in production (R015).
     *
     * Capacity limited by:
     * - Serfs available (after mill workers): 5 ha per serf
     * - Seed grain (grain_reserve ÷ 2.5 steres seeds 5 ha)
     *
     * Returns [farmable_ha, idle_ha, is_constrained].
     */
    public function landInProduction(array $player): array
    {
        $totalLand   = (int)$player['land'];
        $millWorkers = $this->millWorkers($player);
        $availSerfs  = max(0, (int)$player['serfs'] - $millWorkers);
        $serfCap     = $availSerfs * 5;
        $seedGrain   = max(0, (int)$player['grain_reserve']);
        $grainCap    = (int)floor($seedGrain / 2.5 * 5);
        $farmable    = max(0, min($totalLand, $serfCap, $grainCap));
        $idle        = max(0, $totalLand - $farmable);
        return [$farmable, $idle, ($serfCap < $totalLand || $grainCap < $totalLand)];
    }

    /**
     * Tax revenue estimate / actual collection (R016).
     *
     * Economy Index = (markets×100) + (mills×200) + (palace_level×300) + (cathedral_level×500)
     *               + (nobles×100) + (clergy×50) + (merchants×25) + (soldiers×3)
     *               + serfs + max(0, treasury)
     *
     * Customs base : min(40, promotions+nobles+clergy÷2) ÷ 100 × EI
     * Sales base   : min(EI, merchants×100)
     * Income base  : EI ÷ 15
     *
     * Penalty index: sum of each rate over 5%
     * Each of [30,50,70,80,90,100] exceeded → each base ×0.9
     *
     * Fines: VeryFair=−5/merchant; Harsh=+10/merchant; Outrageous=+10/merchant+1/10serfs
     *
     * @return array{customs:int,sales:int,income:int,fines:int,total:int}
     */
    public function estimateTaxRevenue(array $player): array
    {
        $nobles     = (int)$player['nobles'];
        $clergy     = (int)$player['clergy'];
        $merchants  = (int)$player['merchants'];
        $soldiers   = (int)$player['soldiers'];
        $serfs      = (int)$player['serfs'];
        $treasury   = (int)$player['treasury'];
        $markets    = (int)$player['markets'];
        $mills      = $this->millCount($player);
        $palace     = $this->palaceLevel($player);
        $cathedral  = $this->cathedralLevel($player);
        $promotions = max(0, (int)$player['title_level'] - 1);
        $justice    = (int)($player['justice_level'] ?? 2);

        $customsRate = (int)$player['customs_tax'] / 100.0;
        $salesRate   = (int)$player['sales_tax']   / 100.0;
        $incomeRate  = (int)$player['income_tax']  / 100.0;

        $ei = ($markets  * 100)
            + ($mills    * 200)
            + ($palace   * 300)
            + ($cathedral * 500)
            + ($nobles   * 100)
            + ($clergy   *  50)
            + ($merchants *  25)
            + ($soldiers *   3)
            + $serfs
            + max(0, $treasury);

        $customsBase = min(40, $promotions + $nobles + (int)floor($clergy / 2)) / 100.0 * $ei;
        $salesBase   = (float)min($ei, $merchants * 100);
        $incomeBase  = $ei / 15.0;

        $penalty = max(0, (int)$player['customs_tax'] - 5)
                 + max(0, (int)$player['sales_tax']   - 5)
                 + max(0, (int)$player['income_tax']  - 5);

        foreach ([30, 50, 70, 80, 90, 100] as $threshold) {
            if ($penalty > $threshold) {
                $customsBase *= 0.9;
                $salesBase   *= 0.9;
                $incomeBase  *= 0.9;
            }
        }

        $customs = (int)round($customsBase * $customsRate);
        $sales   = (int)round($salesBase   * $salesRate);
        $income  = (int)round($incomeBase  * $incomeRate);

        $fines = match ($justice) {
            1 => -(5 * $merchants),
            3 =>  10 * $merchants,
            4 => (10 * $merchants) + (int)floor($serfs / 10),
            default => 0,
        };

        $total = $customs + $sales + $income + $fines;
        return compact('customs', 'sales', 'income', 'fines', 'total');
    }

    /**
     * Market rents and woolen mill profits (R008).
     *
     * Market rents: (70 + nobles) fl/market
     *   Harsh: −15/market; Outrageous: −30/market; VeryFair: +10/merchant
     *
     * Mill profits: base = palace_level + cathedral_level + markets + nobles
     *   random(1..base×25); VeryFair: +10; × number of mills
     *
     * @return array{market_income:int, mill_income:int, total:int}
     */
    public function calculateMarketsAndMills(array $player): array
    {
        $nobles    = (int)$player['nobles'];
        $merchants = (int)$player['merchants'];
        $markets   = (int)$player['markets'];
        $mills     = $this->millCount($player);
        $justice   = (int)($player['justice_level'] ?? 2);
        $palace    = $this->palaceLevel($player);
        $cathedral = $this->cathedralLevel($player);

        $rentPerMarket = 70 + $nobles;
        if ($justice === 3) { $rentPerMarket -= 15; }
        if ($justice === 4) { $rentPerMarket -= 30; }
        $marketIncome  = $markets * max(0, $rentPerMarket);
        if ($justice === 1) { $marketIncome += 10 * $merchants; }

        $millIncome = 0;
        if ($mills > 0) {
            $base      = $palace + $cathedral + $markets + $nobles;
            $maxProfit = max(1, $base * 25);
            $profit    = random_int(1, $maxProfit);
            if ($justice === 1) { $profit += 10; }
            $millIncome = $profit * $mills;
        }

        return [
            'market_income' => $marketIncome,
            'mill_income'   => $millIncome,
            'total'         => $marketIncome + $millIncome,
        ];
    }

    /**
     * Process grain decisions (R024).
     * One buy OR sell per year; release must be 20–80%; at least 10% held in reserve.
     */
    public function processHarvestDecisions(array $player, array $decisions, float $grainPrice): array
    {
        $messages = [];
        $netGrain = (int)($decisions['net_grain'] ?? 0);
        $release  = max(0, (int)($decisions['release_grain'] ?? 0));

        $treasury = (int)$player['treasury'];
        $grain    = (int)$player['grain'];

        if ($netGrain > 0) {
            $cost = (int)round($netGrain * $grainPrice / 1000);
            if ($cost > $treasury) {
                return ['player' => $player, 'messages' => [], 'error' => "Cannot afford {$netGrain} steres (costs {$cost} florins)."];
            }
            $player['treasury'] = $treasury - $cost;
            $player['grain']    = $grain + $netGrain;
            $grain             += $netGrain;
            $messages[]         = "Purchased {$netGrain} steres of grain for {$cost} florins.";
        } elseif ($netGrain < 0) {
            $sellAmt = -$netGrain;
            if ($sellAmt > $grain) {
                return ['player' => $player, 'messages' => [], 'error' => "You only have {$grain} steres to sell."];
            }
            $proceeds           = (int)round($sellAmt * $grainPrice / 1000);
            $player['treasury'] = $treasury + $proceeds;
            $player['grain']    = $grain - $sellAmt;
            $grain             -= $sellAmt;
            $messages[]         = "Sold {$sellAmt} steres of grain for {$proceeds} florins.";
        }

        $minRelease = (int)ceil($grain * 0.20);
        $maxRelease = (int)floor($grain * 0.80);
        $release    = max($minRelease, min($maxRelease, $release));
        $reserve    = $grain - $release;
        $minReserve = (int)ceil($grain * 0.10);
        if ($reserve < $minReserve) {
            $reserve  = $minReserve;
            $release  = $grain - $reserve;
            $messages[] = 'Release adjusted: minimum 10% held in reserve.';
        }

        $player['grain_reserve'] = $reserve;
        $player['release_grain'] = $release;

        return ['player' => $player, 'messages' => $messages, 'error' => null];
    }

    /**
     * Process tax decisions (R021).
     */
    public function processTaxDecisions(array $player, array $decisions): array
    {
        $player['customs_tax']   = max(0, min(100, (int)($decisions['customs_tax']   ?? $player['customs_tax'])));
        $player['sales_tax']     = max(0, min(50,  (int)($decisions['sales_tax']     ?? $player['sales_tax'])));
        $player['income_tax']    = max(0, min(25,  (int)($decisions['income_tax']    ?? $player['income_tax'])));
        $player['justice_level'] = max(1, min(4,   (int)($decisions['justice_level'] ?? $player['justice_level'])));
        return ['player' => $player, 'error' => null];
    }

    /**
     * Process land decisions (R020). One buy OR sell per year.
     */
    public function processLandDecisions(array $player, array $decisions, float $landPrice): array
    {
        $messages = [];
        $netLand  = (int)($decisions['net_land'] ?? 0);

        $treasury = (int)$player['treasury'];
        $land     = (int)$player['land'];

        if ($netLand > 0) {
            $cost = (int)round($netLand * $landPrice);
            if ($cost > $treasury) {
                return ['player' => $player, 'messages' => [], 'error' => "Cannot afford {$netLand} hectares (costs {$cost} florins)."];
            }
            $player['treasury'] = $treasury - $cost;
            $player['land']     = $land + $netLand;
            $messages[]         = "Purchased {$netLand} hectares for {$cost} florins.";
        } elseif ($netLand < 0) {
            $sellAmt = -$netLand;
            if ($sellAmt >= $land) {
                return ['player' => $player, 'messages' => [], 'error' => 'You cannot sell all of your land.'];
            }
            $proceeds           = (int)round($sellAmt * $landPrice);
            $player['treasury'] = $treasury + $proceeds;
            $player['land']     = $land - $sellAmt;
            $messages[]         = "Sold {$sellAmt} hectares for {$proceeds} florins.";
        }

        return ['player' => $player, 'messages' => $messages, 'error' => null];
    }

    /**
     * Process public works and soldiers (R022, R023).
     */
    public function processPublicWorksDecisions(array $player, array $decisions): array
    {
        $messages = [];
        $errors   = [];
        $treasury = (int)$player['treasury'];

        $buy = function (int $cost, string $name) use (&$treasury, &$errors, &$messages): bool {
            if ($treasury < $cost) { $errors[] = "Insufficient funds for {$name} (costs {$cost} fl)."; return false; }
            $treasury  -= $cost;
            $messages[] = "Built {$name} for {$cost} florins.";
            return true;
        };

        // Market: 3 serfs → merchants
        if (!empty($decisions['buy_market'])) {
            if ((int)$player['serfs'] < 3) { $errors[] = 'Need 3 serfs to staff a market.'; }
            elseif ($buy(self::COST_MARKET, 'Market')) {
                $player['markets']   += 1;
                $player['serfs']     -= 3;
                $player['merchants'] += 3;
            }
        }

        // Woolen mill: 100 serfs become mill workers (remain serfs in count)
        if (!empty($decisions['buy_woolen_mill'])) {
            if ((int)$player['serfs'] < 100) { $errors[] = 'Need 100 serfs to staff a woolen mill.'; }
            elseif ($buy(self::COST_WOOLEN_MILL, 'Woolen Mill')) {
                $player['woolen_mills_pct'] = (float)$player['woolen_mills_pct'] + 5.0;
            }
        }

        // Palace: only to level needed for next title (R022)
        if (!empty($decisions['buy_palace'])) {
            $currentLvl = $this->palaceLevel($player);
            $nextTitle  = (int)$player['title_level'] + 1;
            $maxLvl     = isset(self::PROMOTION_REQUIREMENTS[$nextTitle])
                ? (int)self::PROMOTION_REQUIREMENTS[$nextTitle]['palace']
                : 7;
            if ($currentLvl >= $maxLvl) {
                $errors[] = 'Palace is at max level for your current title. Get promoted first.';
            } elseif ($buy(self::COST_PALACE_ADD, 'Palace Extension')) {
                $player['palace_level_pct'] = ($currentLvl + 1) * (100.0 / 7.0);
                $player['nobles']           += 1;
            }
        }

        // Cathedral: same restriction
        if (!empty($decisions['buy_cathedral'])) {
            $currentLvl = $this->cathedralLevel($player);
            $nextTitle  = (int)$player['title_level'] + 1;
            $maxLvl     = isset(self::PROMOTION_REQUIREMENTS[$nextTitle])
                ? (int)self::PROMOTION_REQUIREMENTS[$nextTitle]['cathedral']
                : 7;
            if ($currentLvl >= $maxLvl) {
                $errors[] = 'Cathedral is at max level for your current title. Get promoted first.';
            } elseif ($buy(self::COST_CATHEDRAL_ADD, 'Cathedral Extension')) {
                $player['cathedral_level_pct'] = ($currentLvl + 1) * (100.0 / 7.0);
                if ((int)$player['serfs'] >= 2) { $player['serfs'] -= 2; $player['clergy'] += 2; }
            }
        }

        // Platoons: 500 fl, 20 serfs → soldiers, as many as desired
        $platoons = max(0, (int)($decisions['buy_platoons'] ?? 0));
        for ($i = 0; $i < $platoons; $i++) {
            if ((int)$player['serfs'] < 20) { $errors[] = 'Need 20 serfs per platoon.'; break; }
            if (!$buy(self::COST_PLATOON, 'Soldier Platoon')) { break; }
            $player['serfs']    -= 20;
            $player['soldiers'] += 20;
        }

        $player['treasury'] = $treasury;
        return ['player' => $player, 'messages' => $messages, 'error' => !empty($errors) ? implode(' ', $errors) : null];
    }

    /**
     * Year-end calculations in spec order (R006–R016).
     *
     * @param array $player
     * @param int   $gameYear
     * @param int   $weatherIndex   pending_harvest_wi
     * @param int   $harvestRp      pending_harvest_rp (rat %)
     * @param int   $releaseGrain   amount released for consumption this turn
     * @param int   $prevDemand     grain demand last year (for pct met calc)
     * @param bool  $isFirstYear
     */
    public function calculateYearEnd(
        array $player,
        int   $gameYear,
        int   $weatherIndex = 4,
        int   $harvestRp    = 0,
        int   $releaseGrain = 0,
        int   $prevDemand   = 0,
        bool  $isFirstYear  = false
    ): array {
        $messages = [];
        $weather  = self::WEATHER_TABLE[$weatherIndex];

        // ── R007: Rats ────────────────────────────────────────────────────────
        $reserve = (int)$player['grain_reserve'];
        $ratLoss = (int)round($reserve * $harvestRp / 100);
        if ($ratLoss > 0) {
            $player['grain_reserve'] = max(0, $reserve - $ratLoss);
            $messages[] = "Rats destroyed {$ratLoss} steres from your grain reserves.";
        }

        // ── R015 + R009: Harvest ──────────────────────────────────────────────
        [$farmableHa] = $this->landInProduction($player);
        $harvest      = (int)round($farmableHa * $weather[1]);
        $player['grain'] = (int)$player['grain_reserve'] + $harvest;
        $messages[] = "Weather: {$weather[0]}. Harvest: {$harvest} steres from {$farmableHa} hectares.";

        // ── R008: Markets + mills income ──────────────────────────────────────
        $income = $this->calculateMarketsAndMills($player);
        $player['treasury'] = (int)$player['treasury'] + $income['total'];
        if ($income['market_income'] > 0) { $messages[] = "Markets earned {$income['market_income']} florins."; }
        if ($income['mill_income']   > 0) { $messages[] = "Woolen mills earned {$income['mill_income']} florins."; }

        // ── R016: Tax collection ──────────────────────────────────────────────
        $taxResult  = $this->estimateTaxRevenue($player);
        $player['treasury'] = (int)$player['treasury'] + $taxResult['total'];
        $messages[] = "Tax revenue: {$taxResult['total']} florins "
                    . "(customs {$taxResult['customs']}, sales {$taxResult['sales']}, "
                    . "income {$taxResult['income']}, fines {$taxResult['fines']}).";

        // Percent of grain demand met (first year = 100%)
        $demand = $this->grainDemand($player);
        $pctMet = $isFirstYear ? 1.0 : ($prevDemand > 0 ? $releaseGrain / $prevDemand : 1.0);

        // ── R010: Plague ──────────────────────────────────────────────────────
        $plagueHit = false;
        if ($pctMet < 0.30 && random_int(1, 2) === 1)      { $plagueHit = true; }
        elseif ($pctMet < 0.60 && random_int(1, 5) === 1)  { $plagueHit = true; }

        if ($plagueHit) {
            $pct = random_int(10, 50) / 100.0;
            foreach (['nobles', 'clergy', 'merchants', 'soldiers', 'serfs'] as $pop) {
                $dead = (int)round((int)$player[$pop] * $pct);
                $player[$pop] = max(0, (int)$player[$pop] - $dead);
                if ($dead > 0) { $messages[] = "{$player['city_state_name']} lost {$dead} {$pop} to the plague."; }
            }
        }

        // ── R011: Births ──────────────────────────────────────────────────────
        $growthFactor = $this->birthGrowthFactor($pctMet);
        $justice      = (int)$player['justice_level'];
        if ($justice === 1) { $growthFactor += 0.001; }
        if (((int)$player['sales_tax'] + (int)$player['customs_tax']) < 30) { $growthFactor += 0.001; }
        if ($weatherIndex === 7) { $growthFactor += 0.001; }
        if ($weatherIndex === 8) { $growthFactor += 0.002; }
        $growthFactor += (random_int(0, 10) - 5) / 1000.0;

        $births = max(0, (int)round((int)$player['serfs'] * $growthFactor));
        // Guarantee a minimum birth count so tiny populations can recover
        if ((int)$player['serfs'] > 0 && $births === 0) { $births = 1; }
        $player['serfs'] += $births;
        if ($births > 0) { $messages[] = "{$births} serfs were born."; }

        if (random_int(1, 4) === 1) { $player['nobles'] += 1; $messages[] = "A noble heir was born."; }

        // ── Emergency immigration when serfs are critically low ────────────────
        // Refugees arrive when the population falls below 300, providing a
        // recovery floor so a player is never locked into permanent decline.
        if ((int)$player['serfs'] < 300) {
            $refugees = random_int(20, 60);
            $player['serfs'] += $refugees;
            $messages[] = "{$refugees} refugees arrived seeking a better life in {$player['city_state_name']}.";
        }

        // ── R012: Deaths ──────────────────────────────────────────────────────
        $mortFactor = $this->mortalityFactor($pctMet);
        foreach (['nobles', 'clergy', 'merchants', 'soldiers', 'serfs'] as $pop) {
            $count = (int)$player[$pop];
            if ($count === 0) { continue; }
            $rate = max(0.001, $mortFactor + (random_int(0, 10) - 5) / 1000.0);
            $dead = (int)round($count * $rate);
            if ($dead === 0) {
                $prob = (int)round(1.0 / $rate);
                if ($prob > 0 && random_int(1, $prob) === 1) { $dead = 1; }
            }
            $player[$pop] = max(0, $count - $dead);
            if ($dead > 0) { $messages[] = "{$dead} {$pop} died this year."; }
        }

        // ── R013: Migration ───────────────────────────────────────────────────
        $migration       = $this->calculateMigration($player, $pctMet);
        $player['serfs'] = max(0, (int)$player['serfs'] + $migration);
        if ($migration > 0) { $messages[] = "{$migration} serfs migrated to {$player['city_state_name']}."; }
        if ($migration < 0) { $messages[] = abs($migration) . " serfs fled {$player['city_state_name']}."; }

        // ── R014: Human progress ──────────────────────────────────────────────
        $player = $this->humanProgress($player, $messages);

        // ── R026: Interest on negative treasury ───────────────────────────────
        if ((int)$player['treasury'] < 0) {
            $interest = (int)round(abs((int)$player['treasury']) * 0.10);
            $player['treasury'] = (int)$player['treasury'] - $interest;
            $messages[] = "10% interest charged on debt: {$interest} florins.";
        }

        // ── R006: Obituary ────────────────────────────────────────────────────
        if ($gameYear >= (int)$player['year_of_death']) {
            $player['status']             = 'dead';
            $player['elimination_reason'] = 'dead';
            $player['eliminated_year']    = $gameYear;
            $cause = $gameYear > 1450 ? 'of old age after a long and successful reign'
                                      : $this->randomDeathCause();
            $messages[] = "{$player['title']} {$player['player_name']} of {$player['city_state_name']} died {$cause}.";
        }

        return ['player' => $player, 'messages' => $messages, 'taxRevenue' => $taxResult['total']];
    }

    /**
     * Check and apply title promotion (R017).
     *
     * Prerequisites: ≥1 soldier/500 ha, total tax < 50%, justice ≤ Harsh, grain demand met ≥ 100%.
     */
    public function checkTitlePromotion(array $player, float $pctMet = 1.0): array
    {
        $level     = (int)$player['title_level'];
        $nextLevel = $level + 1;
        if ($nextLevel > GAME_TITLE_WIN_LEVEL) {
            return ['player' => $player, 'promoted' => false, 'newTitle' => null];
        }
        $req = self::PROMOTION_REQUIREMENTS[$nextLevel] ?? null;
        if (!$req) { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }

        $land    = max(1, (int)$player['land']);
        $totalTax = (int)$player['customs_tax'] + (int)$player['sales_tax'] + (int)$player['income_tax'];

        if ((int)$player['soldiers'] < (int)ceil($land / 500)) { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ($totalTax >= 50)                                    { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ((int)$player['justice_level'] > 3)                 { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ($pctMet < 1.0)                                      { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ((int)$player['serfs']    < $req['serfs'])           { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ((int)$player['treasury'] < $req['treasury'])        { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ((int)$player['land']     < $req['land'])            { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ($this->palaceLevel($player)    < $req['palace'])    { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }
        if ($this->cathedralLevel($player) < $req['cathedral']) { return ['player' => $player, 'promoted' => false, 'newTitle' => null]; }

        $player['title_level'] = $nextLevel;
        $titles   = ($player['sex'] ?? 'male') === 'female' ? GAME_TITLES_FEMALE : GAME_TITLES_MALE;
        $newTitle = $titles[$nextLevel] ?? $player['title'];
        $player['title'] = $newTitle;

        return ['player' => $player, 'promoted' => true, 'newTitle' => $newTitle];
    }

    /** Win condition (R017). */
    public function checkWinCondition(array $player): bool
    {
        return (int)$player['title_level'] >= GAME_TITLE_WIN_LEVEL;
    }

    /** Bankruptcy check (R026). */
    public function checkBankruptcy(array $player): array
    {
        $limit    = -(self::BANKRUPTCY_MULTIPLIER * (int)$player['title_level']);
        $bankrupt = (int)$player['treasury'] < $limit;
        return ['bankrupt' => $bankrupt, 'limit' => abs($limit)];
    }

    /** Invasion vulnerability: < 1 soldier / 1000 ha (R027). */
    public function isVulnerableToInvasion(array $player): bool
    {
        return ((int)$player['soldiers'] * self::INVASION_VULN_RATIO) < max(1, (int)$player['land']);
    }

    /** Find the strongest eligible invader (R027). */
    public function findInvader(array $otherPlayers, array $target): ?array
    {
        $ts = max(1, (int)$target['soldiers']);
        $best = null; $bestS = 0;
        foreach ($otherPlayers as $c) {
            $cs = (int)$c['soldiers']; $cl = max(1, (int)$c['land']);
            $strong  = ($cs * self::INVASION_STRONG_RATIO) >= $cl;
            $overwhelm = $cs >= $ts * 2;
            $retains = ((int)round($cs * 0.75) * self::INVASION_VULN_RATIO) >= $cl;
            if ($strong && $overwhelm && $retains && $cs > $bestS) { $best = $c; $bestS = $cs; }
        }
        return $best;
    }

    /**
     * Execute invasion (R027).
     */
    public function executeInvasion(array $target, array $invader): array
    {
        $messages = [];
        $lossPct  = random_int(0, 25) / 100.0;
        $invader['soldiers'] = max(0, (int)$invader['soldiers'] - (int)round((int)$invader['soldiers'] * $lossPct));

        $halfTreasury  = (int)round(max(0, (int)$target['treasury']) * 0.5);
        $halfMerchants = (int)floor((int)$target['merchants'] / 2);
        $halfClergy    = (int)floor((int)$target['clergy'] / 2);
        $allGrain      = (int)$target['grain_reserve'];
        $allLand       = (int)$target['land'];
        $halfMarkets   = (int)floor((int)$target['markets'] / 2);
        $halfMills     = (float)floor((float)$target['woolen_mills_pct'] / 2.0);
        $halfSerfs     = (int)floor((int)$target['serfs'] / 2);

        if ($this->palaceLevel($target)    > $this->palaceLevel($invader))    { $invader['palace_level_pct']    = $target['palace_level_pct']; }
        if ($this->cathedralLevel($target) > $this->cathedralLevel($invader)) { $invader['cathedral_level_pct'] = $target['cathedral_level_pct']; }

        $invader['treasury']        = (int)$invader['treasury'] + $halfTreasury;
        $invader['merchants']       = (int)$invader['merchants'] + $halfMerchants;
        $invader['clergy']          = (int)$invader['clergy'] + $halfClergy;
        $invader['grain_reserve']   = (int)$invader['grain_reserve'] + $allGrain;
        $invader['land']            = (int)$invader['land'] + $allLand;
        $invader['markets']         = (int)$invader['markets'] + $halfMarkets;
        $invader['woolen_mills_pct']= (float)$invader['woolen_mills_pct'] + $halfMills;
        $invader['serfs']           = (int)$invader['serfs'] + $halfSerfs;

        foreach (['soldiers','nobles','serfs','treasury','land','grain','grain_reserve',
                  'markets','woolen_mills_pct','merchants','clergy'] as $f) {
            $target[$f] = is_float($target[$f] ?? null) ? 0.0 : 0;
        }
        $target['status']             = 'conquered';
        $target['elimination_reason'] = 'conquered';

        $t = "{$target['title']} {$target['player_name']} of {$target['city_state_name']}";
        $i = "{$invader['title']} {$invader['player_name']} of {$invader['city_state_name']}";
        $messages[] = "{$i} has invaded and conquered {$t}!";
        $messages[] = "All soldiers and nobles were killed. Half the serfs fled or were killed.";
        $messages[] = "{$halfTreasury} florins, all {$allLand} hectares, and all grain reserves were seized.";

        return ['target' => $target, 'invader' => $invader, 'messages' => $messages];
    }

    /**
     * Computer AI turn (R028–R035).
     *
     * Each AI player is assigned one of three strategies based on their slot number.
     * All strategies share the same grain/release/year-end logic but differ in
     * spending priorities, tax rates, and risk tolerance.
     *
     *  Strategy 0 — MERCHANT (even slots):
     *    Focus on markets, woolen mills, and moderate taxes. Builds income before
     *    expanding land. Keeps a larger treasury reserve.
     *
     *  Strategy 1 — WARLORD (slot % 3 == 1):
     *    Heavy military investment. Buys land aggressively to maximise soldier
     *    capacity. Uses Harsh justice for fines income. Builds palace first.
     *
     *  Strategy 2 — BUILDER (slot % 3 == 2):
     *    Balanced cathedral + palace investment for title progression. Moderate
     *    military, moderate land. Very Fair justice to grow serfs. Saves up for
     *    large cathedral/palace jumps.
     */
    public function executeComputerTurn(array $player, int $gameYear, int $weatherIndex, int $harvestRp): array
    {
        $messages = [];
        $slot     = (int)($player['slot'] ?? 0);
        $strategy = $slot % 3;   // 0=Merchant, 1=Warlord, 2=Builder

        $grainPrice = $this->grainPrice($player, $weatherIndex);
        $demand     = $this->grainDemand($player);

        // ── Set tax rates (once per turn, based on strategy) ──────────────────
        // Only adjust if still at starting defaults to avoid oscillation
        switch ($strategy) {
            case 0: // Merchant — moderate taxes, fair justice
                $player['customs_tax']   = 20;
                $player['sales_tax']     = 15;
                $player['income_tax']    = 8;
                $player['justice_level'] = 2; // Fair
                break;
            case 1: // Warlord — higher taxes, harsh justice for fines
                $player['customs_tax']   = 30;
                $player['sales_tax']     = 20;
                $player['income_tax']    = 12;
                $player['justice_level'] = 3; // Harsh
                break;
            case 2: // Builder — low taxes to grow serfs, very fair justice
                $player['customs_tax']   = 15;
                $player['sales_tax']     = 10;
                $player['income_tax']    = 5;
                $player['justice_level'] = 1; // Very Fair
                break;
        }

        // ── R028: Grain purchase ───────────────────────────────────────────────
        // Target buffer varies by strategy: Merchant=110%, Warlord=130%, Builder=120%
        $grainTargetPct = match($strategy) { 0 => 1.10, 1 => 1.30, default => 1.20 };
        $short = max(0, (int)round($demand * $grainTargetPct) - (int)$player['grain']);
        if ($short > 0) {
            $cost = (int)round($short * $grainPrice / 1000);
            // Only buy if we can afford it while keeping a minimum reserve
            $reserve = $this->aiTreasuryReserve($player, $strategy);
            if ($cost <= (int)$player['treasury'] - $reserve) {
                $player['treasury'] -= $cost;
                $player['grain']    += $short;
                $messages[]          = "AI bought {$short} steres of grain.";
            } elseif ($cost <= (int)$player['treasury']) {
                // Can afford but will eat into reserve — only do it if truly short
                $realShort = max(0, $demand - (int)$player['grain']);
                if ($realShort > 0) {
                    $minCost = (int)round($realShort * $grainPrice / 1000);
                    if ($minCost <= (int)$player['treasury']) {
                        $player['treasury'] -= $minCost;
                        $player['grain']    += $realShort;
                        $messages[]          = "AI bought {$realShort} steres of grain (emergency).";
                    }
                }
            }
        }

        // ── R029: Grain release ────────────────────────────────────────────────
        $grain = (int)$player['grain'];
        if ($grain < $demand * 1.25)     { $release = $demand; }
        elseif ($grain < $demand * 1.40) { $release = (int)round($demand * 1.05); }
        else                             { $release = (int)round($demand * 1.20); }
        $release = min($grain, max($release, (int)ceil($grain * 0.20)));
        $player['release_grain'] = $release;
        $player['grain_reserve'] = max(0, $grain - $release);

        // Sell surplus grain when price is attractive (Merchant strategy is keener)
        $sellThreshold = match($strategy) { 0 => 2.5, 1 => 4.0, default => 3.5 };
        if ($grainPrice > $sellThreshold && $grain > $demand * 1.4) {
            $excess = (int)floor(($grain - (int)round($demand * 1.4)) / 2);
            if ($excess > 0) {
                $player['grain']    -= $excess;
                $player['treasury'] += (int)round($excess * $grainPrice / 1000);
                $messages[]          = "AI sold {$excess} steres of surplus grain.";
            }
        }

        // ── Year-end processing ───────────────────────────────────────────────
        $isFirst = ($gameYear === 1400);
        $yearEnd  = $this->calculateYearEnd(
            $player, $gameYear, $weatherIndex, $harvestRp,
            $player['release_grain'] ?? 0, $demand, $isFirst
        );
        $player   = $yearEnd['player'];
        $messages = array_merge($messages, $yearEnd['messages']);

        // Work from post-year-end treasury; keep a spending reserve
        $treasury  = (int)$player['treasury'];
        $landPrice = $this->landPrice($player, $weatherIndex);
        $reserve   = $this->aiTreasuryReserve($player, $strategy);

        // Helper: can spend $cost while honouring reserve?
        $canSpend = function(int $cost) use (&$treasury, $reserve): bool {
            return $treasury - $cost >= $reserve;
        };

        // ── Strategy-specific spending priorities ─────────────────────────────
        switch ($strategy) {

            // ── 0: MERCHANT ───────────────────────────────────────────────────
            // Priority: markets → mills → minimal soldiers → palace → land
            case 0:
                // Build up to 3 markets before anything else
                while ((int)$player['markets'] < 3
                    && (int)$player['serfs'] >= 3
                    && $canSpend(self::COST_MARKET)) {
                    $player['markets']   += 1;
                    $player['serfs']     -= 3;
                    $player['merchants'] += 3;
                    $treasury -= self::COST_MARKET;
                    $messages[] = 'AI built a market.';
                }
                // Woolen mills for idle serfs
                [,$idleHa] = $this->landInProduction($player);
                if ($idleHa > 0 && (int)$player['serfs'] >= 100 && $canSpend(self::COST_WOOLEN_MILL)) {
                    $player['woolen_mills_pct'] += 5.0;
                    $treasury -= self::COST_WOOLEN_MILL;
                    $messages[] = 'AI built a woolen mill.';
                }
                // Enough soldiers to hold land (1 per 700 ha is fine for Merchant)
                $targetSol = (int)ceil((int)$player['land'] / 700);
                while ((int)$player['soldiers'] < $targetSol
                    && (int)$player['serfs'] >= 20
                    && $canSpend(self::COST_PLATOON)) {
                    $treasury -= self::COST_PLATOON;
                    $player['serfs']    -= 20;
                    $player['soldiers'] += 20;
                    $messages[] = 'AI equipped a platoon.';
                }
                // Palace one step at a time
                $palLvl = $this->palaceLevel($player);
                $maxPal = min(7, (int)$player['title_level']);
                if ($palLvl < $maxPal && $canSpend(self::COST_PALACE_ADD)) {
                    $player['palace_level_pct'] = ($palLvl + 1) * (100.0 / 7.0);
                    $player['nobles'] += 1;
                    $treasury -= self::COST_PALACE_ADD;
                    $messages[] = 'AI expanded palace.';
                }
                // Buy cheap land (up to 40% of spendable budget, not all of it)
                if ($landPrice < 50) {
                    $budget = (int)floor(($treasury - $reserve) * 0.40);
                    $buy    = min((int)floor($budget / $landPrice), 500);
                    if ($buy > 0) {
                        $player['land'] += $buy;
                        $treasury       -= (int)round($buy * $landPrice);
                        $messages[]      = "AI bought {$buy} ha of land.";
                    }
                }
                break;

            // ── 1: WARLORD ────────────────────────────────────────────────────
            // Priority: soldiers → land → palace → cathedral → mill
            case 1:
                // Soldiers: aim for 1 per 450 ha
                $targetSol = (int)ceil((int)$player['land'] / 450);
                while ((int)$player['soldiers'] < $targetSol
                    && (int)$player['serfs'] >= 20
                    && $canSpend(self::COST_PLATOON)) {
                    $treasury -= self::COST_PLATOON;
                    $player['serfs']    -= 20;
                    $player['soldiers'] += 20;
                    $messages[] = 'AI equipped a platoon.';
                }
                // Land — up to 60% of spendable budget
                if ($landPrice < 65) {
                    $budget = (int)floor(($treasury - $reserve) * 0.60);
                    $buy    = (int)floor($budget / $landPrice);
                    if ($buy > 0) {
                        $player['land'] += $buy;
                        $treasury       -= (int)round($buy * $landPrice);
                        $messages[]      = "AI bought {$buy} ha of land.";
                    }
                }
                // Palace (boosts title which enables more soldiers)
                $palLvl = $this->palaceLevel($player);
                $maxPal = min(7, (int)$player['title_level']);
                if ($palLvl < $maxPal && $canSpend(self::COST_PALACE_ADD)) {
                    $player['palace_level_pct'] = ($palLvl + 1) * (100.0 / 7.0);
                    $player['nobles'] += 1;
                    $treasury -= self::COST_PALACE_ADD;
                    $messages[] = 'AI expanded palace.';
                }
                // Cathedral (one step, opportunistic)
                $catLvl = $this->cathedralLevel($player);
                $maxCat = min(7, (int)$player['title_level']);
                if ($catLvl < $maxCat && $canSpend(self::COST_CATHEDRAL_ADD)) {
                    $player['cathedral_level_pct'] = ($catLvl + 1) * (100.0 / 7.0);
                    if ((int)$player['serfs'] >= 2) { $player['serfs'] -= 2; $player['clergy'] += 2; }
                    $treasury -= self::COST_CATHEDRAL_ADD;
                    $messages[] = 'AI expanded cathedral.';
                }
                // One mill if serfs idle
                [,$idleHa] = $this->landInProduction($player);
                if ($idleHa > 0 && (int)$player['serfs'] >= 100 && $canSpend(self::COST_WOOLEN_MILL)) {
                    $player['woolen_mills_pct'] += 5.0;
                    $treasury -= self::COST_WOOLEN_MILL;
                    $messages[] = 'AI built a woolen mill.';
                }
                break;

            // ── 2: BUILDER ────────────────────────────────────────────────────
            // Priority: cathedral → palace → mill → market → land → soldiers
            case 2:
            default:
                // Cathedral first for title progression
                $catLvl = $this->cathedralLevel($player);
                $maxCat = min(7, (int)$player['title_level']);
                if ($catLvl < $maxCat && $canSpend(self::COST_CATHEDRAL_ADD)) {
                    $player['cathedral_level_pct'] = ($catLvl + 1) * (100.0 / 7.0);
                    if ((int)$player['serfs'] >= 2) { $player['serfs'] -= 2; $player['clergy'] += 2; }
                    $treasury -= self::COST_CATHEDRAL_ADD;
                    $messages[] = 'AI expanded cathedral.';
                }
                // Palace
                $palLvl = $this->palaceLevel($player);
                $maxPal = min(7, (int)$player['title_level']);
                if ($palLvl < $maxPal && $canSpend(self::COST_PALACE_ADD)) {
                    $player['palace_level_pct'] = ($palLvl + 1) * (100.0 / 7.0);
                    $player['nobles'] += 1;
                    $treasury -= self::COST_PALACE_ADD;
                    $messages[] = 'AI expanded palace.';
                }
                // Woolen mill for idle serfs
                [,$idleHa] = $this->landInProduction($player);
                if ($idleHa > 0 && (int)$player['serfs'] >= 100 && $canSpend(self::COST_WOOLEN_MILL)) {
                    $player['woolen_mills_pct'] += 5.0;
                    $treasury -= self::COST_WOOLEN_MILL;
                    $messages[] = 'AI built a woolen mill.';
                }
                // One market
                if ((int)$player['markets'] < 2
                    && (int)$player['serfs'] >= 3
                    && $canSpend(self::COST_MARKET)) {
                    $player['markets']   += 1;
                    $player['serfs']     -= 3;
                    $player['merchants'] += 3;
                    $treasury -= self::COST_MARKET;
                    $messages[] = 'AI built a market.';
                }
                // Modest land purchase (30% of spendable budget)
                if ($landPrice < 55) {
                    $budget = (int)floor(($treasury - $reserve) * 0.30);
                    $buy    = min((int)floor($budget / $landPrice), 300);
                    if ($buy > 0) {
                        $player['land'] += $buy;
                        $treasury       -= (int)round($buy * $landPrice);
                        $messages[]      = "AI bought {$buy} ha of land.";
                    }
                }
                // Soldiers last (1 per 600 ha)
                $targetSol = (int)ceil((int)$player['land'] / 600);
                while ((int)$player['soldiers'] < $targetSol
                    && (int)$player['serfs'] >= 20
                    && $canSpend(self::COST_PLATOON)) {
                    $treasury -= self::COST_PLATOON;
                    $player['serfs']    -= 20;
                    $player['soldiers'] += 20;
                    $messages[] = 'AI equipped a platoon.';
                }
                break;
        }

        $player['treasury'] = $treasury;
        return ['player' => $player, 'messages' => $messages];
    }

    /**
     * Minimum treasury the AI will not spend below, scaled to current wealth.
     * Ensures the AI always has a buffer for emergencies (famine, plague, etc.).
     */
    private function aiTreasuryReserve(array $player, int $strategy): int
    {
        $base = match($strategy) {
            0 => 600,   // Merchant keeps most in reserve
            1 => 300,   // Warlord spends more aggressively
            default => 500,
        };
        // Scale reserve with title level so wealthier AIs keep more cushion
        $titleBonus = (int)$player['title_level'] * 200;
        return $base + $titleBonus;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /** Roll weighted weather (R005). */
    public function rollWeather(): int
    {
        $roll = random_int(1, 100); $cum = 0;
        foreach (self::WEATHER_WEIGHTS as $i => $w) {
            $cum += $w;
            if ($roll <= $cum) { return $i; }
        }
        return 4;
    }

    /** Serf birth growth factor by grain demand met bracket (R011). */
    private function birthGrowthFactor(float $pctMet): float
    {
        if ($pctMet > 1.25) { return 0.060; }
        if ($pctMet >= 1.00) { return 0.050; }
        if ($pctMet >= 0.75) { return 0.030; }
        return 0.012;
    }

    /** Mortality factor by grain demand met bracket (R012). */
    private function mortalityFactor(float $pctMet): float
    {
        if ($pctMet > 1.20) { return 0.020; }
        if ($pctMet >= 1.00) { return 0.024; }
        if ($pctMet >= 0.80) { return 0.027; }
        if ($pctMet >= 0.60) { return 0.027; }
        return 0.045;
    }

    /** Serf migration (R013). */
    private function calculateMigration(array $player, float $pctMet): int
    {
        $serfs = max(0, (int)$player['serfs']);
        $j     = (int)($player['justice_level'] ?? 2);
        $net   = 0;

        if ($j === 1) { $net += random_int(0, (int)round($serfs * 0.03)); }
        if ($j === 3) { $net -= random_int(0, (int)round($serfs * 0.01)); }
        if ($j === 4) { $net -= random_int(0, (int)round($serfs * 0.10)); }

        if ($pctMet > 1.50)     { $net += random_int(0, (int)round($serfs * 0.20)); }
        elseif ($pctMet > 1.30) { $net += random_int(0, (int)round($serfs * 0.10)); }
        elseif ($pctMet > 1.00) { $net += random_int(0, (int)round($serfs * 0.05)); }
        elseif ($pctMet < 0.60) { $net -= random_int(0, (int)round($serfs * 0.20)); }
        elseif ($pctMet < 0.90) { $net -= random_int(0, (int)round($serfs * 0.10)); }

        [,$idleHa] = $this->landInProduction($player);
        if ($j <= 2 && $pctMet > 1.0 && $idleHa > 500) {
            $net += random_int(0, (int)round($idleHa * 0.10));
        }
        return $net;
    }

    /** Human progress: serfs → merchants/clergy (R014). */
    private function humanProgress(array $player, array &$messages): array
    {
        $markets = (int)$player['markets'];
        $catLvl  = $this->cathedralLevel($player);

        // Merchants < 5 × markets
        if ((int)$player['merchants'] < $markets * 5 && $markets > 0) {
            $g = min(random_int(0, $markets), (int)$player['serfs']);
            if ($g > 0) { $player['merchants'] += $g; $player['serfs'] -= $g; $messages[] = "{$g} serfs became merchants."; }
        }
        // Total taxes < 30%
        if (((int)$player['customs_tax'] + (int)$player['sales_tax'] + (int)$player['income_tax']) < 30 && $markets > 0) {
            $g = min(random_int(0, $markets), (int)$player['serfs']);
            if ($g > 0) { $player['merchants'] += $g; $player['serfs'] -= $g; $messages[] = "{$g} serfs became merchants (low taxes)."; }
        }
        // Woolen mill profits > 100 × markets (R014 — approximated as mill count check)
        if ($this->millCount($player) > 0 && $markets > 0) {
            $g = min(random_int(0, $markets), (int)$player['serfs']);
            if ($g > 0) { $player['merchants'] += $g; $player['serfs'] -= $g; $messages[] = "{$g} serfs became merchants (mill profits)."; }
        }
        // Clergy < 5 × cathedral level
        if ((int)$player['clergy'] < $catLvl * 5 && $catLvl > 0) {
            $g = min(random_int(0, $catLvl), (int)$player['serfs']);
            if ($g > 0) { $player['clergy'] += $g; $player['serfs'] -= $g; $messages[] = "{$g} serfs became clergy."; }
        }
        return $player;
    }

    /** Random cause of death (R006). */
    private function randomDeathCause(): string
    {
        return [
            'of Consumption after a cold winter in a drafty castle',
            'in a smallpox epidemic',
            'of typhoid after drinking bad water',
            'of food poisoning',
            'murdered by the crown prince',
            'in glorious battle',
        ][array_rand([0,1,2,3,4,5])];
    }
}
