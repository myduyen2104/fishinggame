<?php
// migration/add_constraints.php
// Migration script to add constraints to existing database

$dbFile = __DIR__ . '/../database/game.sqlite';

try {
    $pdo = new PDO("sqlite:$dbFile");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Adding constraints to existing database...\n";

    // Check if username column exists
    $stmt = $pdo->prepare("PRAGMA table_info(game_players)");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasUsername = false;
    foreach ($columns as $col) {
        if ($col['name'] === 'username') {
            $hasUsername = true;
            break;
        }
    }

    if (!$hasUsername) {
        echo "Adding username column...\n";
        $pdo->exec("ALTER TABLE game_players ADD COLUMN username TEXT");
    }

    // Check if position column is NOT NULL
    $positionNullable = true;
    foreach ($columns as $col) {
        if ($col['name'] === 'position' && $col['notnull'] == 1) {
            $positionNullable = false;
            break;
        }
    }

    if ($positionNullable) {
        echo "Making position column NOT NULL...\n";
        // SQLite doesn't support ALTER COLUMN directly, need to recreate table
        $pdo->exec("
            CREATE TABLE game_players_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                game_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                username TEXT NOT NULL,
                hand_cards TEXT,
                eaten_cards TEXT,
                score INTEGER DEFAULT 0,
                position INTEGER NOT NULL CHECK(position >= 0 AND position <= 3),
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY(game_id) REFERENCES games(id) ON DELETE CASCADE,
                UNIQUE(game_id, position)
            )
        ");

        // Copy data
        $pdo->exec("
            INSERT INTO game_players_new (id, game_id, user_id, username, hand_cards, eaten_cards, score, position, created_at)
            SELECT id, game_id, user_id, username, hand_cards, eaten_cards, score, position, created_at
            FROM game_players
        ");

        // Drop old table and rename new one
        $pdo->exec("DROP TABLE game_players");
        $pdo->exec("ALTER TABLE game_players_new RENAME TO game_players");
    }

    // Create indexes
    echo "Creating indexes...\n";
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_game_players_game_id ON game_players(game_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_game_players_user_id ON game_players(user_id)");

    echo "Constraints added successfully!\n";

} catch (PDOException $e) {
    echo "Error adding constraints: " . $e->getMessage() . "\n";
    exit(1);
}