<?php
// migration/add_locked_column.php
// Migration script to add the locked column to games table

$dbFile = __DIR__ . '/../database/game.sqlite';

try {
    $pdo = new PDO("sqlite:$dbFile");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Add the locked column to games table
    $pdo->exec("ALTER TABLE games ADD COLUMN locked INTEGER DEFAULT 0");

    echo "Locked column added successfully!";

} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo "Locked column already exists.";
    } else {
        throw $e;
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
    exit(1);
}
?>