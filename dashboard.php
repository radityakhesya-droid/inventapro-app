<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$pageTitle    = 'Dasbor';
$activePage   = 'dashboard';
$breadcrumbs  = [['label' => 'Dasbor', 'url' => 'dashboard.php']];
$extraScripts = ['assets/js/inventory.js', 'assets/js/dashboard.js'];

$hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$todayFormatted = $hari[(int)date('w')] . ', ' . date('d') . ' ' . $bulan[(int)date('n')] . ' ' . date('Y');

/* ---------------------------------------------------------------------------
 * Live data from Supabase (server-side; credentials never leave this file).
 * Every helper degrades gracefully to an empty result when the DB is offline,
 * so the page still renders (with zeros) instead of throwing.
 * ------------------------------------------------------------------------ */

function dq(string $sql, array $params = []): array {
    $r = supabase_query($sql, $params);
    return ($r && isset($r['rows'])) ? $r['rows'] : [];
}
function dq1(string $sql, array $params = []): array {
    $rows = dq($sql, $params);
    return $rows[0] ?? [];
}
function rupiah($n): string {
    return 'Rp' . number_format((float) $n, 0, ',', '.');
}
function abbr(string $name): string {
    $words = preg_split('/[\s&]+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach (array_slice($words, 0, 2) as $w) $out .= mb_substr($w, 0, 1, 'UTF-8');
    return mb_strtoupper($out, 'UTF-8');
}

// Products aggregate
$prod = dq1(
    "SELECT count(*) AS total,
            coalesce(sum(stock),0)::int AS stock,
            coalesce(sum(stock * sell_price),0)::bigint AS value,
            count(*) FILTER (WHERE stock <= min_stock AND stock > 0) AS low,
            count(*) FILTER (WHERE stock <= 0) AS out
     FROM products"
);
$totalProducts  = (int)($prod['total'] ?? 0);
$totalStock     = (int)($prod['stock'] ?? 0);
$inventoryValue = (int)($prod['value'] ?? 0);
$lowStock       = (int)($prod['low'] ?? 0);
$outOfStock     = (int)($prod['out'] ?? 0);
$categoryCount  = (int)(dq1("SELECT count(*) AS n FROM categories")['n'] ?? 0);

// Sales-order status counts
$so = [];
foreach (dq("SELECT status, count(*) AS n FROM sales_orders GROUP BY status") as $r) {
    $so[$r['status']] = (int)$r['n'];
}
$needPack  = (int)($so['Diproses'] ?? 0);
$readyShip = (int)($so['Dikemas'] ?? 0);
$shipped   = (int)($so['Dikirim'] ?? 0);
$invoiced  = (int)($so['Selesai'] ?? 0);

// Purchase-order aggregate
$poAgg = dq1(
    "SELECT count(*) AS total,
            coalesce(sum(total),0)::bigint AS value,
            count(*) FILTER (WHERE status = 'Pending') AS pending,
            count(*) FILTER (WHERE status = 'Selesai') AS done
     FROM purchase_orders"
);
$poTotal   = (int)($poAgg['total'] ?? 0);
$poValue   = (int)($poAgg['value'] ?? 0);
$poPending = (int)($poAgg['pending'] ?? 0);
$poDone    = (int)($poAgg['done'] ?? 0);

// "Barang akan diterima" = pending POs (proxy for incoming stock)
$incoming = $poPending;

// Active-product percentage for the circular progress
$activePct = $totalProducts > 0
    ? (int) round(($totalProducts - $outOfStock) * 100 / $totalProducts)
    : 0;

// Top products (by current stock — highest first)
$topProducts = [];
foreach (dq(
    "SELECT p.code, p.name, p.sku, p.stock, p.sell_price, p.color, p.min_stock
     FROM products p ORDER BY p.stock DESC LIMIT 4"
) as $p) {
    $stock = (int)$p['stock'];
    $status = $stock <= 0 ? 'Stok Habis' : ($stock <= (int)$p['min_stock'] ? 'Stok Menipis' : 'Tersedia');
    $topProducts[] = [
        'id'     => $p['code'],
        'name'   => $p['name'],
        'sku'    => $p['sku'],
        'stock'  => $stock,
        'price'  => rupiah($p['sell_price']),
        'status' => $status,
        'tone'   => $p['color'] ?: '#202734',
        'abbr'   => abbr((string) $p['name']),
    ];
}

// Sales orders per channel (status pivot)
$channelIcons = ['Direct Sales' => 'store', 'Marketplace' => 'shopping-bag', 'Website' => 'globe'];
$channelMap = [];
foreach (dq(
    "SELECT ch.name AS channel, so.status, count(*) AS n
     FROM sales_orders so JOIN channels ch ON ch.id = so.channel_id
     GROUP BY ch.name, so.status ORDER BY ch.name"
) as $r) {
    $ch = $r['channel'];
    if (!isset($channelMap[$ch])) {
        $channelMap[$ch] = [
            'channel' => $ch,
            'icon'    => $channelIcons[$ch] ?? 'store',
            'draft' => 0, 'confirmed' => 0, 'packed' => 0, 'shipped' => 0, 'done' => 0,
        ];
    }
    $n = (int)$r['n'];
    switch ($r['status']) {
        case 'Pending':  $channelMap[$ch]['draft'] += $n; break;
        case 'Diproses': $channelMap[$ch]['confirmed'] += $n; break;
        case 'Dikemas':  $channelMap[$ch]['packed'] += $n; break;
        case 'Dikirim':  $channelMap[$ch]['shipped'] += $n; break;
        case 'Selesai':  $channelMap[$ch]['done'] += $n; break;
    }
}
$salesOrders = array_values($channelMap);
if (!$salesOrders) { // fall back to listing every channel even with zero orders
    foreach (dq("SELECT name FROM channels ORDER BY name") as $c) {
        $salesOrders[] = [
            'channel' => $c['name'], 'icon' => $channelIcons[$c['name']] ?? 'store',
            'draft' => 0, 'confirmed' => 0, 'packed' => 0, 'shipped' => 0, 'done' => 0,
        ];
    }
}

$salesStats = [
    ['title' => 'Barang perlu dikemas',  'value' => (string) $needPack,  'unit' => 'Order', 'icon' => 'package',       'accent' => 'blue',   'change' => '', 'comparison' => 'dari database Supabase'],
    ['title' => 'Barang siap dikirim',   'value' => (string) $readyShip, 'unit' => 'Paket', 'icon' => 'truck',         'accent' => 'orange', 'change' => '', 'comparison' => 'dari database Supabase'],
    ['title' => 'Barang telah dikirim',  'value' => (string) $shipped,   'unit' => 'Paket', 'icon' => 'check-circle-2','accent' => 'green',  'change' => '', 'comparison' => 'dari database Supabase'],
    ['title' => 'Total barang terinvoice','value'=> (string) $invoiced,  'unit' => 'Order', 'icon' => 'receipt',       'accent' => 'purple', 'change' => '', 'comparison' => 'dari database Supabase'],
];

/* ---------------------------------------------------------------------------
 * Chart payloads (rendered into window.__DASHBOARD_DATA__ for dashboard.js)
 * ------------------------------------------------------------------------ */

// Stock by category (doughnut)
$stockByCategory = [];
foreach (dq(
    "SELECT c.name, coalesce(sum(p.stock),0)::int AS stock
     FROM categories c LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.name ORDER BY c.name"
) as $r) {
    $stockByCategory[$r['name']] = (int)$r['stock'];
}

// Monthly income (sales) vs expense (purchase orders), last 6 months
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $monthly[date('M', strtotime("-$i months"))] = ['income' => 0, 'expense' => 0];
}
foreach (dq("SELECT to_char(order_date,'Mon') AS m, sum(total)::bigint AS t FROM sales_orders GROUP BY 1") as $r) {
    if (isset($monthly[$r['m']])) $monthly[$r['m']]['income'] = (int)$r['t'];
}
foreach (dq("SELECT to_char(order_date,'Mon') AS m, sum(total)::bigint AS t FROM purchase_orders GROUP BY 1") as $r) {
    if (isset($monthly[$r['m']])) $monthly[$r['m']]['expense'] = (int)$r['t'];
}

