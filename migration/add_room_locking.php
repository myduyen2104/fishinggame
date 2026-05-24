<?php
// migration/add_room_locking.php
// Migration script to add room locking functionality

$dbFile = __DIR__ . '/../database/game.sqlite';

try {
    $pdo = new PDO("sqlite:$dbFile");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Adding room locking functionality...\n";

    // Add a 'locked' column to the games table to track if a room is locked
    $stmt = $pdo->prepare("PRAGMA table_info(games)");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasLockedColumn = false;
    foreach ($columns as $col) {
        if ($col['name'] === 'locked') {
            $hasLockedColumn = true;
            break;
        }
    }

    if (!$hasLockedColumn) {
        echo "Adding locked column to games table...\n";
        $pdo->exec("ALTER TABLE games ADD COLUMN locked INTEGER DEFAULT 0");
    }

    echo "Room locking functionality added successfully!\n";

} catch (PDOException $e) {
    echo "Error adding room locking functionality: " . $e->getMessage() . "\n";
    exit(1);
}
?>