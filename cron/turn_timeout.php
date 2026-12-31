<?php

/**
 * cron/turn_timeout.php
 *
 * Checks all active games for players who have exceeded their turn deadline.
 * Eliminates timed-out players, advances the turn, and queues notifications.
 *
 * Schedule: every 15 minutes
 *   * /15 * * * * php /var/www/paravia/cron/turn_timeout.php >> /var/log/paravia_timeout.log 2>&1
 *
 * Rules implemented (R013 equivalent):
 *   - If turn_deadline is past and player is NOT on vacation → eliminate as dead
 *   - If on_vacation = 1 → skip (deadline suspended)
 *   - After elimination, advance to next active player or end game
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('CRON_CONTEXT', true);

require_once BASE_PATH . '/app/bootstrap_env.php';
require_once BASE_PATH . '/app/config/app.php';
require_once BASE_PATH . '/app/config/database.php';

// ── Autoloader ────────────────────────────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    $prefixes = [
        'App\\Models\\'   => BASE_PATH . '/app/Models/',
        'App\\Services\\' => BASE_PATH . '/app/Services/',
        'App\\Helpers\\'  => BASE_PATH . '/app/Helpers/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (file_exists($file)) require_once $file;
            return;
        }
    }
});

// ── File lock ─────────────────────────────────────────────────────────────────
$lockFile = sys_get_temp_dir() . '/paravia_turn_timeout.lock';
$lock     = fopen($lockFile, 'c');

if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "[" . date('Y-m-d H:i:s') . "] turn_timeout: already running, skipping.\n";
    exit(0);
}

// ── Helpers ───────────────────────────────────────────────────────────────────

function logMsg(string $msg): void
{
    echo "[" . date('Y-m-d H:i:s') . "] turn_timeout: {$msg}\n";
}

// ── Run ───────────────────────────────────────────────────────────────────────
try {
    $gameModel    = new \App\Models\GameModel();
    $playerModel  = new \App\Models\GamePlayerModel();
    $settingsModel= new \App\Models\GameSettingsModel();
    $emailService = new \App\Services\EmailService();
    $engineService= new \App\Services\GameEngineService();
    $settings     = $settingsModel->get();

    $activeGames  = $gameModel->getActiveGamesForTimeoutCheck();
    $processed    = 0;
    $eliminated   = 0;

    foreach ($activeGames as $gameRow) {
        $gameId      = (int) $gameRow['id'];
        $currentSlot = (int) $gameRow['current_player_slot'];
        $currentYear = (int) $gameRow['current_year'];

        // Skip computer players (they never time out)
        if (!empty($gameRow['is_computer']) || empty($gameRow['user_id'])) {
            continue;
        }

        // Skip players on vacation
        if (!empty($gameRow['on_vacation'])) {
            logMsg("Game {$gameId} slot {$currentSlot}: player on vacation, skipping.");
            continue;
        }

        // Check deadline
        $deadline = $gameRow['turn_deadline'] ?? null;
        if (empty($deadline)) {
            continue;
        }

        $deadlineTs = strtotime($deadline);
        if ($deadlineTs === false || time() < $deadlineTs) {
            continue; // deadline not yet passed
        }

        // ── Eliminate the timed-out player ────────────────────────────────────
        $playerId = (int) $gameRow['player_id'];

        logMsg("Game {$gameId}: slot {$currentSlot} timed out. Eliminating player '{$gameRow['player_name']}'.");

        $playerModel->eliminate($playerId, 'dead', $currentYear);
        $playerModel->recordTurn(
            $gameId,
            $currentSlot,
            $currentYear,
            ['timed_out' => true],
            ['messages' => ['Player eliminated: turn deadline exceeded.']],
            $gameRow['turn_started_at'] ?? date('Y-m-d H:i:s'),
            true   // timed_out = 1
        );

        $eliminated++;

        // Notify other human players
        $humanPlayers = $playerModel->getHumanPlayers($gameId);
        foreach ($humanPlayers as $hp) {
            if ((int)$hp['slot'] === $currentSlot) continue; // skip the eliminated player
            if (!empty($hp['email'])) {
                $emailService->queue(
                    $hp['email'],
                    "A player has been eliminated in {$gameRow['name']}",
                    'emails.player_eliminated',
                    [
                        'game_name'       => $gameRow['name'],
                        'game_id'         => $gameId,
                        'eliminated_name' => $gameRow['player_name'],
                        'reason'          => 'turn timeout',
                    ]
                );
            }
        }

        // ── Check if game should end ──────────────────────────────────────────
        $remaining = $playerModel->countActivePlayers($gameId);
        if ($remaining === 0) {
            $gameModel->completeNoWinner($gameId);
            logMsg("Game {$gameId}: no players remaining. Game ended with no winner.");
            continue;
        }

        // ── Advance to next player ────────────────────────────────────────────
        $nextSlot = $playerModel->findNextActiveSlot($gameId, $currentSlot);
        if ($nextSlot === null) {
            $gameModel->completeNoWinner($gameId);
            logMsg("Game {$gameId}: no next active slot. Game ended.");
            continue;
        }

        $isNewYear  = $playerModel->isNewYearAfterSlot($gameId, $currentSlot);
        $nextYear   = $isNewYear ? $currentYear + 1 : $currentYear;

        // Run AI turns immediately if next player is computer
        $nextPlayer = $playerModel->findBySlot($gameId, $nextSlot);

        while ($nextPlayer && (int)$nextPlayer['is_computer'] === 1 && $nextPlayer['status'] === 'active') {
            $aiResult = $engineService->executeComputerTurn($nextPlayer, $nextYear);
            $aiPlayer = $aiResult['player'];

            // Bankruptcy check
            $bankrupt = $engineService->checkBankruptcy($aiPlayer);
            if ($bankrupt['bankrupt']) {
                $aiPlayer['status'] = 'bankrupt';
            }

            // Title promotion
            $titleCheck = $engineService->checkTitlePromotion($aiPlayer);
            $aiPlayer   = $titleCheck['player'];

            // Win condition
            if ($engineService->checkWinCondition($aiPlayer)) {
                $aiPlayer['status'] = 'winner';
                $playerModel->updateState((int)$nextPlayer['id'], $aiPlayer);
                $playerModel->recordTurn($gameId, $nextSlot, $nextYear, ['ai' => true], ['messages' => $aiResult['messages']], date('Y-m-d H:i:s'));
                $gameModel->complete($gameId, $nextSlot);
                logMsg("Game {$gameId}: AI (slot {$nextSlot}) won the game!");
                continue 2;
            }

            $playerModel->updateState((int)$nextPlayer['id'], $aiPlayer);
            $playerModel->recordTurn($gameId, $nextSlot, $nextYear, ['ai' => true], ['messages' => $aiResult['messages']], date('Y-m-d H:i:s'));

            $isNewYear  = $playerModel->isNewYearAfterSlot($gameId, $nextSlot);
            $nextYear   = $isNewYear ? $nextYear + 1 : $nextYear;
            $nextSlot   = $playerModel->findNextActiveSlot($gameId, $nextSlot);

            if ($nextSlot === null) {
                $gameModel->completeNoWinner($gameId);
                logMsg("Game {$gameId}: no next player after AI run. Game ended.");
                continue 2;
            }

            $nextPlayer = $playerModel->findBySlot($gameId, $nextSlot);
        }

        // Advance game to next human
        $gameModel->advanceTurn($gameId, $nextSlot, $nextYear);

        // Set new deadline
        if ($nextPlayer && !(int)$nextPlayer['is_computer']) {
            $deadline = date('Y-m-d H:i:s', time() + ($settings['days_before_turn_start_timeout'] * 86400));
            $playerModel->setTurnDeadline((int)$nextPlayer['id'], $deadline);

            // Notify next player
            if (!empty($nextPlayer['email']) && ($nextPlayer['email_notify_freq'] ?? 'immediate') !== 'never') {
                $emailService->queue(
                    $nextPlayer['email'],
                    "It's your turn in {$gameRow['name']}",
                    'emails.your_turn',
                    [
                        'game_id'     => $gameId,
                        'game_name'   => $gameRow['name'],
                        'player_name' => $nextPlayer['player_name'],
                    ]
                );
            }
        }

        $processed++;
        logMsg("Game {$gameId}: advanced to slot {$nextSlot} (year {$nextYear}).");
    }

    logMsg("Done. Processed {$processed} game(s), eliminated {$eliminated} player(s).");

} catch (\Throwable $e) {
    logMsg("ERROR: " . $e->getMessage());
    error_log('[cron/turn_timeout] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
