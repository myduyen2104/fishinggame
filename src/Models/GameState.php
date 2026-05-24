<?php
namespace App\Models;

use PDO;

class GameState
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function createGame(int $ownerUserId): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO games (status, current_turn, owner_user_id, starter_position, round_number, locked, created_at, updated_at)
            VALUES ('WAITING', 0, ?, 0, 0, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([$ownerUserId]);
        return (int)$this->pdo->lastInsertId();
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function getGame(int $gameId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM games WHERE id = ?");
        $stmt->execute([$gameId]);
        $game = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$game) {
            return null;
        }

        $stmtPlayers = $this->pdo->prepare("SELECT * FROM game_players WHERE game_id = ? ORDER BY position ASC");
        $stmtPlayers->execute([$gameId]);
        $game['players'] = $stmtPlayers->fetchAll(PDO::FETCH_ASSOC);

        $stmtHistory = $this->pdo->prepare("
            SELECT *
            FROM games_history
            WHERE game_id = ?
            ORDER BY round_no DESC, game_date DESC
            LIMIT 20
        ");
        $stmtHistory->execute([$gameId]);
        $game['round_history'] = $stmtHistory->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return $game;
    }

    public function updateTable(
        int $gameId,
        array $deckData,
        array $pondData,
        int $currentTurn,
        ?array $lastDrawnCard = null,
        ?int $lastDrawnUserId = null,
        ?string $lastEvent = null,
        ?array $lastActionCards = null,
        ?array $lastAction = null
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET deck_data = ?,
                pond_data = ?,
                turn_started_at = CASE WHEN current_turn <> ? THEN CURRENT_TIMESTAMP ELSE turn_started_at END,
                current_turn = ?,
                last_drawn_card = ?,
                last_drawn_user_id = ?,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_event = COALESCE(?, last_event),
                last_action_cards = ?,
                last_action = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            json_encode($deckData),
            json_encode($pondData),
            $currentTurn,
            $currentTurn,
            $lastDrawnCard ? json_encode($lastDrawnCard) : null,
            $lastDrawnUserId,
            $lastEvent,
            $lastActionCards ? json_encode($lastActionCards) : null,
            $lastAction ? json_encode($lastAction) : null,
            $gameId
        ]);
    }

    public function addPlayer(int $gameId, int $userId, string $username, int $position, bool $isBot = false): bool
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO game_players (game_id, user_id, username, position, ready, total_score, is_bot)
            VALUES (?, ?, ?, ?, ?, 0, ?)
        ");
        return $stmt->execute([$gameId, $userId, $username, $position, $isBot ? 1 : 0, $isBot ? 1 : 0]);
    }

    public function removePlayer(int $gameId, int $userId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM game_players WHERE game_id = ? AND user_id = ?");
        $stmt->execute([$gameId, $userId]);
    }

    public function deleteGame(int $gameId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM games WHERE id = ?");
        $stmt->execute([$gameId]);
    }

    public function updateOwner(int $gameId, int $ownerUserId): void
    {
        $stmt = $this->pdo->prepare("UPDATE games SET owner_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$ownerUserId, $gameId]);
    }

    public function setCurrentTurn(int $gameId, int $position, string $event): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET current_turn = ?,
                pending_draw_user_id = NULL,
                turn_started_at = CURRENT_TIMESTAMP,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_event = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$position, $event, $gameId]);
    }

    public function updatePlayer(int $playerId, array $hand, array $eatenCards, int $score): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE game_players
            SET hand_cards = ?, eaten_cards = ?, score = ?
            WHERE id = ?
        ");
        $stmt->execute([
            json_encode($hand),
            json_encode($eatenCards),
            $score,
            $playerId
        ]);
    }

    public function updatePlayerScore(int $playerId, int $score): void
    {
        $stmt = $this->pdo->prepare("UPDATE game_players SET score = ? WHERE id = ?");
        $stmt->execute([$score, $playerId]);
    }

    public function addToPlayerTotalScore(int $playerId, int $delta): void
    {
        $stmt = $this->pdo->prepare("UPDATE game_players SET total_score = COALESCE(total_score, 0) + ? WHERE id = ?");
        $stmt->execute([$delta, $playerId]);
    }

    public function updateUsername(int $userId, string $username): void
    {
        $stmt = $this->pdo->prepare("UPDATE game_players SET username = ? WHERE user_id = ?");
        $stmt->execute([$username, $userId]);
    }

    public function updateStatus(int $gameId, string $status): void
    {
        $stmt = $this->pdo->prepare("UPDATE games SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $gameId]);
    }

    public function setPlayerReady(int $gameId, int $userId, bool $ready): void
    {
        $stmt = $this->pdo->prepare("UPDATE game_players SET ready = ? WHERE game_id = ? AND user_id = ?");
        $stmt->execute([$ready ? 1 : 0, $gameId, $userId]);
    }

    public function resetReady(int $gameId): void
    {
        $stmt = $this->pdo->prepare("UPDATE game_players SET ready = CASE WHEN COALESCE(is_bot, 0) = 1 THEN 1 ELSE 0 END WHERE game_id = ?");
        $stmt->execute([$gameId]);
    }

    public function setRoundStart(
        int $gameId,
        int $roundNumber,
        int $starterPosition,
        int $starterUserId,
        array $lastCard,
        string $event
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET round_number = ?,
                starter_position = ?,
                current_turn = ?,
                kinh_bai_user_id = ?,
                kinh_bai_last_card = ?,
                pending_draw_user_id = NULL,
                turn_started_at = CURRENT_TIMESTAMP,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_action = NULL,
                last_action_cards = NULL,
                last_drawn_card = NULL,
                last_drawn_user_id = NULL,
                last_event = ?,
                status = 'PLAYING',
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            $roundNumber,
            $starterPosition,
            $starterPosition,
            $starterUserId,
            json_encode($lastCard),
            $event,
            $gameId
        ]);
    }

    public function prepareNextRound(int $gameId, int $nextStarterPosition, string $event, int $baseScore): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET status = 'WAITING',
                current_turn = ?,
                starter_position = ?,
                deck_data = NULL,
                pond_data = NULL,
                kinh_bai_user_id = NULL,
                kinh_bai_last_card = NULL,
                pending_draw_user_id = NULL,
                turn_started_at = CURRENT_TIMESTAMP,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_action = NULL,
                last_action_cards = NULL,
                last_drawn_card = NULL,
                last_drawn_user_id = NULL,
                last_event = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$nextStarterPosition, $nextStarterPosition, $event, $gameId]);
        $this->resetPlayersForNextRound($gameId, $baseScore);
    }

    public function resetPlayersForNextRound(int $gameId, int $baseScore): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE game_players
            SET hand_cards = ?,
                eaten_cards = ?,
                score = ?,
                ready = CASE WHEN COALESCE(is_bot, 0) = 1 THEN 1 ELSE 0 END,
                afk_bot_active = 0,
                kick_after_round = 0
            WHERE game_id = ?
        ");
        $emptyCards = json_encode([]);
        $stmt->execute([$emptyCards, $emptyCards, $baseScore, $gameId]);
    }

    public function resetToWaiting(int $gameId, int $nextStarterPosition, string $event): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET status = 'WAITING',
                current_turn = ?,
                starter_position = ?,
                deck_data = NULL,
                pond_data = NULL,
                kinh_bai_user_id = NULL,
                kinh_bai_last_card = NULL,
                pending_draw_user_id = NULL,
                turn_started_at = CURRENT_TIMESTAMP,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_action = NULL,
                last_action_cards = NULL,
                last_drawn_card = NULL,
                last_drawn_user_id = NULL,
                last_event = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$nextStarterPosition, $nextStarterPosition, $event, $gameId]);
        $this->resetReady($gameId);
    }

    public function saveGameHistory(int $gameId, int $roundNo, array $players): void
    {
        $winner = null;
        $winnerScore = PHP_INT_MIN;
        foreach ($players as $player) {
            $score = (int)($player['final_score'] ?? $player['score'] ?? 0);
            if ($score > $winnerScore) {
                $winner = (int)$player['id'];
                $winnerScore = $score;
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO games_history (game_id, round_no, players_data, winner_id, winner_score)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $gameId,
            $roundNo,
            json_encode($players),
            $winner,
            $winnerScore
        ]);
    }

    public function setPendingDraw(int $gameId, ?int $userId, string $event): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET pending_draw_user_id = ?,
                bot_action_available_at = NULL,
                auto_draw_available_at = NULL,
                last_event = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$userId, $event, $gameId]);
    }

    public function setBotActionAvailableAt(int $gameId, ?string $availableAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET bot_action_available_at = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$availableAt, $gameId]);
    }

    public function setAutoDrawAvailableAt(int $gameId, ?string $availableAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET auto_draw_available_at = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$availableAt, $gameId]);
    }

    public function setLastEvent(int $gameId, string $event): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE games
            SET last_event = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$event, $gameId]);
    }

    public function touchPlayer(int $gameId, int $userId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE game_players
            SET last_seen_at = CURRENT_TIMESTAMP,
                afk_bot_active = 0
            WHERE game_id = ? AND user_id = ?
        ");
        $stmt->execute([$gameId, $userId]);
    }

    public function markPlayerAfk(int $playerId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE game_players
            SET afk_bot_active = 1,
                kick_after_round = 1
            WHERE id = ?
        ");
        $stmt->execute([$playerId]);
    }

    public function getActiveGameForUser(int $userId, ?int $preferredGameId = null): ?array
    {
        if ($preferredGameId) {
            $stmt = $this->pdo->prepare("
                SELECT g.id
                FROM games g
                JOIN game_players gp ON gp.game_id = g.id
                WHERE gp.user_id = ?
                  AND g.id = ?
                  AND g.status IN ('WAITING', 'PLAYING')
                LIMIT 1
            ");
            $stmt->execute([$userId, $preferredGameId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $this->getGame((int)$row['id']);
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT g.id
            FROM games g
            JOIN game_players gp ON gp.game_id = g.id
            WHERE gp.user_id = ?
              AND g.status IN ('WAITING', 'PLAYING')
            ORDER BY g.updated_at DESC, g.id DESC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->getGame((int)$row['id']) : null;
    }

    public function lockGame(int $gameId): void
    {
        $stmt = $this->pdo->prepare("UPDATE games SET locked = 1 WHERE id = ?");
        $stmt->execute([$gameId]);
    }

    public function getGameHistory(int $gameId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT gh.*, g.status as game_status
            FROM games_history gh
            JOIN games g ON gh.game_id = g.id
            WHERE gh.game_id = ?
            ORDER BY gh.round_no DESC, gh.game_date DESC
        ");
        $stmt->execute([$gameId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getAllGameHistory(int $limit = 10, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare("
            SELECT gh.*, g.status as game_status
            FROM games_history gh
            JOIN games g ON gh.game_id = g.id
            ORDER BY gh.game_date DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getUserGameHistory(int $userId, int $limit = 10, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare("
            SELECT gh.*, g.status as game_status, gp.username
            FROM games_history gh
            JOIN games g ON gh.game_id = g.id
            JOIN game_players gp ON gh.game_id = gp.game_id
            WHERE gp.user_id = ?
            ORDER BY gh.game_date DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$userId, $limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getUserStats(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT gh.players_data, gh.winner_id, gp.id as player_id
            FROM games_history gh
            JOIN game_players gp ON gh.game_id = gp.game_id
            WHERE gp.user_id = ?
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalScore = 0;
        $scoredGames = 0;
        $gamesWon = 0;

        foreach ($rows as $row) {
            if ((int)$row['winner_id'] === (int)$row['player_id']) {
                $gamesWon++;
            }

            $players = json_decode($row['players_data'], true) ?: [];
            foreach ($players as $player) {
                if ((int)($player['id'] ?? 0) === (int)$row['player_id']) {
                    $totalScore += (int)($player['final_score'] ?? $player['score'] ?? 0);
                    $scoredGames++;
                    break;
                }
            }
        }

        return [
            'total_games' => count($rows),
            'games_won' => $gamesWon,
            'avg_score' => $scoredGames > 0 ? round($totalScore / $scoredGames, 1) : 0,
        ];
    }

    public function cleanupOldFinishedGames(int $days = 7): int
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM games
            WHERE locked = 1
              AND updated_at < datetime('now', ?)
        ");
        $stmt->execute(['-' . $days . ' days']);
        return $stmt->rowCount();
    }
}
