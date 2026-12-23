-- ============================================================================
-- InventaPro — Supabase PostgreSQL schema
-- Migration: 002_auth_users.sql
-- ----------------------------------------------------------------------------
-- Application users for the PHP-session authentication layer (login.php /
-- register.php). Passwords are stored as bcrypt hashes produced by PHP's
-- password_hash(); they are NEVER stored or transmitted in plaintext.
--
-- SECURITY NOTES (Supabase best practice):
--   * RLS is enabled with NO policies for anon/authenticated. This table holds
--     password_hash, so no client-side key (anon or authenticated) may read
--     it. The backend connects as the postgres role / service_role key, which
--     bypasses RLS — only that trusted server-side path can read/write here.
--   * Email uniqueness is case-insensitive via a unique expression index on
--     lower(email).
-- ============================================================================

begin;

create table if not exists users (
    id            integer generated always as identity primary key,
    name          text not null,
    email         text not null,
    password_hash text not null,
    role          text not null default 'admin'
                  check (role in ('admin', 'staff', 'viewer')),
    created_at    timestamptz not null default now()
);

-- Case-insensitive unique email + role lookup index.
create unique index if not exists users_email_lower_uq on users (lower(email));
create index if not exists idx_users_role on users (role);

alter table users enable row level security;

-- Intentionally NO RLS policies: see security notes above. Only the trusted
-- backend (postgres role / service_role key) should ever read password hashes.

commit;
