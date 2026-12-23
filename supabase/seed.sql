-- ============================================================================
-- Seed data (idempotent — safe to re-run via the demo reset endpoint).
-- ============================================================================

insert into categories (name) values
    ('Jaket & Outerwear'),
    ('Atasan'),
    ('Sepatu'),
    ('Celana'),
    ('Aksesoris')
on conflict (name) do nothing;

insert into suppliers (name, contact_name, phone, status) values
    ('PT Tekstil Nusantara', 'Hendra Gunawan', '021-8890-1122', 'Aktif'),
    ('CV Garment Jaya',      'Lestari Dewi',   '022-7741-5501', 'Aktif'),
    ('PT Footwear Mandiri',  'Rizky Pratama',  '021-5432-9980', 'Aktif'),
    ('UD Denim Sejahtera',   'Agus Salim',     '024-3310-7766', 'Aktif')
on conflict (name) do nothing;

insert into channels (name, is_connected, revenue, active_orders) values
    ('Marketplace',  true, 42300000, 105),
    ('Website',      true, 24800000,  76),
    ('Direct Sales', true, 17500000,  92)
on conflict (name) do nothing;

insert into customers (name, email, tier) values
    ('PT Maju Bersama',  'procurement@majubersama.co.id', 'VIP'),
    ('Toko Gaya Urban',  'order@gayaurban.id',            'VIP'),
    ('Rina Kartika',     'rina.kartika@mail.com',         'Reguler'),
    ('Budi Santoso',     'budi.s@mail.com',               'Reguler'),
    ('Dian Pratama',     'dian.pratama@mail.com',         'Reguler'),
    ('Siti Nurhaliza',   'siti.n@mail.com',               'Reguler'),
    ('Andi Wijaya',      'andi.wijaya@mail.com',          'Reguler'),
    ('Fajar Ramadhan',   'fajar.r@mail.com',              'Reguler')
on conflict (name) do nothing;

-- Products (category/supplier ids resolved by name)
insert into products (code, name, sku, category_id, supplier_id, buy_price, sell_price, stock, min_stock, color, description)
select v.code, v.name, v.sku, c.id, s.id, v.buy, v.sell, v.stock, v.minstock, v.color, v.dscr
from (values
    ('PRD-001','Hoodie Premium Fleece',        'HD-PRM-001', 'Jaket & Outerwear', 'PT Tekstil Nusantara', 195000, 325000, 142, 20, '#202734', 'Hoodie katun fleece 330gsm potongan relaxed fit, lembut dan tahan lama.'),
    ('PRD-002','Jaket Casual Bomber',          'JK-CSL-014', 'Jaket & Outerwear', 'CV Garment Jaya',      240000, 410000,  86, 15, '#36415A', 'Jaket kasual tahan angin dengan lapisan dalam breathable untuk penggunaan harian.'),
    ('PRD-003','T-Shirt Oversize Heavyweight', 'TS-OVR-022', 'Atasan',            'PT Tekstil Nusantara',  78000, 149000, 215, 30, '#3B82F6', 'Kaos combed 20s 240gsm dengan jahitan rantai rapi dan kerah rib tebal.'),
    ('PRD-004','Sneakers Classic Low',         'SN-CLS-008', 'Sepatu',            'PT Footwear Mandiri',  340000, 580000,   6, 15, '#8B5CF6', 'Sepatu sneakers kanvas premium dengan sol karet vulkanisir anti selip.'),
    ('PRD-005','Celana Chino Slim Fit',        'CL-CHN-005', 'Celana',            'UD Denim Sejahtera',   145000, 265000,   9, 15, '#0F766E', 'Chino twill stretch nyaman untuk aktivitas kantor maupun santai.'),
    ('PRD-006','Tas Ransel Kanvas Urban',      'AK-TSK-019', 'Aksesoris',         'CV Garment Jaya',      165000, 299000,   0, 10, '#B45309', 'Ransel laptop 15 inci berbahan kanvas water-repellent dengan kompartemen organizer.'),
    ('PRD-007','Kemeja Flanel Kotak',          'AT-FLN-031', 'Atasan',            'PT Tekstil Nusantara', 115000, 215000,  64, 15, '#475569', 'Kemeja flanel katun lembut cocok dipakai sebagai outer maupun kemeja utama.'),
    ('PRD-008','Topi Baseball Minimalist',     'AK-TPB-011', 'Aksesoris',         'CV Garment Jaya',       42000,  89000,  11, 15, '#1E293B', 'Topi katun twill dengan gesper logam adjustable dan bordir minimalis.')
) as v(code, name, sku, cat, sup, buy, sell, stock, minstock, color, dscr)
join categories c on c.name = v.cat
join suppliers  s on s.name = v.sup
on conflict (code) do nothing;

