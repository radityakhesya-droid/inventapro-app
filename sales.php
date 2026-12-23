<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$extraScripts = ['assets/js/orders.js'];

$tab        = $_GET['tab'] ?? 'transaksi';
$activePage = 'sales';
$activeSub  = in_array($tab, ['pelanggan', 'channel'], true) ? $tab : '';
$pageTitle  = $activeSub === 'pelanggan' ? 'Pelanggan' : ($activeSub === 'channel' ? 'Channel Penjualan' : 'Penjualan');

$breadcrumbs = [['label' => 'Penjualan', 'url' => 'sales.php']];
if ($activeSub !== '') {
    $breadcrumbs[] = ['label' => $pageTitle, 'url' => 'sales.php?tab=' . $activeSub];
}

/* ---------------------------------------------------------------------------
 * Live data from Supabase (server-side; credentials never leave this file).
 * Degrades to empty results when the DB is offline so the page still renders.
 * ------------------------------------------------------------------------ */
function dq(string $sql, array $params = []): array {
    $r = supabase_query($sql, $params);
    return ($r && isset($r['rows'])) ? $r['rows'] : [];
}
function dq1(string $sql, array $params = []): array {
    $rows = dq($sql, $params);
    return $rows[0] ?? [];
}

$monthStart = date('Y-m-01');
$today      = date('Y-m-d');

