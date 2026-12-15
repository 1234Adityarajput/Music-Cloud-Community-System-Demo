<?php
global $conn;
/**
 * Database Connection & Environment Configuration
 * Connects to Cloudflare D1 Serverless SQLite via REST API.
 */

require_once __DIR__ . '/d1_client.php';

// Load local .env file if present (without overriding existing container/Render env vars)
$env_file = __DIR__ . '/.env';
if (file_exists($env_file) && is_readable($env_file)) {
    $lines = @file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ((substr($v, 0, 1) === '"' && substr($v, -1) === '"') ||
                (substr($v, 0, 1) === "'" && substr($v, -1) === "'")) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '' && getenv($k) === false) {
                putenv("{$k}={$v}");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
        }
    }
}

// Dynamic BASE_URL detection & Env Support
$env_base_url = getenv('BASE_URL');
if (!empty($env_base_url)) {
    if (substr($env_base_url, -1) !== '/') {
        $env_base_url .= '/';
    }
    if (!defined('base_url')) define('base_url', $env_base_url);
} else {
    if (isset($_SERVER['HTTP_HOST'])) {
        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                 (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https://' : 'http://';
        // Strip internal port (e.g. :10000) if leaked behind reverse proxy
        $host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']);
        if (!defined('base_url')) define('base_url', $proto . $host . '/');
    } else {
        if (!defined('base_url')) define('base_url', 'http://localhost/');
    }
}

// 1. Check for saved credentials in db_config.json (optional web UI override)
$saved_cfg = [];
$config_file = __DIR__ . '/db_config.json';
if (file_exists($config_file)) {
    $raw_cfg = @file_get_contents($config_file);
    if (!empty($raw_cfg)) {
        $saved_cfg = @json_decode($raw_cfg, true) ?: [];
    }
}

// 2. Resolve Cloudflare D1 Credentials: Env Vars > Saved Config
$cf_account_id  = getenv('CF_ACCOUNT_ID') ?: ($_ENV['CF_ACCOUNT_ID'] ?? ($saved_cfg['cf_account_id'] ?? ''));
$cf_database_id = getenv('CF_D1_DATABASE_ID') ?: ($_ENV['CF_D1_DATABASE_ID'] ?? ($saved_cfg['cf_d1_database_id'] ?? ''));
$cf_api_token   = getenv('CF_API_TOKEN') ?: ($_ENV['CF_API_TOKEN'] ?? ($saved_cfg['cf_api_token'] ?? ''));

if (!defined('CF_ACCOUNT_ID'))     define('CF_ACCOUNT_ID', trim((string)$cf_account_id));
if (!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', trim((string)$cf_database_id));
if (!defined('CF_API_TOKEN'))      define('CF_API_TOKEN', trim((string)$cf_api_token));

// Establish Cloudflare D1 connection wrapper
if (!isset($conn) || !db_is_ready($conn)) {
    $conn = new D1Connection(CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN);
    if (!empty($conn->connect_error)) {
        error_log("Cloudflare D1 Connection Warning: " . $conn->connect_error);
    }
}
