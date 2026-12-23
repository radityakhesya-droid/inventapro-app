<?php
$activePage = $activePage ?? 'dashboard';
$activeSub  = $activeSub ?? '';
$isInvOpen  = in_array($activePage, ['inventory', 'categories', 'stock'], true);
?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="sidebar" id="sidebar" aria-label="Navigasi Utama">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand">
            <div class="brand-logo">
                <i data-lucide="boxes"></i>
            </div>
            <div class="brand-text">
                <span class="brand-name">InventaPro</span>
                <span class="brand-sub">SaaS Inventory</span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup Sidebar">
            <i data-lucide="x"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Menu Utama</div>
        <ul class="nav-list">
            <li class="nav-item">
                <a href="dashboard.php" class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>" data-tooltip="Dasbor">
                    <i data-lucide="layout-dashboard" class="nav-icon"></i>
                    <span class="nav-text">Dasbor</span>
                </a>
            </li>

            <li class="nav-item has-submenu <?= $isInvOpen ? 'open' : '' ?>">
                <button type="button" class="nav-link submenu-toggle <?= $isInvOpen ? 'active' : '' ?>" data-tooltip="Inventaris" aria-expanded="<?= $isInvOpen ? 'true' : 'false' ?>">
                    <i data-lucide="package" class="nav-icon"></i>
                    <span class="nav-text">Inventaris</span>
                    <i data-lucide="chevron-down" class="submenu-arrow"></i>
                </button>
                <ul class="submenu">
                    <li>
                        <a href="inventory.php?view=all" class="submenu-link <?= ($activePage === 'inventory' && ($activeSub === '' || $activeSub === 'all')) ? 'active' : '' ?>">
                            Semua Barang
                        </a>
                    </li>
                    <li>
                        <a href="inventory.php?view=categories" class="submenu-link <?= ($activePage === 'inventory' && $activeSub === 'categories') ? 'active' : '' ?>">
                            Kategori
                        </a>
                    </li>
                    <li>
                        <a href="inventory.php?view=stock" class="submenu-link <?= ($activePage === 'inventory' && $activeSub === 'stock') ? 'active' : '' ?>">
                            Stok
                        </a>
                    </li>
                </ul>
            </li>

            <li class="nav-item">
                <a href="sales.php" class="nav-link <?= ($activePage === 'sales' && $activeSub === '') ? 'active' : '' ?>" data-tooltip="Penjualan">
                    <i data-lucide="shopping-cart" class="nav-icon"></i>
                    <span class="nav-text">Penjualan</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="purchases.php" class="nav-link <?= ($activePage === 'purchases' && $activeSub === '') ? 'active' : '' ?>" data-tooltip="Pembelian">
                    <i data-lucide="shopping-bag" class="nav-icon"></i>
                    <span class="nav-text">Pembelian</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="purchases.php?tab=supplier" class="nav-link <?= ($activePage === 'purchases' && $activeSub === 'supplier') ? 'active' : '' ?>" data-tooltip="Supplier">
                    <i data-lucide="truck" class="nav-icon"></i>
                    <span class="nav-text">Supplier</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="sales.php?tab=pelanggan" class="nav-link <?= ($activePage === 'sales' && $activeSub === 'pelanggan') ? 'active' : '' ?>" data-tooltip="Pelanggan">
                    <i data-lucide="users" class="nav-icon"></i>
                    <span class="nav-text">Pelanggan</span>
                </a>
            </li>
        </ul>

        <div class="nav-section-label">Kanal &amp; Analitik</div>
        <ul class="nav-list">
            <li class="nav-item">
                <a href="settings.php?tab=integrasi" class="nav-link <?= ($activePage === 'settings' && $activeSub === 'integrasi') ? 'active' : '' ?>" data-tooltip="Integrasi">
                    <i data-lucide="blocks" class="nav-icon"></i>
                    <span class="nav-text">Integrasi</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="sales.php?tab=channel" class="nav-link <?= ($activePage === 'sales' && $activeSub === 'channel') ? 'active' : '' ?>" data-tooltip="Channel Penjualan">
                    <i data-lucide="store" class="nav-icon"></i>
                    <span class="nav-text">Channel Penjualan</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="reports.php" class="nav-link <?= ($activePage === 'reports' && $activeSub === '') ? 'active' : '' ?>" data-tooltip="Laporan">
                    <i data-lucide="bar-chart-3" class="nav-icon"></i>
                    <span class="nav-text">Laporan</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="reports.php?tab=dokumen" class="nav-link <?= ($activePage === 'reports' && $activeSub === 'dokumen') ? 'active' : '' ?>" data-tooltip="Dokumen">
                    <i data-lucide="file-text" class="nav-icon"></i>
                    <span class="nav-text">Dokumen</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="settings.php" class="nav-link <?= ($activePage === 'settings' && $activeSub === '') ? 'active' : '' ?>" data-tooltip="Pengaturan">
                    <i data-lucide="settings" class="nav-icon"></i>
                    <span class="nav-text">Pengaturan</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="avatar-badge"><?= htmlspecialchars($authInit, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="sidebar-user-info">
                <span class="sidebar-user-name"><?= htmlspecialchars($authName, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="sidebar-user-role"><?= htmlspecialchars($authRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <a href="settings.php" class="sidebar-user-action" title="Pengaturan Profil">
                <i data-lucide="chevron-right"></i>
            </a>
        </div>
    </div>
</aside>