// Purchase-order totals per month (mini bar), last 4 months
$poMonthly = [];
for ($i = 3; $i >= 0; $i--) {
    $poMonthly[date('M', strtotime("-$i months"))] = 0;
}
foreach (dq("SELECT to_char(order_date,'Mon') AS m, sum(total)::bigint AS t FROM purchase_orders GROUP BY 1") as $r) {
    if (isset($poMonthly[$r['m']])) $poMonthly[$r['m']] = (int)$r['t'];
}

// Purchase-order totals per week (mini bar, "Bulan Ini" view), last 4 weeks
$poWeekly = [];
for ($i = 3; $i >= 0; $i--) {
    $wk = date('Y-m-d', strtotime("monday this week -$i week"));
    $poWeekly[$wk] = 0;
}
foreach (dq("SELECT date_trunc('week', order_date)::date AS w, sum(total)::bigint AS t FROM purchase_orders GROUP BY 1") as $r) {
    $wk = date('Y-m-d', strtotime($r['w']));
    if (array_key_exists($wk, $poWeekly)) $poWeekly[$wk] = (int)$r['t'];
}
$poWeekly = ['labels' => ['Mg 1', 'Mg 2', 'Mg 3', 'Mg 4'], 'data' => array_values($poWeekly)];

$dashData = [
    'totalProducts'   => $totalProducts,
    'totalStock'      => $totalStock,
    'inventoryValue'  => $inventoryValue,
    'lowStock'        => $lowStock,
    'outOfStock'      => $outOfStock,
    'stockByCategory' => $stockByCategory,
    'monthly'         => $monthly,
    'poWeekly'        => $poWeekly,
    'poMonthly'       => ['labels' => array_keys($poMonthly), 'data' => array_values($poMonthly)],
];

