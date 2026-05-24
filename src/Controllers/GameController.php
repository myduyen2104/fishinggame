<?php
namespace App\Controllers;

use App\Models\Card;
use App\Models\Deck;
use App\Models\GameState;
use App\Models\Player;
use App\Utils\Helper;

class GameController
{
    private GameState $gameState;
    private array $config;

    public function __construct()
    {
        $this->gameState = new GameState(Helper::getDbConnection());
        $this->config = parse_ini_file(ROOT_PATH . '/config.conf', true) ?: [];
    }

    public function createGame(): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $user = Helper::getCurrentUser();
        return ['status' => 'success', 'game_id' => $this->gameState->createGame((int)$user['user_id'])];
    }

    public function joinGame(int $gameId, int $userId, string $username, $position = null): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game) {
            return ['status' => 'error', 'message' => 'Bàn chơi không tồn tại.'];
        }

        foreach ($game['players'] as $player) {
            if ((int)$player['user_id'] === $userId) {
                $this->gameState->touchPlayer($gameId, $userId);
                return [
                    'status' => 'success',
                    'assigned_position' => (int)$player['position'],
                    'message' => 'Bạn đã ở trong bàn này.'
                ];
            }
        }

        if ($game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Bạn chỉ có thể vào bàn khi đang chờ ván mới.'];
        }
        if (empty($game['owner_user_id'])) {
            $this->gameState->updateOwner($gameId, $userId);
            $game['owner_user_id'] = $userId;
        }
        if ((int)($game['locked'] ?? 0) === 1) {
            return ['status' => 'error', 'message' => 'Bàn chơi này đã bị khóa.'];
        }

        if (count($game['players']) >= 4) {
            return ['status' => 'error', 'message' => 'Bàn đã đầy (tối đa 4 người).'];
        }

        $occupiedPositions = array_map('intval', array_column($game['players'], 'position'));
        if ($position === null || $position === '') {
            $position = $this->findAvailablePosition($occupiedPositions);
        } else {
            $position = (int)$position;
        }

        if ($position === null || !in_array($position, [0, 1, 2, 3], true)) {
            return ['status' => 'error', 'message' => 'Vị trí không hợp lệ.'];
        }
        if (in_array($position, $occupiedPositions, true)) {
            return ['status' => 'error', 'message' => 'Vị trí này đã có người ngồi.'];
        }

        $success = $this->gameState->addPlayer($gameId, $userId, $username, $position);
        if ($success) {
            $this->gameState->touchPlayer($gameId, $userId);
        }
        return $success
            ? ['status' => 'success', 'assigned_position' => $position]
            : ['status' => 'error', 'message' => 'Không thể vào bàn.'];
    }

    public function addBot(int $gameId, int $ownerUserId, ?string $botName = null): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game) {
            return ['status' => 'error', 'message' => 'Bàn chơi không tồn tại.'];
        }
        if ($game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Chỉ có thể thêm bot khi bàn đang chờ.'];
        }
        if ((int)($game['owner_user_id'] ?? 0) !== $ownerUserId) {
            return ['status' => 'error', 'message' => 'Chỉ chủ phòng mới được thêm bot.'];
        }
        if (count($game['players']) >= 4) {
            return ['status' => 'error', 'message' => 'Bàn đã đầy (tối đa 4 người).'];
        }

        $occupiedPositions = array_map('intval', array_column($game['players'], 'position'));
        $position = $this->findAvailablePosition($occupiedPositions);
        if ($position === null) {
            return ['status' => 'error', 'message' => 'Không còn vị trí trống.'];
        }

        $botCount = count(array_filter($game['players'], fn($player) => (int)($player['is_bot'] ?? 0) === 1));
        $username = trim($botName ?? '') ?: 'Bot ' . ($botCount + 1);
        $botUserId = -1 * ((int)$gameId * 10 + $position + 1);

        $success = $this->gameState->addPlayer($gameId, $botUserId, $username, $position, true);
        if ($success) {
            $this->gameState->setLastEvent($gameId, "{$username} đã vào bàn.");
        }

        return $success
            ? ['status' => 'success', 'message' => "Đã thêm {$username}.", 'assigned_position' => $position]
            : ['status' => 'error', 'message' => 'Không thể thêm bot.'];
    }

    public function updateUsername(int $userId, string $username): array
    {
        $username = Helper::normalizeUsername($username);
        if ($username === '') {
            return ['status' => 'error', 'message' => 'Tên không được để trống'];
        }
        if (Helper::usernameLength($username) > 15) {
            return ['status' => 'error', 'message' => 'Tên người chơi tối đa 15 ký tự'];
        }
        if (!Helper::isValidUsername($username)) {
            return ['status' => 'error', 'message' => 'Tên chỉ được gồm chữ cái, số và khoảng trắng'];
        }

        Helper::setUserSession($userId, $username);
        $this->gameState->updateUsername($userId, $username);

        return [
            'status' => 'success',
            'user' => Helper::getCurrentUser()
        ];
    }

    public function setReady(int $gameId, int $userId, bool $ready): array
    {
        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Chỉ sẵn sàng được khi bàn đang chờ.'];
        }
        $player = $this->playerByUserId($game['players'], $userId);
        if (!$player) {
            return ['status' => 'error', 'message' => 'Bạn chưa ở trong bàn này.'];
        }
        if ((int)$player['position'] === (int)($game['starter_position'] ?? 0)) {
            return ['status' => 'error', 'message' => 'Người bắt đầu ván không cần bấm sẵn sàng.'];
        }

        $this->gameState->setPlayerReady($gameId, $userId, $ready);
        return [
            'status' => 'success',
            'message' => $ready ? 'Đã sẵn sàng' : 'Đã hủy sẵn sàng'
        ];
    }

    public function kickPlayer(int $gameId, int $ownerUserId, int $targetUserId): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game) {
            return ['status' => 'error', 'message' => 'Bàn chơi không tồn tại.'];
        }
        if ($game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Chỉ có thể kích người chơi khi bàn đang chờ.'];
        }
        if ((int)($game['owner_user_id'] ?? 0) !== $ownerUserId) {
            return ['status' => 'error', 'message' => 'Chỉ chủ phòng mới được kích người chơi.'];
        }
        if ($ownerUserId === $targetUserId) {
            return ['status' => 'error', 'message' => 'Chủ phòng không thể tự kích chính mình.'];
        }

        $target = $this->playerByUserId($game['players'], $targetUserId);
        if (!$target) {
            return ['status' => 'error', 'message' => 'Người chơi không còn trong bàn.'];
        }

        $this->gameState->removePlayer($gameId, $targetUserId);
        $this->gameState->setPendingDraw($gameId, null, "{$target['username']} đã bị chủ phòng mời khỏi bàn.");

        return ['status' => 'success', 'message' => "Đã kích {$target['username']} khỏi bàn."];
    }

    public function leaveGame(int $gameId, int $userId): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game) {
            return ['status' => 'success', 'message' => 'Bạn đã rời bàn.'];
        }

        $leaver = $this->playerByUserId($game['players'], $userId);
        if (!$leaver) {
            return ['status' => 'success', 'message' => 'Bạn đã rời bàn.'];
        }
        if ($game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Chỉ có thể thoát phòng khi ván chưa bắt đầu.'];
        }

        try {
            $this->gameState->beginTransaction();
            $this->gameState->removePlayer($gameId, $userId);

            $remaining = array_values(array_filter(
                $game['players'],
                fn($player) => (int)$player['user_id'] !== $userId
            ));

            if (!$remaining) {
                $this->gameState->deleteGame($gameId);
                $this->gameState->commit();
                return ['status' => 'success', 'message' => 'Bạn đã rời bàn. Bàn trống nên đã được xóa.', 'game_deleted' => true];
            }

            $event = "{$leaver['username']} đã rời bàn.";
            if ((int)($game['owner_user_id'] ?? 0) === $userId) {
                $newOwner = $this->firstHumanPlayer($remaining);
                if (!$newOwner) {
                    $this->gameState->deleteGame($gameId);
                    $this->gameState->commit();
                    return ['status' => 'success', 'message' => 'Bạn đã rời bàn. Bàn trống nên đã được xóa.', 'game_deleted' => true];
                }

                $this->gameState->updateOwner($gameId, (int)$newOwner['user_id']);
                $event .= " {$newOwner['username']} trở thành chủ phòng.";
            }

            $nextPosition = $this->normalizeStarterPosition((int)($game['starter_position'] ?? 0), $remaining);
            if (count($remaining) < 2) {
                $this->gameState->resetToWaiting($gameId, $nextPosition, $event . ' Cần thêm người chơi để bắt đầu ván mới.');
            } elseif ($game['status'] === 'PLAYING' && (int)$leaver['position'] === (int)$game['current_turn']) {
                $this->gameState->setCurrentTurn($gameId, $this->nextPlayerPosition($remaining, (int)$leaver['position']), $event);
            } elseif ($game['status'] === 'WAITING' && (int)$leaver['position'] === (int)($game['starter_position'] ?? 0)) {
                $this->gameState->resetToWaiting($gameId, $nextPosition, $event);
            } else {
                $this->gameState->setLastEvent($gameId, $event);
            }

            $this->gameState->commit();
            return ['status' => 'success', 'message' => 'Bạn đã rời bàn.'];
        } catch (\Throwable $e) {
            $this->gameState->rollBack();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function startGame(int $gameId, int $userId): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game) {
            return ['status' => 'error', 'message' => 'Bàn chơi không tồn tại.'];
        }
        if ($game['status'] !== 'WAITING') {
            return ['status' => 'error', 'message' => 'Ván đang chơi hoặc bàn chưa sẵn sàng ván mới.'];
        }

        $players = $game['players'];
        $numPlayers = count($players);
        if ($numPlayers < 2 || $numPlayers > 4) {
            return ['status' => 'error', 'message' => 'Cần 2-4 người để bắt đầu.'];
        }
        $starterPosition = $this->normalizeStarterPosition((int)($game['starter_position'] ?? 0), $players);
        $starter = $this->playerByPosition($players, $starterPosition);
        if (!$this->requiredPlayersReady($players, $starterPosition)) {
            return ['status' => 'error', 'message' => 'Tất cả người chơi còn lại cần bấm sẵn sàng.'];
        }

        $starterIsBot = $starter && (int)($starter['is_bot'] ?? 0) === 1;
        $callerIsOwner = (int)($game['owner_user_id'] ?? 0) === $userId;
        if (!$starter || ((int)$starter['user_id'] !== $userId && !($starterIsBot && $callerIsOwner))) {
            return ['status' => 'error', 'message' => 'Chỉ người bắt đầu ván này mới được bấm bắt đầu.'];
        }

        $rules = [
            2 => ['cards' => 10, 'pond1' => 6, 'pond2' => 6],
            3 => ['cards' => 7, 'pond1' => 5, 'pond2' => 5],
            4 => ['cards' => 5, 'pond1' => 6, 'pond2' => 6],
        ][$numPlayers];

        $deck = new Deck();
        $deck->shuffle();
        $lastCard = $deck->getLastCard();
        $kinhPosition = $this->previousPlayerPosition($players, $starterPosition);
        $kinhPlayer = $this->playerByPosition($players, $kinhPosition);

        $pond = $deck->draw($rules['pond1']);
        foreach ($players as $playerData) {
            $this->gameState->updatePlayer((int)$playerData['id'], $deck->draw($rules['cards']), [], 0);
        }
        $pond = array_merge($pond, $deck->draw($rules['pond2']));

        $roundNumber = (int)($game['round_number'] ?? 0) + 1;
        $this->gameState->setRoundStart(
            $gameId,
            $roundNumber,
            $starterPosition,
            (int)$kinhPlayer['user_id'],
            $lastCard ? $lastCard->jsonSerialize() : [],
            "Ván $roundNumber bắt đầu. {$starter['username']} đi đầu, {$kinhPlayer['username']} kinh bài."
        );
        $this->gameState->updateTable($gameId, $deck->jsonSerialize(), $pond, $starterPosition, null, null, null);

        return [
            'status' => 'success',
            'message' => 'Ván mới đã bắt đầu!',
            'round_number' => $roundNumber,
            'starter_position' => $starterPosition,
            'cards_per_player' => $rules['cards'],
            'pond_cards' => count($pond)
        ];
    }

    public function getGameState(int $gameId): ?array
    {
        $this->startBotStarterRoundIfReady($gameId);
        $this->markAfkPlayers($gameId);
        $this->processTurnTimeout($gameId);
        $this->processBotTurns($gameId);
        return $this->gameState->getGame($gameId);
    }

    public function heartbeat(int $gameId, int $userId): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game || !$this->playerByUserId($game['players'], $userId)) {
            return ['status' => 'error', 'message' => 'Bạn không còn trong bàn này.'];
        }

        $this->gameState->touchPlayer($gameId, $userId);
        return ['status' => 'success'];
    }

    public function getActiveGameForUser(int $userId, ?int $preferredGameId = null): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getActiveGameForUser($userId, $preferredGameId);
        if (!$game) {
            return ['status' => 'error', 'message' => 'Không có bàn đang tham gia.'];
        }

        $this->gameState->touchPlayer((int)$game['id'], $userId);
        $player = $this->playerByUserId($game['players'], $userId);
        return [
            'status' => 'success',
            'game_id' => (int)$game['id'],
            'assigned_position' => $player ? (int)$player['position'] : null,
            'game' => $this->gameState->getGame((int)$game['id'])
        ];
    }

    public function playTurn(int $gameId, int $userId, string $cardCode, ?string $targetCardCode = null): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'PLAYING') {
            return ['status' => 'error', 'message' => 'Ván bài chưa bắt đầu.'];
        }

        $players = $game['players'];
        $currentPlayerData = $this->playerByPosition($players, (int)$game['current_turn']);
        if (!$currentPlayerData || (int)$currentPlayerData['user_id'] !== $userId) {
            return ['status' => 'error', 'message' => 'Chưa đến lượt của bạn.'];
        }
        if (!empty($game['pending_draw_user_id'])) {
            return ['status' => 'error', 'message' => 'Hãy bốc bộ bài trước khi thực hiện tiếp.'];
        }

        $hand = json_decode($currentPlayerData['hand_cards'], true) ?: [];
        $pond = array_map(fn($card) => $this->cleanCardMeta($card), json_decode($game['pond_data'], true) ?: []);
        $deckObj = Deck::fromArray(json_decode($game['deck_data'], true) ?: []);
        $eatenCards = json_decode($currentPlayerData['eaten_cards'], true) ?: [];

        $handCardIndex = $this->findCardIndex($hand, $cardCode);
        if ($handCardIndex === -1) {
            return ['status' => 'error', 'message' => 'Lá bài không có trên tay.'];
        }

        $cardPlayed = $hand[$handCardIndex];
        unset($cardPlayed['just_drawn'], $cardPlayed['drawn_by'], $cardPlayed['drawn_by_name']);
        $cardObj = new Card($cardPlayed['suit'], $cardPlayed['rank']);
        $ateFromHand = false;
        $actionCards = null;
        $actionTarget = null;
        $actionTargets = [];
        $messageParts = [];

        $pokerTargetIndexes = $this->pokerTargetIndexes($cardObj, $pond);
        $bestTargetIndex = $this->bestEatTargetIndex($cardObj, $pond, count($players));
        $targetIndex = $targetCardCode ? $this->findCardIndex($pond, $targetCardCode) : -1;

        if ($targetCardCode && $targetIndex === -1) {
            return ['status' => 'error', 'message' => 'Lá bài trong ao không hợp lệ.'];
        }
        if (!$targetCardCode && $pokerTargetIndexes) {
            $targetIndex = $pokerTargetIndexes[0];
        } elseif (!$targetCardCode) {
            $targetIndex = $bestTargetIndex;
        }

        if ($targetIndex !== -1 && $pokerTargetIndexes && in_array($targetIndex, $pokerTargetIndexes, true)) {
            array_splice($hand, $handCardIndex, 1);
            $targets = [];
            foreach ($pokerTargetIndexes as $index) {
                $targets[] = $this->cleanCardMeta($pond[$index]);
            }
            rsort($pokerTargetIndexes);
            foreach ($pokerTargetIndexes as $index) {
                array_splice($pond, $index, 1);
            }
            $eatenCards[] = $cardPlayed;
            foreach ($targets as $targetCardData) {
                $eatenCards[] = $targetCardData;
            }
            $actionCards = array_merge([$this->cleanCardMeta($cardPlayed)], $targets);
            $actionTargets = $targets;
            $actionTarget = $targets[0] ?? null;
            $ateFromHand = true;
            $messageParts[] = "{$currentPlayerData['username']} đánh {$cardObj} và ăn Cú Poker {$cardObj->rank}.";
        } elseif ($targetIndex !== -1) {
            $targetCardData = $pond[$targetIndex];
            $targetObj = new Card($targetCardData['suit'], $targetCardData['rank']);
            if (!$cardObj->canEat($targetObj)) {
                return ['status' => 'error', 'message' => 'Không thể ăn lá bài này.'];
            }
            array_splice($hand, $handCardIndex, 1);
            array_splice($pond, $targetIndex, 1);
            $eatenCards[] = $cardPlayed;
            $eatenCards[] = $this->cleanCardMeta($targetCardData);
            $actionCards = [$this->cleanCardMeta($cardPlayed), $this->cleanCardMeta($targetCardData)];
            $actionTarget = $this->cleanCardMeta($targetCardData);
            $ateFromHand = true;
            $messageParts[] = "{$currentPlayerData['username']} đánh {$cardObj} và ăn {$targetObj}.";
        }

        if (!$ateFromHand) {
            array_splice($hand, $handCardIndex, 1);
            $pond[] = $cardPlayed;
            $messageParts[] = "{$currentPlayerData['username']} thả {$cardObj} xuống ao.";
        }

        $score = $this->calculateScore($currentPlayerData, $eatenCards, count($players));
        $this->gameState->updatePlayer((int)$currentPlayerData['id'], $hand, $eatenCards, $score);
        $event = implode(' ', $messageParts);
        $lastAction = [
            'id' => uniqid('act_', true),
            'type' => 'play_card',
            'player_id' => (int)$currentPlayerData['id'],
            'user_id' => (int)$currentPlayerData['user_id'],
            'player_name' => $currentPlayerData['username'],
            'position' => (int)$currentPlayerData['position'],
            'card' => $this->cleanCardMeta($cardPlayed),
            'target' => $actionTarget,
            'targets' => $actionTargets,
            'ate' => $ateFromHand,
            'combo' => $actionTargets ? 'poker' : null,
        ];
        $this->gameState->updateTable(
            $gameId,
            $deckObj->jsonSerialize(),
            $pond,
            (int)$currentPlayerData['position'],
            null,
            null,
            $event,
            $actionCards,
            $lastAction
        );
        $this->gameState->setPendingDraw($gameId, $userId, $event . ' Hãy bấm bộ bài để bốc bài.');

        return [
            'status' => 'success',
            'message' => $event . ' Hãy bấm bộ bài để bốc bài.',
            'ate_from_hand' => $ateFromHand,
            'score' => $score,
            'needs_draw' => true,
            'is_finished' => false
        ];
    }

    public function drawCard(int $gameId, int $userId): array
    {
        if (!Helper::isLoggedIn()) {
            return ['status' => 'error', 'message' => 'Vui lòng đăng nhập'];
        }

        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'PLAYING') {
            return ['status' => 'error', 'message' => 'Ván bài chưa bắt đầu.'];
        }
        if ((int)($game['pending_draw_user_id'] ?? 0) !== $userId) {
            return ['status' => 'error', 'message' => 'Chỉ người vừa đánh bài mới được bốc bộ bài.'];
        }

        $players = $game['players'];
        $currentPlayerData = $this->playerByPosition($players, (int)$game['current_turn']);
        if (!$currentPlayerData || (int)$currentPlayerData['user_id'] !== $userId) {
            return ['status' => 'error', 'message' => 'Chưa đến lượt của bạn.'];
        }

        $pond = array_map(fn($card) => $this->cleanCardMeta($card), json_decode($game['pond_data'], true) ?: []);
        $deckObj = Deck::fromArray(json_decode($game['deck_data'], true) ?: []);
        $hand = json_decode($currentPlayerData['hand_cards'], true) ?: [];
        $eatenCards = json_decode($currentPlayerData['eaten_cards'], true) ?: [];
        $messageParts = [];
        $lastDrawnCard = null;
        $actionCards = null;
        $actionTarget = null;
        $drawnCardData = null;

        $drawnCard = $deckObj->drawOne();
        if ($drawnCard) {
            $drawnCardData = $drawnCard->jsonSerialize();
            $targetIndex = $this->bestEatTargetIndex($drawnCard, $pond, count($players));

            if ($targetIndex !== -1) {
                $targetCardData = $pond[$targetIndex];
                $targetObj = new Card($targetCardData['suit'], $targetCardData['rank']);
                $eatenCards[] = $drawnCardData;
                $eatenCards[] = $this->cleanCardMeta($targetCardData);
                $actionCards = [$this->cleanCardMeta($drawnCardData), $this->cleanCardMeta($targetCardData)];
                $actionTarget = $this->cleanCardMeta($targetCardData);
                array_splice($pond, $targetIndex, 1);
                $messageParts[] = "Bốc {$drawnCard} và ăn {$targetObj}.";
            } else {
                $drawnCardData['just_drawn'] = true;
                $drawnCardData['drawn_by'] = $userId;
                $drawnCardData['drawn_by_name'] = $currentPlayerData['username'];
                $pond[] = $drawnCardData;
                $lastDrawnCard = $drawnCardData;
                $messageParts[] = "Bốc {$drawnCard}, không ăn được nên đặt lên ao.";
            }
        }

        $score = $this->calculateScore($currentPlayerData, $eatenCards, count($players));
        $this->gameState->updatePlayer((int)$currentPlayerData['id'], $hand, $eatenCards, $score);
        foreach ($players as &$player) {
            if ((int)$player['id'] === (int)$currentPlayerData['id']) {
                $player['eaten_cards'] = json_encode($eatenCards);
                $player['score'] = $score;
                break;
            }
        }
        unset($player);

        $isFinished = $deckObj->count() === 0;
        $nextTurn = $this->nextPlayerPosition($players, (int)$currentPlayerData['position']);
        $event = implode(' ', $messageParts);
        $lastAction = $drawnCardData ? [
            'id' => uniqid('act_', true),
            'type' => 'draw_card',
            'player_id' => (int)$currentPlayerData['id'],
            'user_id' => (int)$currentPlayerData['user_id'],
            'player_name' => $currentPlayerData['username'],
            'position' => (int)$currentPlayerData['position'],
            'card' => $this->cleanCardMeta($drawnCardData),
            'target' => $actionTarget,
            'ate' => $actionTarget !== null,
        ] : null;

        if ($isFinished) {
            $nextRoundStarter = $this->nextPlayerPosition($players, (int)$game['starter_position']);
            $players = $this->finishRound($game, $players, $pond, $event);
            $pond = [];
            $nextTurn = $nextRoundStarter;
            $event .= ' Ván đã kết thúc.';
            $lastDrawnCard = null;
            $actionCards = null;
            $lastAction = null;
        }

        $this->gameState->setPendingDraw($gameId, null, $event);
        $this->gameState->updateTable(
            $gameId,
            $deckObj->jsonSerialize(),
            $pond,
            $nextTurn,
            $lastDrawnCard,
            $lastDrawnCard ? $userId : null,
            $event,
            $actionCards,
            $lastAction
        );

        return [
            'status' => 'success',
            'message' => $event,
            'score' => $score,
            'is_finished' => $isFinished,
            'players' => $isFinished ? $players : null
        ];
    }

    private function finishRound(array $game, array $players, array $pond, string $event): array
    {
        $gameId = (int)$game['id'];
        $numPlayers = count($players);
        $threshold = $this->baseScoreForPlayerCount($numPlayers);
        $kinhBaiUserId = (int)($game['kinh_bai_user_id'] ?? 0);

        foreach ($players as &$player) {
            $hand = json_decode($player['hand_cards'], true) ?: [];
            $eatenCards = json_decode($player['eaten_cards'], true) ?: [];

            if ((int)$player['user_id'] === $kinhBaiUserId) {
                $eatenCards = array_merge($eatenCards, array_map(fn($card) => $this->cleanCardMeta($card), $pond));
            }

            $player['score'] = $this->calculateScore($player, $eatenCards, $numPlayers);
            $player['eaten_cards'] = json_encode($eatenCards);
            $this->gameState->updatePlayer((int)$player['id'], $hand, $eatenCards, (int)$player['score']);
        }
        unset($player);

        foreach ($players as &$player) {
            $player['final_score'] = (int)$player['score'] - $threshold;
        }
        unset($player);

        foreach ($players as $player) {
            $this->gameState->updatePlayerScore((int)$player['id'], (int)$player['final_score']);
            $this->gameState->addToPlayerTotalScore((int)$player['id'], (int)$player['final_score']);
        }

        $roundNo = (int)($game['round_number'] ?? 1);
        $this->gameState->saveGameHistory($gameId, $roundNo, $players);

        $players = $this->kickAfkPlayersAfterRound($gameId, $players);
        if (!$players) {
            $this->gameState->deleteGame($gameId);
            return [];
        }

        $nextStarter = $this->nextPlayerPosition($players, (int)$game['starter_position']);
        $this->gameState->prepareNextRound($gameId, $nextStarter, $event . " Người bắt đầu ván sau là vị trí $nextStarter.", $threshold);

        return $players;
    }

    private function baseScoreForPlayerCount(int $numPlayers): int
    {
        $rules = $this->config['game_rules'] ?? [];
        return match ($numPlayers) {
            2 => (int)($rules['points_2_players'] ?? 110),
            3 => (int)($rules['points_3_players'] ?? 70),
            4 => (int)($rules['points_4_players'] ?? 55),
            default => 0,
        };
    }

    private function calculateScore(array $playerData, array $eatenCards, int $numPlayers): int
    {
        $playerModel = new Player((int)$playerData['user_id'], $playerData['username']);
        foreach ($eatenCards as $card) {
            $clean = $this->cleanCardMeta($card);
            $playerModel->eatenCards[] = new Card($clean['suit'], $clean['rank']);
        }
        return $playerModel->calculateScore($numPlayers);
    }

    private function bestEatTargetIndex(Card $card, array $pond, int $numPlayers): int
    {
        $bestIndex = -1;
        $bestScore = -1;

        foreach ($pond as $index => $pondCard) {
            $target = new Card($pondCard['suit'], $pondCard['rank']);
            if (!$card->canEat($target)) {
                continue;
            }

            $score = $this->cardScore($target, $numPlayers);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $index;
            }
        }

        return $bestIndex;
    }

    private function pokerTargetIndexes(Card $card, array $pond): array
    {
        if (!in_array($card->rank, ['5', '10', 'J', 'Q', 'K'], true)) {
            return [];
        }

        $indexes = [];
        foreach ($pond as $index => $pondCard) {
            if (($pondCard['rank'] ?? null) === $card->rank) {
                $indexes[] = $index;
            }
        }

        return count($indexes) === 3 ? $indexes : [];
    }

    private function processBotTurns(int $gameId): void
    {
        for ($i = 0; $i < 20; $i++) {
            $game = $this->gameState->getGame($gameId);
            if (!$game || $game['status'] !== 'PLAYING') {
                return;
            }

            $players = $game['players'];
            if ($this->humanPlayerCount($players) === 0) {
                $this->gameState->deleteGame($gameId);
                return;
            }

            $currentPlayer = $this->playerByPosition($players, (int)$game['current_turn']);
            if (!$currentPlayer || !$this->isBotControlled($currentPlayer)) {
                return;
            }

            $botUserId = (int)$currentPlayer['user_id'];
            if ((int)($game['pending_draw_user_id'] ?? 0) === $botUserId) {
                if (!$this->isScheduledActionDue($game['bot_action_available_at'] ?? null)) {
                    $this->scheduleBotActionIfNeeded($game, 'draw');
                    return;
                }
                $this->drawCard($gameId, $botUserId);
                continue;
            }

            if (!empty($game['pending_draw_user_id'])) {
                return;
            }

            $hand = json_decode($currentPlayer['hand_cards'], true) ?: [];
            if (!$hand) {
                return;
            }

            if (!$this->isScheduledActionDue($game['bot_action_available_at'] ?? null)) {
                $this->scheduleBotActionIfNeeded($game, 'play');
                return;
            }

            [$cardCode, $targetCode] = $this->chooseBotMove($currentPlayer, $hand, $game);
            $played = $this->playTurn($gameId, $botUserId, $cardCode, $targetCode);
            if (($played['status'] ?? 'error') !== 'success') {
                return;
            }
        }
    }

    private function processTurnTimeout(int $gameId): void
    {
        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'PLAYING') {
            return;
        }

        $players = $game['players'];
        $currentPlayer = $this->playerByPosition($players, (int)$game['current_turn']);
        if (!$currentPlayer || $this->isBotControlled($currentPlayer)) {
            return;
        }

        $currentUserId = (int)$currentPlayer['user_id'];
        if ((int)($game['pending_draw_user_id'] ?? 0) === $currentUserId) {
            if ($this->isScheduledActionDue($game['auto_draw_available_at'] ?? null)) {
                $this->drawCard($gameId, $currentUserId);
            }
            return;
        }

        if (!empty($game['pending_draw_user_id'])) {
            return;
        }

        $turnTimeoutMs = $this->timingMs('turn_timeout_ms', 60000);
        if (!$this->isElapsed($game['turn_started_at'] ?? null, $turnTimeoutMs)) {
            return;
        }

        $hand = json_decode($currentPlayer['hand_cards'], true) ?: [];
        if (!$hand) {
            return;
        }

        [$cardCode, $targetCode] = $this->chooseBotMove($currentPlayer, $hand, $game);
        $played = $this->playTurn($gameId, $currentUserId, $cardCode, $targetCode);
        if (($played['status'] ?? 'error') === 'success') {
            $this->gameState->setAutoDrawAvailableAt(
                $gameId,
                $this->futureTimestamp($this->timingMs('auto_draw_delay_ms', 3000))
            );
        }
    }

    private function scheduleBotActionIfNeeded(array $game, string $action): void
    {
        if (!empty($game['bot_action_available_at'])) {
            return;
        }

        $delay = $action === 'draw'
            ? $this->timingMs('bot_draw_delay_ms', 5000)
            : $this->timingMs('bot_play_delay_ms', 5000);

        $this->gameState->setBotActionAvailableAt((int)$game['id'], $this->futureTimestamp($delay));
    }

    private function isScheduledActionDue(?string $availableAt): bool
    {
        $timestamp = $this->serverTimestamp($availableAt);
        return $timestamp !== null && $timestamp <= time();
    }

    private function isElapsed(?string $startedAt, int $durationMs): bool
    {
        $timestamp = $this->serverTimestamp($startedAt);
        if ($timestamp === null) {
            return false;
        }

        return (time() - $timestamp) * 1000 >= $durationMs;
    }

    private function serverTimestamp(?string $value): ?int
    {
        if (empty($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if ($date instanceof \DateTimeImmutable) {
            return $date->getTimestamp();
        }

        $fallback = strtotime($value);
        return $fallback === false ? null : $fallback;
    }

    private function futureTimestamp(int $delayMs): string
    {
        return gmdate('Y-m-d H:i:s', time() + max(1, (int)ceil($delayMs / 1000)));
    }

    private function timingMs(string $key, int $default): int
    {
        return max(0, (int)($this->config['timing'][$key] ?? $default));
    }

    private function markAfkPlayers(int $gameId): void
    {
        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'PLAYING') {
            return;
        }

        $timeoutMs = $this->timingMs('afk_timeout_ms', 15000);
        foreach ($game['players'] as $player) {
            if ((int)($player['is_bot'] ?? 0) === 1 || (int)($player['afk_bot_active'] ?? 0) === 1) {
                continue;
            }
            if ($this->isElapsed($player['last_seen_at'] ?? null, $timeoutMs)) {
                $this->gameState->markPlayerAfk((int)$player['id']);
                $this->gameState->setLastEvent($gameId, "{$player['username']} mất kết nối, bot sẽ chơi thay đến hết ván.");
            }
        }
    }

    private function kickAfkPlayersAfterRound(int $gameId, array $players): array
    {
        $remaining = [];
        $kickedNames = [];
        foreach ($players as $player) {
            if ((int)($player['kick_after_round'] ?? 0) === 1 && (int)($player['is_bot'] ?? 0) !== 1) {
                $this->gameState->removePlayer($gameId, (int)$player['user_id']);
                $kickedNames[] = $player['username'];
                continue;
            }
            $remaining[] = $player;
        }

        if ($kickedNames) {
            $ownerUserId = (int)($this->gameState->getGame($gameId)['owner_user_id'] ?? 0);
            if ($ownerUserId && !array_filter($remaining, fn($player) => (int)$player['user_id'] === $ownerUserId)) {
                $newOwner = $this->firstHumanPlayer($remaining);
                if ($newOwner) {
                    $this->gameState->updateOwner($gameId, (int)$newOwner['user_id']);
                }
            }
            $this->gameState->setLastEvent($gameId, implode(', ', $kickedNames) . ' đã bị đưa khỏi phòng do mất kết nối.');
        }

        return $remaining;
    }

    private function isBotControlled(array $player): bool
    {
        return (int)($player['is_bot'] ?? 0) === 1 || (int)($player['afk_bot_active'] ?? 0) === 1;
    }

    private function startBotStarterRoundIfReady(int $gameId): void
    {
        $game = $this->gameState->getGame($gameId);
        if (!$game || $game['status'] !== 'WAITING') {
            return;
        }

        $players = $game['players'];
        if (count($players) < 2 || $this->humanPlayerCount($players) === 0) {
            return;
        }

        $starterPosition = $this->normalizeStarterPosition((int)($game['starter_position'] ?? 0), $players);
        $starter = $this->playerByPosition($players, $starterPosition);
        if (!$starter || (int)($starter['is_bot'] ?? 0) !== 1) {
            return;
        }

        if (!$this->requiredPlayersReady($players, $starterPosition)) {
            return;
        }

        $ownerUserId = (int)($game['owner_user_id'] ?? 0);
        if ($ownerUserId !== 0) {
            $this->startGame($gameId, $ownerUserId);
        }
    }

    private function requiredPlayersReady(array $players, int $starterPosition): bool
    {
        foreach ($players as $player) {
            if ((int)$player['position'] === $starterPosition) {
                continue;
            }
            if ((int)($player['is_bot'] ?? 0) === 1) {
                continue;
            }
            if ((int)$player['ready'] !== 1) {
                return false;
            }
        }

        return true;
    }

    private function chooseBotMove(array $botPlayer, array $hand, array $game): array
    {
        $pond = array_map(fn($card) => $this->cleanCardMeta($card), json_decode($game['pond_data'], true) ?: []);
        $numPlayers = count($game['players']);
        $best = null;

        foreach ($hand as $card) {
            $cardObj = new Card($card['suit'], $card['rank']);
            $pokerTargetIndexes = $this->pokerTargetIndexes($cardObj, $pond);
            if ($pokerTargetIndexes) {
                $target = $pond[$pokerTargetIndexes[0]];
                $score = array_sum(array_map(
                    fn($index) => $this->cardScore(new Card($pond[$index]['suit'], $pond[$index]['rank']), $numPlayers),
                    $pokerTargetIndexes
                ));
                if (!$best || $score > $best['score']) {
                    $best = [
                        'score' => $score,
                        'card' => $card['rank'] . $card['suit'],
                        'target' => $target['rank'] . $target['suit'],
                    ];
                }
                continue;
            }

            $targetIndex = $this->bestEatTargetIndex($cardObj, $pond, $numPlayers);
            if ($targetIndex === -1) {
                continue;
            }

            $target = $pond[$targetIndex];
            $score = $this->cardScore(new Card($target['suit'], $target['rank']), $numPlayers);
            if (!$best || $score > $best['score']) {
                $best = [
                    'score' => $score,
                    'card' => $card['rank'] . $card['suit'],
                    'target' => $target['rank'] . $target['suit'],
                ];
            }
        }

        if ($best) {
            return [$best['card'], $best['target']];
        }

        usort($hand, fn($a, $b) => $this->cardScore(new Card($a['suit'], $a['rank']), $numPlayers) <=> $this->cardScore(new Card($b['suit'], $b['rank']), $numPlayers));
        $card = $hand[0];
        return [$card['rank'] . $card['suit'], null];
    }

    private function cardScore(Card $card, int $numPlayers): int
    {
        if ($card->color === 'Red') {
            if ($card->rank === 'A') return 20;
            if ($card->rank === '9') return 10;
            if (in_array($card->rank, ['10', 'J', 'Q', 'K'], true)) return 10;
            if (is_numeric($card->rank)) return (int)$card->rank;
        }

        if ($card->color === 'Black' && $card->rank === 'A' && ($numPlayers === 2 || $numPlayers === 4)) {
            return 5;
        }

        return 0;
    }

    private function cleanCardMeta(array $card): array
    {
        return [
            'suit' => $card['suit'],
            'suit_name' => match ($card['suit']) {
                'H' => 'Cơ',
                'D' => 'Rô',
                'C' => 'Chuồn',
                'S' => 'Bích',
                default => $card['suit'],
            },
            'rank' => $card['rank'],
            'color' => $card['color'] ?? (in_array($card['suit'], ['H', 'D'], true) ? 'Red' : 'Black'),
            'code' => $card['rank'] . $card['suit']
        ];
    }

    private function findCardIndex(array $cards, string $code): int
    {
        foreach ($cards as $idx => $card) {
            if (($card['rank'] . $card['suit']) === $code) {
                return $idx;
            }
        }
        return -1;
    }

    private function findAvailablePosition(array $occupiedPositions): ?int
    {
        for ($i = 0; $i < 4; $i++) {
            if (!in_array($i, $occupiedPositions, true)) {
                return $i;
            }
        }
        return null;
    }

    private function normalizeStarterPosition(int $position, array $players): int
    {
        return $this->playerByPosition($players, $position) ? $position : (int)$players[0]['position'];
    }

    private function nextPlayerPosition(array $players, int $position): int
    {
        $positions = array_values(array_map('intval', array_column($players, 'position')));
        sort($positions);

        foreach ($positions as $candidate) {
            if ($candidate > $position) {
                return $candidate;
            }
        }

        return $positions[0] ?? 0;
    }

    private function previousPlayerPosition(array $players, int $position): int
    {
        $positions = array_values(array_map('intval', array_column($players, 'position')));
        sort($positions);

        $previous = null;
        foreach ($positions as $candidate) {
            if ($candidate >= $position) {
                break;
            }
            $previous = $candidate;
        }

        return $previous ?? end($positions) ?: 0;
    }

    private function playerByUserId(array $players, int $userId): ?array
    {
        foreach ($players as $player) {
            if ((int)$player['user_id'] === $userId) {
                return $player;
            }
        }
        return null;
    }

    private function playerByPosition(array $players, int $position): ?array
    {
        foreach ($players as $player) {
            if ((int)$player['position'] === $position) {
                return $player;
            }
        }
        return null;
    }

    private function firstHumanPlayer(array $players): ?array
    {
        foreach ($players as $player) {
            if ((int)($player['is_bot'] ?? 0) !== 1) {
                return $player;
            }
        }
        return null;
    }

    private function humanPlayerCount(array $players): int
    {
        return count(array_filter($players, fn($player) => (int)($player['is_bot'] ?? 0) !== 1));
    }

    public function getGameHistory(int $gameId): array
    {
        return $this->gameState->getGameHistory($gameId);
    }

    public function getAllGameHistory(int $limit = 10, int $offset = 0): array
    {
        return $this->gameState->getAllGameHistory($limit, $offset);
    }

    public function getUserGameHistory(int $userId, int $limit = 10, int $offset = 0): array
    {
        return $this->gameState->getUserGameHistory($userId, $limit, $offset);
    }

    public function getUserStats(int $userId): array
    {
        return $this->gameState->getUserStats($userId);
    }

    public function cleanupOldGames(int $days = 7): int
    {
        return $this->gameState->cleanupOldFinishedGames($days);
    }
}
