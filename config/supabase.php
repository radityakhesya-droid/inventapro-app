<?php
/**
 * ============================================================================
 * InventaPro — Supabase connection helper
 * config/supabase.php
 * ============================================================================
 * Loads credentials from the project's `.env` file (NEVER hardcoded here) and
 * exposes a small, defensive data-access layer with two drivers:
 *
 *   1. PDO (pgsql)  — direct connection using SUPABASE_DB_URL / pooler URL.
 *                     Full SQL, transactions, fastest. Requires the
 *                     `pdo_pgsql` extension (extension=pdo_pgsql in php.ini).
 *   2. cURL REST    — PostgREST fallback using SUPABASE_URL + SUPABASE_KEY
 *                     (or SUPABASE_SECRET_KEY if the Data API requires it).
 *
 * SECURITY:
 *   * Credentials are read from `.env` on the server side only and are never
 *     echoed, logged to the client, or embedded in any HTTP response.
 *   * Every failure message returned to the client is generic; the real error
 *     goes to the PHP error log via error_log().
 *   * Never include this file in a publicly-served directory, and never load
 *     `.env` from code that runs in the browser.
 * ============================================================================
 */

if (defined('SUPABASE_LOADED')) {
    return;
}
define('SUPABASE_LOADED', 1);

/* ---------------------------------------------------------------------------
 * .env parsing
 * ------------------------------------------------------------------------ */

/**
 * Locate and parse the `.env` file. Searches upward from the current script's
 * directory so both `index.php` and `api/*.php` resolve the same file.
 *
 * @return array<string,string> map of KEY => value
 */
function supabase_load_env(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $dirs = [
        dirname(__DIR__),                       // config/ -> project root
        getcwd(),
    ];

    $envPath = null;
    foreach ($dirs as $d) {
        $candidate = rtrim($d, '/\\') . DIRECTORY_SEPARATOR . '.env';
        if (is_file($candidate)) {
            $envPath = $candidate;
            break;
        }
    }

    $vars = [];
    if ($envPath && is_readable($envPath)) {
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (strpos($line, '=') === false) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            // Strip surrounding quotes, resolve ${VAR} references.
            if (strlen($v) >= 2) {
                $first = $v[0];
                $last  = $v[strlen($v) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $v = substr($v, 1, -1);
                }
            }
            $v = preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', function ($m) use ($vars) {
                return $vars[$m[1]] ?? '';
            }, $v);
            $vars[$k] = $v;
        }
    }

    $cache = $vars;
    return $vars;
}

/**
 * Get a single environment value (`.env` value wins over real getenv()).
 */
function supabase_env(string $key, string $default = ''): string
{
    $env = supabase_load_env();
    if (array_key_exists($key, $env) && $env[$key] !== '') {
        return trim((string) $env[$key]);
    }
    $v = getenv($key);
    if ($v !== false && $v !== '') {
        return trim($v);
    }
    if (!empty($_ENV[$key])) {
        return trim((string) $_ENV[$key]);
    }
    if (!empty($_SERVER[$key])) {
        return trim((string) $_SERVER[$key]);
    }
    return $default;
}

/**
 * Normalised configuration bundle. Returns only non-secret projection pieces
 * here; callers needing credentials go through supabase_connect()/rest().
 */
function supabase_config(): array
{
    $url  = rtrim((string) supabase_env('SUPABASE_URL'), '/');
    $db   = (string) supabase_env('SUPABASE_DB_URL');
    $pool = (string) supabase_env('SUPABASE_DB_URL_POOLER'); // optional IPv4 pooler URL
    $ref  = '';
    if ($url !== '' && preg_match('#https?://([a-z0-9]+)\.supabase\.co#i', $url, $m)) {
        $ref = $m[1];
    }

    return [
        'url'       => $url,
        'key'       => (string) supabase_env('SUPABASE_KEY'),
        'secret'    => (string) supabase_env('SUPABASE_SECRET_KEY'),
        'db_url'    => $db,
        'pool_url'  => $pool !== '' ? $pool : $db,
        'project'   => $ref,
        'has_pdo'   => supabase_has_pdo(),
    ];
}