$totalSales    = (int)(dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM sales_orders WHERE order_date >= ?", [$monthStart])['v'] ?? 0);
$ordersToday   = (int)(dq1("SELECT count(*) AS n FROM sales_orders WHERE order_date = ?", [$today])['n'] ?? 0);
$ordersPending = (int)(dq1("SELECT count(*) AS n FROM sales_orders WHERE status IN ('Pending','Diproses')")['n'] ?? 0);
$ordersDone    = (int)(dq1("SELECT count(*) AS n FROM sales_orders WHERE status = 'Selesai'")['n'] ?? 0);

$salesSummary = [
    ['title' => 'Total Penjualan', 'value' => 'Rp' . number_format($totalSales / 1000000, 1, ',', '.') . ' Jt', 'unit' => '', 'icon' => 'banknote', 'accent' => 'blue', 'change' => '', 'trend' => 'up', 'comparison' => 'bulan ini'],
    ['title' => 'Order Hari Ini',  'value' => (string) $ordersToday,   'unit' => 'Order', 'icon' => 'shopping-cart', 'accent' => 'orange', 'change' => '', 'trend' => 'up', 'comparison' => 'hari ini'],
    ['title' => 'Order Pending',   'value' => (string) $ordersPending, 'unit' => 'Order', 'icon' => 'clock', 'accent' => 'purple', 'change' => '', 'trend' => 'down', 'comparison' => 'menunggu diproses'],
    ['title' => 'Order Selesai',   'value' => (string) $ordersDone,    'unit' => 'Order', 'icon' => 'check-circle-2', 'accent' => 'green', 'change' => '', 'trend' => 'up', 'comparison' => 'bulan ini'],
];

$orders = [];
foreach (dq(
    "SELECT so.code, so.order_date, so.total, so.status, cu.name AS customer, ch.name AS channel
     FROM sales_orders so
     JOIN customers cu ON cu.id = so.customer_id
     JOIN channels  ch ON ch.id = so.channel_id
     ORDER BY so.order_date DESC, so.code DESC"
) as $o) {
    $orders[] = [
        'id'       => $o['code'],
        'customer' => $o['customer'],
        'date'     => $o['order_date'],
        'total'    => (int) $o['total'],
        'channel'  => $o['channel'],
        'status'   => $o['status'],
    ];
}

$customers = [];
foreach (dq(
    "SELECT cu.name, cu.email, cu.tier, count(so.id) AS orders,
            coalesce(sum(so.total),0)::bigint AS spent
     FROM customers cu LEFT JOIN sales_orders so ON so.customer_id = cu.id
     GROUP BY cu.name, cu.email, cu.tier
     ORDER BY spent DESC"
) as $c) {
    $customers[] = [
        'name'   => $c['name'],
        'email'  => $c['email'],
        'orders' => (int) $c['orders'],
        'spent'  => 'Rp' . number_format((int) $c['spent'], 0, ',', '.'),
        'tier'   => $c['tier'],
    ];
}

$channels = dq("SELECT name, is_connected, revenue, active_orders FROM channels ORDER BY name");

function salesBadgeClass(string $status): string {
    return match ($status) {
        'Pending'    => 'badge-warning',
        'Diproses'   => 'badge-info',
        'Dikemas'    => 'badge-purple',
        'Dikirim'    => 'badge-cream',
        'Selesai'    => 'badge-success',
        'Dibatalkan' => 'badge-danger',
        default      => 'badge-muted',
    };
}

include __DIR__ . '/components/navbar.php';
include __DIR__ . '/components/stat-card.php';
?>

<section class="page-header">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="page-subtitle">Pantau transaksi pesanan, status pengiriman, pelanggan, dan performa kanal penjualan.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="export.php?format=csv&amp;resource=sales">
            <i data-lucide="download"></i> Export CSV
        </a>
        <a class="btn btn-outline" href="export.php?format=pdf&amp;resource=sales">
            <i data-lucide="file-text"></i> Export PDF
        </a>
        <button type="button" class="btn btn-primary" data-open-so>
            <i data-lucide="plus"></i> Buat Pesanan
        </button>
    </div>
</section>

<section class="stats-grid-4 mb-24">
    <?php foreach ($salesSummary as $card): ?>
        <?php renderStatCard($card); ?>
    <?php endforeach; ?>
</section>

<div class="tabs-bar mb-20">
    <a href="sales.php" class="tab-btn <?= $activeSub === '' ? 'active' : '' ?>">
        <i data-lucide="receipt"></i> Transaksi Penjualan
    </a>
    <a href="sales.php?tab=pelanggan" class="tab-btn <?= $activeSub === 'pelanggan' ? 'active' : '' ?>">
        <i data-lucide="users"></i> Daftar Pelanggan
    </a>
    <a href="sales.php?tab=channel" class="tab-btn <?= $activeSub === 'channel' ? 'active' : '' ?>">
        <i data-lucide="store"></i> Channel Penjualan
    </a>
</div>

<?php if ($activeSub === 'pelanggan'): ?>
<section class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Pelanggan Aktif</h2>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama Pelanggan</th>
                    <th>Email</th>
                    <th>Total Order</th>
                    <th>Total Belanja</th>
                    <th>Kategori</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)($c['name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></strong></td>
                    <td><?= htmlspecialchars((string)($c['email'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $c['orders'] ?> Order</td>
                    <td><strong><?= $c['spent'] ?></strong></td>
                    <td><span class="badge <?= $c['tier'] === 'VIP' ? 'badge-cream' : 'badge-info' ?>"><?= $c['tier'] ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php elseif ($activeSub === 'channel'): ?>
<?php
$channelAccent = [
    'Marketplace'  => ['shopping-bag', 'blue'],
    'Website'      => ['globe', 'purple'],
    'Direct Sales' => ['store', 'orange'],
];
?>
<section class="channel-cards-grid">
    <?php foreach ($channels as $ch):
        $accent    = $channelAccent[$ch['name']] ?? ['store', 'blue'];
        $connected = (bool) ($ch['is_connected'] ?? false);
        $orders    = (int) ($ch['active_orders'] ?? 0);
        $revenue   = (int) ($ch['revenue'] ?? 0);
        $desc      = $connected
            ? 'Sinkronisasi stok otomatis aktif. ' . $orders . ' pesanan aktif bulan ini.'
            : 'Kanal tercatat di database. ' . $orders . ' pesanan bulan ini.';
    ?>
    <article class="card card-hover">
        <div class="channel-card-head">
            <span class="stat-icon accent-<?= $accent[1] ?>"><i data-lucide="<?= $accent[0] ?>"></i></span>
            <span class="badge <?= $connected ? 'badge-success' : 'badge-cream' ?>"><?= $connected ? 'Terhubung' : 'Aktif' ?></span>
        </div>
        <h3><?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?></h3>
        <p class="text-muted"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></p>
        <div class="channel-card-foot">
            <strong>Rp<?= number_format($revenue, 0, ',', '.') ?></strong>
            <div class="btn-group">
                <button type="button" class="btn btn-primary btn-sm" data-open-so-channel="<?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?>">
                    <i data-lucide="plus"></i> Buat Pesanan
                </button>
                <button type="button" class="btn btn-outline btn-sm" data-toast-msg="Sinkronisasi <?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?> berhasil dijalankan." data-toast-type="success">Sinkronkan</button>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
</section>
<?php else: ?>
<section class="card" data-skeleton-ready>
    <div class="table-toolbar">
        <div class="toolbar-search">
            <i data-lucide="search"></i>
            <input type="search" id="salesSearchInput" placeholder="Cari ID order atau nama pelanggan...">
        </div>
        <div class="toolbar-filters">
            <input type="date" id="salesDateFilter" aria-label="Filter Tanggal">
            <select id="salesStatusFilter" aria-label="Filter Status">
                <option value="">Semua Status</option>
                <option value="Pending">Pending</option>
                <option value="Diproses">Diproses</option>
                <option value="Dikemas">Dikemas</option>
                <option value="Dikirim">Dikirim</option>
                <option value="Selesai">Selesai</option>
                <option value="Dibatalkan">Dibatalkan</option>
            </select>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table" id="salesTable">
            <thead>
                <tr>
                    <th>ID Order</th>
                    <th>Pelanggan</th>
                    <th>Tanggal</th>
                    <th>Total</th>
                    <th>Channel</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $ord): ?>
                <tr data-search="<?= strtolower($ord['id'] . ' ' . $ord['customer']) ?>" data-date="<?= $ord['date'] ?>" data-status="<?= $ord['status'] ?>">
                    <td><strong class="code-text"><?= $ord['id'] ?></strong></td>
                    <td><?= htmlspecialchars($ord['customer'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= date('d M Y', strtotime($ord['date'])) ?></td>
                    <td><strong>Rp<?= number_format($ord['total'], 0, ',', '.') ?></strong></td>
                    <td><span class="badge badge-muted"><?= $ord['channel'] ?></span></td>
                    <td><span class="badge <?= salesBadgeClass($ord['status']) ?>"><?= $ord['status'] ?></span></td>
                    <td class="text-right">
                        <div class="action-btns">
                            <button type="button" class="icon-action" title="Lihat Invoice" data-toast-msg="Menampilkan detail pesanan <?= $ord['id'] ?>." data-toast-type="info">
                                <i data-lucide="eye"></i>
                            </button>
                            <button type="button" class="icon-action" title="Proses Lanjut" data-toast-msg="Status <?= $ord['id'] ?> diperbarui ke tahap berikutnya." data-toast-type="success">
                                <i data-lucide="arrow-right-circle"></i>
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