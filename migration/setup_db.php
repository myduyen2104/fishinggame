<?php
// setup_db.php

$dbFile = __DIR__ . '/../database/game.sqlite';

function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
{
    $stmt = $pdo->query("PRAGMA table_info($table)");
    $columns = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array($column, $columns, true)) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    }
}

try {
    $pdo = new PDO("sqlite:$dbFile");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA foreign_keys = ON");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
    ensureColumn($pdo, 'users', 'password_hash', 'TEXT');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS games (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            status TEXT DEFAULT 'WAITING',
            current_turn INTEGER DEFAULT 0,
            owner_user_id INTEGER,
            starter_position INTEGER DEFAULT 0,
            round_number INTEGER DEFAULT 0,
            deck_data TEXT,
            pond_data TEXT,
            kinh_bai_user_id INTEGER NULL,
            kinh_bai_last_card TEXT,
            pending_draw_user_id INTEGER,
            last_action TEXT,
            last_action_cards TEXT,
            last_drawn_card TEXT,
            last_drawn_user_id INTEGER,
            last_event TEXT,
            locked INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");

    ensureColumn($pdo, 'games', 'owner_user_id', 'INTEGER');
    ensureColumn($pdo, 'games', 'starter_position', 'INTEGER DEFAULT 0');
    ensureColumn($pdo, 'games', 'round_number', 'INTEGER DEFAULT 0');
    ensureColumn($pdo, 'games', 'kinh_bai_user_id', 'INTEGER NULL');
    ensureColumn($pdo, 'games', 'kinh_bai_last_card', 'TEXT');
    ensureColumn($pdo, 'games', 'pending_draw_user_id', 'INTEGER');
    ensureColumn($pdo, 'games', 'last_action', 'TEXT');
    ensureColumn($pdo, 'games', 'last_action_cards', 'TEXT');
    ensureColumn($pdo, 'games', 'last_drawn_card', 'TEXT');
    ensureColumn($pdo, 'games', 'last_drawn_user_id', 'INTEGER');
    ensureColumn($pdo, 'games', 'last_event', 'TEXT');
    ensureColumn($pdo, 'games', 'locked', 'INTEGER DEFAULT 0');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_players (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            game_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            username TEXT NOT NULL,
            is_bot INTEGER DEFAULT 0,
            hand_cards TEXT,
            eaten_cards TEXT,
            score INTEGER DEFAULT 0,
            total_score INTEGER DEFAULT 0,
            ready INTEGER DEFAULT 0,
            position INTEGER NOT NULL CHECK(position >= 0 AND position <= 3),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(game_id) REFERENCES games(id) ON DELETE CASCADE,
            UNIQUE(game_id, position)
        )
    ");

    ensureColumn($pdo, 'game_players', 'username', 'TEXT NOT NULL DEFAULT "Guest"');
    ensureColumn($pdo, 'game_players', 'is_bot', 'INTEGER DEFAULT 0');
    ensureColumn($pdo, 'game_players', 'total_score', 'INTEGER DEFAULT 0');
    ensureColumn($pdo, 'game_players', 'ready', 'INTEGER DEFAULT 0');

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_game_players_game_id ON game_players(game_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_game_players_user_id ON game_players(user_id)");
    $pdo->exec("
        UPDATE games
        SET owner_user_id = (
            SELECT gp.user_id
            FROM game_players gp
            WHERE gp.game_id = games.id
            ORDER BY gp.position ASC
            LIMIT 1
        )
        WHERE owner_user_id IS NULL
          AND EXISTS (SELECT 1 FROM game_players gp WHERE gp.game_id = games.id)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS games_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            game_id INTEGER,
            round_no INTEGER DEFAULT 1,
            players_data TEXT,
            winner_id INTEGER,
            winner_score INTEGER,
            game_date DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(game_id) REFERENCES games(id)
        )
    ");
    ensureColumn($pdo, 'games_history', 'round_no', 'INTEGER DEFAULT 1');

    echo "Database đã được khởi tạo/nâng cấp thành công tại: $dbFile\n";
} catch (PDOException $e) {
    echo "Lỗi khi tạo database: " . $e->getMessage() . "\n";
    exit(1);
}
