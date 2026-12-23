-- ============================================================================
-- InventaPro — Supabase PostgreSQL schema (Free Tier, resource-efficient)
-- Migration: 001_init.sql
-- ----------------------------------------------------------------------------
-- Design notes:
--   * Integer IDENTITY primary keys + a separate TEXT "code" column for the
--     human-readable IDs already used by the UI (PRD-001, PO-2026-024, ORD-2410).
--   * Money stored as BIGINT (Rupiah integer — no float rounding), quantities as
--     INTEGER. No NUMERIC, no ENUM types (avoid migration pain); statuses are
--     TEXT + CHECK constraints instead.
--   * Row Level Security enabled on every table. The PHP backend connects as the
--     `postgres` role (direct URL) or the service_role key, both of which bypass
--     RLS. The `anon` (publishable) key is DENIED by default so no client-side
--     key can read/write the data. When Supabase Auth is later added, the
--     `authenticated` policies below already grant access and can be tightened
--     per-user with auth.uid().
--   * Indexes added only where queries actually filter/sort.
-- ============================================================================

begin;

-- ---------------------------------------------------------------------------
-- Categories (lookup)
-- ---------------------------------------------------------------------------
create table if not exists categories (
    id         smallint generated always as identity primary key,
    name       text not null unique
);

-- ---------------------------------------------------------------------------
-- Suppliers (lookup)
-- ---------------------------------------------------------------------------
create table if not exists suppliers (
    id           integer generated always as identity primary key,
    name         text not null unique,
    contact_name text,
    phone        text,
    status       text not null default 'Aktif'
                 check (status in ('Aktif', 'Nonaktif')),
    created_at   timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Products (barang) — the core entity
-- ---------------------------------------------------------------------------
create table if not exists products (
    id          integer generated always as identity primary key,
    code        text not null unique,              -- PRD-001
    name        text not null,
    sku         text not null unique,              -- HD-PRM-001
    category_id smallint not null references categories(id),
    supplier_id integer not null references suppliers(id),
    buy_price   bigint  not null default 0,
    sell_price  bigint  not null default 0,
    stock       integer not null default 0,
    min_stock   integer not null default 0,
    color       text,
    description text,
    created_at  timestamptz not null default now(),
    updated_at  timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Stock movements (replaces the per-product `history[]` array in localStorage)
-- ---------------------------------------------------------------------------
create table if not exists stock_movements (
    id         bigint generated always as identity primary key,
    product_id integer not null references products(id) on delete cascade,
    delta      integer not null,                    -- +N / -N pcs
    note       text,
    created_at timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Customers (pelanggan)
-- ---------------------------------------------------------------------------
create table if not exists customers (
    id         integer generated always as identity primary key,
    name       text not null unique,
    email      text,
    tier       text not null default 'Reguler'
               check (tier in ('VIP', 'Reguler')),
    created_at timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Sales channels (kanal penjualan)
-- ---------------------------------------------------------------------------
create table if not exists channels (
    id             smallint generated always as identity primary key,
    name           text not null unique,
    is_connected   boolean not null default false,
    revenue        bigint not null default 0,
    active_orders  integer not null default 0,
    last_sync      timestamptz
);

-- ---------------------------------------------------------------------------
-- Sales orders (penjualan)
-- ---------------------------------------------------------------------------
create table if not exists sales_orders (
    id          integer generated always as identity primary key,
    code        text not null unique,               -- ORD-2410
    customer_id integer not null references customers(id),
    channel_id  smallint not null references channels(id),
    order_date  date not null default current_date,
    total       bigint not null default 0,
    status      text not null default 'Pending'
                check (status in ('Pending','Diproses','Dikemas','Dikirim','Selesai','Dibatalkan')),
    created_at  timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Purchase orders (pembelian)
-- ---------------------------------------------------------------------------
create table if not exists purchase_orders (
    id          integer generated always as identity primary key,
    code        text not null unique,               -- PO-2026-024
    supplier_id integer not null references suppliers(id),
    order_date  date not null default current_date,
    total       bigint not null default 0,
    status      text not null default 'Pending'
                check (status in ('Pending','Dikirim','Selesai')),
    created_at  timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Documents (arsip dokumen)
-- ---------------------------------------------------------------------------
create table if not exists documents (
    id          integer generated always as identity primary key,
    name        text not null,
    category    text not null,
    doc_date    date not null default current_date,
    size_bytes  integer not null default 0,
    created_at  timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- App settings (business profile — key/value)
-- ---------------------------------------------------------------------------
create table if not exists app_settings (
    key        text primary key,
    value      text,
    updated_at timestamptz not null default now()
);

-- ---------------------------------------------------------------------------
-- Notifications
-- ---------------------------------------------------------------------------
create table if not exists notifications (
    id         integer generated always as identity primary key,
    title      text not null,
    body       text,
    is_read    boolean not null default false,
    created_at timestamptz not null default now()
);

-- ============================================================================
-- Indexes (only what the UI actually filters/sorts)
-- ============================================================================
create index if not exists idx_products_category   on products (category_id);
create index if not exists idx_products_supplier   on products (supplier_id);
create index if not exists idx_products_name       on products (name);
-- Low-stock reporting (stok menipis / habis) — partial index, tiny footprint.
create index if not exists idx_products_low_stock  on products (stock) where stock <= min_stock;

create index if not exists idx_movements_product   on stock_movements (product_id, created_at desc);

create index if not exists idx_sales_customer      on sales_orders (customer_id);
create index if not exists idx_sales_channel       on sales_orders (channel_id);
create index if not exists idx_sales_date          on sales_orders (order_date);
create index if not exists idx_sales_status        on sales_orders (status);

create index if not exists idx_purchases_supplier  on purchase_orders (supplier_id);
create index if not exists idx_purchases_date      on purchase_orders (order_date);
create index if not exists idx_purchases_status    on purchase_orders (status);

create index if not exists idx_notifications_unread on notifications (is_read, created_at desc);

-- ============================================================================
-- Row Level Security
-- ----------------------------------------------------------------------------
-- `authenticated` role (Supabase Auth users) is granted full access so the app
-- works the moment Auth is enabled. `anon` (the publishable key) gets nothing.
-- The backend (postgres role / service_role key) bypasses RLS entirely.
-- Tighten per-tenant with `using (auth.uid() = owner_id)` when multi-user auth
-- is introduced.
-- ============================================================================
alter table categories        enable row level security;
alter table suppliers         enable row level security;
alter table products          enable row level security;
alter table stock_movements   enable row level security;
alter table customers         enable row level security;
alter table channels          enable row level security;
alter table sales_orders      enable row level security;
alter table purchase_orders   enable row level security;
alter table documents         enable row level security;
alter table app_settings      enable row level security;
alter table notifications     enable row level security;

-- Authenticated full access
create policy "auth_read_categories"      on categories      for select to authenticated using (true);
create policy "auth_write_categories"     on categories      for all    to authenticated using (true) with check (true);
create policy "auth_read_suppliers"       on suppliers       for select to authenticated using (true);
create policy "auth_write_suppliers"      on suppliers       for all    to authenticated using (true) with check (true);
create policy "auth_read_products"        on products        for select to authenticated using (true);
create policy "auth_write_products"       on products        for all    to authenticated using (true) with check (true);
create policy "auth_read_movements"       on stock_movements for select to authenticated using (true);
create policy "auth_write_movements"      on stock_movements for all    to authenticated using (true) with check (true);
create policy "auth_read_customers"       on customers       for select to authenticated using (true);
create policy "auth_write_customers"      on customers       for all    to authenticated using (true) with check (true);
create policy "auth_read_channels"        on channels        for select to authenticated using (true);
create policy "auth_write_channels"       on channels        for all    to authenticated using (true) with check (true);
create policy "auth_read_sales_orders"    on sales_orders    for select to authenticated using (true);
create policy "auth_write_sales_orders"   on sales_orders    for all    to authenticated using (true) with check (true);
create policy "auth_read_purchases"       on purchase_orders for select to authenticated using (true);
create policy "auth_write_purchases"      on purchase_orders for all    to authenticated using (true) with check (true);
create policy "auth_read_documents"       on documents       for select to authenticated using (true);
create policy "auth_write_documents"      on documents       for all    to authenticated using (true) with check (true);
create policy "auth_read_settings"        on app_settings    for select to authenticated using (true);
create policy "auth_write_settings"       on app_settings    for all    to authenticated using (true) with check (true);
create policy "auth_read_notifications"   on notifications   for select to authenticated using (true);
create policy "auth_write_notifications"  on notifications   for all    to authenticated using (true) with check (true);

-- ============================================================================
-- Seed data (idempotent — safe to re-run)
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

insert into app_settings (key, value) values
    ('bizName',     'InventaPro Retail Indonesia'),
    ('bizEmail',    'admin@inventapro.id'),
    ('bizPhone',    '+62 21 5509 8821'),
    ('bizMinStock', '15'),
    ('bizAddress',  'Kawasan Pergudangan Modern Blok C-12, Jakarta Utara, DKI Jakarta')
on conflict (key) do nothing;

insert into notifications (title, body, is_read, created_at) values
    ('Stok Menipis', '3 produk berada di bawah batas minimum.', false, now() - interval '5 minutes'),
    ('Order Baru #ORD-2409', 'dari Marketplace siap dikemas.', false, now() - interval '28 minutes'),
    ('PO-2026-018 diterima', 'PT Tekstil Nusantara telah selesai diterima.', true, now() - interval '2 hours')
on conflict do nothing;

commit;
