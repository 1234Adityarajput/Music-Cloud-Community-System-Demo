<?php
/**
 * Cloudflare D1 HTTP API Client (mysqli-compatible interface for PHP 8.2+)
 * Allows existing mysqli-style PHP code to execute SQL against Cloudflare D1 (SQLite).
 */

if (!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
if (!defined('MYSQLI_NUM'))   define('MYSQLI_NUM', 2);
if (!defined('MYSQLI_BOTH'))  define('MYSQLI_BOTH', 3);

class D1Result {
    /** @var array<int, array<string, mixed>> */
    private array $rows;
    private int $pos = 0;
    public int $num_rows = 0;

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct(array $rows = []) {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc(): ?array {
        if ($this->pos >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->pos++];
    }

    public function fetch_row(): ?array {
        $assoc = $this->fetch_assoc();
        if ($assoc === null) {
            return null;
        }
        return array_values($assoc);
    }

    public function fetch_array(int $mode = MYSQLI_BOTH): ?array {
        $assoc = $this->fetch_assoc();
        if ($assoc === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $assoc;
        }
        if ($mode === MYSQLI_NUM) {
            return array_values($assoc);
        }
        $both = [];
        $idx = 0;
        foreach ($assoc as $k => $v) {
            $both[$idx++] = $v;
            $both[$k] = $v;
        }
        return $both;
    }

    public function data_seek(int $offset = 0): bool {
        if ($offset < 0 || ($this->num_rows > 0 && $offset >= $this->num_rows)) {
            return false;
        }
        $this->pos = $offset;
        return true;
    }

    public function free(): void {
        $this->rows = [];
        $this->pos = 0;
        $this->num_rows = 0;
    }
}

class D1Connection {
    private string $accountId;
    private string $databaseId;
    private string $apiToken;

    public ?string $connect_error = null;
    public string $error = '';
    public int $insert_id = 0;
    public int $affected_rows = 0;
    public string $server_info = 'Cloudflare D1 (SQLite)';
    public int $protocol_version = 4;

    public function __construct(string $accountId, string $databaseId, string $apiToken) {
        $this->accountId  = trim($accountId);
        $this->databaseId = trim($databaseId);
        $this->apiToken   = trim($apiToken);

        if ($this->accountId === '' || $this->databaseId === '' || $this->apiToken === '') {
            $this->connect_error = 'Missing Cloudflare D1 credentials (CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN).';
        }
    }

    /**
     * Explicitly verifies connectivity and credentials against Cloudflare D1.
     */
    public function ping(): bool {
        if ($this->connect_error !== null) {
            return false;
        }
        $res = $this->query('SELECT 1 AS ok');
        if ($res === false) {
            $this->connect_error = $this->error ?: 'Unable to reach Cloudflare D1 API.';
            return false;
        }
        return true;
    }

    public function set_charset(string $charset): bool {
        return true;
    }

    public function select_db(string $dbname): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    /**
     * Escapes a string for SQLite single-quoted string literals.
     */
    public function real_escape_string($value): string {
        $str = (string)$value;
        $str = str_replace("\0", '', $str);
        return str_replace("'", "''", $str);
    }

    /**
     * Executes a SQL query (with lightweight MySQL-to-SQLite compatibility translation).
     *
     * @return D1Result|bool
     */
    public function query(string $sql, array $params = []) {
        $this->error = '';
        if ($this->connect_error !== null) {
            $this->error = $this->connect_error;
            return false;
        }

        $trimmed = trim($sql);
        if ($trimmed === '') {
            return true;
        }

        // Ignore MySQL-only session directives
        if (preg_match('/^SET\s+(FOREIGN_KEY_CHECKS|SQL_MODE|NAMES|CHARACTER_SET|TIME_ZONE)/i', $trimmed)) {
            return true;
        }

        // Translate SHOW TABLES [LIKE '...']
        if (preg_match('/^SHOW\s+TABLES(?:\s+LIKE\s+[\'"]([^\'"]+)[\'"])?\s*;?$/i', $trimmed, $m)) {
            if (!empty($m[1])) {
                $tbl = $this->real_escape_string($m[1]);
                $sqliteSql = "SELECT name FROM sqlite_master WHERE type='table' AND name = '{$tbl}'";
            } else {
                $sqliteSql = "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name != '_cf_KV' ORDER BY name";
            }
            return $this->executeSelect($sqliteSql);
        }

        // Translate SHOW COLUMNS FROM table [LIKE 'col']
        if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+`?([a-zA-Z0-9_]+)`?(?:\s+LIKE\s+[\'"]([^\'"]+)[\'"])?\s*;?$/i', $trimmed, $m)) {
            $tbl = $m[1];
            $like = $m[2] ?? null;
            $res = $this->executeSelect("PRAGMA table_info(`{$tbl}`)");
            if ($res === false) {
                return false;
            }
            if ($like !== null) {
                $filtered = [];
                while ($row = $res->fetch_assoc()) {
                    if (isset($row['name']) && strcasecmp((string)$row['name'], $like) === 0) {
                        $filtered[] = $row;
                    }
                }
                return new D1Result($filtered);
            }
            return $res;
        }

        $translated = $this->translateMysqlToSqlite($trimmed);

        // Determine if query returns rows
        $isSelect = (bool)preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', ltrim($translated));
        if ($isSelect) {
            return $this->executeSelect($translated, $params);
        }

        $payload = $this->executeHttp($translated, $params);
        if ($payload === null) {
            return false;
        }

        $meta = $payload['meta'] ?? [];
        $this->insert_id = (int)($meta['last_row_id'] ?? 0);
        $this->affected_rows = (int)($meta['changes'] ?? 0);
        return true;
    }

    private function executeSelect(string $sql, array $params = []) {
        $payload = $this->executeHttp($sql, $params);
        if ($payload === null) {
            return false;
        }
        $rows = isset($payload['results']) && is_array($payload['results']) ? $payload['results'] : [];
        return new D1Result($rows);
    }

    private function translateMysqlToSqlite(string $sql): string {
        // Translate MySQL "INSERT INTO tbl SET a='1', b='2'" if encountered
        if (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?\s+SET\s+(.+)$/is', $sql, $m)) {
            $table = $m[1];
            $pairs = $this->splitSqlAssignments($m[2]);
            if (!empty($pairs)) {
                $cols = [];
                $vals = [];
                foreach ($pairs as [$col, $val]) {
                    $cols[] = "`{$col}`";
                    $vals[] = $val;
                }
                return "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
            }
        }

        // Translate ON DUPLICATE KEY UPDATE -> ON CONFLICT(id) DO UPDATE SET
        if (stripos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
            $sql = preg_replace('/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i', 'ON CONFLICT(id) DO UPDATE SET', $sql);
            $sql = preg_replace('/\bVALUES\s*\(\s*`?([a-zA-Z0-9_]+)`?\s*\)/i', 'excluded.`$1`', $sql);
        }

        return $sql;
    }

    /**
     * Splits "col1='val1', col2=123" safely respecting single-quoted strings.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function splitSqlAssignments(string $assignStr): array {
        $items = [];
        $len = strlen($assignStr);
        $buf = '';
        $inQuote = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $assignStr[$i];
            if ($ch === "'") {
                if ($inQuote && $i + 1 < $len && $assignStr[$i + 1] === "'") {
                    $buf .= "''";
                    $i++;
                    continue;
                }
                $inQuote = !$inQuote;
                $buf .= $ch;
            } elseif ($ch === ',' && !$inQuote) {
                $items[] = trim($buf);
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        if (trim($buf) !== '') {
            $items[] = trim($buf);
        }

        $pairs = [];
        foreach ($items as $item) {
            $eqPos = strpos($item, '=');
            if ($eqPos === false) {
                return [];
            }
            $col = trim(substr($item, 0, $eqPos), " \t\n\r`");
            $val = trim(substr($item, $eqPos + 1));
            $pairs[] = [$col, $val];
        }
        return $pairs;
    }

    /**
     * Sends SQL query to Cloudflare D1 REST API and returns the first result entry.
     */
    private function executeHttp(string $sql, array $params = []): ?array {
        $url = "https://api.cloudflare.com/client/v4/accounts/{$this->accountId}/d1/database/{$this->databaseId}/query";
        $body = ['sql' => $sql];
        if (!empty($params)) {
            $body['params'] = array_values($params);
        }
        $jsonBody = json_encode($body, JSON_UNESCAPED_UNICODE);

        $rawResponse = null;
        $httpCode = 0;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $jsonBody,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json',
                ],
            ]);
            $rawResponse = curl_exec($ch);
            if ($rawResponse === false) {
                $this->error = 'Cloudflare D1 cURL error: ' . curl_error($ch);
                curl_close($ch);
                return null;
            }
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => "Authorization: Bearer {$this->apiToken}\r\nContent-Type: application/json\r\n",
                    'content'       => $jsonBody,
                    'timeout'       => 15,
                    'ignore_errors' => true,
                ],
            ]);
            $rawResponse = @file_get_contents($url, false, $ctx);
            if ($rawResponse === false) {
                $this->error = 'Cloudflare D1 HTTP request failed.';
                return null;
            }
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $hdr) {
                    if (preg_match('/^HTTP\/\S+\s+(\d+)/', $hdr, $hm)) {
                        $httpCode = (int)$hm[1];
                    }
                }
            }
        }

        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded)) {
            $this->error = "Invalid JSON response from Cloudflare D1 (HTTP {$httpCode}).";
            return null;
        }

        if (empty($decoded['success'])) {
            $errMsg = $decoded['errors'][0]['message'] ?? ("Cloudflare D1 API error (HTTP {$httpCode})");
            $this->error = $errMsg;
            error_log("Cloudflare D1 Query Error: {$errMsg} | SQL: {$sql}");
            return null;
        }

        $first = $decoded['result'][0] ?? [];
        if (isset($first['success']) && !$first['success']) {
            $this->error = $first['error'] ?? 'Cloudflare D1 statement failed.';
            return null;
        }

        return $first;
    }
}

if (!function_exists('db_is_ready')) {
    function db_is_ready($conn): bool {
        return is_object($conn) && empty($conn->connect_error);
    }
}

if (!function_exists('db_is_result')) {
    function db_is_result($res): bool {
        return is_object($res) && method_exists($res, 'fetch_assoc');
    }
}