/* ---------------------------------------------------------------------------
 * PDO (pgsql) driver
 * ------------------------------------------------------------------------ */

function supabase_has_pdo(): bool
{
    static $checked = null;
    if ($checked === null) {
        $checked = extension_loaded('pdo_pgsql') && in_array('pgsql', PDO::getAvailableDrivers(), true);
    }
    return $checked;
}

/**
 * Parse a postgres:// connection URL into its parts.
 *
 * @return array{host:string,port:int,dbname:string,user:string,password:string}|null
 */
function supabase_parse_url(string $url): ?array
{
    $parts = parse_url($url);
    if ($parts === false || !isset($parts['host'])) {
        return null;
    }
    return [
        'host'     => $parts['host'],
        'port'     => isset($parts['port']) ? (int) $parts['port'] : 5432,
        'dbname'   => isset($parts['path']) ? ltrim($parts['path'], '/') : 'postgres',
        'user'     => isset($parts['user']) ? rawurldecode($parts['user']) : '',
        'password' => isset($parts['pass']) ? rawurldecode($parts['pass']) : '',
    ];
}

/**
 * Establish a PDO connection. Tries the pooler URL first (IPv4-safe, session
 * mode) then the direct URL. Returns a PDO instance or null when unavailable.
 * On failure the real error is logged server-side only.
 *
 * @return PDO|null
 */
function supabase_connect(): ?PDO
{
    if (!supabase_has_pdo()) {
        error_log('[supabase] pdo_pgsql extension not loaded; falling back to REST driver.');
        return null;
    }

    $cfg = supabase_config();
    $candidates = array_values(array_unique(array_filter([
        $cfg['pool_url'],
        $cfg['db_url'],
    ])));

    foreach ($candidates as $url) {
        $p = supabase_parse_url((string) $url);
        if ($p === null) {
            continue;
        }
        // Supabase requires TLS on both direct and pooler connections.
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=require',
            $p['host'],
            $p['port'],
            $p['dbname']
        );
        try {
            $pdo = new PDO($dsn, $p['user'], $p['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT            => 8,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Cheap sanity check that the server actually answered.
            $pdo->query('SELECT 1');
            return $pdo;
        } catch (Throwable $e) {
            error_log('[supabase] PDO connect failed: ' . $e->getMessage());
        }
    }

    return null;
}

/**
 * Run a parameterised SQL statement via PDO. Returns a result array:
 *   ['rows' => [...], 'count' => int, 'last_id' => string|null]
 * Returns null when PDO is unavailable (caller should fall back to REST).
 */
function supabase_query(string $sql, array $params = []): ?array
{
    $pdo = supabase_connect();
    if ($pdo === null) {
        return null;
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        if (preg_match('/^\s*(select|show|with|returning)/i', $sql)) {
            $rows = $stmt->fetchAll();
        }
        $count = $stmt->rowCount();
        // lastInsertId() on pgsql maps to lastval(), which errors unless the
        // previous statement was an INSERT — only call it for inserts and
        // tolerate failures (multi-row / non-identity inserts).
        $lastId = null;
        if (preg_match('/^\s*insert\b/i', $sql)) {
            try {
                $lastId = $pdo->lastInsertId() ?: null;
            } catch (Throwable $e) {
                $lastId = null;
            }
        }
        return ['rows' => $rows, 'count' => $count, 'last_id' => $lastId];
    } catch (Throwable $e) {
        error_log('[supabase] query failed: ' . $e->getMessage());
        return null;
    }
}

/* ---------------------------------------------------------------------------
 * cURL REST (PostgREST) driver — fallback
 * ------------------------------------------------------------------------ */

/**
 * Issue a request against Supabase's REST (PostgREST) Data API.
 *
 * @param string $method GET|POST|PATCH|PUT|DELETE
 * @param string $path   e.g. "products?select=*"
 * @param mixed  $body   JSON-encodable payload (associative array), or null
 * @return array{ok:bool, status:int, data:mixed, error:?string}
 */
function supabase_rest(string $method, string $path, $body = null): array
{
    $cfg = supabase_config();
    $url = $cfg['url'] . '/rest/v1/' . ltrim($path, '/');

    // Data API on newer projects requires the secret key; prefer it when set.
    $key = $cfg['secret'] !== '' ? $cfg['secret'] : $cfg['key'];
    if ($key === '') {
        return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'No API key configured.'];
    }

    $headers = [
        'apikey: ' . $key,
        'Authorization: Bearer ' . $key,
        'Content-Type: application/json',
        'Accept: application/json',
        'Prefer: return=representation',
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        error_log('[supabase] REST transport error: ' . $err);
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Network error.'];
    }

    $data = json_decode($raw, true);
    if ($status >= 400) {
        error_log('[supabase] REST HTTP ' . $status . ' on ' . $path . ': ' . substr($raw, 0, 500));
        $msg = is_array($data) ? ($data['message'] ?? $data['msg'] ?? 'REST error') : 'REST error';
        return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => $msg];
    }

    return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
}

