document.addEventListener('DOMContentLoaded', () => {
    if (window.lucide) lucide.createIcons();

    // Brief subtle skeleton loading effect
    document.body.classList.add('is-loading');
    setTimeout(() => {
        document.body.classList.remove('is-loading');
    }, 240);

    const appWrapper = document.getElementById('appWrapper');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');

    // Restore collapsed state on desktop
    if (window.innerWidth > 900 && localStorage.getItem('inventapro_sidebar_collapsed') === '1') {
        appWrapper?.classList.add('sidebar-collapsed');
    }

    function closeMobileDrawer() {
        sidebar?.classList.remove('mobile-open');
        overlay?.classList.remove('active');
    }

    toggleBtn?.addEventListener('click', () => {
        if (window.innerWidth <= 900) {
            sidebar?.classList.toggle('mobile-open');
            overlay?.classList.toggle('active');
        } else {
            const collapsed = appWrapper?.classList.toggle('sidebar-collapsed');
            localStorage.setItem('inventapro_sidebar_collapsed', collapsed ? '1' : '0');
        }
    });

    closeBtn?.addEventListener('click', closeMobileDrawer);
    overlay?.addEventListener('click', closeMobileDrawer);

    // Submenu toggle
    document.querySelectorAll('.submenu-toggle').forEach(btn => {
        btn.addEventListener('click', () => {
            if (appWrapper?.classList.contains('sidebar-collapsed') && window.innerWidth > 900) {
                appWrapper.classList.remove('sidebar-collapsed');
            }
            const parent = btn.closest('.has-submenu');
            const isOpen = parent?.classList.toggle('open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    });

    // Dropdowns (Notifikasi & Profil)
    const dropdownPairs = [
        { btn: 'notifToggleBtn', menu: 'notifDropdown' },
        { btn: 'profileToggleBtn', menu: 'profileDropdown' }
    ];

    dropdownPairs.forEach(({ btn, menu }) => {
        const trigger = document.getElementById(btn);
        const panel = document.getElementById(menu);
        trigger?.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownPairs.forEach(p => {
                if (p.menu !== menu) document.getElementById(p.menu)?.classList.remove('open');
            });
            panel?.classList.toggle('open');
        });
    });

    document.addEventListener('click', () => {
        dropdownPairs.forEach(({ menu }) => {
            document.getElementById(menu)?.classList.remove('open');
        });
    });

    document.querySelectorAll('.dropdown-menu').forEach(menu => {
        menu.addEventListener('click', e => e.stopPropagation());
    });

    // Mark notifications read
    document.getElementById('markAllReadBtn')?.addEventListener('click', () => {
        document.querySelectorAll('.notif-item.unread').forEach(el => el.classList.remove('unread'));
        document.querySelector('.notif-dot')?.remove();
        InventaApp.showToast('Semua notifikasi telah ditandai dibaca.', 'success');
    });

    // Help
    document.getElementById('helpBtn')?.addEventListener('click', () => InventaApp.openModal('helpModal'));

    // Close modals by button, backdrop, or Escape key
    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => InventaApp.closeModal(btn.dataset.closeModal));
    });

    document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) InventaApp.closeModal(backdrop.id);
        });
    });

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            document.getElementById('globalSearchInput')?.focus();
        }
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.open').forEach(m => InventaApp.closeModal(m.id));
        }
    });

    // Global search shortcut
    document.getElementById('globalSearchInput')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const q = e.target.value.trim();
            if (!q) return;
            const invSearch = document.getElementById('invSearchInput');
            if (invSearch) {
                invSearch.value = q;
                invSearch.dispatchEvent(new Event('input'));
            } else {
                window.location.href = `inventory.php?q=${encodeURIComponent(q)}`;
            }
        }
    });

    // Generic toast trigger buttons
    document.querySelectorAll('[data-toast-msg]').forEach(btn => {
        btn.addEventListener('click', () => {
            InventaApp.showToast(btn.dataset.toastMsg, btn.dataset.toastType || 'info');
        });
    });

    // Sales table filter
    const salesSearch = document.getElementById('salesSearchInput');
    const salesDate = document.getElementById('salesDateFilter');
    const salesStatus = document.getElementById('salesStatusFilter');
    function filterSalesTable() {
        const rows = document.querySelectorAll('#salesTable tbody tr');
        const q = (salesSearch?.value || '').toLowerCase();
        const d = salesDate?.value || '';
        const s = salesStatus?.value || '';
        rows.forEach(row => {
            const matchQ = !q || (row.dataset.search || '').includes(q);
            const matchD = !d || row.dataset.date === d;
            const matchS = !s || row.dataset.status === s;
            row.style.display = (matchQ && matchD && matchS) ? '' : 'none';
        });
    }
    salesSearch?.addEventListener('input', filterSalesTable);
    salesDate?.addEventListener('change', filterSalesTable);
    salesStatus?.addEventListener('change', filterSalesTable);

    // Purchase table filter
    const poSearch = document.getElementById('purchaseSearchInput');
    const poStatus = document.getElementById('purchaseStatusFilter');
    function filterPurchaseTable() {
        const rows = document.querySelectorAll('#purchaseTable tbody tr');
        const q = (poSearch?.value || '').toLowerCase();
        const s = poStatus?.value || '';
        rows.forEach(row => {
            const matchQ = !q || (row.dataset.search || '').includes(q);
            const matchS = !s || row.dataset.status === s;
            row.style.display = (matchQ && matchS) ? '' : 'none';
        });
    }
    poSearch?.addEventListener('input', filterPurchaseTable);
    poStatus?.addEventListener('change', filterPurchaseTable);

    // Settings form — persist to Supabase via the server-side bridge
    document.getElementById('settingsForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = e.target.querySelector('button[type="submit"]');
        const payload = {
            bizName:     document.getElementById('bizName')?.value ?? '',
            bizEmail:    document.getElementById('bizEmail')?.value ?? '',
            bizPhone:    document.getElementById('bizPhone')?.value ?? '',
            bizMinStock: document.getElementById('bizMinStock')?.value ?? '',
            bizAddress:  document.getElementById('bizAddress')?.value ?? '',
        };
        if (submitBtn) submitBtn.disabled = true;
        try {
            await window.InventaAPI.settings.update(payload);
            InventaApp.showToast('Pengaturan bisnis berhasil disimpan ke Supabase.', 'success');
        } catch (err) {
            InventaApp.showToast('Gagal menyimpan: ' + err.message, 'error');
        } finally {
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    // Reset demo data — re-seeds the Supabase database from supabase/seed.sql
    document.getElementById('resetDemoDataBtn')?.addEventListener('click', async () => {
        if (!window.confirm('Reset seluruh data inventaris ke kondisi demo awal? Perubahan yang belum disimpan akan hilang.')) return;
        const btn = document.getElementById('resetDemoDataBtn');
        if (btn) btn.disabled = true;
        try {
            await window.InventaAPI.demo.reset();
            InventaApp.showToast('Data demo inventaris telah dikembalikan ke kondisi awal.', 'warning');
            setTimeout(() => window.location.reload(), 700);
        } catch (err) {
            InventaApp.showToast('Gagal mereset: ' + err.message, 'error');
            if (btn) btn.disabled = false;
        }
    });
});