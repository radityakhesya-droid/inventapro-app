<!-- Modal Tambah / Ubah Barang -->
<div class="modal-backdrop" id="productFormModal" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="dialog" aria-modal="true" aria-labelledby="productFormTitle">
        <div class="modal-header">
            <div>
                <h3 id="productFormTitle">Tambah Barang Baru</h3>
                <p class="modal-subtitle">Lengkapi informasi produk untuk disimpan ke daftar inventaris.</p>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-modal="productFormModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <form id="productForm" class="modal-body">
            <input type="hidden" id="prodId" name="id">
            <div class="form-grid">
                <div class="form-group">
                    <label for="prodName">Nama Barang <span class="req">*</span></label>
                    <input type="text" id="prodName" name="name" placeholder="Contoh: Hoodie Premium Fleece" required>
                </div>
                <div class="form-group">
                    <label for="prodSku">SKU <span class="req">*</span></label>
                    <input type="text" id="prodSku" name="sku" placeholder="Contoh: HD-PRM-001" required>
                </div>
                <div class="form-group">
                    <label for="prodCategory">Kategori <span class="req">*</span></label>
                    <select id="prodCategory" name="category" required>
                        <option value="">Pilih Kategori</option>
                        <option value="Jaket &amp; Outerwear">Jaket &amp; Outerwear</option>
                        <option value="Atasan">Atasan</option>
                        <option value="Sepatu">Sepatu</option>
                        <option value="Celana">Celana</option>
                        <option value="Aksesoris">Aksesoris</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="prodSupplier">Supplier <span class="req">*</span></label>
                    <select id="prodSupplier" name="supplier" required>
                        <option value="">Pilih Supplier</option>
                        <option value="PT Tekstil Nusantara">PT Tekstil Nusantara</option>
                        <option value="CV Garment Jaya">CV Garment Jaya</option>
                        <option value="PT Footwear Mandiri">PT Footwear Mandiri</option>
                        <option value="UD Denim Sejahtera">UD Denim Sejahtera</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="prodBuyPrice">Harga Beli (Rp) <span class="req">*</span></label>
                    <input type="number" id="prodBuyPrice" name="buyPrice" min="0" step="1000" placeholder="185000" required>
                </div>
                <div class="form-group">
                    <label for="prodSellPrice">Harga Jual (Rp) <span class="req">*</span></label>
                    <input type="number" id="prodSellPrice" name="sellPrice" min="0" step="1000" placeholder="325000" required>
                </div>
                <div class="form-group">
                    <label for="prodStock">Stok Saat Ini <span class="req">*</span></label>
                    <input type="number" id="prodStock" name="stock" min="0" placeholder="50" required>
                </div>
                <div class="form-group">
                    <label for="prodMinStock">Minimum Stok <span class="req">*</span></label>
                    <input type="number" id="prodMinStock" name="minStock" min="1" value="15" required>
                </div>
                <div class="form-group full-width">
                    <label for="prodDescription">Deskripsi Produk</label>
                    <textarea id="prodDescription" name="description" rows="3" placeholder="Tuliskan spesifikasi bahan, ukuran, atau catatan gudang..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="productFormModal">Batal</button>
                <button type="submit" class="btn btn-primary" id="saveProductBtn">
                    <i data-lucide="save"></i> Simpan Barang
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detail Barang -->
<div class="modal-backdrop" id="productDetailModal" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="dialog" aria-modal="true" aria-labelledby="detailProductName">
        <div class="modal-header">
            <div>
                <h3 id="detailProductName">Detail Barang</h3>
                <p class="modal-subtitle" id="detailProductSku">SKU: -</p>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-modal="productDetailModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="modal-body" id="productDetailBody">
            <!-- Diisi dinamis oleh inventory.js -->
        </div>
        <div class="modal-footer space-between">
            <button type="button" class="btn btn-danger-soft" id="detailDeleteBtn">
                <i data-lucide="trash-2"></i> Hapus Barang
            </button>
            <div class="btn-group">
                <button type="button" class="btn btn-secondary" id="detailRestockBtn">
                    <i data-lucide="plus-circle"></i> Tambah Stok
                </button>
                <button type="button" class="btn btn-primary" id="detailEditBtn">
                    <i data-lucide="pencil"></i> Ubah Barang
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Stok Cepat -->
<div class="modal-backdrop" id="restockModal" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="dialog" aria-modal="true" aria-labelledby="restockModalTitle">
        <div class="modal-header">
            <h3 id="restockModalTitle">Tambah Stok Barang</h3>
            <button type="button" class="icon-btn modal-close" data-close-modal="restockModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <form id="restockForm" class="modal-body">
            <input type="hidden" id="restockProdId">
            <p class="text-muted mb-16" id="restockProdLabel">Produk: -</p>
            <div class="form-group mb-12">
                <label for="restockQty">Jumlah Tambahan Stok <span class="req">*</span></label>
                <input type="number" id="restockQty" min="1" value="20" required>
            </div>
            <div class="form-group mb-16">
                <label for="restockNote">Catatan Mutasi</label>
                <input type="text" id="restockNote" placeholder="Contoh: Penerimaan PO-2026-021">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="restockModal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Stok</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Bantuan -->
