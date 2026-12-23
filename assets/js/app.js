window.InventaApp = (function () {
    const STORAGE_KEY = 'inventapro_products_v1';

    const DEFAULT_PRODUCTS = [
        {
            id: 'PRD-001',
            name: 'Hoodie Premium Fleece',
            sku: 'HD-PRM-001',
            category: 'Jaket & Outerwear',
            buyPrice: 195000,
            sellPrice: 325000,
            stock: 142,
            minStock: 20,
            supplier: 'PT Tekstil Nusantara',
            color: '#202734',
            description: 'Hoodie katun fleece 330gsm potongan relaxed fit, lembut dan tahan lama.',
            history: [
                { date: '18 Nov 2026', note: 'Penerimaan PO-2026-020', delta: '+60 pcs' },
                { date: '15 Nov 2026', note: 'Penjualan Marketplace', delta: '-18 pcs' }
            ]
        },
        {
            id: 'PRD-002',
            name: 'Jaket Casual Bomber',
            sku: 'JK-CSL-014',
            category: 'Jaket & Outerwear',
            buyPrice: 240000,
            sellPrice: 410000,
            stock: 86,
            minStock: 15,
            supplier: 'CV Garment Jaya',
            color: '#36415A',
            description: 'Jaket kasual tahan angin dengan lapisan dalam breathable untuk penggunaan harian.',
            history: [
                { date: '17 Nov 2026', note: 'Penerimaan PO-2026-022', delta: '+40 pcs' },
                { date: '14 Nov 2026', note: 'Direct Sales B2B', delta: '-12 pcs' }
            ]
        },
        {
            id: 'PRD-003',
            name: 'T-Shirt Oversize Heavyweight',
            sku: 'TS-OVR-022',
            category: 'Atasan',
            buyPrice: 78000,
            sellPrice: 149000,
            stock: 215,
            minStock: 30,
            supplier: 'PT Tekstil Nusantara',
            color: '#3B82F6',
            description: 'Kaos combed 20s 240gsm dengan jahitan rantai rapi dan kerah rib tebal.',
            history: [
                { date: '16 Nov 2026', note: 'Restock Gudang Utama', delta: '+100 pcs' }
            ]
        },
        {
            id: 'PRD-004',
            name: 'Sneakers Classic Low',
            sku: 'SN-CLS-008',
            category: 'Sepatu',
            buyPrice: 340000,
            sellPrice: 580000,
            stock: 6,
            minStock: 15,
            supplier: 'PT Footwear Mandiri',
            color: '#8B5CF6',
            description: 'Sepatu sneakers kanvas premium dengan sol karet vulkanisir anti selip.',
            history: [
                { date: '18 Nov 2026', note: 'Order Website #ORD-2407', delta: '-4 pcs' }
            ]
        },
        {
            id: 'PRD-005',
            name: 'Celana Chino Slim Fit',
            sku: 'CL-CHN-005',
            category: 'Celana',
            buyPrice: 145000,
            sellPrice: 265000,
            stock: 9,
            minStock: 15,
            supplier: 'UD Denim Sejahtera',
            color: '#0F766E',
            description: 'Chino twill stretch nyaman untuk aktivitas kantor maupun santai.',
            history: [
                { date: '15 Nov 2026', note: 'Penjualan Direct Sales', delta: '-11 pcs' }
            ]
        },
        {
            id: 'PRD-006',
            name: 'Tas Ransel Kanvas Urban',
            sku: 'AK-TSK-019',
            category: 'Aksesoris',
            buyPrice: 165000,
            sellPrice: 299000,
            stock: 0,
            minStock: 10,
            supplier: 'CV Garment Jaya',
            color: '#B45309',
            description: 'Ransel laptop 15 inci berbahan kanvas water-repellent dengan kompartemen organizer.',
            history: [
                { date: '16 Nov 2026', note: 'Penjualan Grosir', delta: '-10 pcs' }
            ]
        },
        {
            id: 'PRD-007',
            name: 'Kemeja Flanel Kotak',
            sku: 'AT-FLN-031',
            category: 'Atasan',
            buyPrice: 115000,
            sellPrice: 215000,
            stock: 64,
            minStock: 15,
            supplier: 'PT Tekstil Nusantara',
            color: '#475569',
            description: 'Kemeja flanel katun lembut cocok dipakai sebagai outer maupun kemeja utama.',
            history: [
                { date: '12 Nov 2026', note: 'Stock Opname Awal', delta: '+64 pcs' }
            ]
        },
        {
            id: 'PRD-008',
            name: 'Topi Baseball Minimalist',
            sku: 'AK-TPB-011',
            category: 'Aksesoris',
            buyPrice: 42000,
            sellPrice: 89000,
            stock: 11,
            minStock: 15,
            supplier: 'CV Garment Jaya',
            color: '#1E293B',
            description: 'Topi katun twill dengan gesper logam adjustable dan bordir minimalis.',
            history: [
                { date: '14 Nov 2026', note: 'Penjualan Marketplace', delta: '-9 pcs' }
            ]
        }
    ];

    function getProducts() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (!raw) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(DEFAULT_PRODUCTS));
                return [...DEFAULT_PRODUCTS];
            }
            return JSON.parse(raw);
        } catch (err) {
            return [...DEFAULT_PRODUCTS];
        }
    }

    function saveProducts(list) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(list));
    }

    function resetProducts() {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(DEFAULT_PRODUCTS));
        return [...DEFAULT_PRODUCTS];
    }

    function getStatus(stock, minStock) {
        if (Number(stock) <= 0) return 'Stok Habis';
        if (Number(stock) <= Number(minStock)) return 'Stok Menipis';
        return 'Tersedia';
    }

    function formatRupiah(num) {
        return 'Rp' + Number(num || 0).toLocaleString('id-ID');
    }

    function getInitials(name) {
        return String(name || 'PR')
            .split(' ')
            .slice(0, 2)
            .map(w => w[0] || '')
            .join('')
            .toUpperCase();
    }

    function showToast(message, type = 'info') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const iconMap = {
            success: 'check-circle-2',
            warning: 'alert-triangle',
            error: 'x-circle',
            info: 'info'
        };

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `<i data-lucide="${iconMap[type] || 'info'}"></i><span>${message}</span>`;
        container.appendChild(toast);

        if (window.lucide) lucide.createIcons({ nodes: [toast] });

        setTimeout(() => {
            toast.classList.add('hiding');
            setTimeout(() => toast.remove(), 260);
        }, 3200);
    }

    function openModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    return {
        getProducts,
        saveProducts,
        resetProducts,
        getStatus,
        formatRupiah,
        getInitials,
        showToast,
        openModal,
        closeModal
    };
})();