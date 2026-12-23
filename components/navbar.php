<?php
$pageTitle   = $pageTitle ?? 'Dasbor';
$breadcrumbs = $breadcrumbs ?? [['label' => 'Dasbor', 'url' => 'dashboard.php']];

require_once __DIR__ . '/../config/auth.php';
$authUser       = auth_user();
$authName       = $authUser['name'] ?? 'Pengguna';
$authEmail      = $authUser['email'] ?? '';
$authRole       = $authUser['role'] ?? 'staff';
$authInit       = auth_initials($authName);
$authRoleLabels = ['admin' => 'Administrator', 'staff' => 'Staf Operasional', 'viewer' => 'Viewer'];
$authRoleLabel  = $authRoleLabels[$authRole] ?? 'Staf Operasional';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> — InventaPro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=3">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/animations.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body class="app-body">
<div class="app-wrapper" id="appWrapper">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-wrapper">
        <header class="top-navbar">
            <div class="navbar-left">
                <button type="button" class="icon-btn" id="sidebarToggleBtn" aria-label="Alihkan Sidebar" title="Alihkan Sidebar">
                    <i data-lucide="panel-left"></i>
                </button>
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <span class="breadcrumb-root">InventaPro</span>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <i data-lucide="chevron-right" class="breadcrumb-sep"></i>
                        <?php if ($index === count($breadcrumbs) - 1): ?>
                            <span class="breadcrumb-current"><?= htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($crumb['url'], ENT_QUOTES, 'UTF-8') ?>" class="breadcrumb-link">
                                <?= htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>

            <div class="navbar-center">
                <div class="global-search">
                    <i data-lucide="search" class="search-icon"></i>
                    <input type="search" id="globalSearchInput" placeholder="Cari barang, SKU, order, atau supplier..." autocomplete="off">
                    <kbd class="search-kbd">Ctrl K</kbd>
                </div>
            </div>

            <div class="navbar-right">
                <div class="dropdown-wrap">
                    <button type="button" class="icon-btn has-dot" id="notifToggleBtn" aria-label="Notifikasi" title="Notifikasi">
                        <i data-lucide="bell"></i>
                        <span class="notif-dot"></span>
                    </button>
                    <div class="dropdown-menu dropdown-notif" id="notifDropdown">
                        <div class="dropdown-header">
                            <span>Notifikasi</span>
                            <button type="button" class="text-btn" id="markAllReadBtn">Tandai dibaca</button>
                        </div>
                        <div class="notif-list">
                            <div class="notif-item unread">
                                <span class="notif-icon warning"><i data-lucide="alert-triangle"></i></span>
                                <div class="notif-body">
                                    <p><strong>Stok Menipis:</strong> 3 produk berada di bawah batas minimum.</p>
                                    <small>5 menit yang lalu</small>
                                </div>
                            </div>
                            <div class="notif-item unread">
                                <span class="notif-icon info"><i data-lucide="package-check"></i></span>
                                <div class="notif-body">
                                    <p><strong>Order Baru #ORD-2409</strong> dari Marketplace siap dikemas.</p>
                                    <small>28 menit yang lalu</small>
                                </div>
                            </div>
                            <div class="notif-item">
                                <span class="notif-icon success"><i data-lucide="truck"></i></span>
                                <div class="notif-body">
                                    <p><strong>PO-2026-018</strong> dari PT Tekstil Nusantara telah selesai diterima.</p>
                                    <small>2 jam yang lalu</small>
                                </div>
                            </div>
                        </div>
                        <div class="dropdown-footer">
                            <a href="inventory.php?view=stock">Lihat semua peringatan stok</a>
                        </div>
                    </div>
                </div>

                <button type="button" class="icon-btn" id="helpBtn" aria-label="Bantuan" title="Pusat Bantuan">
                    <i data-lucide="help-circle"></i>
                </button>

                <a href="settings.php" class="icon-btn" aria-label="Pengaturan" title="Pengaturan">
                    <i data-lucide="settings"></i>
                </a>

                <div class="dropdown-wrap">
                    <button type="button" class="profile-trigger" id="profileToggleBtn" aria-expanded="false">
                        <span class="avatar-badge sm"><?= htmlspecialchars($authInit, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="profile-meta">
                            <span class="profile-name"><?= htmlspecialchars($authName, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="profile-email"><?= htmlspecialchars($authEmail, ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="profile-chevron"></i>
                    </button>
                    <div class="dropdown-menu dropdown-profile" id="profileDropdown">
                        <div class="profile-card-mini">
                            <strong><?= htmlspecialchars($authName, ENT_QUOTES, 'UTF-8') ?></strong>
                            <span><?= htmlspecialchars($authRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <a href="settings.php" class="dropdown-item">
                            <i data-lucide="user"></i> Profil Saya
                        </a>
                        <a href="settings.php?tab=integrasi" class="dropdown-item">
                            <i data-lucide="blocks"></i> Integrasi Kanal
                        </a>
                        <a href="reports.php" class="dropdown-item">
                            <i data-lucide="file-bar-chart"></i> Ringkasan Laporan
                        </a>
                        <div class="dropdown-divider"></div>
                        <a href="logout.php" class="dropdown-item danger">
                            <i data-lucide="log-out"></i> Keluar Sesi
                        </a>
                    </div>
                </div>
            </div>
        </header>

       <main class="main-content page-enter" id="mainContent">
