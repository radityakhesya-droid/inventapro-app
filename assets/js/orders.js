/**
 * InventaPro — Purchase Order & Sales Order creation
 * assets/js/orders.js
 * ============================================================================
 * Wires the "Buat Purchase Order" (purchases.php) and "Buat Pesanan"
 * (sales.php) modals to the server-side API bridge. All database writes happen
 * server-side in api/index.php; this file only sends plain form payloads.
 * ============================================================================
 */
document.addEventListener('DOMContentLoaded', () => {
    const today = () => new Date().toISOString().slice(0, 10);

    // --- Purchase Order -----------------------------------------------------
    function openPo() {
        const form = document.getElementById('poForm');
        if (!form) return;
        form.reset();
        document.getElementById('poDate').value = today();
        document.getElementById('poTotal').value = '';
        document.getElementById('poStatus').value = 'Pending';
        document.getElementById('poSupplier').value = '';
        InventaApp.openModal('poModal');
    }

    document.querySelectorAll('[data-open-po]').forEach(btn => {
        btn.addEventListener('click', openPo);
    });

    document.getElementById('poForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {
            supplier:   document.getElementById('poSupplier').value,
            order_date: document.getElementById('poDate').value,
            total:      Number(document.getElementById('poTotal').value),
            status:     document.getElementById('poStatus').value,
        };
        const submitBtn = e.target.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        try {
            await window.InventaAPI.purchaseOrders.create(payload);
            window.location.href = 'purchases.php?created=1';
        } catch (err) {
            InventaApp.showToast('Gagal membuat PO: ' + err.message, 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    // --- Sales Order --------------------------------------------------------
    function openSo(channel) {
        const form = document.getElementById('soForm');
        if (!form) return;
        form.reset();
        document.getElementById('soDate').value = today();
        document.getElementById('soTotal').value = '';
        document.getElementById('soStatus').value = 'Pending';
        document.getElementById('soCustomer').value = '';
        document.getElementById('soChannel').value = channel || '';
        InventaApp.openModal('soModal');
    }

    document.querySelectorAll('[data-open-so]').forEach(btn => {
        btn.addEventListener('click', () => openSo(''));
    });

    // Per-card "Buat Pesanan" on the Channel Penjualan tab: pre-select channel.
    document.querySelectorAll('[data-open-so-channel]').forEach(btn => {
        btn.addEventListener('click', () => openSo(btn.dataset.openSoChannel));
    });

    document.getElementById('soForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {
            customer:   document.getElementById('soCustomer').value,
            channel:    document.getElementById('soChannel').value,
            order_date: document.getElementById('soDate').value,
            total:      Number(document.getElementById('soTotal').value),
            status:     document.getElementById('soStatus').value,
        };
        const submitBtn = e.target.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        try {
            await window.InventaAPI.salesOrders.create(payload);
            window.location.href = 'sales.php?created=1';
        } catch (err) {
            InventaApp.showToast('Gagal membuat pesanan: ' + err.message, 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    // Confirm toast after a successful create (page reloads with ?created=1).
    if (new URLSearchParams(window.location.search).get('created') === '1') {
        InventaApp.showToast('Data berhasil disimpan ke Supabase.', 'success');
    }
});