<div class="modal-backdrop" id="helpModal" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="dialog" aria-modal="true" aria-labelledby="helpModalTitle">
        <div class="modal-header">
            <h3 id="helpModalTitle">Panduan Singkat InventaPro</h3>
            <button type="button" class="icon-btn modal-close" data-close-modal="helpModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="modal-body">
            <ul class="help-list">
                <li><strong>Pintasan Cari:</strong> Tekan <code>Ctrl + K</code> untuk langsung mengetik di kolom pencarian.</li>
                <li><strong>Penyimpanan:</strong> Data tersimpan di Supabase (PostgreSQL) dan disinkronkan melalui server.</li>
                <li><strong>Reset Data Demo:</strong> Gunakan tombol <em>Reset Data Demo</em> di halaman Pengaturan untuk mengembalikan data awal.</li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" data-close-modal="helpModal">Mengerti</button>
        </div>
    </div>
</div>

<!-- Modal Buat Purchase Order -->
<div class="modal-backdrop" id="poModal" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="dialog" aria-modal="true" aria-labelledby="poModalTitle">
        <div class="modal-header">
            <div>
                <h3 id="poModalTitle">Buat Purchase Order</h3>
                <p class="modal-subtitle">Catat pengadaan barang dari supplier ke database.</p>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-modal="poModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <form id="poForm" class="modal-body">
            <div class="form-group mb-12">
                <label for="poSupplier">Supplier <span class="req">*</span></label>
                <select id="poSupplier" required>
                    <option value="">Pilih Supplier</option>
                    <?php foreach (($suppliers ?? []) as $sup): ?>
                    <option value="<?= htmlspecialchars($sup['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sup['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-12">
                <label for="poDate">Tanggal Order <span class="req">*</span></label>
                <input type="date" id="poDate" required>
            </div>
            <div class="form-group mb-12">
                <label for="poTotal">Total Nilai (Rp) <span class="req">*</span></label>
                <input type="number" id="poTotal" min="1" step="1000" placeholder="14500000" required>
            </div>
            <div class="form-group mb-16">
                <label for="poStatus">Status</label>
                <select id="poStatus">
                    <option value="Pending">Pending</option>
                    <option value="Dikirim">Dikirim</option>
                    <option value="Selesai">Selesai</option>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="poModal">Batal</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Simpan PO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Buat Pesanan Baru -->
<div class="modal-backdrop" id="soModal" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="dialog" aria-modal="true" aria-labelledby="soModalTitle">
        <div class="modal-header">
            <div>
                <h3 id="soModalTitle">Buat Pesanan Baru</h3>
                <p class="modal-subtitle">Catat pesanan masuk dari channel penjualan.</p>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-modal="soModal" aria-label="Tutup">
                <i data-lucide="x"></i>
            </button>
        </div>
        <form id="soForm" class="modal-body">
            <div class="form-group mb-12">
                <label for="soChannel">Channel Penjualan <span class="req">*</span></label>
                <select id="soChannel" required>
                    <option value="">Pilih Channel</option>
                    <?php foreach (($channels ?? []) as $ch): ?>
                    <option value="<?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ch['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-12">
                <label for="soCustomer">Pelanggan <span class="req">*</span></label>
                <input type="text" id="soCustomer" placeholder="Contoh: Budi Santoso" required>
            </div>
            <div class="form-group mb-12">
                <label for="soDate">Tanggal Pesanan <span class="req">*</span></label>
                <input type="date" id="soDate" required>
            </div>
            <div class="form-group mb-12">
                <label for="soTotal">Total Nilai (Rp) <span class="req">*</span></label>
                <input type="number" id="soTotal" min="1" step="1000" placeholder="325000" required>
            </div>
            <div class="form-group mb-16">
                <label for="soStatus">Status</label>
                <select id="soStatus">
                    <option value="Pending">Pending</option>
                    <option value="Diproses">Diproses</option>
                    <option value="Dikemas">Dikemas</option>
                    <option value="Dikirim">Dikirim</option>
                    <option value="Selesai">Selesai</option>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="soModal">Batal</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Simpan Pesanan</button>
            </div>
        </form>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer" aria-live="polite"></div>