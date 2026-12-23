<?php
/**
 * InventaPro — Authentication (Signed HttpOnly Cookie + PHP Session fallback)
 * config/auth.php
 * ============================================================================
 * Compatible with Vercel serverless functions where PHP /tmp sessions are not
 * shared across instances. Auth state is stored in an HMAC-SHA256 signed
 * HttpOnly cookie backed by the `users` table in Supabase.
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const AUTH_COOKIE_NAME = 'inventapro_auth';
const AUTH_CSRF_COOKIE = 'inventapro_csrf';
const AUTH_COOKIE_TTL  = 60 * 60 * 24 * 7; // 7 hari

/** Secret key for HMAC signing (uses Vercel env vars). */
function auth_secret(): string
{
    foreach (['AUTH_SECRET', 'INTEGRATION_API_TOKEN', 'SUPABASE_SERVICE_ROLE_KEY', 'SUPABASE_KEY'] as $k) {
        $v = getenv($k);
        if ($v !== false && trim($v) !== '') {
            return trim($v);
        }
        if (isset($_ENV[$k]) && trim((string) $_ENV[$k]) !== '') {
            return trim((string) $_ENV[$k]);
        }
    }
    return hash('sha256', __DIR__ . '|inventapro-fallback-secret');
}

function auth_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function auth_set_cookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => auth_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function auth_encode_user(array $user): string
{
    $payload = [
        'id'    => (int) $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => (string) $user['role'],
        'exp'   => time() + AUTH_COOKIE_TTL,
    ];
    $b64 = rtrim(strtr(base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    $sig = hash_hmac('sha256', $b64, auth_secret());
    return $b64 . '.' . $sig;
}

function auth_decode_cookie(string $token): ?array
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$b64, $sig] = $parts;
    $expected = hash_hmac('sha256', $b64, auth_secret());
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $padded = strtr($b64, '-_', '+/');
    $mod = strlen($padded) % 4;
    if ($mod > 0) {
        $padded .= str_repeat('=', 4 - $mod);
    }
    $decoded = json_decode((string) base64_decode($padded), true);
    if (!is_array($decoded) || empty($decoded['id']) || empty($decoded['exp'])) {
        return null;
    }
    if ((int) $decoded['exp'] < time()) {
        return null;
    }
    return [
        'id'    => (int) $decoded['id'],
        'name'  => (string) ($decoded['name'] ?? ''),
        'email' => (string) ($decoded['email'] ?? ''),
        'role'  => (string) ($decoded['role'] ?? 'staff'),
    ];
}

/** Currently logged-in user (assoc array) or null. */
function auth_user(): ?array
{
    if (isset($_SESSION['user']) && is_array($_SESSION['user']) && !empty($_SESSION['user']['id'])) {
        return $_SESSION['user'];
    }
    if (!empty($_COOKIE[AUTH_COOKIE_NAME])) {
        $user = auth_decode_cookie((string) $_COOKIE[AUTH_COOKIE_NAME]);
        if ($user !== null) {
            $_SESSION['user'] = $user;
            return $user;
        }
    }
    return null;
}

function auth_is_logged_in(): bool
{
    return auth_user() !== null;
}

/** Halaman HTML: redirect ke login.php bila belum autentikasi. */
function auth_require_login(): void
{
    if (!auth_is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/** Endpoint JSON: balas 401 bila belum autentikasi (untuk fetch() sama-origin). */
function auth_require_login_json(): void
{
    if (!auth_is_logged_in()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => 'Tidak terautentikasi. Silakan login ulang.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/** Inisial (maks 2 kata) untuk avatar. */
function auth_initials(string $name): string
{
    $words = preg_split('/[\s&]+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach (array_slice($words, 0, 2) as $w) {
        $out .= mb_substr($w, 0, 1, 'UTF-8');
    }
    return mb_strtoupper($out, 'UTF-8');
}

/** CSRF token (persisted in both session and HttpOnly cookie for serverless). */
function auth_csrf_token(): string
{
    if (!empty($_SESSION['csrf'])) {
        return (string) $_SESSION['csrf'];
    }
    if (!empty($_COOKIE[AUTH_CSRF_COOKIE])) {
        $tok = (string) $_COOKIE[AUTH_CSRF_COOKIE];
        $_SESSION['csrf'] = $tok;
        return $tok;
    }
    $tok = bin2hex(random_bytes(32));
    $_SESSION['csrf'] = $tok;
    auth_set_cookie(AUTH_CSRF_COOKIE, $tok, time() + AUTH_COOKIE_TTL);
    return $tok;
}

/** Constant-time CSRF verification. */
function auth_csrf_verify(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    $expected = $_SESSION['csrf'] ?? ($_COOKIE[AUTH_CSRF_COOKIE] ?? '');
    return $expected !== '' && hash_equals((string) $expected, $token);
}

/** Cari user by email (case-insensitive). Returns row assoc or null. */
function auth_find_user_by_email(string $email): ?array
{
    $r = supabase_select('users', 'id, name, email, password_hash, role', 'lower(email) = lower(?)', [trim($email)]);
    return ($r && isset($r[0]['id'])) ? $r[0] : null;
}

/** Attempt login. Returns assoc ['ok'=>bool, 'error'=>string]. */
function auth_login(string $email, string $password): array
{
    $email = trim($email);
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Email dan kata sandi wajib diisi.'];
    }
    $user = auth_find_user_by_email($email);
    if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Email atau kata sandi salah.'];
    }
    session_regenerate_id(true);
    $userData = [
        'id'    => (int) $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => (string) $user['role'],
    ];
    $_SESSION['user'] = $userData;
    auth_set_cookie(AUTH_COOKIE_NAME, auth_encode_user($userData), time() + AUTH_COOKIE_TTL);
    return ['ok' => true];
}

/** Register a new user. Returns assoc ['ok'=>bool, 'error'=>string]. */
function auth_register(string $name, string $email, string $password): array
{
    $name  = trim($name);
    $email = strtolower(trim($email));

    if ($name === '' || $email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Semua kolom wajib diisi.'];
    }
    if (mb_strlen($name, 'UTF-8') < 2) {
        return ['ok' => false, 'error' => 'Nama minimal 2 karakter.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Format email tidak valid.'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Kata sandi minimal 8 karakter.'];
    }
    if (auth_find_user_by_email($email) !== null) {
        return ['ok' => false, 'error' => 'Email sudah terdaftar.'];
    }

    $isFirst = true;
    $countRes = supabase_query('SELECT count(*) AS n FROM users');
    if ($countRes && isset($countRes['rows'][0]['n'])) {
        $isFirst = ((int) $countRes['rows'][0]['n']) === 0;
    }
    $role = $isFirst ? 'admin' : 'staff';

    $ok = supabase_insert('users', [
        'name'          => $name,
        'email'         => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role'          => $role,
    ]);
    if (!$ok) {
        return ['ok' => false, 'error' => 'Gagal menyimpan pengguna baru. Periksa koneksi database.'];
    }
    return auth_login($email, $password);
}

/** Destroy the session and its cookies. */
function auth_logout(): void
{
    $_SESSION = [];
    auth_set_cookie(AUTH_COOKIE_NAME, '', time() - 42000);
    auth_set_cookie(AUTH_CSRF_COOKIE, '', time() - 42000);
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}