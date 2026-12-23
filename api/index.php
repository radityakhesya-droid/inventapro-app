<?php
/**
 * InventaPro — Supabase API bridge
 * api/index.php
 * ============================================================================
 * Single front-controller exposing the inventory data model as JSON for the
 * browser. All Supabase access happens SERVER-SIDE through config/supabase.php,
 * so SUPABASE_DB_URL / API keys never reach the client.
 *
 * Usage (same-origin fetch):
 *   GET  /api/index.php?resource=products&action=list&q=hoodie
 *   GET  /api/index.php?resource=products&action=get&id=PRD-001
 *   POST /api/index.php?resource=products&action=create   (JSON body)
 *   POST /api/index.php?resource=products&action=update   (JSON body)
 *   POST /api/index.php?resource=products&action=restock  (JSON body)
 *   POST /api/index.php?resource=products&action=delete   (JSON body)
 *   GET  /api/index.php?resource=dashboard
 *   GET  /api/index.php?resource=orders&kind=sales
 *   ...
 * ============================================================================
 */

declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/supabase.php';
require_once __DIR__ . '/../config/auth.php';

// CORS (same-origin in production; permissive only for local dev convenience)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Every API read/write requires a logged-in PHP session (same-origin fetch
// sends the session cookie automatically). Unauthenticated clients get 401.
auth_require_login_json();

/* ---------------------------------------------------------------------------
 * Small helpers
 * ------------------------------------------------------------------------ */

/** Convert a DB (snake_case) product row to the front-end (camelCase) shape. */
function api_product_shape(array $p, array $history = []): array
{
    return [
        'id'          => $p['code'],
        'code'        => $p['code'],
        'name'        => $p['name'],
        'sku'         => $p['sku'],
        'category'    => $p['category'] ?? '',
        'supplier'    => $p['supplier'] ?? '',
        'buyPrice'    => (int) ($p['buy_price'] ?? 0),
        'sellPrice'   => (int) ($p['sell_price'] ?? 0),
        'stock'       => (int) ($p['stock'] ?? 0),
        'minStock'    => (int) ($p['min_stock'] ?? 0),
        'color'       => $p['color'] ?? '#202734',
        'description' => $p['description'] ?? '',
        'history'     => $history,
    ];
}

/** Resolve (or create) a category id by name. */
function api_category_id(string $name): ?int
{
    if ($name === '') return null;
    $row = supabase_select('categories', 'id', 'name = ?', [$name]);
    if ($row) return (int) $row[0]['id'];
    supabase_insert('categories', ['name' => $name]);
    $row = supabase_select('categories', 'id', 'name = ?', [$name]);
    return $row ? (int) $row[0]['id'] : null;
}

/** Resolve (or create) a supplier id by name. */
function api_supplier_id(string $name): ?int
{
    if ($name === '') return null;
    $row = supabase_select('suppliers', 'id', 'name = ?', [$name]);
    if ($row) return (int) $row[0]['id'];
    supabase_insert('suppliers', ['name' => $name]);
    $row = supabase_select('suppliers', 'id', 'name = ?', [$name]);
    return $row ? (int) $row[0]['id'] : null;
}

