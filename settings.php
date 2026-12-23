<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$tab         = $_GET['tab'] ?? 'umum';
$activePage  = 'settings';
$activeSub   = $tab === 'integrasi' ? 'integrasi' : '';
$pageTitle   = $activeSub === 'integrasi' ? 'Integrasi' : 'Pengaturan';
$breadcrumbs = [['label' => 'Pengaturan', 'url' => 'settings.php']];
if ($activeSub === 'integrasi') {
    $breadcrumbs[] = ['label' => 'Integrasi', 'url' => 'settings.php?tab=integrasi'];
}

$settings = [];
$r = supabase_query("SELECT key, value FROM app_settings");
if ($r && isset($r['rows'])) {
    foreach ($r['rows'] as $row) {
        $settings[$row['key']] = $row['value'];
    }
}

include __DIR__ . '/components/navbar.php';
?>

<section class="page-header">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="page-subtitle">Konfigurasi identitas perusahaan, notifikasi stok, dan integrasi platform eksternal.</p>
    </div>
</section>

<div class="tabs-bar mb-20">
    <a href="settings.php" class="tab-btn <?= $activeSub === '' ? 'active' : '' ?>">
        <i data-lucide="sliders-horizontal"></i> Profil &amp; Preferensi
    </a>
    <a href="settings.php?tab=integrasi" class="tab-btn <?= $activeSub === 'integrasi' ? 'active' : '' ?>">
        <i data-lucide="blocks"></i> Integrasi Sistem
    </a>
</div>

<?php if ($activeSub === 'integrasi'): ?>
<section class="channel-cards-grid">
    <article class="card card-hover">
        <div class="channel-card-head">
            <span class="stat-icon accent-orange"><i data-lucide="shopping-bag"></i></span>
            <span class="badge badge-success">Aktif</span>
        </div>
        <h3>Shopee Seller Center</h3>
        <p class="text-muted">Sinkronisasi pesanan masuk dan pengurangan stok otomatis.</p>
        <div class="channel-card-foot">
            <span class="text-muted">Update: 2 mnt lalu</span>
            <button type="button" class="btn btn-outline btn-sm" data-toast-msg="Koneksi Shopee Seller Center terverifikasi." data-toast-type="success">Uji Koneksi</button>
        </div>
    </article>
    <article class="card card-hover">
        <div class="channel-card-head">
            <span class="stat-icon accent-green"><i data-lucide="store"></i></span>
            <span class="badge badge-success">Aktif</span>
        </div>
        <h3>Tokopedia Merchant</h3>
        <p class="text-muted">Pembaruan katalog harga dan status resi pengiriman secara berkala.</p>
        <div class="channel-card-foot">
            <span class="text-muted">Update: 5 mnt lalu</span>
            <button type="button" class="btn btn-outline btn-sm" data-toast-msg="Koneksi Tokopedia Merchant terverifikasi." data-toast-type="success">Uji Koneksi</button>
        </div>
    </article>
    <article class="card card-hover">
        <div class="channel-card-head">
            <span class="stat-icon accent-blue"><i data-lucide="truck"></i></span>
            <span class="badge badge-cream">Siap Dipasang</span>
        </div>
        <h3>Ekspedisi JNE &amp; J&amp;T</h3>
        <p class="text-muted">Pelacakan nomor resi dan estimasi ongkos kirim otomatis.</p>
        <div class="channel-card-foot">
            <span class="text-muted">Belum terhubung</span>
            <button type="button" class="btn btn-primary btn-sm" data-toast-msg="Integrasi ekspedisi berhasil diaktifkan (mock)." data-toast-type="info">Hubungkan</button>
        </div>
    </article>
</section>
<?php else: ?>
<section class="settings-grid">
    <form class="card" id="settingsForm">
        <div class="card-header">
            <h2 class="card-title">Informasi Bisnis</h2>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="bizName">Nama Perusahaan</label>
                <input type="text" id="bizName" value="<?= htmlspecialchars($settings['bizName'] ?? 'InventaPro Retail Indonesia', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-group">
                <label for="bizEmail">Email Administrasi</label>
                <input type="email" id="bizEmail" value="<?= htmlspecialchars($settings['bizEmail'] ?? 'admin@inventapro.id', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-group">
                <label for="bizPhone">Nomor Telepon</label>
                <input type="text" id="bizPhone" value="<?= htmlspecialchars($settings['bizPhone'] ?? '+62 21 5509 8821', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="form-group">
                <label for="bizMinStock">Batas Default Stok Menipis</label>
                <input type="number" id="bizMinStock" value="<?= htmlspecialchars($settings['bizMinStock'] ?? '15', ENT_QUOTES, 'UTF-8') ?>" min="1">
            </div>
            <div class="form-group full-width">
                <label for="bizAddress">Alamat Gudang Utama</label>
                <textarea id="bizAddress" rows="3"><?= htmlspecialchars($settings['bizAddress'] ?? 'Kawasan Pergudangan Modern Blok C-12, Jakarta Utara, DKI Jakarta', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        </div>
        <div class="form-actions mt-20">
            <button type="submit" class="btn btn-primary">
                <i data-lucide="save"></i> Simpan Pengaturan
            </button>
        </div>
    </form>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Data Demo &amp; Lokal</h2>
        </div>
        <p class="text-muted mb-16">
            Data inventaris tersimpan di Supabase (PostgreSQL). Tombol di bawah mengembalikan seluruh data demo ke kondisi awal dengan menjalankan ulang seed.
        </p>
        <button type="button" class="btn btn-danger-soft" id="resetDemoDataBtn">
            <i data-lucide="refresh-cw"></i> Reset Data Demo Inventaris
        </button>
    </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/components/footer.php'; ?>