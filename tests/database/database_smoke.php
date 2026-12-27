<?php
// Read-only connectivity test. It never creates, updates, or deletes records.
require_once __DIR__ . '/../../backend/core/Database.php';
try {
    $db = Database::connect();
    $value = $db->query('SELECT 1')->fetchColumn();
    if ((int) $value !== 1) throw new RuntimeException('Unexpected database probe result.');
    echo "Database connectivity: PASS (SELECT 1 only)\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Database connectivity: FAIL/BLOCKED - " . $e->getMessage() . "\n");
    exit(2);
}
