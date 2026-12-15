<?php
/**
 * CLI Tool to verify Cloudflare D1 connection and tables
 * Usage: php test_d1.php
 */
require_once __DIR__ . '/db_connect.php';

echo "========================================\n";
echo "Testing connection to Cloudflare D1\n";
echo "========================================\n";
echo "Account ID:  " . (CF_ACCOUNT_ID ?: '(not set)') . "\n";
echo "Database ID: " . (CF_D1_DATABASE_ID ?: '(not set)') . "\n";
echo "----------------------------------------\n";

$start = microtime(true);
$ok = $conn->ping();
$duration = round(microtime(true) - $start, 3);

if ($ok) {
    echo "\n[SUCCESS] Connected to Cloudflare D1 in {$duration}s!\n";
    echo "Engine: " . $conn->server_info . "\n";

    $tables = [];
    $res = $conn->query("SHOW TABLES");
    if (db_is_result($res)) {
        while ($row = $res->fetch_array()) {
            $tables[] = $row[0];
        }
    }
    echo "Existing Tables (" . count($tables) . "): " . implode(", ", $tables) . "\n";

    foreach ($tables as $t) {
        $cntRes = $conn->query("SELECT COUNT(*) AS cnt FROM `{$t}`");
        $cnt = db_is_result($cntRes) ? ($cntRes->fetch_assoc()['cnt'] ?? 0) : 0;
        echo "  - {$t}: {$cnt} rows\n";
    }

    $admin = $conn->query("SELECT id, email, type FROM users WHERE email = 'admin@admin.com'");
    if (db_is_result($admin) && $admin->num_rows > 0) {
        echo "Admin User (admin@admin.com): READY in Cloudflare D1!\n";
    }
    exit(0);
} else {
    echo "\n[FAILED] Connection error: " . ($conn->connect_error ?: $conn->error) . "\n";
    exit(1);
}