/** Next sequential product code (PRD-XXX). */
function api_next_product_code(): string
{
    $rows = supabase_query(
        "SELECT code FROM products ORDER BY code DESC LIMIT 1"
    );
    $last = ($rows && isset($rows['rows'][0]['code'])) ? $rows['rows'][0]['code'] : 'PRD-000';
    $n = (int) substr($last, 4) + 1;
    return 'PRD-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/** Resolve (or create) a customer id by name. */
function api_customer_id(string $name): ?int
{
    if ($name === '') return null;
    $row = supabase_select('customers', 'id', 'name = ?', [$name]);
    if ($row) return (int) $row[0]['id'];
    supabase_insert('customers', ['name' => $name]);
    $row = supabase_select('customers', 'id', 'name = ?', [$name]);
    return $row ? (int) $row[0]['id'] : null;
}

/** Resolve a channel id by name (does NOT auto-create channels). */
function api_channel_id(string $name): ?int
{
    if ($name === '') return null;
    $row = supabase_select('channels', 'id', 'name = ?', [$name]);
    return $row ? (int) $row[0]['id'] : null;
}

/** Next sequential purchase order code (PO-YYYY-NNN). */
function api_next_po_code(): string
{
    $rows = supabase_query('SELECT code FROM purchase_orders ORDER BY code DESC LIMIT 1');
    $last = ($rows && isset($rows['rows'][0]['code'])) ? $rows['rows'][0]['code'] : '';
    $n = 1;
    if (preg_match('/(\d+)$/', $last, $m)) $n = (int) $m[1] + 1;
    return 'PO-' . date('Y') . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/** Next sequential sales order code (ORD-NNNN). */
function api_next_order_code(): string
{
    $rows = supabase_query('SELECT code FROM sales_orders ORDER BY code DESC LIMIT 1');
    $last = ($rows && isset($rows['rows'][0]['code'])) ? $rows['rows'][0]['code'] : '';
    $n = 1;
    if (preg_match('/(\d+)$/', $last, $m)) $n = (int) $m[1] + 1;
    return 'ORD-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}

/* ---------------------------------------------------------------------------
 * Resource handlers
 * ------------------------------------------------------------------------ */

function api_products_list(): void
{
    $q        = trim((string) ($_GET['q'] ?? ''));
    $category = trim((string) ($_GET['category'] ?? ''));
    $supplier = trim((string) ($_GET['supplier'] ?? ''));
    $status   = trim((string) ($_GET['status'] ?? ''));
    $sort     = (string) ($_GET['sort'] ?? 'name');
    $dir      = strtolower((string) ($_GET['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $page     = max(1, (int) ($_GET['page'] ?? 1));
    $perPage  = min(100, max(1, (int) ($_GET['per_page'] ?? 5)));

    $sortMap = [
        'name'      => 'p.name',
        'sku'       => 'p.sku',
        'category'  => 'c.name',
        'sellPrice' => 'p.sell_price',
        'stock'     => 'p.stock',
    ];
    $orderBy = $sortMap[$sort] ?? 'p.name';

    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(p.name ILIKE ? OR p.sku ILIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    if ($category !== '') { $where[] = 'c.name = ?'; $params[] = $category; }
    if ($supplier !== '') { $where[] = 's.name = ?'; $params[] = $supplier; }
    if ($status === 'Tersedia')       { $where[] = 'p.stock > p.min_stock'; }
    elseif ($status === 'Stok Menipis') { $where[] = 'p.stock <= p.min_stock AND p.stock > 0'; }
    elseif ($status === 'Stok Habis')   { $where[] = 'p.stock <= 0'; }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $countRes = supabase_query(
        "SELECT count(*) AS total FROM products p JOIN categories c ON c.id=p.category_id JOIN suppliers s ON s.id=p.supplier_id" . $whereSql,
        $params
    );
    $total = ($countRes && isset($countRes['rows'][0]['total'])) ? (int) $countRes['rows'][0]['total'] : 0;

    $offset = ($page - 1) * $perPage;
    $res = supabase_query(
        "SELECT p.code, p.name, p.sku, p.buy_price, p.sell_price, p.stock, p.min_stock,
                p.color, p.description, c.name AS category, s.name AS supplier
         FROM products p
         JOIN categories c ON c.id = p.category_id
         JOIN suppliers  s ON s.id = p.supplier_id" .
        $whereSql . ' ORDER BY ' . $orderBy . ' ' . $dir . ' LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, $offset])
    );

    $rows = [];
    if ($res) {
        foreach ($res['rows'] as $p) {
            $rows[] = api_product_shape($p);
        }
    }

    supabase_json([
        'ok'       => true,
        'data'     => $rows,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
        'pages'    => (int) ceil($total / $perPage),
    ]);
}

function api_products_get(): void
{
    $id = (string) ($_GET['id'] ?? '');
    if ($id === '') supabase_json_error('id wajib diisi.', 400);

    $res = supabase_query(
        "SELECT p.code, p.name, p.sku, p.buy_price, p.sell_price, p.stock, p.min_stock,
                p.color, p.description, c.name AS category, s.name AS supplier, p.id AS pid
         FROM products p
         JOIN categories c ON c.id = p.category_id
         JOIN suppliers  s ON s.id = p.supplier_id
         WHERE p.code = ?",
        [$id]
    );
    if (!$res || !$res['rows']) {
        supabase_json_error('Barang tidak ditemukan.', 404);
    }
    $p = $res['rows'][0];

    $mov = supabase_query(
        "SELECT delta, note, created_at FROM stock_movements WHERE product_id = ? ORDER BY created_at DESC LIMIT 20",
        [(int) $p['pid']]
    );
    $history = [];
    if ($mov) {
        foreach ($mov['rows'] as $m) {
            $history[] = [
                'date'  => date('d M Y', strtotime($m['created_at'])),
                'note'  => $m['note'],
                'delta' => ($m['delta'] > 0 ? '+' : '') . $m['delta'] . ' pcs',
            ];
        }
    }

    supabase_json(['ok' => true, 'data' => api_product_shape($p, $history)]);
}

function api_products_create(): void
{
    $b = supabase_request_body();
    $name  = trim((string) ($b['name'] ?? ''));
    $sku   = strtoupper(trim((string) ($b['sku'] ?? '')));
    if ($name === '' || $sku === '') supabase_json_error('Nama dan SKU wajib diisi.', 400);

    $catId = api_category_id((string) ($b['category'] ?? ''));
    $supId = api_supplier_id((string) ($b['supplier'] ?? ''));
    if ($catId === null || $supId === null) supabase_json_error('Gagal menyimpan data relasi.', 500);

    $code = api_next_product_code();
    $ok = supabase_insert('products', [
        'code'        => $code,
        'name'        => $name,
        'sku'         => $sku,
        'category_id' => $catId,
        'supplier_id' => $supId,
        'buy_price'   => (int) ($b['buyPrice'] ?? 0),
        'sell_price'  => (int) ($b['sellPrice'] ?? 0),
        'stock'       => (int) ($b['stock'] ?? 0),
        'min_stock'   => (int) ($b['minStock'] ?? 0),
        'color'       => (string) ($b['color'] ?? '#202734'),
        'description' => (string) ($b['description'] ?? ''),
    ]);
    if (!$ok) supabase_json_error('Gagal menambah barang.', 500);

    // Seed an initial movement for new stock.
    $prodId = api_product_id_by_code($code);
    if ($prodId !== null && (int) ($b['stock'] ?? 0) > 0) {
        supabase_insert('stock_movements', [
            'product_id' => $prodId,
            'delta'      => (int) ($b['stock'] ?? 0),
            'note'       => 'Stok awal barang baru',
        ]);
    }

    supabase_json(['ok' => true, 'data' => ['id' => $code]], 201);
}

function api_products_update(): void
{
    $b  = supabase_request_body();
    $id = (string) ($b['id'] ?? '');
    if ($id === '') supabase_json_error('id wajib diisi.', 400);

    $prodId = api_product_id_by_code($id);
    if ($prodId === null) supabase_json_error('Barang tidak ditemukan.', 404);

    $set = [
        'name'        => trim((string) ($b['name'] ?? '')),
        'sku'         => strtoupper(trim((string) ($b['sku'] ?? ''))),
        'buy_price'   => (int) ($b['buyPrice'] ?? 0),
        'sell_price'  => (int) ($b['sellPrice'] ?? 0),
        'stock'       => (int) ($b['stock'] ?? 0),
        'min_stock'   => (int) ($b['minStock'] ?? 0),
        'description' => (string) ($b['description'] ?? ''),
        'updated_at'  => 'now()',
    ];
    if (isset($b['category'])) {
        $catId = api_category_id((string) $b['category']);
        if ($catId !== null) $set['category_id'] = $catId;
    }
    if (isset($b['supplier'])) {
        $supId = api_supplier_id((string) $b['supplier']);
        if ($supId !== null) $set['supplier_id'] = $supId;
    }

    $ok = supabase_update('products', $set, 'id = ?', [$prodId]);
    if (!$ok) supabase_json_error('Gagal memperbarui barang.', 500);
    supabase_json(['ok' => true]);
}

function api_products_delete(): void
{
    $b  = supabase_request_body();
    $id = (string) ($b['id'] ?? ($_GET['id'] ?? ''));
    if ($id === '') supabase_json_error('id wajib diisi.', 400);
    $ok = supabase_delete('products', 'code = ?', [$id]);
    if (!$ok) supabase_json_error('Gagal menghapus barang.', 500);
    supabase_json(['ok' => true]);
}

function api_products_bulk_delete(): void
{
    $b = supabase_request_body();
    $ids = $b['ids'] ?? [];
    if (!is_array($ids) || !$ids) supabase_json_error('Tidak ada barang dipilih.', 400);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $ok = supabase_delete('products', "code IN ($placeholders)", array_values($ids));
    if (!$ok) supabase_json_error('Gagal menghapus barang.', 500);
    supabase_json(['ok' => true]);
}

function api_products_restock(): void
{
    $b   = supabase_request_body();
    $id  = (string) ($b['id'] ?? '');
    $qty = (int) ($b['qty'] ?? 0);
    $note = trim((string) ($b['note'] ?? 'Penambahan stok manual'));
    if ($id === '' || $qty <= 0) supabase_json_error('Jumlah stok tidak valid.', 400);

    $prodId = api_product_id_by_code($id);
    if ($prodId === null) supabase_json_error('Barang tidak ditemukan.', 404);

    $ok = supabase_query('UPDATE products SET stock = stock + ?, updated_at = now() WHERE id = ?', [$qty, $prodId]);
    if ($ok === null) supabase_json_error('Gagal memperbarui stok.', 500);

    supabase_insert('stock_movements', [
        'product_id' => $prodId,
        'delta'      => $qty,
        'note'       => $note,
    ]);
    supabase_json(['ok' => true]);
}

function api_product_id_by_code(string $code): ?int
{
    $r = supabase_select('products', 'id', 'code = ?', [$code]);
    return $r ? (int) $r[0]['id'] : null;
}

function api_categories(): void
{
    $res = supabase_query(
        "SELECT c.name, count(p.id) AS count, coalesce(sum(p.stock),0)::int AS stock
         FROM categories c
         LEFT JOIN products p ON p.category_id = c.id
         GROUP BY c.name ORDER BY c.name"
    );
    $data = [];
    if ($res) {
        foreach ($res['rows'] as $r) {
            $data[] = ['name' => $r['name'], 'count' => (int) $r['count'], 'stock' => (int) $r['stock']];
        }
    }
    supabase_json(['ok' => true, 'data' => $data]);
}

function api_dashboard(): void
{
    $out = [
        'ok'              => true,
        'totalProducts'   => 0,
        'totalStock'      => 0,
        'inventoryValue'  => 0,
        'lowStock'        => 0,
        'outOfStock'      => 0,
        'topProducts'     => [],
        'lowStockList'    => [],
        'salesByChannel'  => [],
        'notifications'   => [],
        'settings'        => [],
    ];

    $r = supabase_query(
        "SELECT count(*) AS total, coalesce(sum(stock),0)::int AS stock,
                coalesce(sum(stock * sell_price),0)::bigint AS value,
                count(*) FILTER (WHERE stock <= min_stock AND stock > 0) AS low,
                count(*) FILTER (WHERE stock <= 0) AS out
         FROM products"
    );
    if ($r && $r['rows']) {
        $out['totalProducts']  = (int) $r['rows'][0]['total'];
        $out['totalStock']     = (int) $r['rows'][0]['stock'];
        $out['inventoryValue'] = (int) $r['rows'][0]['value'];
        $out['lowStock']       = (int) $r['rows'][0]['low'];
        $out['outOfStock']     = (int) $r['rows'][0]['out'];
    }

    $r = supabase_query(
        "SELECT p.code, p.name, p.sku, p.stock, p.sell_price, p.color, c.name AS category
         FROM products p JOIN categories c ON c.id = p.category_id
         ORDER BY p.stock DESC LIMIT 4"
    );
    if ($r) {
        foreach ($r['rows'] as $p) {
            $out['topProducts'][] = [
                'id' => $p['code'], 'name' => $p['name'], 'sku' => $p['sku'],
                'stock' => (int) $p['stock'], 'sellPrice' => (int) $p['sell_price'],
                'color' => $p['color'], 'category' => $p['category'],
            ];
        }
    }

    $r = supabase_query(
        "SELECT p.code, p.name, p.sku, p.stock, p.min_stock
         FROM products p
         WHERE p.stock <= p.min_stock ORDER BY p.stock ASC LIMIT 8"
    );
    if ($r) {
        foreach ($r['rows'] as $p) {
            $out['lowStockList'][] = [
                'id' => $p['code'], 'name' => $p['name'], 'sku' => $p['sku'],
                'stock' => (int) $p['stock'], 'minStock' => (int) $p['min_stock'],
            ];
        }
    }

    $r = supabase_query(
        "SELECT ch.name AS channel, so.status, count(*) AS cnt
         FROM sales_orders so JOIN channels ch ON ch.id = so.channel_id
         GROUP BY ch.name, so.status ORDER BY ch.name, so.status"
    );
    $channels = [];
    if ($r) {
        foreach ($r['rows'] as $row) {
            $ch = $row['channel'];
            if (!isset($channels[$ch])) {
                $channels[$ch] = ['channel' => $ch, 'draft' => 0, 'confirmed' => 0, 'packed' => 0, 'shipped' => 0, 'done' => 0];
            }
            $cnt = (int) $row['cnt'];
            switch ($row['status']) {
                case 'Pending':   $channels[$ch]['confirmed'] += $cnt; break; // proxy
                case 'Diproses':  $channels[$ch]['confirmed'] += $cnt; break;
                case 'Dikemas':   $channels[$ch]['packed'] += $cnt; break;
                case 'Dikirim':   $channels[$ch]['shipped'] += $cnt; break;
                case 'Selesai':   $channels[$ch]['done'] += $cnt; break;
            }
        }
    }
    $out['salesByChannel'] = array_values($channels);

    $r = supabase_select('notifications', 'title, body, is_read, created_at', '', [], 'created_at DESC LIMIT 10');
    if ($r) {
        foreach ($r as $n) {
            $out['notifications'][] = [
                'title' => $n['title'], 'body' => $n['body'],
                'is_read' => (bool) $n['is_read'],
                'created_at' => $n['created_at'],
            ];
        }
    }

    $r = supabase_select('app_settings', 'key, value');
    if ($r) {
        foreach ($r as $s) $out['settings'][$s['key']] = $s['value'];
    }

    supabase_json($out);
}

function api_orders(): void
{
    $kind = (string) ($_GET['kind'] ?? 'sales');
    if ($kind === 'sales') {
        $r = supabase_query(
            "SELECT so.code, so.order_date, so.total, so.status, cu.name AS customer, ch.name AS channel
             FROM sales_orders so
             JOIN customers cu ON cu.id = so.customer_id
             JOIN channels  ch ON ch.id = so.channel_id
             ORDER BY so.order_date DESC"
        );
        $data = [];
        if ($r) {
            foreach ($r['rows'] as $o) {
                $data[] = [
                    'id' => $o['code'], 'customer' => $o['customer'], 'date' => $o['order_date'],
                    'total' => (int) $o['total'], 'channel' => $o['channel'], 'status' => $o['status'],
                ];
            }
        }
        supabase_json(['ok' => true, 'data' => $data]);
    }
    if ($kind === 'purchases') {
        $r = supabase_query(
            "SELECT po.code, po.order_date, po.total, po.status, s.name AS supplier
             FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
             ORDER BY po.order_date DESC"
        );
        $data = [];
        if ($r) {
            foreach ($r['rows'] as $o) {
                $data[] = [
                    'id' => $o['code'], 'supplier' => $o['supplier'], 'date' => $o['order_date'],
                    'total' => (int) $o['total'], 'status' => $o['status'],
                ];
            }
        }
        supabase_json(['ok' => true, 'data' => $data]);
    }
    if ($kind === 'customers') {
        $r = supabase_query(
            "SELECT cu.name, cu.email, cu.tier, count(so.id) AS orders,
                    coalesce(sum(so.total),0)::bigint AS spent
             FROM customers cu LEFT JOIN sales_orders so ON so.customer_id = cu.id
             GROUP BY cu.name, cu.email, cu.tier ORDER BY cu.name"
        );
        $data = [];
        if ($r) {
            foreach ($r['rows'] as $c) {
                $data[] = ['name' => $c['name'], 'email' => $c['email'], 'tier' => $c['tier'],
                    'orders' => (int) $c['orders'], 'spent' => (int) $c['spent']];
            }
        }
        supabase_json(['ok' => true, 'data' => $data]);
    }
    if ($kind === 'suppliers') {
        $r = supabase_query(
            "SELECT s.name, s.contact_name, s.phone, s.status, count(p.id) AS items
             FROM suppliers s LEFT JOIN products p ON p.supplier_id = s.id
             GROUP BY s.name, s.contact_name, s.phone, s.status ORDER BY s.name"
        );
        $data = [];
        if ($r) {
            foreach ($r['rows'] as $s) {
                $data[] = ['name' => $s['name'], 'contact' => $s['contact_name'],
                    'phone' => $s['phone'], 'items' => (int) $s['items'], 'status' => $s['status']];
            }
        }
        supabase_json(['ok' => true, 'data' => $data]);
    }
    if ($kind === 'channels') {
        $r = supabase_select('channels', 'name, is_connected, revenue, active_orders, last_sync', '', [], 'name');
        supabase_json(['ok' => true, 'data' => $r ?? []]);
    }
    if ($kind === 'documents') {
        $r = supabase_select('documents', 'name, category, doc_date, size_bytes', '', [], 'doc_date DESC');
        $data = [];
        if ($r) {
            foreach ($r as $d) {
                $data[] = ['name' => $d['name'], 'type' => $d['category'],
                    'date' => $d['doc_date'], 'size' => $d['size_bytes']];
            }
        }
        supabase_json(['ok' => true, 'data' => $data]);
    }
    supabase_json_error('kind tidak dikenal.', 400);
}

function api_settings(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        $b = supabase_request_body();
        foreach ($b as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                supabase_query(
                    'INSERT INTO app_settings (key, value) VALUES (?, ?)
                     ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = now()',
                    [$key, (string) $value]
                );
            }
        }
        supabase_json(['ok' => true]);
    }
    $r = supabase_select('app_settings', 'key, value');
    $out = [];
    if ($r) foreach ($r as $s) $out[$s['key']] = $s['value'];
    supabase_json(['ok' => true, 'data' => $out]);
}

function api_demo_reset(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'POST') {
        supabase_json_error('Metode tidak diizinkan.', 405);
    }

    $tables = [
        'stock_movements', 'notifications', 'documents', 'activity_logs',
        'sales_order_items', 'purchase_order_items', 'sales_orders', 'purchase_orders',
        'products', 'customers', 'suppliers', 'channels', 'categories',
    ];
    foreach ($tables as $t) {
        supabase_query('DELETE FROM ' . $t);
    }

    $sql = @file_get_contents(__DIR__ . '/../supabase/seed.sql');
    if ($sql === false) {
        supabase_json_error('File seed tidak ditemukan.', 500);
    }
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        supabase_query($stmt);
    }

    supabase_json(['ok' => true, 'message' => 'Data demo berhasil direset.']);
}

function api_notifications(): void
{
    $action = (string) ($_GET['action'] ?? 'list');
    if ($action === 'mark-read') {
        $b = supabase_request_body();
        $id = (int) ($b['id'] ?? 0);
        if ($id > 0) {
            supabase_update('notifications', ['is_read' => true], 'id = ?', [$id]);
        } else {
            supabase_query('UPDATE notifications SET is_read = true');
        }
        supabase_json(['ok' => true]);
    }
    $r = supabase_select('notifications', 'id, title, body, is_read, created_at', '', [], 'created_at DESC');
    supabase_json(['ok' => true, 'data' => $r ?? []]);
}

/* ---------------------------------------------------------------------------
 * Purchase order & sales order creation
 * ------------------------------------------------------------------------ */

function api_purchase_orders_create(): void
{
    $b        = supabase_request_body();
    $supplier = trim((string) ($b['supplier'] ?? ''));
    $date     = trim((string) ($b['order_date'] ?? ''));
    $total    = (int) ($b['total'] ?? 0);
    $status   = trim((string) ($b['status'] ?? 'Pending'));

    if ($supplier === '') supabase_json_error('Supplier wajib dipilih.', 400);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) supabase_json_error('Tanggal order tidak valid.', 400);
    if ($total <= 0) supabase_json_error('Total PO tidak valid.', 400);
    if (!in_array($status, ['Pending', 'Dikirim', 'Selesai'], true)) supabase_json_error('Status tidak valid.', 400);

    $supplierId = api_supplier_id($supplier);
    if ($supplierId === null) supabase_json_error('Gagal menyimpan data supplier.', 500);

    $code = api_next_po_code();
    $ok = supabase_insert('purchase_orders', [
        'code'        => $code,
        'supplier_id' => $supplierId,
        'order_date'  => $date,
        'total'       => $total,
        'status'      => $status,
    ]);
    if (!$ok) supabase_json_error('Gagal membuat purchase order.', 500);
    supabase_json(['ok' => true, 'data' => ['id' => $code]], 201);
}

function api_sales_orders_create(): void
{
    $b        = supabase_request_body();
    $customer = trim((string) ($b['customer'] ?? ''));
    $channel  = trim((string) ($b['channel'] ?? ''));
    $date     = trim((string) ($b['order_date'] ?? ''));
    $total    = (int) ($b['total'] ?? 0);
    $status   = trim((string) ($b['status'] ?? 'Pending'));

    if ($customer === '' || $channel === '') supabase_json_error('Pelanggan dan channel wajib dipilih.', 400);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) supabase_json_error('Tanggal order tidak valid.', 400);
    if ($total <= 0) supabase_json_error('Total pesanan tidak valid.', 400);
    if (!in_array($status, ['Pending', 'Diproses', 'Dikemas', 'Dikirim', 'Selesai', 'Dibatalkan'], true)) {
        supabase_json_error('Status tidak valid.', 400);
    }

    $customerId = api_customer_id($customer);
    $channelId  = api_channel_id($channel);
    if ($customerId === null || $channelId === null) supabase_json_error('Gagal menyimpan data relasi.', 500);

    $code = api_next_order_code();
    $ok = supabase_insert('sales_orders', [
        'code'        => $code,
        'customer_id' => $customerId,
        'channel_id'  => $channelId,
        'order_date'  => $date,
        'total'       => $total,
        'status'      => $status,
    ]);
    if (!$ok) supabase_json_error('Gagal membuat pesanan.', 500);
    supabase_json(['ok' => true, 'data' => ['id' => $code]], 201);
}

/* ---------------------------------------------------------------------------
 * Router
 * ------------------------------------------------------------------------ */

$resource = (string) ($_GET['resource'] ?? 'products');
$action   = (string) ($_GET['action'] ?? '');
$method   = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    switch ($resource) {
        case 'products':
            if ($action === 'list')           api_products_list();
            if ($action === 'get')            api_products_get();
            if ($action === 'categories')     api_categories();
            if ($action === 'create')         api_products_create();
            if ($action === 'update')         api_products_update();
            if ($action === 'delete')         api_products_delete();
            if ($action === 'bulk-delete')    api_products_bulk_delete();
            if ($action === 'restock')        api_products_restock();
            // Default: list
            api_products_list();

        case 'dashboard':
            api_dashboard();

        case 'orders':
            api_orders();

        case 'settings':
            api_settings();

        case 'notifications':
            api_notifications();

        case 'demo':
            api_demo_reset();

        case 'purchase-orders':
            if ($action === 'create') api_purchase_orders_create();
            supabase_json_error('Aksi tidak dikenal.', 400);

        case 'sales-orders':
            if ($action === 'create') api_sales_orders_create();
            supabase_json_error('Aksi tidak dikenal.', 400);

        default:
            supabase_json_error('Resource tidak dikenal.', 404);
    }
} catch (Throwable $e) {
    supabase_json_error('Terjadi kesalahan server.', 500, $e->getMessage());
}