include __DIR__ . '/components/navbar.php';
include __DIR__ . '/components/stat-card.php';
?>

<section class="page-header">
    <div>
        <h1 class="page-title">Selamat Datang, Dizyy 👋</h1>
        <p class="page-subtitle">Berikut ringkasan aktivitas bisnis Anda hari ini.</p>
    </div>
    <div class="page-actions">
        <div class="date-pill">
            <i data-lucide="calendar"></i>
            <span><?= $todayFormatted ?></span>
        </div>
        <button type="button" class="btn btn-outline" id="exportDashboardBtn">
            <i data-lucide="download"></i> Export Data
        </button>
        <button type="button" class="btn btn-primary" data-open-add-product>
            <i data-lucide="plus"></i> Tambah Barang
        </button>
    </div>
</section>

<!-- Baris 1: 4 Statistik Penjualan + Ringkasan Inventaris -->
<section class="dashboard-top-grid">
    <div class="stats-grid-4">
        <?php foreach ($salesStats as $stat): ?>
            <?php renderStatCard($stat); ?>
        <?php endforeach; ?>
    </div>

    <div class="card inventory-summary-card card-hover" data-skeleton-ready>
        <div class="card-header">
            <div>
                <h2 class="card-title">Ringkasan Inventaris</h2>
                <p class="card-subtitle">Status stok gudang terkini</p>
            </div>
            <span class="badge badge-cream">Live Supabase</span>
        </div>
        <div class="summary-metric-list">
            <div class="summary-metric-item">
                <div class="summary-metric-left">
                    <span class="mini-icon accent-blue"><i data-lucide="boxes"></i></span>
                    <span>Total stok tersedia</span>
                </div>
                <strong><?= number_format($totalStock, 0, ',', '.') ?> <small>barang</small></strong>
            </div>
            <div class="summary-metric-item">
                <div class="summary-metric-left">
                    <span class="mini-icon accent-orange"><i data-lucide="package-plus"></i></span>
                    <span>Barang akan diterima</span>
                </div>
                <strong><?= $incoming ?> <small>PO pending</small></strong>
            </div>
            <div class="summary-metric-item highlight-accent">
                <div class="summary-metric-left">
                    <span class="mini-icon accent-primary"><i data-lucide="wallet"></i></span>
                    <span>Total nilai inventaris</span>
                </div>
                <strong><?= rupiah($inventoryValue) ?></strong>
            </div>
            <div class="summary-metric-item">
                <div class="summary-metric-left">
                    <span class="mini-icon accent-purple"><i data-lucide="barcode"></i></span>
                    <span>Total SKU</span>
                </div>
                <strong><?= $totalProducts ?> <small>SKU</small></strong>
            </div>
        </div>
    </div>
