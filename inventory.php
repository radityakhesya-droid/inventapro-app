<?php
require_once __DIR__ . '/config/auth.php';
auth_require_login();

$view         = $_GET['view'] ?? 'all';
$viewLabels   = ['all' => 'Semua Barang', 'categories' => 'Kategori', 'stock' => 'Pemantauan Stok'];
$currentLabel = $viewLabels[$view] ?? 'Semua Barang';

$pageTitle    = 'Inventaris Barang';
$activePage   = 'inventory';
$activeSub    = in_array($view, ['all', 'categories', 'stock'], true) ? $view : 'all';
$breadcrumbs  = [
    ['label' => 'Inventaris', 'url' => 'inventory.php'],
    ['label' => $currentLabel, 'url' => 'inventory.php?view=' . $activeSub],
];
$extraScripts = ['assets/js/inventory.js'];

include __DIR__ . '/components/navbar.php';
?>

<section class="page-header">
    <div>
        <h1 class="page-title">Inventaris Barang</h1>
        <p class="page-subtitle">Kelola katalog produk, pemantauan stok, harga, dan pemasok gudang.</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-outline" id="importInventoryBtn">
            <i data-lucide="upload"></i> Import
        </button>
        <button type="button" class="btn btn-outline" id="exportInventoryBtn">
            <i data-lucide="download"></i> Export
        </button>
        <button type="button" class="btn btn-primary" data-open-add-product>
            <i data-lucide="plus"></i> Tambah Barang
        </button>
    </div>
</section>

<!-- Tab Navigasi Inventaris -->
<div class="tabs-bar mb-20">
    <a href="inventory.php?view=all" class="tab-btn <?= $activeSub === 'all' ? 'active' : '' ?>">
        <i data-lucide="package"></i> Semua Barang
    </a>
    <a href="inventory.php?view=categories" class="tab-btn <?= $activeSub === 'categories' ? 'active' : '' ?>">
        <i data-lucide="tags"></i> Kategori
    </a>
    <a href="inventory.php?view=stock" class="tab-btn <?= $activeSub === 'stock' ? 'active' : '' ?>">
        <i data-lucide="layers"></i> Pemantauan Stok
    </a>
</div>

<?php if ($activeSub === 'categories'): ?>
<section class="category-cards-grid mb-24" id="categorySummaryGrid">
    <!-- Diisi dinamis oleh inventory.js -->
</section>
<?php endif; ?>

<section class="card" data-skeleton-ready>
    <!-- Filter Toolbar -->
    <div class="table-toolbar">
        <div class="toolbar-search">
            <i data-lucide="search"></i>
            <input type="search" id="invSearchInput" placeholder="Cari nama barang atau SKU...">
        </div>
        <div class="toolbar-filters">
            <select id="invCategoryFilter" aria-label="Filter Kategori">
                <option value="">Semua Kategori</option>
                <option value="Jaket & Outerwear">Jaket &amp; Outerwear</option>
                <option value="Atasan">Atasan</option>
                <option value="Sepatu">Sepatu</option>
                <option value="Celana">Celana</option>
                <option value="Aksesoris">Aksesoris</option>
            </select>

            <select id="invStatusFilter" aria-label="Filter Status Stok">
                <option value="">Semua Status</option>
                <option value="Tersedia" <?= $activeSub === 'stock' ? '' : '' ?>>Tersedia</option>
                <option value="Stok Menipis" <?= $activeSub === 'stock' ? 'selected' : '' ?>>Stok Menipis</option>
                <option value="Stok Habis">Stok Habis</option>
            </select>

            <select id="invSupplierFilter" aria-label="Filter Supplier">
                <option value="">Semua Supplier</option>
                <option value="PT Tekstil Nusantara">PT Tekstil Nusantara</option>
                <option value="CV Garment Jaya">CV Garment Jaya</option>
                <option value="PT Footwear Mandiri">PT Footwear Mandiri</option>
                <option value="UD Denim Sejahtera">UD Denim Sejahtera</option>
            </select>

            <button type="button" class="btn btn-outline btn-sm" id="resetInvFilterBtn">
                <i data-lucide="rotate-ccw"></i> Reset
            </button>
        </div>
    </div>

    <!-- Bulk Action Bar -->
    <div class="bulk-bar hidden" id="invBulkBar">
        <span><strong id="invSelectedCount">0</strong> barang dipilih</span>
        <div class="btn-group">
            <button type="button" class="btn btn-danger-soft btn-sm" id="bulkDeleteBtn">
                <i data-lucide="trash-2"></i> Hapus Terpilih
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table sortable-table" id="inventoryTable">
            <thead>
                <tr>
                    <th class="col-check">
                        <input type="checkbox" id="selectAllInv" aria-label="Pilih Semua">
                    </th>
                    <th>Gambar</th>
                    <th class="sortable" data-sort="name">Nama Barang <i data-lucide="arrow-up-down" class="sort-icon"></i></th>
                    <th class="sortable" data-sort="sku">SKU <i data-lucide="arrow-up-down" class="sort-icon"></i></th>
                    <th class="sortable" data-sort="category">Kategori <i data-lucide="arrow-up-down" class="sort-icon"></i></th>
                    <th class="sortable" data-sort="sellPrice">Harga <i data-lucide="arrow-up-down" class="sort-icon"></i></th>
                    <th class="sortable" data-sort="stock">Stok <i data-lucide="arrow-up-down" class="sort-icon"></i></th>
                    <th>Supplier</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody id="inventoryTableBody">
                <!-- Diisi oleh inventory.js -->
            </tbody>
        </table>
    </div>

    <div class="table-footer">
        <div class="pagination-info" id="invPaginationInfo">Menampilkan 0 dari 0 barang</div>
        <div class="pagination-controls" id="invPaginationControls"></div>
    </div>
</section>

<?php include __DIR__ . '/components/footer.php'; ?>