<?php
/**
 * InventaPro — Authentication (PHP sessions + password hashing)
 * config/auth.php
 * ============================================================================
 * Simple, server-side session auth backed by the `users` table (see
 * supabase/migrations/002_auth_users.sql). Credentials are handled entirely
 * server-side: passwords are hashed with password_hash() (bcrypt) and verified
 * with password_verify(). No credential material is ever echoed to the browser
 * or stored client-side beyond the PHP session id cookie.
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Currently logged-in user (assoc array) or null. */
function auth_user(): ?array
{
    return (isset($_SESSION['user']) && is_array($_SESSION['user']))
        ? $_SESSION['user']
        : null;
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

/** CSRF token (stateful, session-bound). */
function auth_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Constant-time CSRF verification. */
function auth_csrf_verify(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrf'] ?? '', $token);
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
        // Same message for both cases so we don't leak which emails exist.
        return ['ok' => false, 'error' => 'Email atau kata sandi salah.'];
    }
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => (string) $user['role'],
    ];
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

    // First registered user becomes admin; later ones default to staff so a
    // public registration form can't mint additional admin accounts.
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

/** Destroy the session and its cookie. */
function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