</section>

<!-- Baris 2: Detail Produk & Purchase Order -->
<section class="dashboard-mid-grid">
    <div class="card card-hover" data-skeleton-ready>
        <div class="card-header">
            <div>
                <h2 class="card-title">Detail Produk</h2>
                <p class="card-subtitle">Distribusi katalog &amp; kesehatan stok</p>
            </div>
            <a href="inventory.php" class="text-link">Lihat Inventaris <i data-lucide="arrow-right"></i></a>
        </div>
        <div class="product-overview-body">
            <div class="product-metrics-col">
                <div class="metric-row danger-row">
                    <span>Stok menipis</span>
                    <strong><?= $lowStock ?> barang</strong>
                </div>
                <div class="metric-row">
                    <span>Semua kategori</span>
                    <strong><?= $categoryCount ?></strong>
                </div>
                <div class="metric-row">
                    <span>Semua barang</span>
                    <strong><?= $totalProducts ?></strong>
                </div>
                <div class="metric-row">
                    <span>Barang habis</span>
                    <strong><?= $outOfStock ?></strong>
                </div>
            </div>
            <div class="product-progress-col">
                <div class="circular-chart-wrap" data-percent="<?= $activePct ?>" id="activeProductProgress">
                    <svg class="circular-chart" viewBox="0 0 120 120" aria-label="<?= $activePct ?> persen barang aktif">
                        <circle class="circle-bg" cx="60" cy="60" r="50"></circle>
                        <circle class="circle-progress" cx="60" cy="60" r="50" stroke-dasharray="314.16" stroke-dashoffset="314.16"></circle>
                    </svg>
                    <div class="circular-label">
                        <span class="circular-percent" id="circularPercentText">0%</span>
                        <span class="circular-caption">Barang Aktif</span>
                    </div>
                </div>
                <div class="progress-legend">
                    <div class="legend-item">
                        <span class="dot dot-primary"></span>
                        <span>Aktif: <strong><?= $activePct ?>%</strong></span>
                    </div>
                    <div class="legend-item">
                        <span class="dot dot-muted"></span>
                        <span>Tidak aktif: <strong><?= 100 - $activePct ?>%</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-hover" data-skeleton-ready>
        <div class="card-header">
            <div>
                <h2 class="card-title">Purchase Order</h2>
                <p class="card-subtitle">Ringkasan pengadaan barang</p>
            </div>
            <div class="period-toggle" id="poPeriodToggle">
                <button type="button" class="period-btn active" data-period="month">Bulan Ini</button>
                <button type="button" class="period-btn" data-period="quarter">Kuartal</button>
            </div>
        </div>
        <div class="po-summary-grid">
            <div class="po-stat-box accent-soft">
                <span class="po-stat-label">Total Purchase Order</span>
                <strong class="po-stat-value" id="poItemsOrdered"><?= $poTotal ?> PO</strong>
            </div>
            <div class="po-stat-box">
                <span class="po-stat-label">Nilai Purchase Order</span>
                <strong class="po-stat-value" id="poTotalValue"><?= rupiah($poValue) ?></strong>
            </div>
            <div class="po-stat-box">
                <span class="po-stat-label">Status Pending</span>
                <strong class="po-stat-value text-warning" id="poPendingCount"><?= $poPending ?> PO</strong>
            </div>
            <div class="po-stat-box">
                <span class="po-stat-label">Status Selesai</span>
                <strong class="po-stat-value text-success" id="poCompletedCount"><?= $poDone ?> PO</strong>
            </div>
        </div>
        <div class="mini-chart-box">
            <canvas id="poMiniChart" height="115"></canvas>
        </div>
    </div>