/* ---------------------------------------------------------------------------
 * High-level CRUD (driver-agnostic)
 * ------------------------------------------------------------------------ */

/**
 * Select rows from a table. PDO first, REST fallback.
 */
function supabase_select(string $table, string $select = '*', string $where = '', array $params = [], string $order = ''): ?array
{
    $sql = 'SELECT ' . $select . ' FROM ' . $table;
    if ($where !== '') {
        $sql .= ' WHERE ' . $where;
    }
    if ($order !== '') {
        $sql .= ' ORDER BY ' . $order;
    }
    $res = supabase_query($sql, $params);
    if ($res !== null) {
        return $res['rows'];
    }
    // REST fallback
    $q = $table . '?select=' . rawurlencode($select);
    $r = supabase_rest('GET', $q);
    return $r['ok'] ? (is_array($r['data']) ? $r['data'] : []) : null;
}

/**
 * Insert rows. PDO first (using bound parameters), REST fallback.
 */
function supabase_insert(string $table, array $row): bool
{
    if (supabase_has_pdo()) {
        $cols = array_keys($row);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES ('
             . implode(',', array_fill(0, count($cols), '?')) . ')';
        $res = supabase_query($sql, array_values($row));
        return $res !== null;
    }
    $r = supabase_rest('POST', $table, [$row]);
    return $r['ok'];
}

/**
 * Update rows. PDO first, REST fallback.
 */
function supabase_update(string $table, array $set, string $where, array $whereParams = []): bool
{
    if (supabase_has_pdo()) {
        $assign = implode(',', array_map(fn($c) => $c . ' = ?', array_keys($set)));
        $sql = 'UPDATE ' . $table . ' SET ' . $assign . ' WHERE ' . $where;
        $res = supabase_query($sql, array_merge(array_values($set), $whereParams));
        return $res !== null;
    }
    // REST fallback (simplified: column=eq.filter)
    $path = $table . '?' . http_build_query($whereParams);
    $r = supabase_rest('PATCH', $path, $set);
    return $r['ok'];
}

/**
 * Delete rows. PDO first, REST fallback.
 */
function supabase_delete(string $table, string $where, array $whereParams = []): bool
{
    if (supabase_has_pdo()) {
        $res = supabase_query('DELETE FROM ' . $table . ' WHERE ' . $where, $whereParams);
        return $res !== null;
    }
    $path = $table . '?' . http_build_query($whereParams);
    $r = supabase_rest('DELETE', $path);
    return $r['ok'];
}

/* ---------------------------------------------------------------------------
 * HTTP helpers
 * ------------------------------------------------------------------------ */

/**
 * Emit a JSON response and exit. Never includes credential data.
 */
function supabase_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Emit a JSON error response. $detail is logged server-side only; the client
 * receives a generic message so internals/credentials are never disclosed.
 */
function supabase_json_error(string $generic, int $status = 500, string $detail = ''): void
{
    if ($detail !== '') {
        error_log('[supabase] ' . $detail);
    }
    supabase_json(['ok' => false, 'error' => $generic], $status);
}

/**
 * Read a JSON request body (for POST/PATCH/PUT JSON payloads).
 */
function supabase_request_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}
