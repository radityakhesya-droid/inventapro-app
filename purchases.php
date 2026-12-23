<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$extraScripts = ['assets/js/orders.js'];

$tab         = $_GET['tab'] ?? 'po';
$activePage  = 'purchases';
$activeSub   = $tab === 'supplier' ? 'supplier' : '';
$pageTitle   = $activeSub === 'supplier' ? 'Supplier' : 'Pembelian';
$breadcrumbs = [['label' => 'Pembelian', 'url' => 'purchases.php']];
if ($activeSub === 'supplier') {
    $breadcrumbs[] = ['label' => 'Supplier', 'url' => 'purchases.php?tab=supplier'];
}

function dq(string $sql, array $params = []): array {
    $r = supabase_query($sql, $params);
    return ($r && isset($r['rows'])) ? $r['rows'] : [];
}
function dq1(string $sql, array $params = []): array {
    $rows = dq($sql, $params);
    return $rows[0] ?? [];
}

$poCount     = (int)(dq1("SELECT count(*) AS n FROM purchase_orders")['n'] ?? 0);
$poSpend     = (int)(dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM purchase_orders")['v'] ?? 0);
$poIncoming  = (int)(dq1("SELECT count(*) AS n FROM purchase_orders WHERE status = 'Dikirim'")['n'] ?? 0);
$supplierCnt = (int)(dq1("SELECT count(*) AS n FROM suppliers WHERE status = 'Aktif'")['n'] ?? 0);

$purchaseStats = [
    ['title' => 'Total Purchase Order',   'value' => (string) $poCount, 'unit' => 'PO',    'icon' => 'file-spreadsheet', 'accent' => 'blue',   'change' => '', 'trend' => 'up', 'comparison' => 'semua purchase order'],
    ['title' => 'Total Pengeluaran',      'value' => 'Rp' . number_format($poSpend / 1000000, 1, ',', '.') . ' Jt', 'unit' => '', 'icon' => 'credit-card', 'accent' => 'purple', 'change' => '', 'trend' => 'up', 'comparison' => 'pengadaan barang'],
    ['title' => 'Barang Akan Diterima',   'value' => (string) $poIncoming, 'unit' => 'PO', 'icon' => 'package-plus', 'accent' => 'orange', 'change' => '', 'trend' => 'up', 'comparison' => 'dalam pengiriman'],
    ['title' => 'Supplier Aktif',         'value' => (string) $supplierCnt, 'unit' => 'Mitra', 'icon' => 'building-2', 'accent' => 'green', 'change' => '', 'trend' => 'up', 'comparison' => 'mitra aktif'],
];

$purchases = [];
foreach (dq(
    "SELECT po.code, po.order_date, po.total, po.status, s.name AS supplier
     FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
     ORDER BY po.order_date DESC, po.code DESC"
) as $po) {
    $purchases[] = [
        'id'       => $po['code'],
        'supplier' => $po['supplier'],
        'date'     => $po['order_date'],
        'total'    => (int) $po['total'],
        'status'   => $po['status'],
    ];
}

$suppliers = [];
foreach (dq(
    "SELECT s.name, s.contact_name, s.phone, s.status, count(p.id) AS items
     FROM suppliers s LEFT JOIN products p ON p.supplier_id = s.id
     GROUP BY s.name, s.contact_name, s.phone, s.status
     ORDER BY s.name"
) as $s) {
    $suppliers[] = [
        'name'    => $s['name'],
        'contact' => $s['contact_name'],
        'phone'   => $s['phone'],
        'items'   => (int) $s['items'],
        'status'  => $s['status'],
    ];
}

include __DIR__ . '/components/navbar.php';
include __DIR__ . '/components/stat-card.php';
?>

<section class="page-header">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="page-subtitle">Kelola pengadaan barang, penerimaan stok masuk, dan daftar supplier resmi.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="export.php?format=csv&amp;resource=purchases">
            <i data-lucide="download"></i> Export CSV
        </a>
        <a class="btn btn-outline" href="export.php?format=pdf&amp;resource=purchases">
            <i data-lucide="file-text"></i> Export PDF
        </a>
        <button type="button" class="btn btn-primary" data-open-po>
            <i data-lucide="plus"></i> Buat Purchase Order
        </button>
    </div>
</section>

<section class="stats-grid-4 mb-24">
    <?php foreach ($purchaseStats as $card): ?>
        <?php renderStatCard($card); ?>
    <?php endforeach; ?>
</section>

<div class="tabs-bar mb-20">
    <a href="purchases.php" class="tab-btn <?= $activeSub === '' ? 'active' : '' ?>">
        <i data-lucide="shopping-bag"></i> Daftar Purchase Order
    </a>
    <a href="purchases.php?tab=supplier" class="tab-btn <?= $activeSub === 'supplier' ? 'active' : '' ?>">
        <i data-lucide="truck"></i> Daftar Supplier
    </a>
</div>

<?php if ($activeSub === 'supplier'): ?>
<section class="card">
    <div class="card-header">
        <h2 class="card-title">Mitra Supplier Aktif</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama Supplier</th>
                    <th>Narahubung</th>
                    <th>Telepon</th>
                    <th>Total SKU Dipasok</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($suppliers as $sup): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($sup['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><?= htmlspecialchars($sup['contact'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($sup['phone'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $sup['items'] ?> SKU</td>
                    <td><span class="badge badge-success"><?= $sup['status'] ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php else: ?>
<section class="card" data-skeleton-ready>
    <div class="table-toolbar">
        <div class="toolbar-search">
            <i data-lucide="search"></i>
            <input type="search" id="purchaseSearchInput" placeholder="Cari ID Purchase atau nama supplier...">
        </div>
        <div class="toolbar-filters">
            <select id="purchaseStatusFilter" aria-label="Filter Status Purchase">
                <option value="">Semua Status</option>
                <option value="Pending">Pending</option>
                <option value="Dikirim">Dikirim</option>
                <option value="Selesai">Selesai</option>
            </select>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table" id="purchaseTable">
            <thead>
                <tr>
                    <th>ID Purchase</th>
                    <th>Supplier</th>
                    <th>Tanggal</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($purchases as $po):
                    $badge = $po['status'] === 'Selesai' ? 'badge-success' : ($po['status'] === 'Dikirim' ? 'badge-info' : 'badge-warning');
                ?>
                <tr data-search="<?= strtolower($po['id'] . ' ' . $po['supplier']) ?>" data-status="<?= $po['status'] ?>">
                    <td><strong class="code-text"><?= $po['id'] ?></strong></td>
                    <td><?= htmlspecialchars($po['supplier'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= date('d M Y', strtotime($po['date'])) ?></td>
                    <td><strong>Rp<?= number_format($po['total'], 0, ',', '.') ?></strong></td>
                    <td><span class="badge <?= $badge ?>"><?= $po['status'] ?></span></td>
                    <td class="text-right">
                        <div class="action-btns">
                            <button type="button" class="icon-action" title="Detail PO" data-toast-msg="Membuka dokumen <?= $po['id'] ?>." data-toast-type="info">
                                <i data-lucide="file-text"></i>
                            </button>
                            <button type="button" class="icon-action" title="Konfirmasi Terima" data-toast-msg="Barang pada <?= $po['id'] ?> ditandai diterima." data-toast-type="success">
                                <i data-lucide="check-circle"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/components/footer.php'; ?>