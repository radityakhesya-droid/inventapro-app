<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');
header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond($data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function loadEnvFile(string $path): void {
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        $len = strlen($val);
        if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

function envFirst(array $keys, string $default = ''): string {
    foreach ($keys as $key) {
        $val = getenv($key);
        if ($val !== false && trim($val) !== '') {
            return trim($val);
        }
        if (isset($_ENV[$key]) && trim((string) $_ENV[$key]) !== '') {
            return trim((string) $_ENV[$key]);
        }
    }
    return $default;
}

function getHeaderValue(string $name): string {
    $lower = strtolower($name);
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strtolower((string) $k) === $lower) {
                return trim((string) $v);
            }
        }
    }
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (!empty($_SERVER[$serverKey])) {
        return trim((string) $_SERVER[$serverKey]);
    }
    if ($lower === 'authorization' && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return trim((string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    return '';
}

function readJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function applyMapping(array $source, array $targetToSource, array $defaults = []): array {
    $result = $defaults;
    foreach ($targetToSource as $targetKey => $sourceKey) {
        if (array_key_exists($sourceKey, $source) && $source[$sourceKey] !== null) {
            $result[$targetKey] = $source[$sourceKey];
        }
    }
    return $result;
}

function supabaseRequest(string $baseUrl, string $key, string $method, string $path, $body = null, array $extraHeaders = []) {
    if ($baseUrl === '' || $key === '') {
        throw new RuntimeException('URL atau Service Key Supabase belum dikonfigurasi di .env', 500);
    }

    $url = rtrim($baseUrl, '/') . '/rest/v1' . $path;
    $ch = curl_init($url);
    $headers = array_merge([
        'apikey: ' . $key,
        'Authorization: Bearer ' . $key,
        'Content-Type: application/json',
        'Accept: application/json',
    ], $extraHeaders);

    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    $response = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $curlErr = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErrNo !== 0) {
        throw new RuntimeException('Koneksi cURL gagal: ' . $curlErr, 502);
    }

    if ($status >= 400) {
        throw new RuntimeException('Supabase error ' . $status . ': ' . $response, $status);
    }

    if ($response === false || trim($response) === '') {
        return null;
    }

    $decoded = json_decode($response, true);
    return $decoded !== null ? $decoded : $response;
}

if (!function_exists('curl_init')) {
    respond(['error' => 'Ekstensi PHP cURL belum aktif di php.ini'], 500);
}

$rootDir = dirname(__DIR__);
loadEnvFile($rootDir . '/.env');

$mappingPath = $rootDir . '/config/mapping.json';
if (!is_file($mappingPath)) {
    respond(['error' => 'File config/mapping.json tidak ditemukan'], 500);
}
$mapping = json_decode((string) file_get_contents($mappingPath), true);
if (!is_array($mapping)) {
    respond(['error' => 'Format JSON di config/mapping.json tidak valid'], 500);
}

$WH_URL = envFirst(['WAREHOUSE_SUPABASE_URL', 'SUPABASE_URL']);
$WH_KEY = envFirst(['WAREHOUSE_SUPABASE_SERVICE_KEY', 'SUPABASE_SERVICE_ROLE_KEY', 'SUPABASE_KEY']);
$WH_CHANNEL_NAME = envFirst(['WAREHOUSE_CHANNEL_NAME'], 'Shoply Studio');

$EC_URL = envFirst(['ECOMMERCE_SUPABASE_URL']);
$EC_KEY = envFirst(['ECOMMERCE_SUPABASE_SERVICE_KEY']);

$API_USERNAME = envFirst(['INTEGRATION_API_USERNAME'], 'admin');
$API_PASSWORD = envFirst(['INTEGRATION_API_PASSWORD']);
$API_TOKEN = envFirst(['INTEGRATION_API_TOKEN']);

$wh = function (string $method, string $path, $body = null, array $headers = []) use ($WH_URL, $WH_KEY) {
    return supabaseRequest($WH_URL, $WH_KEY, $method, $path, $body, $headers);
};
$ec = function (string $method, string $path, $body = null, array $headers = []) use ($EC_URL, $EC_KEY) {
    return supabaseRequest($EC_URL, $EC_KEY, $method, $path, $body, $headers);
};

$writeSyncLog = function (string $eventType, string $activity, ?string $detail = null, ?string $sku = null, ?string $orderCode = null, string $status = 'Berhasil') use ($EC_URL, $EC_KEY, $ec): void {
    if ($EC_URL === '' || $EC_KEY === '') {
        return;
    }
    try {
        $ec('POST', '/sync_logs', [
            'event_type' => $eventType,
            'activity' => $activity,
            'detail' => $detail,
            'sku' => $sku,
            'order_code' => $orderCode,
            'status' => $status,
        ], ['Prefer: return=minimal']);
    } catch (Exception $e) {
        error_log('Gagal menulis sync_logs: ' . $e->getMessage());
    }
};

$requireAuth = function () use ($API_TOKEN): void {
    if ($API_TOKEN === '') {
        respond(['error' => 'INTEGRATION_API_TOKEN belum diisi di .env'], 500);
    }
    $authHeader = getHeaderValue('Authorization');
    $bearer = strpos($authHeader, 'Bearer ') === 0 ? trim(substr($authHeader, 7)) : '';
    $apiKey = getHeaderValue('X-API-Key');
    $provided = $bearer !== '' ? $bearer : $apiKey;

    if ($provided === '' || !hash_equals($API_TOKEN, $provided)) {
        respond(['error' => 'Unauthorized: Bearer token atau X-API-Key tidak valid'], 401);
    }
};

$getOrCreateChannel = function () use ($wh, $WH_CHANNEL_NAME): array {
    $enc = rawurlencode($WH_CHANNEL_NAME);
    $found = $wh('GET', "/channels?name=eq.$enc&select=id,name,revenue,active_orders");
    if (is_array($found) && count($found) > 0) {
        return $found[0];
    }
    $created = $wh('POST', '/channels', [
        'name' => $WH_CHANNEL_NAME,
        'is_connected' => true,
        'revenue' => 0,
        'active_orders' => 0,
        'last_sync' => gmdate('c'),
    ], ['Prefer: return=representation']);
    return $created[0];
};

$getOrCreateCustomer = function (string $name, ?string $email = null) use ($wh): array {
    $enc = rawurlencode($name);
    $found = $wh('GET', "/customers?name=eq.$enc&select=id,name,email,tier");
    if (is_array($found) && count($found) > 0) {
        return $found[0];
    }
    $created = $wh('POST', '/customers', [
        'name' => $name,
        'email' => $email,
        'tier' => 'Reguler',
    ], ['Prefer: return=representation']);
    return $created[0];
};

$whStatuses = ['Pending', 'Diproses', 'Dikemas', 'Dikirim', 'Selesai', 'Dibatalkan'];
$statusEcToWh = $mapping['status_ec_to_wh'] ?? [];
$statusWhToEc = $mapping['status_wh_to_ec'] ?? [];
$terminalStatuses = ['Selesai', 'Dibatalkan'];

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = strtolower(trim((string) ($_GET['action'] ?? 'health')));
$body = readJsonBody();

try {
    // 0. Cek status endpoint (tanpa auth)
    if ($action === 'health') {
        respond([
            'status' => 'ok',
            'service' => 'InventaPro <-> Shoply Integration API (PHP)',
            'warehouse_configured' => ($WH_URL !== '' && $WH_KEY !== ''),
            'ecommerce_configured' => ($EC_URL !== '' && $EC_KEY !== ''),
            'mapping_loaded' => true,
        ]);
    }

    // 1. Login untuk ambil Bearer token
    if ($action === 'login' && $method === 'POST') {
        if ($API_PASSWORD === '' || $API_TOKEN === '') {
            respond(['error' => 'INTEGRATION_API_PASSWORD atau INTEGRATION_API_TOKEN belum diisi di .env'], 500);
        }
        $userInput = (string) ($body['username'] ?? $body['email'] ?? '');
        $passInput = (string) ($body['password'] ?? '');
        if (!hash_equals($API_USERNAME, $userInput) || !hash_equals($API_PASSWORD, $passInput)) {
            respond(['error' => 'Username atau password salah'], 401);
        }
        respond([
            'access_token' => $API_TOKEN,
            'token_type' => 'Bearer',
        ]);
    }

    // Semua action berikut wajib token
    $requireAuth();

    // 2. Ambil daftar produk atau 1 produk dari Gudang
    if ($action === 'products' && $method === 'GET') {
        $sku = trim((string) ($_GET['sku'] ?? ''));
        $code = trim((string) ($_GET['code'] ?? ''));
        $search = trim((string) ($_GET['search'] ?? ''));

        if ($code !== '') {
            $enc = rawurlencode($code);
            $rows = $wh('GET', "/products?or=(code.eq.$enc,sku.eq.$enc)&select=*");
            if (!is_array($rows) || count($rows) === 0) {
                respond(['error' => "Produk dengan code/sku '$code' tidak ditemukan"], 404);
            }
            respond(['data' => $rows[0]]);
        }

        $params = [
            'select=id,code,name,sku,category_id,supplier_id,buy_price,sell_price,stock,min_stock,color,description,updated_at',
            'order=id.asc',
        ];
        if ($sku !== '') {
            $params[] = 'sku=eq.' . rawurlencode($sku);
        }
        if ($search !== '') {
            $params[] = 'name=ilike.*' . rawurlencode($search) . '*';
        }
        $rows = $wh('GET', '/products?' . implode('&', $params));
        respond(['total' => count($rows), 'data' => $rows]);
    }

    // 3. Sinkronisasi stok & harga Gudang -> E-Commerce (memakai mapping.json)
    if ($action === 'sync_products' && $method === 'POST') {
        $now = gmdate('c');
        $targetSku = trim((string) ($body['sku'] ?? $_GET['sku'] ?? ''));

        $cfgRows = $ec('GET', '/inventory_config?id=eq.1&select=auto_sync_stock,auto_sync_price');
        $cfg = (is_array($cfgRows) && count($cfgRows) > 0) ? $cfgRows[0] : [];

        $shouldSyncStock = isset($body['sync_stock']) ? (bool) $body['sync_stock'] : (bool) ($cfg['auto_sync_stock'] ?? true);
        $shouldSyncPrice = isset($body['sync_price']) ? (bool) $body['sync_price'] : (bool) ($cfg['auto_sync_price'] ?? false);

        $fields = $mapping['products_wh_to_ec']['fields'];
        $defaults = $mapping['products_wh_to_ec']['defaults'] ?? [];
        if (!$shouldSyncStock) {
            unset($fields['stock']);
        }
        if (!$shouldSyncPrice) {
            unset($fields['price']);
        }

        $filter = $targetSku !== '' ? '?sku=eq.' . rawurlencode($targetSku) . '&select=*' : '?select=*';
        $whProducts = $wh('GET', '/products' . $filter);

        $updated = [];
        $skipped = [];

        foreach ($whProducts as $item) {
            $patch = applyMapping($item, $fields, $defaults);
            $patch['last_synced_at'] = $now;
            $patch['updated_at'] = $now;

            $res = $ec('PATCH', '/products?sku=eq.' . rawurlencode($item['sku']), $patch, ['Prefer: return=representation']);
            if (is_array($res) && count($res) > 0) {
                $entry = ['sku' => $item['sku'], 'inventory_stock' => $item['stock']];
                if ($shouldSyncStock) {
                    $entry['stock'] = $item['stock'];
                }
                if ($shouldSyncPrice) {
                    $entry['price'] = $item['sell_price'];
                }
                $updated[] = $entry;
            } else {
                $skipped[] = $item['sku'];
                $writeSyncLog(
                    'PRODUCT_SYNC',
                    'SKU belum terdaftar di E-Commerce',
                    "Produk gudang '{$item['name']}' ({$item['sku']}) dilewati karena SKU belum ada di tabel products E-Commerce.",
                    $item['sku'],
                    null,
                    'Peringatan'
                );
            }
        }

        $channel = $getOrCreateChannel();
        $wh('PATCH', '/channels?id=eq.' . $channel['id'], [
            'is_connected' => true,
            'last_sync' => $now,
        ], ['Prefer: return=minimal']);

        $ec('PATCH', '/inventory_config?id=eq.1', [
            'connection_status' => 'Terhubung',
            'last_sync_at' => $now,
            'updated_at' => $now,
        ], ['Prefer: return=minimal']);

        $writeSyncLog(
            'PRODUCT_SYNC',
            'Sinkronisasi stok & produk selesai',
            count($updated) . ' SKU tersinkron, ' . count($skipped) . ' SKU dilewati.',
            $targetSku !== '' ? $targetSku : null,
            null,
            (count($skipped) > 0 && count($updated) === 0) ? 'Peringatan' : 'Berhasil'
        );

        respond([
            'synced_at' => $now,
            'updated_count' => count($updated),
            'skipped_count' => count($skipped),
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    // 4. Kirim pesanan E-Commerce -> Gudang (kurangi stok & catat stock_movements)
    if ($action === 'create_order' && $method === 'POST') {
        $orderCode = trim((string) ($body['order_code'] ?? ''));
        if ($orderCode === '') {
            respond(['error' => 'Field order_code wajib diisi'], 400);
        }

        $encCode = rawurlencode($orderCode);
        $existingSo = $wh('GET', "/sales_orders?code=eq.$encCode&select=id,code,status");
        if (is_array($existingSo) && count($existingSo) > 0) {
            respond(['error' => "Sales order '$orderCode' sudah pernah disinkronkan", 'data' => $existingSo[0]], 409);
        }

        $customerName = isset($body['customer_name']) ? trim((string) $body['customer_name']) : '';
        $customerEmail = isset($body['customer_email']) ? trim((string) $body['customer_email']) : null;
        $total = $body['total'] ?? null;
        $status = $body['status'] ?? null;
        $orderDate = $body['order_date'] ?? null;
        $items = $body['items'] ?? null;
        $ecOrderId = null;

        $ecOrders = $ec('GET', "/orders?order_code=eq.$encCode&select=id,order_code,customer_name,total_amount,status,order_date");
        if (is_array($ecOrders) && count($ecOrders) > 0) {
            $ecOrder = $ecOrders[0];
            $ecOrderId = $ecOrder['id'];
            if ($customerName === '') {
                $customerName = (string) $ecOrder['customer_name'];
            }
            if ($total === null) {
                $total = $ecOrder['total_amount'];
            }
            if ($status === null) {
                $status = $ecOrder['status'];
            }
            if ($orderDate === null) {
                $orderDate = $ecOrder['order_date'];
            }
            if (!is_array($items) || count($items) === 0) {
                $items = $ec('GET', "/order_items?order_id=eq.{$ecOrder['id']}&select=sku,product_name,quantity,unit_price,line_total");
            }
        }

        if ($customerName === '') {
            respond(['error' => 'customer_name wajib diisi (atau order_code harus ada di tabel orders E-Commerce)'], 400);
        }
        if (!is_array($items) || count($items) === 0) {
            respond(['error' => 'Daftar items pesanan wajib berisi minimal 1 SKU'], 400);
        }

        $verifiedItems = [];
        $computedTotal = 0;
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($sku === '' || $qty === false || $qty <= 0) {
                respond(['error' => 'Item tidak valid: ' . json_encode($item)], 400);
            }
            $rows = $wh('GET', '/products?sku=eq.' . rawurlencode($sku) . '&select=id,sku,name,stock,sell_price');
            if (!is_array($rows) || count($rows) === 0) {
                respond(['error' => "SKU '$sku' tidak ditemukan di Gudang"], 404);
            }
            if ((int) $rows[0]['stock'] < $qty) {
                respond(['error' => "Stok tidak cukup untuk SKU '$sku' (stok: {$rows[0]['stock']}, diminta: $qty)"], 409);
            }
            $unitPrice = isset($item['unit_price']) ? (int) $item['unit_price'] : (int) $rows[0]['sell_price'];
            $computedTotal += $unitPrice * $qty;
            $verifiedItems[] = ['product' => $rows[0], 'quantity' => $qty, 'unit_price' => $unitPrice];
        }

        $finalTotal = $total !== null ? (int) $total : $computedTotal;
        $whStatus = $statusEcToWh[$status ?? ''] ?? (in_array($status, $whStatuses, true) ? $status : 'Pending');
        $channel = $getOrCreateChannel();
        $customer = $getOrCreateCustomer($customerName, $customerEmail);
        $now = gmdate('c');

        $orderSource = [
            'order_code' => $orderCode,
            'order_date' => substr((string) ($orderDate ?: $now), 0, 10),
            'total_amount' => $finalTotal,
            'status' => $whStatus,
        ];
        $soPayload = applyMapping($orderSource, $mapping['orders_ec_to_wh']['fields']);
        $soPayload['customer_id'] = $customer['id'];
        $soPayload['channel_id'] = $channel['id'];

        $createdSo = $wh('POST', '/sales_orders', $soPayload, ['Prefer: return=representation']);

        $summaryParts = [];
        foreach ($verifiedItems as $entry) {
            $prod = $entry['product'];
            $qty = $entry['quantity'];
            $newStock = (int) $prod['stock'] - $qty;

            $wh('PATCH', '/products?id=eq.' . $prod['id'], [
                'stock' => $newStock,
                'updated_at' => $now,
            ], ['Prefer: return=minimal']);

            $wh('POST', '/stock_movements', [
                'product_id' => $prod['id'],
                'delta' => -$qty,
                'note' => "Pesanan E-Commerce $orderCode ({$prod['sku']} x$qty)",
            ], ['Prefer: return=minimal']);

            $ec('PATCH', '/products?sku=eq.' . rawurlencode($prod['sku']), [
                'inventory_stock' => $newStock,
                'sync_status' => 'Sinkron',
                'last_synced_at' => $now,
                'updated_at' => $now,
            ], ['Prefer: return=minimal']);

            $summaryParts[] = "{$prod['sku']} x$qty";
        }

        $isTerminal = in_array($whStatus, $terminalStatuses, true);
        $wh('PATCH', '/channels?id=eq.' . $channel['id'], [
            'is_connected' => true,
            'revenue' => (int) ($channel['revenue'] ?? 0) + $finalTotal,
            'active_orders' => (int) ($channel['active_orders'] ?? 0) + ($isTerminal ? 0 : 1),
            'last_sync' => $now,
        ], ['Prefer: return=minimal']);

        if ($ecOrderId !== null) {
            $ec('PATCH', '/orders?id=eq.' . $ecOrderId, [
                'sync_status' => 'Tersinkronisasi',
                'updated_at' => $now,
            ], ['Prefer: return=minimal']);
        }

        $writeSyncLog(
            'ORDER_SYNC',
            'Pesanan berhasil dikirim ke Gudang',
            count($verifiedItems) . ' item diproses (' . implode(', ', $summaryParts) . ').',
            null,
            $orderCode,
            'Berhasil'
        );

        respond([
            'message' => 'Sales order berhasil dibuat dan stok gudang telah diperbarui',
            'data' => $createdSo[0],
            'ecommerce_status' => $statusWhToEc[$whStatus] ?? 'Menunggu Pembayaran',
        ], 201);
    }

    // 5. Cek status pesanan dari Gudang
    if ($action === 'order_status' && $method === 'GET') {
        $orderCode = trim((string) ($_GET['code'] ?? $_GET['order_code'] ?? ''));
        if ($orderCode === '') {
            respond(['error' => 'Parameter ?code= wajib diisi'], 400);
        }
        $rows = $wh('GET', '/sales_orders?code=eq.' . rawurlencode($orderCode) . '&select=*,customers(name,email,tier),channels(name)');
        if (!is_array($rows) || count($rows) === 0) {
            respond(['error' => "Sales order '$orderCode' tidak ditemukan"], 404);
        }
        $order = $rows[0];
        $order['ecommerce_status'] = $statusWhToEc[$order['status']] ?? 'Menunggu Pembayaran';
        respond(['data' => $order]);
    }

    // 6. Update status pesanan Gudang -> E-Commerce
    if ($action === 'update_status' && ($method === 'PATCH' || $method === 'POST')) {
        $orderCode = trim((string) ($_GET['code'] ?? $body['order_code'] ?? $body['code'] ?? ''));
        $rawStatus = trim((string) ($body['status'] ?? ''));
        $whStatus = $statusEcToWh[$rawStatus] ?? (in_array($rawStatus, $whStatuses, true) ? $rawStatus : '');

        if ($orderCode === '' || $whStatus === '') {
            respond(['error' => 'code dan status valid wajib diisi (' . implode(', ', $whStatuses) . ')'], 400);
        }

        $encCode = rawurlencode($orderCode);
        $existing = $wh('GET', "/sales_orders?code=eq.$encCode&select=id,code,status,channel_id");
        if (!is_array($existing) || count($existing) === 0) {
            respond(['error' => "Sales order '$orderCode' tidak ditemukan"], 404);
        }
        $oldStatus = (string) $existing[0]['status'];
        $channelId = $existing[0]['channel_id'];

        $wh('PATCH', "/sales_orders?code=eq.$encCode", ['status' => $whStatus], ['Prefer: return=minimal']);

        $wasTerminal = in_array($oldStatus, $terminalStatuses, true);
        $nowTerminal = in_array($whStatus, $terminalStatuses, true);
        if ($wasTerminal !== $nowTerminal) {
            $chRows = $wh('GET', "/channels?id=eq.$channelId&select=id,active_orders");
            if (is_array($chRows) && count($chRows) > 0) {
                $currActive = (int) ($chRows[0]['active_orders'] ?? 0);
                $nextActive = $nowTerminal ? max(0, $currActive - 1) : $currActive + 1;
                $wh('PATCH', "/channels?id=eq.$channelId", ['active_orders' => $nextActive], ['Prefer: return=minimal']);
            }
        }

        $ecStatus = $statusWhToEc[$whStatus] ?? 'Menunggu Pembayaran';
        $now = gmdate('c');
        $ec('PATCH', "/orders?order_code=eq.$encCode", [
            'status' => $ecStatus,
            'sync_status' => 'Tersinkronisasi',
            'updated_at' => $now,
        ], ['Prefer: return=minimal']);

        $writeSyncLog(
            'ORDER_STATUS',
            'Status pesanan diperbarui dari Gudang',
            "Status diubah dari '$oldStatus' menjadi '$whStatus' (E-Commerce: '$ecStatus').",
            null,
            $orderCode,
            'Berhasil'
        );

        respond([
            'code' => $orderCode,
            'warehouse_status' => $whStatus,
            'ecommerce_status' => $ecStatus,
        ]);
    }

    respond(['error' => "Action '$action' dengan method '$method' tidak dikenali"], 404);
} catch (Exception $e) {
    $errCode = (int) $e->getCode();
    $httpStatus = ($errCode >= 400 && $errCode < 600) ? $errCode : 500;

    if (in_array($action, ['sync_products', 'create_order', 'update_status'], true)) {
        $writeSyncLog(
            strtoupper($action),
            'Proses sinkronisasi gagal',
            $e->getMessage(),
            isset($body['sku']) ? (string) $body['sku'] : null,
            isset($body['order_code']) ? (string) $body['order_code'] : null,
            'Gagal'
        );
    }

    respond(['error' => $e->getMessage()], $httpStatus);
}