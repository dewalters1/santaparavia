<?php

/**
 * app/Controllers/GameController.php
 *
 * Handles:
 *   - Game creation wizard (3 steps)
 *   - Game display (global map + individual city-state view)
 *   - Turn submission and engine dispatch
 *   - Game history (read-only)
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;
use App\Models\GameModel;
use App\Models\GamePlayerModel;
use App\Models\GameSettingsModel;
use App\Models\UserModel;
use App\Models\AuditLogModel;
use App\Services\GameEngineService;
use App\Services\EmailService;

class GameController extends BaseController
{
    private GameModel        $games;
    private GamePlayerModel  $players;
    private GameSettingsModel $settings;
    private GameEngineService $engine;
    private EmailService     $email;
    private AuditLogModel    $audit;
    private UserModel        $users;

    public function __construct()
    {
        $this->games    = new GameModel();
        $this->players  = new GamePlayerModel();
        $this->settings = new GameSettingsModel();
        $this->engine   = new GameEngineService();
        $this->email    = new EmailService();
        $this->audit    = new AuditLogModel();
        $this->users    = new UserModel();
    }

    // ── Game Creation Wizard ──────────────────────────────────────────────────

    /**
     * Step 1 (GET): Show game settings form.
     * Step 2 (GET): Add players (stored in session).
     * Step 3 (GET): Player configuration.
     */
    public function createForm(array $params = []): void
    {
        $userId   = SessionHelper::userId();
        $settings = $this->settings->get();

        // Check active game limit (with penalty override if applicable)
        $penalty     = $this->users->getActivePenalty($userId);
        $maxActive   = $penalty['active'] && $penalty['maxActive'] !== null
                       ? $penalty['maxActive']
                       : (int)$settings['max_active_games_per_player'];
        $maxCreate   = $penalty['active'] && $penalty['maxCreate'] !== null
                       ? $penalty['maxCreate']
                       : null; // null = no separate create limit

        $activeCount = $this->games->countActiveGamesForUser($userId);

        if ($activeCount >= $maxActive) {
            $msg = "You are already in {$activeCount} active game(s). The maximum is {$maxActive}.";
            if ($penalty['active']) {
                $until = date('F j, Y', strtotime($penalty['until']));
                $msg  .= " This limit applies because you have an early-leave penalty active until {$until}.";
            }
            $this->flashError($msg);
            $this->redirect('/dashboard');
        }

        if ($maxCreate !== null && $activeCount >= $maxCreate) {
            $until = date('F j, Y', strtotime($penalty['until']));
            $this->flashError(
                "You may not create new games while your early-leave penalty is active (until {$until})."
            );
            $this->redirect('/dashboard');
        }

        $step = (int) $this->get('step', 1);
        $step = max(1, min(3, $step));

        // Ensure wizard state exists in session
        if ($step === 1 || empty($_SESSION['game_wizard'])) {
            $_SESSION['game_wizard'] = [
                'step'          => 1,
                'game_name'     => $this->generateGameName($userId),
                'num_humans'    => 1,
                'human_players' => [],
                'slot_configs'  => [],
            ];
        }

        $wizard = $_SESSION['game_wizard'];

        match ($step) {
            1 => $this->render('game.create_step1', [
                    'title'    => 'New Game – Step 1: Settings',
                    'wizard'   => $wizard,
                    'settings' => $settings,
                ]),
            2 => $this->render('game.create_step2', [
                    'title'     => 'New Game – Step 2: Add Players',
                    'wizard'    => $wizard,
                    'cityStates' => GAME_CITY_STATES,
                ]),
            3 => $this->render('game.create_step3', [
                    'title'     => 'New Game – Step 3: Configure Players',
                    'wizard'    => $wizard,
                    'cityStates' => GAME_CITY_STATES,
                ]),
            default => $this->redirect('/game/new?step=1'),
        };
    }

    /**
     * POST handler for all wizard steps.
     * Routes to the appropriate step handler based on posted 'step'.
     */
    public function create(array $params = []): void
    {
        $step = $this->postInt('step', 1);

        match ($step) {
            1 => $this->handleWizardStep1(),
            2 => $this->handleWizardStep2(),
            3 => $this->handleWizardStep3(),
            default => $this->redirect('/game/new?step=1'),
        };
    }

    // ── Step 1: Game Settings ─────────────────────────────────────────────────

    private function handleWizardStep1(): void
    {
        $settings  = $this->settings->get();
        $gameName  = trim($this->post('game_name', ''));
        $numHumans = $this->postInt('num_humans', 1);

        $errors = [];

        if (strlen($gameName) < 1 || strlen($gameName) > 100) {
            $errors[] = 'Game name must be 1–100 characters.';
        }
        if ($numHumans < $settings['min_human_players'] || $numHumans > GAME_MAX_PLAYERS) {
            $errors[] = "Number of human players must be between {$settings['min_human_players']} and " . GAME_MAX_PLAYERS . '.';
        }

        if (!empty($errors)) {
            $this->render('game.create_step1', [
                'title'    => 'New Game – Step 1: Settings',
                'wizard'   => $_SESSION['game_wizard'] ?? [],
                'settings' => $settings,
                'errors'   => $errors,
            ]);
            return;
        }

        $_SESSION['game_wizard']['game_name']  = $gameName;
        $_SESSION['game_wizard']['num_humans'] = $numHumans;
        $_SESSION['game_wizard']['step']       = 2;

        $this->redirect('/game/new?step=2');
    }

    // ── Step 2: Add Players ───────────────────────────────────────────────────

    private function handleWizardStep2(): void
    {
        $wizard    = $_SESSION['game_wizard'] ?? [];
        $numHumans = (int) ($wizard['num_humans'] ?? 1);
        $userId    = SessionHelper::userId();

        $humanPlayers = [];
        $errors       = [];

        // Creator is always slot 1
        $creator = \App\Models\UserModel::class;
        $creatorUser = (new \App\Models\UserModel())->findById($userId);
        $humanPlayers[] = [
            'user_id'  => $userId,
            'username' => $creatorUser['username'],
            'is_creator' => true,
        ];

        // Additional human players
        for ($i = 2; $i <= $numHumans; $i++) {
            $identifier = trim($this->post("player_{$i}", ''));

            if (empty($identifier)) {
                // Check auto-fill
                if (!empty($_POST['auto_fill'])) {
                    continue; // will be filled from pool
                }
                $errors[] = "Player {$i}: please enter a username or email.";
                continue;
            }

            $userModel  = new \App\Models\UserModel();
            $foundUser  = $userModel->findByUsernameOrEmail($identifier);

            if ($foundUser === null) {
                $errors[] = "Player {$i}: user '{$identifier}' not found.";
                continue;
            }

            if (!$foundUser['is_active'] || $foundUser['email_verified_at'] === null) {
                $errors[] = "Player {$i}: '{$identifier}' has an unverified account.";
                continue;
            }

            if ($foundUser['on_vacation']) {
                $errors[] = "Player {$i}: '{$foundUser['username']}' is currently on vacation.";
                continue;
            }

            // Duplicate check
            $alreadyAdded = array_filter($humanPlayers, fn($p) => $p['user_id'] === (int) $foundUser['id']);
            if (!empty($alreadyAdded)) {
                $errors[] = "Player {$i}: '{$foundUser['username']}' has already been added.";
                continue;
            }

            $humanPlayers[] = [
                'user_id'    => (int) $foundUser['id'],
                'username'   => $foundUser['username'],
                'is_creator' => false,
            ];
        }

        // Auto-fill remaining slots from opted-in pool
        if (!empty($_POST['auto_fill']) && count($humanPlayers) < $numHumans) {
            $settings      = $this->settings->get();
            $excludeIds    = array_column($humanPlayers, 'user_id');
            $needed        = $numHumans - count($humanPlayers);
            $userModel     = new \App\Models\UserModel();
            $poolUsers     = $userModel->getAutoAddPool(
                $excludeIds,
                $settings['max_active_games_per_player'],
                $needed
            );

            foreach ($poolUsers as $poolUser) {
                $humanPlayers[] = [
                    'user_id'     => (int) $poolUser['id'],
                    'username'    => $poolUser['username'],
                    'is_creator'  => false,
                    'auto_added'  => true,
                ];
            }

            if (count($humanPlayers) < $numHumans) {
                $this->flashWarning('Not enough opted-in players in the pool. Remaining slots will be filled by AI.');
                $numHumans = count($humanPlayers);
                $_SESSION['game_wizard']['num_humans'] = $numHumans;
            }
        }

        if (!empty($errors)) {
            $this->render('game.create_step2', [
                'title'      => 'New Game – Step 2: Add Players',
                'wizard'     => $wizard,
                'errors'     => $errors,
                'cityStates' => GAME_CITY_STATES,
            ]);
            return;
        }

        $_SESSION['game_wizard']['human_players'] = $humanPlayers;
        $_SESSION['game_wizard']['step']          = 3;

        $this->redirect('/game/new?step=3');
    }

    // ── Step 3: Player Configuration ─────────────────────────────────────────

    private function handleWizardStep3(): void
    {
        $wizard       = $_SESSION['game_wizard'] ?? [];
        $humanPlayers = $wizard['human_players'] ?? [];
        $errors       = [];
        $slotConfigs  = [];

        $usedCityStates = [];

        foreach ($humanPlayers as $index => $hp) {
            $slot      = $index + 1;
            $name      = trim($this->post("name_{$slot}", $hp['username']));
            $sex       = $this->post("sex_{$slot}", 'male');
            $cityState = $this->post("city_state_{$slot}", GAME_CITY_STATES[$index] ?? GAME_CITY_STATES[0]);

            if (strlen($name) < 1 || strlen($name) > 100) {
                $errors[] = "Slot {$slot}: player display name must be 1–100 characters.";
            }

            if (!in_array($sex, ['male', 'female'], true)) {
                $errors[] = "Slot {$slot}: invalid sex selection.";
            }

            if (!in_array($cityState, GAME_CITY_STATES, true)) {
                $errors[] = "Slot {$slot}: invalid city-state selection.";
            }

            if (in_array($cityState, $usedCityStates, true)) {
                $errors[] = "Slot {$slot}: city-state '{$cityState}' is already taken by another player.";
            } else {
                $usedCityStates[] = $cityState;
            }

            $slotConfigs[$slot] = [
                'user_id'        => $hp['user_id'],
                'username'       => $hp['username'],
                'player_name'    => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                'sex'            => $sex,
                'city_state_name'=> $cityState,
                'is_computer'    => 0,
                'auto_added'     => $hp['auto_added'] ?? false,
            ];
        }

        if (!empty($errors)) {
            $this->render('game.create_step3', [
                'title'      => 'New Game – Step 3: Configure Players',
                'wizard'     => $wizard,
                'errors'     => $errors,
                'cityStates' => GAME_CITY_STATES,
            ]);
            return;
        }

        // Fill remaining slots with AI players
        $aiNames      = ['Marco', 'Lucia', 'Giovanni', 'Isabella', 'Federico', 'Caterina'];
        $aiSexes      = ['male', 'female', 'male', 'female', 'male', 'female'];
        $totalSlots   = GAME_MAX_PLAYERS;
        $aiIndex      = 0;

        for ($slot = count($slotConfigs) + 1; $slot <= $totalSlots; $slot++) {
            // Pick unused city-state
            $availableStates = array_values(array_diff(GAME_CITY_STATES, $usedCityStates));
            $cityState       = $availableStates[0] ?? "Region {$slot}";
            $usedCityStates[]= $cityState;

            $slotConfigs[$slot] = [
                'user_id'         => null,
                'username'        => null,
                'player_name'     => $aiNames[$aiIndex] ?? "AI Player {$slot}",
                'sex'             => $aiSexes[$aiIndex] ?? 'male',
                'city_state_name' => $cityState,
                'is_computer'     => 1,
                'auto_added'      => false,
            ];
            $aiIndex++;
        }

        // ── Finalise & create game ────────────────────────────────────────────
        $this->finalizeGame($wizard['game_name'], $slotConfigs);
    }

    /**
     * Insert the game and all players, then redirect to the game page.
     */
    private function finalizeGame(string $gameName, array $slotConfigs): void
    {
        $userId   = SessionHelper::userId();
        $settings = $this->settings->get();

        try {
            $this->games->db ?? null; // ensure connection

            // Create game record
            $gameId = $this->games->create([
                'name'       => $gameName,
                'created_by' => $userId,
            ]);

            // Create player records (R004 defaults applied in GamePlayerModel::create)
            ksort($slotConfigs);
            foreach ($slotConfigs as $slot => $config) {
                $playerId = $this->players->create([
                    'game_id'         => $gameId,
                    'user_id'         => $config['user_id'],
                    'slot'            => $slot,
                    'player_name'     => $config['player_name'],
                    'city_state_name' => $config['city_state_name'],
                    'sex'             => $config['sex'],
                    'is_computer'     => $config['is_computer'],
                ]);

                // Set turn deadline for slot 1 (first player)
                if ($slot === 1 && !$config['is_computer']) {
                    $deadline = date('Y-m-d H:i:s', time() + ($settings['days_before_turn_start_timeout'] * 86400));
                    $this->players->setTurnDeadline($playerId, $deadline);
                }

                // Notify auto-added players
                if (!empty($config['auto_added']) && $config['user_id']) {
                    $this->email->queue(
                        '', // will be resolved via user_id in EmailService
                        'You have been added to a Santa Paravia game',
                        'emails.auto_added',
                        ['game_id' => $gameId, 'game_name' => $gameName, 'user_id' => $config['user_id']]
                    );
                }
            }

            // Activate game
            $this->games->activate($gameId);

            // Notify first human player if not the creator — but only when
            // there is more than one human in the game (solo vs AI needs no nudge).
            $firstPlayer   = $this->players->findBySlot($gameId, 1);
            $humanCount    = count($this->players->getHumanPlayers($gameId));
            if ($firstPlayer && !$firstPlayer['is_computer']
                && (int)$firstPlayer['user_id'] !== $userId
                && $humanCount > 1
            ) {
                $this->email->queue(
                    $firstPlayer['email'] ?? '',
                    "It's your turn in {$gameName}",
                    'emails.your_turn',
                    ['game_id' => $gameId, 'game_name' => $gameName, 'player_name' => $firstPlayer['player_name']]
                );
            }

            $this->audit->log($userId, 'game_created', 'game', $gameId, ['name' => $gameName]);

            // Clear wizard state
            unset($_SESSION['game_wizard']);

            $this->flashSuccess("Game '{$gameName}' created successfully!");
            $this->redirect("/game/{$gameId}");

        } catch (\Throwable $e) {
            error_log('[GameController::finalizeGame] ' . $e->getMessage());
            $this->flashError('An error occurred while creating the game. Please try again.');
            $this->redirect('/game/new?step=1');
        }
    }

    // ── Game Display ──────────────────────────────────────────────────────────

    /**
     * Show the game board: global map + individual city-state view.
     */
    public function show(array $params = []): void
    {
        $gameId = (int) ($params['id'] ?? 0);
        $userId = SessionHelper::userId();

        $game = $this->games->findWithPlayers($gameId);
        $this->notFoundUnless($game);

        // Only participants may view the game (or admins)
        $currentPlayer = $this->getPlayerForUser($game['players'], $userId);
        if ($currentPlayer === null && !SessionHelper::isAdmin()) {
            $this->abort(403, 'You are not a participant in this game.');
        }

        // Is it this user's turn?
        $isMyTurn = $currentPlayer !== null
            && (int)$game['current_player_slot'] === (int)$currentPlayer['slot']
            && $game['status'] === 'active'
            && $currentPlayer['status'] === 'active';

        // Compute derived display values
        $settings    = $this->settings->get();
        $grainPrice  = 0;
        $landPrice   = 0;
        $taxPreview  = [];

        if ($isMyTurn) {
            // Use the persisted harvest roll if one exists, otherwise generate and save it.
            // This ensures the same weather/rat result is shown on every page load until
            // the turn is submitted — even across sessions or browser refreshes.
            $wi = $currentPlayer['pending_harvest_wi'];
            $rp = $currentPlayer['pending_harvest_rp'];

            if ($wi === null || $rp === null) {
                $wi = random_int(0, 8);
                $rp = random_int(0, 50);
                $this->players->setPendingHarvest((int)$currentPlayer['id'], $wi, $rp);
            }

            $weatherIndex = (int) $wi;
            $grainPrice   = $this->engine->grainPrice($currentPlayer, $weatherIndex);
            $landPrice    = $this->engine->landPrice($currentPlayer);
            $taxPreview   = $this->engine->estimateTaxRevenue($currentPlayer);
        }

        // Abandon stats for the Leave Game button
        $abandonStats           = $userId ? $this->users->getAbandonStats($userId) : [];
        $abandonCount           = (int)($abandonStats['abandon_count'] ?? 0);
        $abandonWarnThreshold   = (int)($settings['abandon_warn_threshold']    ?? 2);
        $abandonPenaltyThreshold= (int)($settings['abandon_penalty_threshold'] ?? 3);

        $this->render('game.show', [
            'title'                   => $game['name'],
            'game'                    => $game,
            'players'                 => $game['players'],
            'currentPlayer'           => $currentPlayer,
            'isMyTurn'                => $isMyTurn,
            'grainPrice'              => $grainPrice,
            'landPrice'               => $landPrice,
            'harvestWi'               => $weatherIndex ?? 0,
            'harvestRp'               => $rp ?? 0,
            'taxPreview'              => $taxPreview,
            'settings'                => $settings,
            'justiceLevels'           => GameEngineService::JUSTICE_LABELS,
            'cityStates'              => GAME_CITY_STATES,
            'abandonCount'            => $abandonCount,
            'abandonWarnThreshold'    => $abandonWarnThreshold,
            'abandonPenaltyThreshold' => $abandonPenaltyThreshold,
            'promotionReqs'           => $currentPlayer ? $this->engine->nextTitleRequirements($currentPlayer) : null,
        ]);
    }

    // ── Turn Submission ───────────────────────────────────────────────────────

    /**
     * POST /game/{id}/turn
     * Validate, process through game engine, persist, advance turn.
     */
    public function submitTurn(array $params = []): void
    {
        $gameId = (int) ($params['id'] ?? 0);
        $userId = SessionHelper::userId();

        $game = $this->games->findWithPlayers($gameId);
        $this->notFoundUnless($game);

        // Verify it is this user's turn
        $player = $this->getPlayerForUser($game['players'], $userId);

        if ($player === null || (int)$game['current_player_slot'] !== (int)$player['slot']) {
            $this->jsonError('It is not your turn.', 403);
        }

        if ($game['status'] !== 'active' || $player['status'] !== 'active') {
            $this->jsonError('This game or your player is not active.', 422);
        }

        // ── Collect decisions ─────────────────────────────────────────────────
        $decisions = [
            // Grain (R024) — net positive = net bought, net negative = net sold
            'net_grain'          => $this->postInt('net_grain', 0),
            'release_grain'      => $this->postInt('release_grain', 0),
            // Taxes (R021)
            'customs_tax'        => $this->postInt('customs_tax', (int)$player['customs_tax']),
            'sales_tax'          => $this->postInt('sales_tax',   (int)$player['sales_tax']),
            'income_tax'         => $this->postInt('income_tax',  (int)$player['income_tax']),
            'justice_level'      => $this->postInt('justice_level', (int)$player['justice_level']),
            // Land (R020) — net positive = net bought, net negative = net sold
            'net_land'           => $this->postInt('net_land', 0),
            // Public works (R022, R023)
            'buy_market'         => !empty($_POST['buy_market']),
            'buy_woolen_mill'    => !empty($_POST['buy_woolen_mill']),
            'buy_palace'         => !empty($_POST['buy_palace']),
            'buy_cathedral'      => !empty($_POST['buy_cathedral']),
            'buy_platoons'       => $this->postInt('buy_platoons', 0),
        ];

        $allMessages = [];
        $settings    = $this->settings->get();

        // Read the persisted harvest roll.
        $weatherIndex = ($player['pending_harvest_wi'] !== null)
            ? (int) $player['pending_harvest_wi']
            : random_int(0, 8);
        $harvestRp = ($player['pending_harvest_rp'] !== null)
            ? (int) $player['pending_harvest_rp']
            : random_int(0, 50);

        $grainPrice = $this->engine->grainPrice($player, $weatherIndex);
        $landPrice  = $this->engine->landPrice($player, $weatherIndex);

        // ── 1. Grain decisions ────────────────────────────────────────────────
        $grainResult = $this->engine->processHarvestDecisions($player, $decisions, $grainPrice);
        if ($grainResult['error']) {
            $this->jsonError($grainResult['error']);
        }
        $player       = $grainResult['player'];
        $allMessages  = array_merge($allMessages, $grainResult['messages']);

        // ── 2. Tax decisions ──────────────────────────────────────────────────
        $taxResult = $this->engine->processTaxDecisions($player, $decisions);
        $player    = $taxResult['player'];

        // ── 3. Land decisions ─────────────────────────────────────────────────
        $landResult = $this->engine->processLandDecisions($player, $decisions, $landPrice);
        if ($landResult['error']) {
            $this->jsonError($landResult['error']);
        }
        $player      = $landResult['player'];
        $allMessages = array_merge($allMessages, $landResult['messages']);

        // ── 4. Public works & soldiers ────────────────────────────────────────
        $worksResult = $this->engine->processPublicWorksDecisions($player, $decisions);
        if ($worksResult['error']) {
            $this->jsonError($worksResult['error']);
        }
        $player      = $worksResult['player'];
        $allMessages = array_merge($allMessages, $worksResult['messages']);

        // ── 5. Year-end calculations ──────────────────────────────────────────
        $releaseGrain = (int)($player['release_grain'] ?? $this->postInt('release_grain', 0));
        $prevDemand   = $this->engine->grainDemand($player); // demand before year-end population changes
        $isFirstYear  = ((int)$game['current_year'] === 1400);
        $yearEnd      = $this->engine->calculateYearEnd(
            $player, (int)$game['current_year'],
            $weatherIndex, $harvestRp,
            $releaseGrain, $prevDemand, $isFirstYear
        );
        $player      = $yearEnd['player'];
        $allMessages = array_merge($allMessages, $yearEnd['messages']);

        // Percent of demand met — needed for title promotion check
        $pctMet = $isFirstYear ? 1.0 : ($prevDemand > 0 ? $releaseGrain / $prevDemand : 1.0);

        // ── 6. Title promotion ────────────────────────────────────────────────
        $titleResult = $this->engine->checkTitlePromotion($player, $pctMet);
        $player      = $titleResult['player'];
        if ($titleResult['promoted']) {
            $allMessages[] = "Congratulations! You have been promoted to {$titleResult['newTitle']}!";
        }

        // ── 7. Bankruptcy check (R026) ────────────────────────────────────────
        $bankruptResult = $this->engine->checkBankruptcy($player);
        if ($bankruptResult['bankrupt']) {
            $player['status']             = 'bankrupt';
            $player['elimination_reason'] = 'bankrupt';
            $player['eliminated_year']    = (int)$game['current_year'];
            $allMessages[] = "You have gone bankrupt! Your treasury is below {$bankruptResult['limit']} florins.";
        }

        // ── 8. Invasion check (R027) ──────────────────────────────────────────
        $invaderData = null;
        if ($player['status'] === 'active' && $this->engine->isVulnerableToInvasion($player)) {
            $otherPlayers = array_filter(
                $game['players'],
                fn($p) => $p['status'] === 'active' && (int)$p['slot'] !== (int)$player['slot']
            );
            $invader = $this->engine->findInvader(array_values($otherPlayers), $player);

            if ($invader !== null) {
                $invasionResult = $this->engine->executeInvasion($player, $invader);
                $player         = $invasionResult['target'];
                $invaderData    = $invasionResult['invader'];
                $allMessages    = array_merge($allMessages, $invasionResult['messages']);

                // Persist invader gains
                $invaderDbRow = $this->players->findBySlot($gameId, (int)$invader['slot']);
                if ($invaderDbRow) {
                    $this->players->updateState((int)$invaderDbRow['id'], $invaderData);
                }
            }
        }

        // ── 9. Win condition (R017) ───────────────────────────────────────────
        $gameOver  = false;
        $winnerId  = null;
        if ($this->engine->checkWinCondition($player)) {
            $player['status'] = 'winner';
            $gameOver         = true;
            $winnerId         = (int)$player['slot'];
            $allMessages[]    = "VICTORY! You have achieved the title of {$player['title']}! You win!";
        }

        // ── 10. Persist player state ──────────────────────────────────────────
        $this->players->updateState((int)$player['id'], $player);

        // ── 11. Record turn history ───────────────────────────────────────────
        $turnStartedAt = $game['turn_started_at'] ?? date('Y-m-d H:i:s');
        $this->players->recordTurn(
            $gameId,
            (int)$player['slot'],
            (int)$game['current_year'],
            $decisions,
            ['messages' => $allMessages, 'weather_index' => $weatherIndex],
            $turnStartedAt
        );

        // ── 12. End game or advance turn ──────────────────────────────────────
        if ($gameOver) {
            $this->games->complete($gameId, $winnerId);
            $this->notifyGameOver($gameId, $game, $player);
            $this->audit->log($userId, 'game_won', 'game', $gameId, ['slot' => $winnerId]);
        } elseif ($player['status'] !== 'active') {
            // Player eliminated — check if game should end
            $remaining = $this->players->countActivePlayers($gameId);
            if ($remaining === 0) {
                $this->games->completeNoWinner($gameId);
            } else {
                $this->advanceTurnAndRunAi($game, $player);
            }
        } else {
            $this->advanceTurnAndRunAi($game, $player);
        }

        // Clear the pending harvest roll now that the turn is complete.
        // The next time this player's turn comes around, a fresh roll will be generated.
        $this->players->clearPendingHarvest((int)$player['id']);

        $this->json([
            'success'  => true,
            'messages' => $allMessages,
            'gameOver' => $gameOver,
            'redirect' => "/game/{$gameId}",
        ]);
    }

    // ── Game History ──────────────────────────────────────────────────────────

    public function history(array $params = []): void
    {
        $gameId = (int) ($params['id'] ?? 0);
        $userId = SessionHelper::userId();

        $game = $this->games->findWithPlayers($gameId);
        $this->notFoundUnless($game);

        // Must be a participant or admin
        $player = $this->getPlayerForUser($game['players'], $userId);
        if ($player === null && !SessionHelper::isAdmin()) {
            $this->abort(403);
        }

        $history = $this->players->getTurnHistory($gameId, 200);

        $this->render('game.history', [
            'title'   => $game['name'] . ' – History',
            'game'    => $game,
            'players' => $game['players'],
            'history' => $history,
        ]);
    }

    // ── Leave game ────────────────────────────────────────────────────────────

    /**
     * POST /game/{id}/leave
     *
     * Lets a human player voluntarily leave an active or pending game.
     *
     * Rules:
     *  - If the leaving player is the ONLY human in the game, no penalty is
     *    applied (they are just ending a solo vs AI game).
     *  - If other humans are present, the leave is counted as an abandon.
     *    Once the player's abandon_count reaches the configured threshold,
     *    a penalty is applied that reduces their concurrent-game and
     *    game-creation limits for a configurable number of days.
     *
     * After the player leaves:
     *  - If no active players remain the game is marked abandoned.
     *  - If the leaving player held the current turn, it advances to the
     *    next active player.
     */
    public function leaveGame(array $params = []): void
    {
        $gameId = (int) ($params['id'] ?? 0);
        $userId = SessionHelper::userId();

        $game = $this->games->findWithPlayers($gameId);
        $this->notFoundUnless($game);

        $player = $this->getPlayerForUser($game['players'], $userId);
        if ($player === null) {
            $this->jsonError('You are not a participant in this game.', 403);
        }

        if (!in_array($game['status'], ['pending', 'active'], true)) {
            $this->jsonError('You can only leave a game that is still in progress.', 422);
        }

        if ($player['status'] !== 'active') {
            $this->jsonError('You have already left or been eliminated from this game.', 422);
        }

        $settings    = $this->settings->get();
        $currentYear = (int)$game['current_year'];

        // ── Determine whether this is a solo-vs-AI game ───────────────────────
        $humanPlayers = $this->players->getHumanPlayers($gameId);
        // getHumanPlayers returns only active humans — subtract the leaving player
        $otherHumans = array_filter(
            $humanPlayers,
            fn($p) => (int)$p['user_id'] !== $userId
        );
        $isSoloVsAi  = count($otherHumans) === 0;

        // ── Mark the player as having left ────────────────────────────────────
        $this->players->leaveGame((int)$player['id'], $currentYear);

        // ── Apply abandon penalty (multiplayer games only) ────────────────────
        $abandonResult = null;
        if (!$isSoloVsAi) {
            $abandonResult = $this->users->recordAbandon(
                $userId,
                (int)($settings['abandon_penalty_threshold']  ?? 3),
                (int)($settings['abandon_penalty_days']        ?? 30),
                (int)($settings['abandon_penalty_max_active']  ?? 2),
                (int)($settings['abandon_penalty_max_create']  ?? 1)
            );
        }

        // ── Advance turn if it was this player's turn ─────────────────────────
        if ((int)$game['current_player_slot'] === (int)$player['slot']
            && $game['status'] === 'active'
        ) {
            $this->advanceTurnAndRunAi($game, $player);
        }

        // ── If no active players remain, abandon the game ─────────────────────
        $remaining = $this->players->countActivePlayers($gameId);
        if ($remaining === 0) {
            $this->games->abandon($gameId);
        }

        // ── Audit ─────────────────────────────────────────────────────────────
        $this->audit->log($userId, 'player_left_game', 'games', $gameId, [
            'solo_vs_ai'     => $isSoloVsAi,
            'abandon_count'  => $abandonResult['newCount']       ?? null,
            'penalty_applied'=> $abandonResult['penaltyApplied'] ?? false,
        ]);

        // ── Build response message ────────────────────────────────────────────
        $message = 'You have left the game.';
        $warning = null;

        if (!$isSoloVsAi && $abandonResult !== null) {
            $warnThreshold = (int)($settings['abandon_warn_threshold'] ?? 2);
            $penThreshold  = (int)($settings['abandon_penalty_threshold'] ?? 3);
            $count         = $abandonResult['newCount'];

            if ($abandonResult['penaltyApplied']) {
                $until   = date('F j, Y', strtotime($abandonResult['penaltyUntil']));
                $warning = "You have left {$count} multiplayer games early. "
                         . "A penalty has been applied: your active-game and game-creation "
                         . "limits are reduced until {$until}.";
            } elseif ($count >= $warnThreshold) {
                $remaining_before_penalty = $penThreshold - $count;
                $warning = "Note: you have left {$count} multiplayer "
                         . ($count === 1 ? 'game' : 'games') . " early. "
                         . "Leaving {$remaining_before_penalty} more will result in a penalty.";
            }
        }

        $this->json([
            'success'  => true,
            'message'  => $message,
            'warning'  => $warning,
            'redirect' => '/dashboard',
        ]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Advance the turn to the next active player slot,
     * running any intervening computer turns immediately.
     */
    private function advanceTurnAndRunAi(array $game, array $justFinishedPlayer): void
    {
        $gameId      = (int)$game['id'];
        $currentSlot = (int)$justFinishedPlayer['slot'];
        $currentYear = (int)$game['current_year'];
        $settings    = $this->settings->get();

        // Determine if wrapping around means a new year
        $isNewYear   = $this->players->isNewYearAfterSlot($gameId, $currentSlot);
        $nextYear    = $isNewYear ? $currentYear + 1 : $currentYear;

        $nextSlot = $this->players->findNextActiveSlot($gameId, $currentSlot);

        if ($nextSlot === null) {
            // No active players remain
            $this->games->completeNoWinner($gameId);
            return;
        }

        $nextPlayer = $this->players->findBySlot($gameId, $nextSlot);
        if ($nextPlayer === null) {
            return;
        }

        // Run AI turns immediately (R028-R035)
        while ($nextPlayer && (int)$nextPlayer['is_computer'] === 1 && $nextPlayer['status'] === 'active') {
            $aiWeatherIndex = $this->engine->rollWeather();
            $aiHarvestRp    = random_int(0, 50);
            $aiResult  = $this->engine->executeComputerTurn($nextPlayer, $nextYear, $aiWeatherIndex, $aiHarvestRp);
            $aiPlayer  = $aiResult['player'];

            // Check AI bankruptcy
            $bankrupt = $this->engine->checkBankruptcy($aiPlayer);
            if ($bankrupt['bankrupt']) {
                $aiPlayer['status'] = 'bankrupt';
            }

            // Check AI win condition
            $aiTitle  = $this->engine->checkTitlePromotion($aiPlayer);
            $aiPlayer = $aiTitle['player'];

            if ($this->engine->checkWinCondition($aiPlayer)) {
                $aiPlayer['status'] = 'winner';
                $this->players->updateState((int)$nextPlayer['id'], $aiPlayer);
                $this->players->recordTurn(
                    $gameId, $nextSlot, $nextYear,
                    ['ai' => true], ['messages' => $aiResult['messages']],
                    date('Y-m-d H:i:s')
                );
                $this->games->complete($gameId, $nextSlot);
                return;
            }

            $this->players->updateState((int)$nextPlayer['id'], $aiPlayer);
            $this->players->recordTurn(
                $gameId, $nextSlot, $nextYear,
                ['ai' => true], ['messages' => $aiResult['messages']],
                date('Y-m-d H:i:s')
            );

            // Move to next slot
            $prevSlot   = $nextSlot;
            $isNewYear  = $this->players->isNewYearAfterSlot($gameId, $nextSlot);
            $nextYear   = $isNewYear ? $nextYear + 1 : $nextYear;
            $nextSlot   = $this->players->findNextActiveSlot($gameId, $nextSlot);

            if ($nextSlot === null) {
                $this->games->completeNoWinner($gameId);
                return;
            }

            $nextPlayer = $this->players->findBySlot($gameId, $nextSlot);
        }

        // Advance game to next human player
        $this->games->advanceTurn($gameId, $nextSlot, $nextYear);

        // Set deadline for next human player
        if ($nextPlayer && !(int)$nextPlayer['is_computer']) {
            $deadline = date('Y-m-d H:i:s', time() + ($settings['days_before_turn_start_timeout'] * 86400));
            $this->players->setTurnDeadline((int)$nextPlayer['id'], $deadline);

            // Queue turn notification email — skip for solo vs AI games (only
            // one human player means no one else needs to be nudged).
            $humanCount = count($this->players->getHumanPlayers($gameId));
            if ($humanCount > 1
                && !empty($nextPlayer['email'])
                && $nextPlayer['email_notify_freq'] !== 'never'
            ) {
                $scheduledAt = $this->getEmailScheduledAt($nextPlayer['email_notify_freq']);
                $this->email->queueScheduled(
                    $nextPlayer['email'],
                    "It's your turn in {$game['name']}",
                    'emails.your_turn',
                    ['game_id' => $gameId, 'game_name' => $game['name'], 'player_name' => $nextPlayer['player_name']],
                    $scheduledAt
                );
            }
        }
    }

    /**
     * Notify all human players that the game is over.
     */
    private function notifyGameOver(int $gameId, array $game, array $winner): void
    {
        $humanPlayers = $this->players->getHumanPlayers($gameId);
        foreach ($humanPlayers as $hp) {
            if (!empty($hp['email'])) {
                $this->email->queue(
                    $hp['email'],
                    "Game over: {$winner['player_name']} has won {$game['name']}!",
                    'emails.game_over',
                    [
                        'game_name'    => $game['name'],
                        'winner_name'  => $winner['player_name'],
                        'winner_title' => $winner['title'],
                        'game_id'      => $gameId,
                    ]
                );
            }
        }
    }

    /**
     * Return the player row for a given user from the players array.
     *
     * @param  array<int,array<string,mixed>> $players
     * @return array<string,mixed>|null
     */
    private function getPlayerForUser(array $players, int $userId): ?array
    {
        foreach ($players as $player) {
            if ((int)($player['user_id'] ?? 0) === $userId) {
                return $player;
            }
        }
        return null;
    }

    /**
     * Generate a default game name based on the current date/time.
     */
    private function generateGameName($userId): string
    {
        $user = (new \App\Models\UserModel())->findById($userId);
        return $user['username']."'s Game of " . date('M j, Y');
    }

    /**
     * Calculate the scheduled_at timestamp for an email based on frequency preference.
     */
    private function getEmailScheduledAt(string $freq): string
    {
        return match ($freq) {
            'daily'  => date('Y-m-d 08:00:00', strtotime('tomorrow')),
            'weekly' => date('Y-m-d 08:00:00', strtotime('next Sunday')),
            default  => date('Y-m-d H:i:s'), // immediate
        };
    }
}
