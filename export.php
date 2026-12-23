<?php
/**
 * Export endpoint — CSV and PDF downloads backed by live Supabase data.
 *
 * Usage:
 *   export.php?format=csv&resource=sales|purchases|products|reports
 *   export.php?format=pdf&resource=reports|sales|purchases
 *
 * Auth-guarded (session) like every other page, and lazy: the export queries
 * run only when this endpoint is requested directly — never during a normal
 * page render. Credentials stay server-side (config/supabase.php only).
 */
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/supabase.php';
require_once __DIR__ . '/config/auth.php';
auth_require_login(); // redirect to login.php when not authenticated

$format   = strtolower((string) ($_GET['format'] ?? ''));
$resource = strtolower((string) ($_GET['resource'] ?? ''));

$allowed = [
    'csv' => ['sales', 'purchases', 'products', 'reports'],
    'pdf' => ['reports', 'sales', 'purchases'],
];

if (!in_array($format, ['csv', 'pdf'], true) || !in_array($resource, $allowed[$format] ?? [], true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Parameter export tidak valid.\n"
        . "Contoh: export.php?format=csv&resource=sales\n"
        . "        export.php?format=pdf&resource=reports\n";
    exit;
}

/* ---------------------------------------------------------------------------
 * Data helpers — every query is single-pass (JOIN / GROUP BY), never per-row
 * (no N+1). supabase_query() returns ['rows'=>...] or null when DB is offline.
 * ------------------------------------------------------------------------ */
function dq(string $sql, array $params = []): array {
    $r = supabase_query($sql, $params);
    return ($r && isset($r['rows'])) ? $r['rows'] : [];
}
function dq1(string $sql, array $params = []): array {
    $rows = dq($sql, $params);
    return $rows[0] ?? [];
}
function rp($n): string {
    return 'Rp' . number_format((int) $n, 0, ',', '.');
}
function isoDate($d): string {
    if (!$d) return '';
    $t = strtotime((string) $d);
    return $t ? date('Y-m-d', $t) : (string) $d;
}
$BULAN_ID = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
function tglId(string $stamp): string {
    global $BULAN_ID;
    $t = strtotime($stamp);
    return date('d', $t) . ' ' . $BULAN_ID[(int) date('n', $t)] . ' ' . date('Y', $t);
}

/* ------------------------------- datasets ------------------------------- */
function data_sales(): array {
    return dq(
        "SELECT so.code, so.order_date, so.total, so.status, cu.name AS customer, ch.name AS channel
         FROM sales_orders so
         JOIN customers cu ON cu.id = so.customer_id
         JOIN channels  ch ON ch.id = so.channel_id
         ORDER BY so.order_date DESC, so.code DESC"
    );
}
function data_purchases(): array {
    return dq(
        "SELECT po.code, po.order_date, po.total, po.status, s.name AS supplier
         FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
         ORDER BY po.order_date DESC, po.code DESC"
    );
}
function data_products(): array {
    return dq(
        "SELECT p.code, p.name, p.sku, c.name AS category, s.name AS supplier,
                p.buy_price, p.sell_price, p.stock, p.min_stock
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN suppliers  s ON s.id = p.supplier_id
         ORDER BY p.code"
    );
}
function data_monthly(): array {
    $income = []; $expense = [];
    foreach (dq("SELECT to_char(order_date,'YYYY-MM') AS ym, coalesce(sum(total),0)::bigint AS t FROM sales_orders GROUP BY 1") as $r) {
        $income[$r['ym']] = (int) $r['t'];
    }
    foreach (dq("SELECT to_char(order_date,'YYYY-MM') AS ym, coalesce(sum(total),0)::bigint AS t FROM purchase_orders GROUP BY 1") as $r) {
        $expense[$r['ym']] = (int) $r['t'];
    }
    $rows = [];
    for ($i = 11; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime("first day of -{$i} month"));
        $in = $income[$ym] ?? 0;
        $ex = $expense[$ym] ?? 0;
        $rows[] = ['ym' => $ym, 'income' => $in, 'expense' => $ex, 'profit' => $in - $ex];
    }
    return $rows;
}
function data_finance(): array {
    $income  = (int) (dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM sales_orders")['v'] ?? 0);
    $expense = (int) (dq1("SELECT coalesce(sum(total),0)::bigint AS v FROM purchase_orders")['v'] ?? 0);
    $top = dq(
        "SELECT p.name, p.code, coalesce(sum(-sm.delta),0)::bigint AS sold
         FROM stock_movements sm JOIN products p ON p.id = sm.product_id
         WHERE sm.delta < 0
         GROUP BY p.name, p.code
         ORDER BY sold DESC
         LIMIT 4"
    );
    $low = dq("SELECT name, code, stock FROM products ORDER BY stock ASC, name ASC LIMIT 4");
    return [
        'income'  => $income,
        'expense' => $expense,
        'profit'  => $income - $expense,
        'top'     => $top,
        'low'     => $low,
    ];
}

/* ------------------------------- CSV emit ------------------------------- */
function csv_emit(string $filename, array $headers, array $rows): void {
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel/Spreadsheet renders accents correctly
    fputcsv($fh, $headers, ';', '"');
    foreach ($rows as $r) {
        fputcsv($fh, $r, ';', '"');
    }
    rewind($fh);
    $body = stream_get_contents($fh);
    fclose($fh);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}

function csv_send(string $resource, string $stamp): void {
    switch ($resource) {
        case 'sales':
            $rows = [];
            foreach (data_sales() as $r) {
                $rows[] = [$r['code'], isoDate($r['order_date']), $r['customer'], $r['channel'], (int) $r['total'], $r['status']];
            }
            csv_emit("InventaPro-Penjualan-{$stamp}.csv", ['Kode', 'Tanggal', 'Pelanggan', 'Channel', 'Total', 'Status'], $rows);
            // no break: csv_emit() exits
        case 'purchases':
            $rows = [];
            foreach (data_purchases() as $r) {
                $rows[] = [$r['code'], isoDate($r['order_date']), $r['supplier'], (int) $r['total'], $r['status']];
            }
            csv_emit("InventaPro-Pembelian-{$stamp}.csv", ['Kode', 'Tanggal', 'Supplier', 'Total', 'Status'], $rows);
        case 'products':
            $rows = [];
            foreach (data_products() as $r) {
                $rows[] = [$r['code'], $r['name'], $r['sku'], $r['category'], $r['supplier'], (int) $r['buy_price'], (int) $r['sell_price'], (int) $r['stock'], (int) $r['min_stock']];
            }
            csv_emit("InventaPro-Produk-{$stamp}.csv", ['Kode', 'Nama', 'SKU', 'Kategori', 'Supplier', 'Harga Beli', 'Harga Jual', 'Stok', 'Stok Minimum'], $rows);
        case 'reports':
        default:
            $rows = [];
            foreach (data_monthly() as $r) {
                $rows[] = [$r['ym'], (int) $r['income'], (int) $r['expense'], (int) $r['profit']];
            }
            csv_emit("InventaPro-Laporan-{$stamp}.csv", ['Bulan', 'Pemasukan', 'Pengeluaran', 'Profit'], $rows);
    }
}

/* ------------------------------- PDF emit ------------------------------- */
function pdf_send(string $resource, string $stamp): void {
    require_once __DIR__ . '/lib/SimplePdf.php';

    $pdf = new SimplePdf();
    $title = [
        'sales'     => 'Laporan Penjualan',
        'purchases' => 'Laporan Pembelian',
        'reports'   => 'Laporan Ringkasan Bisnis',
    ][$resource];

    // Document header
    $pdf->text($pdf->getLeft(), $pdf->getY(), 'InventaPro', 20, true);
    $pdf->moveDown(20);
    $pdf->setGray(0.45);
    $pdf->text($pdf->getLeft(), $pdf->getY(), $title . '  ·  ' . tglId($stamp), 10);
    $pdf->setGray(0.0);
    $pdf->moveDown(10);
    $pdf->line($pdf->getLeft(), $pdf->getY(), $pdf->getLeft() + $pdf->contentWidth(), $pdf->getY());
    $pdf->moveDown(22);

    if ($resource === 'reports') {
        $f = data_finance();

        // Summary metric boxes
        $boxW = $pdf->contentWidth() / 3;
        $boxH = 46.0;
        $metrics = [
            ['Total Pemasukan', rp($f['income'])],
            ['Total Pengeluaran', rp($f['expense'])],
            ['Profit Estimasi', ($f['profit'] < 0 ? '-' : '') . rp(abs($f['profit']))],
        ];
        $bx = $pdf->getLeft();
        foreach ($metrics as $m) {
            $pdf->rect($bx, $pdf->getY() - $boxH, $boxW - 6, $boxH, true, 0.93);
            $pdf->text($bx + 8, $pdf->getY() - 16, $m[0], 8.5, false);
            $pdf->text($bx + 8, $pdf->getY() - 34, $m[1], 13, true);
            $bx += $boxW;
        }
        $pdf->moveDown($boxH + 24);

        // Top products
        $pdf->text($pdf->getLeft(), $pdf->getY(), 'Produk Terlaris (Top 4)', 12, true);
        $pdf->moveDown(16);
        $topRows = [];
        foreach ($f['top'] as $i => $t) {
            $topRows[] = [(string) ($i + 1), (string) $t['name'], (string) $t['code'], (int) $t['sold'] . ' pcs'];
        }
        if (!$topRows) {
            $topRows = [['-', 'Belum ada data penjualan', '', '']];
        }
        $pdf->table(['No', 'Produk', 'Kode', 'Terjual'], $topRows, [28, 200, 120, 60], ['L', 'L', 'L', 'R']);
        $pdf->moveDown(22);

        // Low stock
        $pdf->text($pdf->getLeft(), $pdf->getY(), 'Produk Stok Terendah (Perlu Restock)', 12, true);
        $pdf->moveDown(16);
        $lowRows = [];
        foreach ($f['low'] as $t) {
            $lowRows[] = [(string) $t['name'], (string) $t['code'], (int) $t['stock'] . ' pcs'];
        }
        if (!$lowRows) {
            $lowRows = [['Tidak ada data', '', '']];
        }
        $pdf->table(['Produk', 'Kode', 'Stok'], $lowRows, [220, 128, 60], ['L', 'L', 'R']);
        $pdf->moveDown(22);

        // Monthly income vs expense (12 months)
        $pdf->text($pdf->getLeft(), $pdf->getY(), 'Penjualan vs Pengeluaran Bulanan (12 Bulan Terakhir)', 12, true);
        $pdf->moveDown(16);
        $mRows = [];
        foreach (data_monthly() as $r) {
            $mRows[] = [$r['ym'], rp($r['income']), rp($r['expense']), rp($r['profit'])];
        }
        $pdf->table(['Bulan', 'Pemasukan', 'Pengeluaran', 'Profit'], $mRows, [80, 120, 120, 120], ['L', 'R', 'R', 'R']);
    } elseif ($resource === 'sales') {
        $rows = [];
        foreach (data_sales() as $r) {
            $rows[] = [$r['code'], isoDate($r['order_date']), $r['customer'], $r['channel'], rp((int) $r['total']), $r['status']];
        }
        $pdf->table(['Kode', 'Tanggal', 'Pelanggan', 'Channel', 'Total', 'Status'], $rows, [70, 66, 95, 85, 90, 70], ['L', 'L', 'L', 'L', 'R', 'L']);
    } else { // purchases
        $rows = [];
        foreach (data_purchases() as $r) {
            $rows[] = [$r['code'], isoDate($r['order_date']), $r['supplier'], rp((int) $r['total']), $r['status']];
        }
        $pdf->table(['Kode', 'Tanggal', 'Supplier', 'Total', 'Status'], $rows, [70, 66, 140, 100, 80], ['L', 'L', 'L', 'R', 'L']);
    }

    $body = $pdf->output();
    $filename = 'InventaPro-' . ucfirst($resource) . "-{$stamp}.pdf";
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}

/* ------------------------------- dispatch ------------------------------- */
$stamp = date('Y-m-d');

if ($format === 'csv') {
    csv_send($resource, $stamp);
} else {
    pdf_send($resource, $stamp);
}