</section>

<!-- Baris 3: Produk Terlaris -->
<section class="card mb-24" data-skeleton-ready>
    <div class="card-header">
        <div>
            <h2 class="card-title">Produk Terlaris</h2>
            <p class="card-subtitle">Stok tertinggi di katalog saat ini</p>
        </div>
        <a href="inventory.php" class="btn btn-outline btn-sm">Kelola Semua Produk</a>
    </div>
    <div class="top-products-grid">
        <?php foreach ($topProducts as $prod): ?>
            <article class="product-mini-card card-hover">
                <div class="product-thumb" style="--thumb-bg: <?= htmlspecialchars($prod['tone'], ENT_QUOTES, 'UTF-8') ?>;">
                    <span class="thumb-badge"><?= htmlspecialchars($prod['status'], ENT_QUOTES, 'UTF-8') ?></span>
                    <div class="thumb-monogram"><?= $prod['abbr'] ?></div>
                    <i data-lucide="shirt" class="thumb-watermark"></i>
                </div>
                <div class="product-mini-body">
                    <div class="product-mini-sku"><?= htmlspecialchars($prod['sku'], ENT_QUOTES, 'UTF-8') ?></div>
                    <h3 class="product-mini-name"><?= htmlspecialchars($prod['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <div class="product-mini-meta">
                        <span class="product-mini-price"><?= htmlspecialchars($prod['price'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="product-mini-sold">
                            <i data-lucide="boxes"></i> <?= (int)$prod['stock'] ?> pcs
                        </span>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<!-- Baris 4: Tabel Sales Order -->
<section class="card" data-skeleton-ready>
    <div class="card-header">
        <div>
            <h2 class="card-title">Sales Order per Channel</h2>
            <p class="card-subtitle">Ringkasan status pesanan dari seluruh kanal penjualan</p>
        </div>
        <a href="sales.php" class="text-link">Buka Halaman Penjualan <i data-lucide="arrow-right"></i></a>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Channel</th>
                    <th class="text-center">Draft</th>
                    <th class="text-center">Dikonfirmasi</th>
                    <th class="text-center">Dikemas</th>
                    <th class="text-center">Dikirim</th>
                    <th class="text-center">Selesai</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($salesOrders as $row): ?>
                    <tr>
                        <td>
                            <div class="channel-cell">
                                <span class="channel-icon"><i data-lucide="<?= $row['icon'] ?>"></i></span>
                                <strong><?= htmlspecialchars($row['channel'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </div>
                        </td>
                        <td class="text-center"><span class="count-pill muted"><?= $row['draft'] ?></span></td>
                        <td class="text-center"><span class="count-pill info"><?= $row['confirmed'] ?></span></td>
                        <td class="text-center"><span class="count-pill warning"><?= $row['packed'] ?></span></td>
                        <td class="text-center"><span class="count-pill purple"><?= $row['shipped'] ?></span></td>
                        <td class="text-center"><span class="count-pill success"><?= $row['done'] ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
// Live Supabase snapshot handed to dashboard.js for the charts (no credentials here).
window.__DASHBOARD_DATA__ = <?= json_encode($dashData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php include __DIR__ . '/components/footer.php'; ?>
