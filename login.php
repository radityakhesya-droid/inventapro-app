<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (auth_is_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Sesi kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.';
    } else {
        $res = auth_login((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
        if ($res['ok']) {
            header('Location: dashboard.php');
            exit;
        }
        $error = $res['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — InventaPro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body class="auth-page">
    <main class="auth-shell">
        <div class="auth-brand">
            <span class="auth-logo"><i data-lucide="boxes"></i></span>
            <div class="auth-brand-text">
                <span class="auth-brand-name">InventaPro</span>
                <span class="auth-brand-sub">SaaS Inventory</span>
            </div>
        </div>

        <h1 class="auth-title">Masuk ke Akun</h1>
        <p class="auth-subtitle">Masukkan kredensial Anda untuk mengelola inventaris.</p>

        <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert">
            <i data-lucide="alert-circle"></i>
            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php endif; ?>

        <form method="post" action="login.php" class="auth-form" novalidate>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(auth_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="nama@perusahaan.id"
                       value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                       required autofocus autocomplete="email">
            </div>
            <div class="form-group">
                <label for="password">Kata Sandi</label>
                <input type="password" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary auth-submit">
                <i data-lucide="log-in"></i> Masuk
            </button>
        </form>

        <p class="auth-alt">Belum punya akun? <a href="register.php">Buat akun baru</a></p>
    </main>
    <script>if (window.lucide) lucide.createIcons();</script>
</body>
</html>
