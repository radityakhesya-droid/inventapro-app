/**
 * InventaPro — Supabase API client (browser side)
 * assets/js/api.js
 * ============================================================================
 * Talks to the server-side bridge at /api/index.php via fetch(). It NEVER
 * holds or sends Supabase credentials — SUPABASE_DB_URL / API keys live only
 * in .env on the server. The client only ever sees the JSON payloads.
 *
 * Every method returns a Promise that resolves to the parsed JSON, or rejects
 * with an Error when the request fails (network / non-2xx / bad payload).
 * ============================================================================
 */
window.InventaAPI = (function () {
    const BASE = 'api/index.php';

    async function request(resource, action, { method = 'GET', body = null, params = {} } = {}) {
        const url = new URL(BASE, window.location.origin);
        url.searchParams.set('resource', resource);
        if (action) url.searchParams.set('action', action);
        Object.entries(params).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) url.searchParams.set(k, v);
        });

        const opts = { method, headers: { 'Accept': 'application/json' } };
        if (body !== null && body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }

        let res;
        try {
            res = await fetch(url.toString(), opts);
        } catch (err) {
            throw new Error('network:' + err.message);
        }

        let data = null;
        try { data = await res.json(); } catch (_) { /* non-JSON body */ }

        if (!res.ok || (data && data.ok === false)) {
            const msg = (data && data.error) || ('HTTP ' + res.status);
            throw new Error(msg);
        }
        return data;
    }

    return {
        products: {
            list:     (params) => request('products', 'list', { params }),
            get:      (id)      => request('products', 'get', { params: { id } }),
            create:   (payload) => request('products', 'create', { method: 'POST', body: payload }),
            update:   (payload) => request('products', 'update', { method: 'POST', body: payload }),
            delete:   (id)      => request('products', 'delete', { method: 'POST', body: { id } }),
            bulkDelete: (ids)   => request('products', 'bulk-delete', { method: 'POST', body: { ids } }),
            restock:  (id, qty, note) => request('products', 'restock', { method: 'POST', body: { id, qty, note } }),
            categories: ()      => request('products', 'categories'),
        },
        dashboard: () => request('dashboard'),
        orders: {
            sales:     () => request('orders', null, { params: { kind: 'sales' } }),
            purchases: () => request('orders', null, { params: { kind: 'purchases' } }),
            customers: () => request('orders', null, { params: { kind: 'customers' } }),
            suppliers: () => request('orders', null, { params: { kind: 'suppliers' } }),
            channels:  () => request('orders', null, { params: { kind: 'channels' } }),
            documents: () => request('orders', null, { params: { kind: 'documents' } }),
        },
        purchaseOrders: {
            create: (payload) => request('purchase-orders', 'create', { method: 'POST', body: payload }),
        },
        salesOrders: {
            create: (payload) => request('sales-orders', 'create', { method: 'POST', body: payload }),
        },
        settings: {
            get:    () => request('settings'),
            update: (payload) => request('settings', null, { method: 'POST', body: payload }),
        },
        notifications: {
            list:     () => request('notifications'),
            markRead: (id) => request('notifications', null, { params: { action: 'mark-read' }, method: 'POST', body: { id } }),
        },
        demo: {
            reset: () => request('demo', 'reset', { method: 'POST' }),
        },
    };
})();