-- Stock movement history (idempotent by (product, note, date))
insert into stock_movements (product_id, delta, note, created_at)
select p.id, m.delta, m.note, m.mov_date::timestamptz
from (values
    ('PRD-001',  60, 'Penerimaan PO-2026-020',   '2026-11-18'),
    ('PRD-001', -18, 'Penjualan Marketplace',    '2026-11-15'),
    ('PRD-002',  40, 'Penerimaan PO-2026-022',   '2026-11-17'),
    ('PRD-002', -12, 'Direct Sales B2B',         '2026-11-14'),
    ('PRD-003', 100, 'Restock Gudang Utama',     '2026-11-16'),
    ('PRD-004',  -4, 'Order Website #ORD-2407',  '2026-11-18'),
    ('PRD-005', -11, 'Penjualan Direct Sales',   '2026-11-15'),
    ('PRD-006', -10, 'Penjualan Grosir',         '2026-11-16'),
    ('PRD-007',  64, 'Stock Opname Awal',        '2026-11-12'),
    ('PRD-008',  -9, 'Penjualan Marketplace',    '2026-11-14')
) as m(code, delta, note, mov_date)
join products p on p.code = m.code
where not exists (
    select 1 from stock_movements sm
    where sm.product_id = p.id and sm.delta = m.delta
      and sm.note = m.note and sm.created_at::date = m.mov_date::date
);

insert into sales_orders (code, customer_id, channel_id, order_date, total, status)
select v.code, cu.id, ch.id, v.od::date, v.total, v.status
from (values
    ('ORD-2410','PT Maju Bersama', 'Marketplace',  '2026-11-19', 1280000, 'Pending'),
    ('ORD-2409','Rina Kartika',    'Website',      '2026-11-19',  650000, 'Diproses'),
    ('ORD-2408','PT Maju Bersama', 'Direct Sales', '2026-11-18', 4850000, 'Dikemas'),
    ('ORD-2407','Dian Pratama',    'Marketplace',  '2026-11-18',  580000, 'Dikirim'),
    ('ORD-2406','Siti Nurhaliza',  'Website',      '2026-11-17',  975000, 'Selesai'),
    ('ORD-2405','Andi Wijaya',     'Marketplace',  '2026-11-17',  325000, 'Dibatalkan'),
    ('ORD-2404','Toko Gaya Urban', 'Direct Sales', '2026-11-16', 3420000, 'Selesai'),
    ('ORD-2403','Fajar Ramadhan',  'Website',      '2026-11-15',  735000, 'Selesai')
) as v(code, customer, channel, od, total, status)
join customers cu on cu.name = v.customer
join channels  ch on ch.name = v.channel
on conflict (code) do nothing;

insert into purchase_orders (code, supplier_id, order_date, total, status)
select v.code, s.id, v.od::date, v.total, v.status
from (values
    ('PO-2026-024','PT Tekstil Nusantara', '2026-11-19', 14500000, 'Pending'),
    ('PO-2026-023','PT Footwear Mandiri',  '2026-11-18', 11200000, 'Dikirim'),
    ('PO-2026-022','CV Garment Jaya',      '2026-11-16',  8450000, 'Selesai'),
    ('PO-2026-021','UD Denim Sejahtera',   '2026-11-14',  6900000, 'Selesai'),
    ('PO-2026-020','PT Tekstil Nusantara', '2026-11-11',  7700000, 'Selesai')
) as v(code, supplier, od, total, status)
join suppliers s on s.name = v.supplier
on conflict (code) do nothing;

insert into documents (name, category, doc_date, size_bytes) values
    ('Laporan Penjualan Bulanan — Nov 2026.pdf', 'Penjualan',  '2026-11-19', 1400000),
    ('Rekap Stock Opname Gudang Utama.xlsx',     'Inventaris', '2026-11-17',  860000),
    ('Ringkasan Purchase Order Q4.pdf',          'Pembelian',  '2026-11-12',  940000)
on conflict do nothing;

insert into notifications (title, body, is_read, created_at) values
    ('Stok Menipis', '3 produk berada di bawah batas minimum.', false, now() - interval '5 minutes'),
    ('Order Baru #ORD-2409', 'dari Marketplace siap dikemas.', false, now() - interval '28 minutes'),
    ('PO-2026-018 diterima', 'PT Tekstil Nusantara telah selesai diterima.', true, now() - interval '2 hours')
on conflict do nothing;
