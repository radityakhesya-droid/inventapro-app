document.addEventListener('DOMContentLoaded', () => {
    // ------------------------------------------------------------------
    // State. `products` is populated from Supabase (via /api/index.php);
    // on any network/server failure it falls back to localStorage so the
    // UI never breaks. localStorage is kept in sync as a read cache.
    // ------------------------------------------------------------------
    let products = [];
    let syncedToSupabase = false;
    let currentPage = 1;
    const perPage = 5;
    let sortField = 'name';
    let sortDir = 'asc';
    let activeDetailId = null;

    const tableBody = document.getElementById('inventoryTableBody');
    const searchInput = document.getElementById('invSearchInput');
    const categoryFilter = document.getElementById('invCategoryFilter');
    const statusFilter = document.getElementById('invStatusFilter');
    const supplierFilter = document.getElementById('invSupplierFilter');
    const selectAllCb = document.getElementById('selectAllInv');
    const bulkBar = document.getElementById('invBulkBar');
    const selectedCountEl = document.getElementById('invSelectedCount');

    // Prefill search if redirected from global search
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('q') && searchInput) {
        searchInput.value = urlParams.get('q');
    }

    // ------------------------------------------------------------------
    // Data loading (Supabase-first, localStorage fallback)
    // ------------------------------------------------------------------
    async function loadProducts() {
        if (window.InventaAPI) {
            try {
                const res = await window.InventaAPI.products.list({
                    q: '', category: '', status: '', supplier: '',
                    sort: sortField, dir: sortDir, page: 1, per_page: 1000
                });
                if (res && res.ok && Array.isArray(res.data)) {
                    products = res.data;
                    syncedToSupabase = true;
                    InventaApp.saveProducts(products); // warm the local cache
                    return;
                }
            } catch (err) {
                console.warn('[inventory] Supabase unavailable, using localStorage fallback:', err.message);
            }
        }
        products = InventaApp.getProducts();
        syncedToSupabase = false;
    }

    function statusBadge(status) {
        if (status === 'Tersedia') return '<span class="badge badge-success">Tersedia</span>';
        if (status === 'Stok Menipis') return '<span class="badge badge-warning">Stok Menipis</span>';
        return '<span class="badge badge-danger">Stok Habis</span>';
    }

    function getFilteredProducts() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cat = categoryFilter?.value || '';
        const st = statusFilter?.value || '';
        const sup = supplierFilter?.value || '';

        return products
            .filter(p => {
                const currentStatus = InventaApp.getStatus(p.stock, p.minStock);
                const matchQ = !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q);
                const matchCat = !cat || p.category === cat;
                const matchSt = !st || currentStatus === st;
                const matchSup = !sup || p.supplier === sup;
                return matchQ && matchCat && matchSt && matchSup;
            })
            .sort((a, b) => {
                const valA = a[sortField];
                const valB = b[sortField];
                if (typeof valA === 'number' && typeof valB === 'number') {
                    return sortDir === 'asc' ? valA - valB : valB - valA;
                }
                return sortDir === 'asc'
                    ? String(valA).localeCompare(String(valB))
                    : String(valB).localeCompare(String(valA));
            });
    }

    function renderCategorySummary() {
        const grid = document.getElementById('categorySummaryGrid');
        if (!grid) return;
        const map = {};
        products.forEach(p => {
            if (!map[p.category]) map[p.category] = { count: 0, stock: 0 };
            map[p.category].count += 1;
            map[p.category].stock += Number(p.stock);
        });
        grid.innerHTML = Object.entries(map).map(([cat, info]) => `
            <article class="card card-hover">
                <div class="channel-card-head">
                    <span class="stat-icon accent-blue"><i data-lucide="tag"></i></span>
                    <span class="badge badge-cream">${info.count} SKU</span>
                </div>
                <h3>${cat}</h3>
                <p class="text-muted">Total stok tercatat: <strong>${info.stock} pcs</strong></p>
            </article>
        `).join('');
        if (window.lucide) lucide.createIcons({ nodes: [grid] });
    }

    function updateBulkBar() {
        const checked = document.querySelectorAll('.inv-row-check:checked');
        if (!bulkBar) return;
        if (checked.length > 0) {
            bulkBar.classList.remove('hidden');
            selectedCountEl.textContent = checked.length;
        } else {
            bulkBar.classList.add('hidden');
        }
    }

    function renderTable() {
        if (!tableBody) return;
        renderCategorySummary();

        const filtered = getFilteredProducts();
        const total = filtered.length;
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        if (currentPage > totalPages) currentPage = totalPages;

        const start = (currentPage - 1) * perPage;
        const pageItems = filtered.slice(start, start + perPage);

        if (pageItems.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="10" class="text-center text-muted" style="padding:36px;">
                        Tidak ada barang yang cocok dengan kriteria pencarian atau filter.
                    </td>
                </tr>
            `;
        } else {
            tableBody.innerHTML = pageItems.map(p => {
                const st = InventaApp.getStatus(p.stock, p.minStock);
                return `
                    <tr>
                        <td class="col-check">
                            <input type="checkbox" class="inv-row-check" value="${p.id}" aria-label="Pilih ${p.name}">
                        </td>
                        <td>
                            <div class="inv-thumb" style="background:${p.color || '#202734'}">${InventaApp.getInitials(p.name)}</div>
                        </td>
                        <td><strong>${p.name}</strong></td>
                        <td><span class="code-text">${p.sku}</span></td>
                        <td>${p.category}</td>
                        <td><strong>${InventaApp.formatRupiah(p.sellPrice)}</strong></td>
                        <td><strong>${p.stock}</strong> <small class="text-muted">pcs</small></td>
                        <td>${p.supplier}</td>
                        <td>${statusBadge(st)}</td>
                        <td class="text-right">
                            <div class="action-btns">
                                <button type="button" class="icon-action" title="Detail" data-detail-id="${p.id}">
                                    <i data-lucide="eye"></i>
                                </button>
                                <button type="button" class="icon-action" title="Ubah" data-edit-id="${p.id}">
                                    <i data-lucide="pencil"></i>
                                </button>
                                <button type="button" class="icon-action danger" title="Hapus" data-delete-id="${p.id}">
                                    <i data-lucide="trash-2"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        if (window.lucide) lucide.createIcons({ nodes: [tableBody] });
        if (selectAllCb) selectAllCb.checked = false;
        updateBulkBar();

        // Pagination UI
        const infoEl = document.getElementById('invPaginationInfo');
        const ctrlEl = document.getElementById('invPaginationControls');
        const end = Math.min(start + perPage, total);
        if (infoEl) infoEl.textContent = total ? `Menampilkan ${start + 1}–${end} dari ${total} barang` : 'Menampilkan 0 barang';

        if (ctrlEl) {
            let html = `<button type="button" class="page-btn" ${currentPage === 1 ? 'disabled' : ''} data-page="${currentPage - 1}">Sebelumnya</button>`;
            for (let i = 1; i <= totalPages; i++) {
                html += `<button type="button" class="page-btn ${i === currentPage ? 'active' : ''}" data-page="${i}">${i}</button>`;
            }
            html += `<button type="button" class="page-btn" ${currentPage === totalPages ? 'disabled' : ''} data-page="${currentPage + 1}">Berikutnya</button>`;
            ctrlEl.innerHTML = html;

            ctrlEl.querySelectorAll('.page-btn[data-page]').forEach(btn => {
                btn.addEventListener('click', () => {
                    currentPage = Number(btn.dataset.page);
                    renderTable();
                });
            });
        }
    }

    // ------------------------------------------------------------------
    // Persistence helpers (Supabase-first, localStorage fallback)
    // ------------------------------------------------------------------
    function persistLocal() {
        InventaApp.saveProducts(products);
    }

    // Open Add Modal (berfungsi di Dasbor & Inventaris)
    document.querySelectorAll('[data-open-add-product]').forEach(btn => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('productForm');
            form?.reset();
            document.getElementById('prodId').value = '';
            document.getElementById('productFormTitle').textContent = 'Tambah Barang Baru';
            InventaApp.openModal('productFormModal');
        });
    });

    function openEditModal(id) {
        const prod = products.find(p => p.id === id);
        if (!prod) return;
        document.getElementById('productFormTitle').textContent = 'Ubah Data Barang';
        document.getElementById('prodId').value = prod.id;
        document.getElementById('prodName').value = prod.name;
        document.getElementById('prodSku').value = prod.sku;
        document.getElementById('prodCategory').value = prod.category;
        document.getElementById('prodSupplier').value = prod.supplier;
        document.getElementById('prodBuyPrice').value = prod.buyPrice;
        document.getElementById('prodSellPrice').value = prod.sellPrice;
        document.getElementById('prodStock').value = prod.stock;
        document.getElementById('prodMinStock').value = prod.minStock;
        document.getElementById('prodDescription').value = prod.description || '';
        InventaApp.openModal('productFormModal');
    }

    async function openDetailModal(id) {
        let prod = products.find(p => p.id === id);
        if (!prod) return;
        activeDetailId = id;

        // Fetch fresh detail (with stock history) from Supabase when available.
        if (syncedToSupabase && window.InventaAPI) {
            try {
                const res = await window.InventaAPI.products.get(id);
                if (res && res.ok && res.data) prod = res.data;
            } catch (err) {
                console.warn('[inventory] detail fetch failed, using cached row:', err.message);
            }
        }

        const st = InventaApp.getStatus(prod.stock, prod.minStock);

        document.getElementById('detailProductName').textContent = prod.name;
        document.getElementById('detailProductSku').textContent = `SKU: ${prod.sku} • ${prod.category}`;

        const historyItems = (prod.history || []).map(h => `
            <li>
                <span>${h.note} <small class="text-muted">(${h.date})</small></span>
                <strong>${h.delta}</strong>
            </li>
        `).join('') || '<li class="text-muted">Belum ada riwayat mutasi stok.</li>';

        document.getElementById('productDetailBody').innerHTML = `
            <div class="detail-grid">
                <div class="detail-image-box" style="background:${prod.color || '#202734'}">
                    ${InventaApp.getInitials(prod.name)}
                </div>
                <div class="detail-specs">
                    <div class="spec-item"><span>Status</span>${statusBadge(st)}</div>
                    <div class="spec-item"><span>Supplier</span><strong>${prod.supplier}</strong></div>
                    <div class="spec-item"><span>Harga Beli</span><strong>${InventaApp.formatRupiah(prod.buyPrice)}</strong></div>
                    <div class="spec-item"><span>Harga Jual</span><strong>${InventaApp.formatRupiah(prod.sellPrice)}</strong></div>
                    <div class="spec-item"><span>Stok Saat Ini</span><strong>${prod.stock} pcs</strong></div>
                    <div class="spec-item"><span>Minimum Stok</span><strong>${prod.minStock} pcs</strong></div>
                </div>
            </div>
            <div class="mb-16">
                <strong style="display:block;margin-bottom:4px;">Deskripsi</strong>
                <p class="text-muted">${prod.description || 'Tidak ada deskripsi tambahan.'}</p>
            </div>
            <div>
                <strong>Riwayat Stok Terakhir</strong>
                <ul class="history-list">${historyItems}</ul>
            </div>
        `;
        InventaApp.openModal('productDetailModal');
    }

    async function deleteProduct(id) {
        const prod = products.find(p => p.id === id);
        if (!prod) return;
        if (!confirm(`Hapus "${prod.name}" dari inventaris?`)) return;

        if (syncedToSupabase && window.InventaAPI) {
            try {
                await window.InventaAPI.products.delete(id);
            } catch (err) {
                InventaApp.showToast('Gagal menghapus di server: ' + err.message, 'error');
                return;
            }
        }
        products = products.filter(p => p.id !== id);
        persistLocal();
        InventaApp.closeModal('productDetailModal');
        renderTable();
        InventaApp.showToast(`"${prod.name}" berhasil dihapus.`, 'warning');
    }

    // Save Add / Edit Form
    document.getElementById('productForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('prodId').value;
        const payload = {
            name: document.getElementById('prodName').value.trim(),
            sku: document.getElementById('prodSku').value.trim().toUpperCase(),
            category: document.getElementById('prodCategory').value,
            supplier: document.getElementById('prodSupplier').value,
            buyPrice: Number(document.getElementById('prodBuyPrice').value),
            sellPrice: Number(document.getElementById('prodSellPrice').value),
            stock: Number(document.getElementById('prodStock').value),
            minStock: Number(document.getElementById('prodMinStock').value),
            description: document.getElementById('prodDescription').value.trim()
        };

        if (id) {
            // Update (Supabase-first)
            if (syncedToSupabase && window.InventaAPI) {
                try {
                    await window.InventaAPI.products.update({ id, ...payload });
                    products = products.map(p => p.id === id ? { ...p, ...payload } : p);
                } catch (err) {
                    InventaApp.showToast('Gagal menyimpan ke server: ' + err.message, 'error');
                    return;
                }
            } else {
                products = products.map(p => p.id === id ? { ...p, ...payload } : p);
            }
            InventaApp.showToast(`Data "${payload.name}" berhasil diperbarui.`, 'success');
        } else {
            // Create
            if (syncedToSupabase && window.InventaAPI) {
                try {
                    const res = await window.InventaAPI.products.create(payload);
                    // Reload canonical state from server.
                    await loadProducts();
                    if (res && res.data && res.data.id) {
                        currentPage = 1;
                    }
                    InventaApp.showToast(`"${payload.name}" ditambahkan ke inventaris.`, 'success');
                } catch (err) {
                    InventaApp.showToast('Gagal menambah ke server: ' + err.message, 'error');
                    return;
                }
            } else {
                const palette = ['#202734', '#36415A', '#3B82F6', '#8B5CF6', '#0F766E'];
                const newProd = {
                    id: 'PRD-' + String(Date.now()).slice(-4),
                    color: palette[products.length % palette.length],
                    history: [{ date: 'Hari ini', note: 'Stok awal barang baru', delta: `+${payload.stock} pcs` }],
                    ...payload
                };
                products.unshift(newProd);
                InventaApp.showToast(`"${payload.name}" ditambahkan ke inventaris.`, 'success');
            }
        }

        persistLocal();
        InventaApp.closeModal('productFormModal');
        renderTable();
    });

    // Detail Modal Action Buttons
    document.getElementById('detailEditBtn')?.addEventListener('click', () => {
        InventaApp.closeModal('productDetailModal');
        if (activeDetailId) openEditModal(activeDetailId);
    });

    document.getElementById('detailDeleteBtn')?.addEventListener('click', () => {
        if (activeDetailId) deleteProduct(activeDetailId);
    });

    document.getElementById('detailRestockBtn')?.addEventListener('click', () => {
        const prod = products.find(p => p.id === activeDetailId);
        if (!prod) return;
        InventaApp.closeModal('productDetailModal');
        document.getElementById('restockProdId').value = prod.id;
        document.getElementById('restockProdLabel').textContent = `Produk: ${prod.name} (Stok saat ini: ${prod.stock} pcs)`;
        document.getElementById('restockQty').value = 20;
        document.getElementById('restockNote').value = '';
        InventaApp.openModal('restockModal');
    });

    document.getElementById('restockForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('restockProdId').value;
        const qty = Number(document.getElementById('restockQty').value);
        const note = document.getElementById('restockNote').value.trim() || 'Penambahan stok manual';

        if (syncedToSupabase && window.InventaAPI) {
            try {
                await window.InventaAPI.products.restock(id, qty, note);
            } catch (err) {
                InventaApp.showToast('Gagal menambah stok di server: ' + err.message, 'error');
                return;
            }
        }
        products = products.map(p => {
            if (p.id !== id) return p;
            const history = [{ date: 'Hari ini', note, delta: `+${qty} pcs` }, ...(p.history || [])];
            return { ...p, stock: Number(p.stock) + qty, history };
        });

        persistLocal();
        InventaApp.closeModal('restockModal');
        renderTable();
        InventaApp.showToast(`Stok berhasil ditambahkan sebanyak +${qty} pcs.`, 'success');
    });

    // Table Row Actions Delegation
    tableBody?.addEventListener('click', (e) => {
        const detailBtn = e.target.closest('[data-detail-id]');
        const editBtn = e.target.closest('[data-edit-id]');
        const delBtn = e.target.closest('[data-delete-id]');
        if (detailBtn) openDetailModal(detailBtn.dataset.detailId);
        if (editBtn) openEditModal(editBtn.dataset.editId);
        if (delBtn) deleteProduct(delBtn.dataset.deleteId);
    });

    tableBody?.addEventListener('change', (e) => {
        if (e.target.classList.contains('inv-row-check')) updateBulkBar();
    });

    selectAllCb?.addEventListener('change', () => {
        document.querySelectorAll('.inv-row-check').forEach(cb => { cb.checked = selectAllCb.checked; });
        updateBulkBar();
    });

    document.getElementById('bulkDeleteBtn')?.addEventListener('click', async () => {
        const ids = Array.from(document.querySelectorAll('.inv-row-check:checked')).map(cb => cb.value);
        if (!ids.length || !confirm(`Hapus ${ids.length} barang terpilih?`)) return;

        if (syncedToSupabase && window.InventaAPI) {
            try {
                await window.InventaAPI.products.bulkDelete(ids);
            } catch (err) {
                InventaApp.showToast('Gagal menghapus di server: ' + err.message, 'error');
                return;
            }
        }
        products = products.filter(p => !ids.includes(p.id));
        persistLocal();
        renderTable();
        InventaApp.showToast(`${ids.length} barang berhasil dihapus.`, 'warning');
    });

    // Sort Table Columns
    document.querySelectorAll('#inventoryTable th.sortable').forEach(th => {
        th.addEventListener('click', () => {
            const field = th.dataset.sort;
            if (sortField === field) {
                sortDir = sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                sortField = field;
                sortDir = 'asc';
            }
            renderTable();
        });
    });

    // Filters & Export/Import
    [searchInput, categoryFilter, statusFilter, supplierFilter].forEach(el => {
        el?.addEventListener('input', () => { currentPage = 1; renderTable(); });
        el?.addEventListener('change', () => { currentPage = 1; renderTable(); });
    });

    document.getElementById('resetInvFilterBtn')?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (categoryFilter) categoryFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (supplierFilter) supplierFilter.value = '';
        currentPage = 1;
        renderTable();
    });

    document.getElementById('importInventoryBtn')?.addEventListener('click', () => {
        InventaApp.showToast('Fitur Import CSV siap menerima berkas template inventaris (mode demo).', 'info');
    });

    document.getElementById('exportInventoryBtn')?.addEventListener('click', () => {
        const header = ['SKU', 'Nama Barang', 'Kategori', 'Harga Jual', 'Stok', 'Supplier'];
        const rows = products.map(p => [p.sku, `"${p.name}"`, `"${p.category}"`, p.sellPrice, p.stock, `"${p.supplier}"`]);
        const csv = [header.join(','), ...rows.map(r => r.join(','))].join('\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'inventaris-inventapro.csv';
        link.click();
        InventaApp.showToast('Data inventaris berhasil diekspor ke CSV.', 'success');
    });

    // Boot: load data then render.
    (async () => {
        await loadProducts();
        renderTable();
    })();
});
