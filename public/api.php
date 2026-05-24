<?php
// public/api.php
define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/src/autoload.php';

use App\Controllers\GameController;
use App\Utils\Helper;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

Helper::startSession();
$action = $_GET['action'] ?? '';
$controller = new GameController();

try {
    switch ($action) {
        case 'login':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $username = Helper::normalizeUsername((string)($data['username'] ?? ''));
            $password = (string)($data['password'] ?? '');

            if ($username === '') {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Vui lòng nhập tên người dùng'], 400);
            }
            if (Helper::usernameLength($username) > 15) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Tên người chơi tối đa 15 ký tự'], 400);
            }
            if (!Helper::isValidUsername($username)) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Tên chỉ được gồm chữ cái, số và khoảng trắng'], 400);
            }

            $pdo = Helper::getDbConnection();
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && !empty($user['password_hash']) && !password_verify($password, $user['password_hash'])) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Sai mật khẩu'], 401);
            }

            if (!$user) {
                $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
                $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
                $stmt->execute([$username, $hash]);
                $user = ['id' => (int)$pdo->lastInsertId(), 'username' => $username];
            }

            Helper::setUserSession((int)$user['id'], $username);
            Helper::jsonResponse([
                'status' => 'success',
                'message' => 'Đăng nhập thành công',
                'user' => Helper::getCurrentUser()
            ]);
            break;

        case 'update_username':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $user = Helper::getCurrentUser();
            if (!$user['user_id']) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Chưa đăng nhập'], 401);
            }

            Helper::jsonResponse($controller->updateUsername((int)$user['user_id'], $data['username'] ?? ''));
            break;

        case 'logout':
            session_destroy();
            Helper::jsonResponse(['status' => 'success', 'message' => 'Đăng xuất thành công']);
            break;

        case 'check_session':
            if (Helper::isLoggedIn()) {
                Helper::jsonResponse(['status' => 'success', 'user' => Helper::getCurrentUser()]);
            }

            Helper::jsonResponse(['status' => 'error', 'message' => 'Chưa đăng nhập'], 401);
            break;

        case 'get_ui_config':
            $config = parse_ini_file(ROOT_PATH . '/config.conf', true) ?: [];
            Helper::jsonResponse([
                'status' => 'success',
                'config' => [
                    'app_version' => (string)($config['app']['app_version'] ?? $config['app_version'] ?? $config['ui']['app_version'] ?? '1.0'),
                    'eat_preview_ms' => (int)($config['ui']['eat_preview_ms'] ?? 2000),
                    'end_round_countdown_ms' => (int)($config['ui']['end_round_countdown_ms'] ?? 3000),
                    'bot_play_delay_ms' => (int)($config['timing']['bot_play_delay_ms'] ?? 5000),
                    'bot_draw_delay_ms' => (int)($config['timing']['bot_draw_delay_ms'] ?? 5000),
                    'turn_timeout_ms' => (int)($config['timing']['turn_timeout_ms'] ?? 60000),
                    'auto_draw_delay_ms' => (int)($config['timing']['auto_draw_delay_ms'] ?? 3000),
                    'heartbeat_interval_ms' => (int)($config['timing']['heartbeat_interval_ms'] ?? 5000),
                    'afk_timeout_ms' => (int)($config['timing']['afk_timeout_ms'] ?? 15000)
                ]
            ]);
            break;

        case 'create_game':
            Helper::jsonResponse($controller->createGame());
            break;

        case 'join_game':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? null;
            $username = Helper::normalizeUsername((string)($data['username'] ?? 'Guest'));
            $position = $data['position'] ?? null;

            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu thông tin bắt buộc'], 400);
            }
            if ($username === '' || Helper::usernameLength($username) > 15 || !Helper::isValidUsername($username)) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Tên người chơi không hợp lệ'], 400);
            }

            Helper::jsonResponse($controller->joinGame((int)$gameId, (int)$userId, $username, $position));
            break;

        case 'start_game':
            $gameId = $_GET['game_id'] ?? null;
            $userId = $_GET['user_id'] ?? null;
            if (!$gameId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu game_id'], 400);
            }
            if (!$userId) {
                $userId = Helper::getCurrentUser()['user_id'] ?? null;
            }
            if (!$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu user_id'], 400);
            }

            Helper::jsonResponse($controller->startGame((int)$gameId, (int)$userId));
            break;

        case 'set_ready':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? null;
            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu game_id hoặc user_id'], 400);
            }

            Helper::jsonResponse($controller->setReady((int)$gameId, (int)$userId, (bool)($data['ready'] ?? true)));
            break;

        case 'kick_player':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $targetUserId = $data['target_user_id'] ?? null;
            $userId = $data['user_id'] ?? (Helper::getCurrentUser()['user_id'] ?? null);
            if (!$gameId || !$targetUserId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu thông tin kích người chơi'], 400);
            }

            Helper::jsonResponse($controller->kickPlayer((int)$gameId, (int)$userId, (int)$targetUserId));
            break;

        case 'add_bot':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? (Helper::getCurrentUser()['user_id'] ?? null);
            $botName = $data['bot_name'] ?? null;
            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu thông tin thêm bot'], 400);
            }

            Helper::jsonResponse($controller->addBot((int)$gameId, (int)$userId, $botName));
            break;

        case 'leave_game':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? (Helper::getCurrentUser()['user_id'] ?? null);
            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu thông tin rời bàn'], 400);
            }

            Helper::jsonResponse($controller->leaveGame((int)$gameId, (int)$userId));
            break;

        case 'heartbeat':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? (Helper::getCurrentUser()['user_id'] ?? null);
            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu thông tin heartbeat'], 400);
            }

            Helper::jsonResponse($controller->heartbeat((int)$gameId, (int)$userId));
            break;

        case 'get_active_game':
            $userId = $_GET['user_id'] ?? (Helper::getCurrentUser()['user_id'] ?? null);
            $preferredGameId = isset($_GET['game_id']) && $_GET['game_id'] !== '' ? (int)$_GET['game_id'] : null;
            if (!$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu user_id'], 400);
            }

            Helper::jsonResponse($controller->getActiveGameForUser((int)$userId, $preferredGameId));
            break;

        case 'play_turn':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            foreach (['game_id', 'user_id', 'card_code'] as $field) {
                if (empty($data[$field])) {
                    Helper::jsonResponse(['status' => 'error', 'message' => "Thiếu $field"], 400);
                }
            }

            Helper::jsonResponse($controller->playTurn(
                (int)$data['game_id'],
                (int)$data['user_id'],
                $data['card_code'],
                $data['target_code'] ?? null
            ));
            break;

        case 'draw_card':
            $data = json_decode(file_get_contents('php://input'), true) ?: [];
            $gameId = $data['game_id'] ?? null;
            $userId = $data['user_id'] ?? null;
            if (!$gameId || !$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu game_id hoặc user_id'], 400);
            }

            Helper::jsonResponse($controller->drawCard((int)$gameId, (int)$userId));
            break;

        case 'get_state':
            $gameId = $_GET['game_id'] ?? null;
            if (!$gameId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu game_id'], 400);
            }

            $gameState = $controller->getGameState((int)$gameId);
            Helper::jsonResponse($gameState ?? [
                'status' => 'error',
                'message' => 'Không tìm thấy bàn chơi'
            ], $gameState ? 200 : 404);
            break;

        case 'kinh_bai':
            Helper::jsonResponse([
                'status' => 'error',
                'message' => 'Kinh Bài hiện được gán tự động cho người đi sau cùng của ván.'
            ], 400);
            break;

        case 'get_game_history':
            $gameId = $_GET['game_id'] ?? null;
            if (!$gameId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu game_id'], 400);
            }

            Helper::jsonResponse([
                'status' => 'success',
                'history' => $controller->getGameHistory((int)$gameId)
            ]);
            break;

        case 'get_all_history':
            $limit = min(50, max(1, (int)($_GET['limit'] ?? 10)));
            $offset = max(0, (int)($_GET['offset'] ?? 0));
            Helper::jsonResponse([
                'status' => 'success',
                'history' => $controller->getAllGameHistory($limit, $offset)
            ]);
            break;

        case 'get_user_history':
            $userId = $_GET['user_id'] ?? null;
            if (!$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu user_id'], 400);
            }

            $limit = min(50, max(1, (int)($_GET['limit'] ?? 10)));
            $offset = max(0, (int)($_GET['offset'] ?? 0));
            Helper::jsonResponse([
                'status' => 'success',
                'history' => $controller->getUserGameHistory((int)$userId, $limit, $offset)
            ]);
            break;

        case 'get_user_stats':
            $userId = $_GET['user_id'] ?? null;
            if (!$userId) {
                Helper::jsonResponse(['status' => 'error', 'message' => 'Thiếu user_id'], 400);
            }

            Helper::jsonResponse([
                'status' => 'success',
                'stats' => $controller->getUserStats((int)$userId)
            ]);
            break;

        case 'cleanup_games':
            $days = max(1, (int)($_GET['days'] ?? 7));
            Helper::jsonResponse([
                'status' => 'success',
                'deleted_games' => $controller->cleanupOldGames($days)
            ]);
            break;

        default:
            Helper::jsonResponse(['status' => 'error', 'message' => 'Hành động không hợp lệ'], 400);
    }
} catch (Exception $e) {
    Helper::jsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
}
