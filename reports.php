<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$tab         = $_GET['tab'] ?? 'analitik';
$activePage  = 'reports';
$activeSub   = $tab === 'dokumen' ? 'dokumen' : '';
$pageTitle   = $activeSub === 'dokumen' ? 'Dokumen' : 'Laporan & Analitik';
$breadcrumbs = [['label' => 'Laporan', 'url' => 'reports.php']];
if ($activeSub === 'dokumen') {
    $breadcrumbs[] = ['label' => 'Dokumen', 'url' => 'reports.php?tab=dokumen'];
}
$extraScripts = ['assets/js/dashboard.js'];

function dq(string $sql, array $params = []): array {
    $r = supabase_query($sql, $params);
    return ($r && isset($r['rows'])) ? $r['rows'] : [];
}
function dq1(string $sql, array $params = []): array {
    $rows = dq($sql, $params);
    return $rows[0] ?? [];
}
function fmtSize(int $bytes): string {
    if ($bytes >= 1000000) return number_format($bytes / 1000000, 1, ',', '.') . ' MB';
    if ($bytes >= 1000)    return number_format($bytes / 1000, 0, ',', '.') . ' KB';
    return $bytes . ' B';
}

$totalIncome  = (int)(dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM sales_orders")['v'] ?? 0);
$totalExpense = (int)(dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM purchase_orders")['v'] ?? 0);
$profit       = $totalIncome - $totalExpense;
$profitText   = ($profit < 0 ? '-' : '') . 'Rp' . number_format(abs($profit) / 1000000, 1, ',', '.') . ' Jt';

$financeCards = [
    ['title' => 'Total Pemasukan',   'value' => 'Rp' . number_format($totalIncome / 1000000, 1, ',', '.') . ' Jt',  'unit' => '', 'icon' => 'trending-up',   'accent' => 'green',  'change' => '', 'trend' => 'up', 'comparison' => 'seluruh penjualan'],
    ['title' => 'Total Pengeluaran', 'value' => 'Rp' . number_format($totalExpense / 1000000, 1, ',', '.') . ' Jt', 'unit' => '', 'icon' => 'trending-down', 'accent' => 'orange', 'change' => '', 'trend' => 'up', 'comparison' => 'pengadaan barang'],
    ['title' => 'Profit Estimasi',   'value' => $profitText, 'unit' => '', 'icon' => 'pie-chart', 'accent' => 'purple', 'change' => '', 'trend' => 'up', 'comparison' => 'selisih pemasukan & pengeluaran'],
];

$documents = [];
foreach (dq("SELECT name, category, doc_date, size_bytes FROM documents ORDER BY doc_date DESC") as $d) {
    $documents[] = [
        'name' => $d['name'],
        'type' => $d['category'],
        'date' => date('d M Y', strtotime($d['doc_date'])),
        'size' => fmtSize((int) $d['size_bytes']),
    ];
}

$topProducts = dq(
    "SELECT p.name, p.code, coalesce(sum(-sm.delta),0)::bigint AS sold
     FROM stock_movements sm JOIN products p ON p.id = sm.product_id
     WHERE sm.delta < 0
     GROUP BY p.name, p.code
     ORDER BY sold DESC
     LIMIT 4"
);

$lowProducts = dq("SELECT name, code, stock FROM products ORDER BY stock ASC, name ASC LIMIT 4");

$salesByMonth = [];
foreach (dq("SELECT to_char(order_date,'YYYY-MM') AS ym, coalesce(sum(total),0)::bigint AS total FROM sales_orders GROUP BY 1") as $r) {
    $salesByMonth[$r['ym']] = (int) $r['total'];
}
$purchByMonth = [];
foreach (dq("SELECT to_char(order_date,'YYYY-MM') AS ym, coalesce(sum(total),0)::bigint AS total FROM purchase_orders GROUP BY 1") as $r) {
    $purchByMonth[$r['ym']] = (int) $r['total'];
}
$monthId = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$labels = []; $income = []; $expense = [];
for ($i = 11; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -{$i} month"));
    $labels[]  = $monthId[(int) date('n', strtotime($ym . '-01'))];
    $income[]  = round(($salesByMonth[$ym] ?? 0) / 1000000, 1);
    $expense[] = round(($purchByMonth[$ym] ?? 0) / 1000000, 1);
}

$stockDist   = dq("SELECT c.name, coalesce(sum(p.stock),0)::bigint AS total FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.name ORDER BY c.name");
$stockLabels = array_column($stockDist, 'name');
$stockValues = array_map(fn($r) => (int) $r['total'], $stockDist);

$reportData = [
    'monthly'           => ['labels' => $labels, 'income' => $income, 'expense' => $expense],
    'stockDistribution' => ['labels' => $stockLabels, 'values' => $stockValues],
];

include __DIR__ . '/components/navbar.php';
include __DIR__ . '/components/stat-card.php';
?>
<script>
window.__REPORT_DATA__ = <?= json_encode($reportData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?: '{}' ?>;
</script>

<section class="page-header">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="page-subtitle">Analisis performa penjualan, kesehatan stok, estimasi laba, serta arsip dokumen.</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-outline" onclick="window.print()">
            <i data-lucide="printer"></i> Cetak Laporan
        </button>
        <a class="btn btn-outline" href="export.php?format=csv&amp;resource=reports">
            <i data-lucide="download"></i> Export CSV
        </a>
        <a class="btn btn-primary" href="export.php?format=pdf&amp;resource=reports">
            <i data-lucide="file-text"></i> Unduh PDF
        </a>
    </div>
</section>

<div class="tabs-bar mb-20">
    <a href="reports.php" class="tab-btn <?= $activeSub === '' ? 'active' : '' ?>">
        <i data-lucide="bar-chart-3"></i> Grafik &amp; Analitik
    </a>
    <a href="reports.php?tab=dokumen" class="tab-btn <?= $activeSub === 'dokumen' ? 'active' : '' ?>">
        <i data-lucide="file-text"></i> Arsip Dokumen
    </a>
</div>

<?php if ($activeSub === 'dokumen'): ?>
<section class="card">
    <div class="card-header">
        <h2 class="card-title">Dokumen Bisnis</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama Dokumen</th>
                    <th>Kategori</th>
                    <th>Tanggal Dibuat</th>
                    <th>Ukuran</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($documents as $doc): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($doc['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><span class="badge badge-info"><?= $doc['type'] ?></span></td>
                    <td><?= $doc['date'] ?></td>
                    <td><?= $doc['size'] ?></td>
                    <td class="text-right">
                        <button type="button" class="btn btn-outline btn-sm" data-toast-msg="Mengunduh <?= htmlspecialchars($doc['name'], ENT_QUOTES, 'UTF-8') ?>..." data-toast-type="success">
                            <i data-lucide="download"></i> Unduh
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php else: ?>
<section class="stats-grid-3 mb-24">
    <?php foreach ($financeCards as $card): ?>
        <?php renderStatCard($card); ?>
    <?php endforeach; ?>
</section>

<section class="reports-charts-grid mb-24">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Grafik Penjualan Bulanan</h2>
                <p class="card-subtitle">Perbandingan pemasukan &amp; pengeluaran (Juta Rp)</p>
            </div>
            <div class="period-toggle" id="reportPeriodToggle">
                <button type="button" class="period-btn active" data-range="6m">6 Bulan</button>
                <button type="button" class="period-btn" data-range="12m">12 Bulan</button>
            </div>
        </div>
        <div class="chart-container-lg">
            <canvas id="monthlySalesChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Distribusi Stok per Kategori</h2>
                <p class="card-subtitle">Jumlah unit tersedia di gudang</p>
            </div>
        </div>
        <div class="chart-container-lg">
            <canvas id="stockDistributionChart"></canvas>
        </div>
    </div>
</section>

<section class="dashboard-mid-grid">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Produk Terlaris</h2>
            <span class="badge badge-success">Top 4</span>
        </div>
        <ul class="ranking-list">
            <?php if ($topProducts): ?>
                <?php foreach ($topProducts as $i => $tp): ?>
                <li><span><?= $i + 1 ?>. <?= htmlspecialchars($tp['name'], ENT_QUOTES, 'UTF-8') ?> <em>(<?= htmlspecialchars($tp['code'], ENT_QUOTES, 'UTF-8') ?>)</em></span><strong><?= (int) $tp['sold'] ?> pcs</strong></li>
                <?php endforeach; ?>
            <?php else: ?>
                <li><span>Belum ada data penjualan.</span></li>
            <?php endif; ?>
        </ul>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Produk Stok Terendah</h2>
            <span class="badge badge-danger">Perlu Restock</span>
        </div>
        <ul class="ranking-list">
            <?php foreach ($lowProducts as $lp): ?>
            <?php $lowClass = (int) $lp['stock'] === 0 ? 'text-danger' : 'text-warning'; ?>
            <li><span><?= htmlspecialchars($lp['name'], ENT_QUOTES, 'UTF-8') ?> <em>(<?= htmlspecialchars($lp['code'], ENT_QUOTES, 'UTF-8') ?>)</em></span><strong class="<?= $lowClass ?>"><?= (int) $lp['stock'] ?> pcs</strong></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/components/footer.php'; ?>