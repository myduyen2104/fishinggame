<?php
namespace App\Utils;

class Helper
{
    public static function jsonResponse(array $data, int $status = 200): void
    {
        header('Content-Type: application/json');
        http_response_code($status);
        echo json_encode($data);
        exit;
    }

    public static function normalizeUsername(string $username): string
    {
        $username = trim($username);
        return preg_replace('/\s+/u', ' ', $username) ?? $username;
    }

    public static function isValidUsername(string $username): bool
    {
        return preg_match('/^[\p{L}\p{M}\p{N} ]+$/u', $username) === 1;
    }

    public static function usernameLength(string $username): int
    {
        return function_exists('mb_strlen') ? mb_strlen($username, 'UTF-8') : strlen($username);
    }

    public static function getDbConnection(): \PDO
    {
        $config = parse_ini_file(ROOT_PATH . '/config.conf', true);

        // Đường dẫn tới DB từ ROOT_PATH
        $dbPath = ROOT_PATH . '/database/game.sqlite';

        $pdo = new \PDO("sqlite:" . $dbPath);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        self::ensureRuntimeSchema($pdo);
        return $pdo;
    }

    private static function ensureRuntimeSchema(\PDO $pdo): void
    {
        $columns = [];
        foreach ($pdo->query("PRAGMA table_info(games)") as $column) {
            $columns[$column['name']] = true;
        }

        $requiredColumns = [
            'turn_started_at' => 'DATETIME',
            'bot_action_available_at' => 'DATETIME',
            'auto_draw_available_at' => 'DATETIME',
        ];

        foreach ($requiredColumns as $name => $type) {
            if (!isset($columns[$name])) {
                $pdo->exec("ALTER TABLE games ADD COLUMN {$name} {$type}");
            }
        }

        $playerColumns = [];
        foreach ($pdo->query("PRAGMA table_info(game_players)") as $column) {
            $playerColumns[$column['name']] = true;
        }

        $requiredPlayerColumns = [
            'last_seen_at' => 'DATETIME',
            'afk_bot_active' => 'INTEGER DEFAULT 0',
            'kick_after_round' => 'INTEGER DEFAULT 0',
        ];

        foreach ($requiredPlayerColumns as $name => $type) {
            if (!isset($playerColumns[$name])) {
                $pdo->exec("ALTER TABLE game_players ADD COLUMN {$name} {$type}");
            }
        }
    }

    public static function startSession() {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
    }

    public static function setUserSession($userId, $username) {
        self::startSession();
        $_SESSION['user_id'] = $userId;
        $_SESSION['username'] = $username;
    }

    public static function getCurrentUser() {
        self::startSession();
        return [
            'user_id' => $_SESSION['user_id'] ?? null,
            'username' => $_SESSION['username'] ?? 'Guest'
        ];
    }

    public static function isLoggedIn() {
        self::startSession();
        return isset($_SESSION['user_id']);
    }
}
