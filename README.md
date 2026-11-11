# Alinova

Multi-tenant, white-label SaaS for food-safety consultancies. The consultancy is the tenant; client
establishments are served **through** a consultancy and are never independent tenants.

Two top-level apps in one repository:

| Path | What | Runtime |
| --- | --- | --- |
| `backend/` | Laravel 13 / PHP 8.3+ modular monolith, serves `/api` | PHP-FPM / `php artisan serve` |
| `frontend/` | Next.js App Router, standalone | Node 20+ |

They are deliberately separate applications with separate dependency trees. The frontend is **not**
built by Laravel's Vite pipeline and is never a static export — it renders on the server and needs
per-request cookie access.

## Database: two roles, on purpose

The database is `alinova`, owned by **`alinova_platform`**. The application connects as **`alinova`**,
which is a non-owner and `NOBYPASSRLS`.

| Role | Used for | Rights |
| --- | --- | --- |
| `alinova` | every request | SELECT everywhere; INSERT/UPDATE/DELETE only where a flow needs it; **no DDL** |
| `alinova_platform` | migrations, catalogue writes | owns the database, the schema and every table |

Both credentials are required — `DB_USERNAME`/`DB_PASSWORD` and `DB_PLATFORM_USERNAME`/
`DB_PLATFORM_PASSWORD` in `backend/.env`. Migrations run as the platform role
(`php artisan migrate --database=pgsql_platform`); running them as `alinova` must fail.

RLS is enabled **and forced** on every tenant-bearing table. Tenant context is set per transaction
with `SET LOCAL app.tenant_id`, and the connection is reset on return to the pool.

### Rebuilding the database from zero

The schema is reproducible without ever connecting as `postgres`. There is exactly **one** manual
step, and it is a superuser act performed once per cluster:

```sql
-- as postgres, once
CREATE ROLE alinova_platform LOGIN CREATEDB CREATEROLE PASSWORD '…';
```

Everything after that runs as `alinova_platform`:

```bash
createdb -O alinova_platform alinova          # ownership is correct from the start
cd backend && php artisan migrate --database=pgsql_platform
```

The chain is `0000` (the original ERD export, 20 tables) → `0001` (hardening: the runtime role,
identity columns, timestamps, keys, RLS, grants) → `platform_admins` → `auth_sessions.scope` →
framework tables. A full rebuild is asserted by `SchemaReplayTest`, which replays the whole chain
into a throwaway database and checks ownership, FORCE RLS and the runtime role's lack of rights.

There is deliberately **no `ALTER DATABASE … OWNER`** anywhere: the database is created already owned
by `alinova_platform`, so alinova never inherits `pg_database_owner` and never holds implicit CREATE
on `public`. The runtime role's password is injected from `DB_PASSWORD` at replay time — no secret is
stored in `database/schema/`.

## Local stack

```bash
cp .env.example .env          # fill it in; never commit it
set -a; . ./.env; set +a      # export for compose and both apps
docker compose up -d          # postgres, redis, mailpit, api, web
```

- API → <http://localhost:8000>
- Web → <http://localhost:3000>
- Mailpit (all local mail) → <http://localhost:8025>

Postgres keeps its data in the `postgres-data` volume. `docker compose down -v` destroys it.

### Environment files

`.env` at the repository root drives `docker compose`. Each app has its own `.env`, both gitignored:

- `backend/.env` — copied from `backend/.env.example` (which holds **no values at all**)
- `frontend/.env.local` — `NEXT_PUBLIC_API_URL` only

### Running without Docker

Local tooling tracks the rolling-release host, so PHP may be newer than the container's:

```bash
cd backend && php artisan test          # Pest
cd frontend && npm run build && npm test
```

The container stays on `php:8.3`; a local run uses whatever PHP the host provides.

## Conventions

- Product surface is **pt-BR**; code, comments and planning artifacts are English.
- No user-visible string lives in a component — everything resolves from `frontend/messages/pt-BR.json`.
- Dates `dd/mm/aaaa`, decimals with a comma, `R$ 1.234,56`.
- Business data is deactivated, never deleted; real deletion only through the LGPD flow.
- Planning artifacts live in `.planning/`; throwaway work lives in `.tmp/` and never in a production path.
