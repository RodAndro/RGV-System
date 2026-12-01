# Deployment, rollback, and database recovery

The stack is defined by `compose.yaml`: `app` (Laravel), `web` (React SPA on
nginx), `caddy` (reverse proxy), `ollama`, and an optional `tunnel`
(Cloudflare). Supabase hosts the only application database; Compose does not
start a local database.

## Initial deployment

1. Install Docker Engine and Docker Compose on a Linux host.

2. Clone the repository. Copy `.env.example` to `.env` at the repository root
   (Compose reads this file for variable interpolation) and copy
   `Backend/.env.example` to `Backend/.env` for the application itself.

3. Set a unique `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, and the
   production `APP_URL`/`APP_DOMAIN`. In `Backend/.env`, configure `SUPABASE_URL`,
   `SUPABASE_PUBLISHABLE_KEY`, the server-only `SUPABASE_SECRET_KEY`, and the
   matching PostgreSQL connection values (`DB_HOST`, `DB_PORT`, `DB_DATABASE`,
   `DB_USERNAME`, `DB_PASSWORD`, `DB_SSLMODE`). Keep real values out of version
   control. The URL and database credentials must identify the same Supabase
   project.

4. Verify the Supabase credentials and project identity before applying
   migrations. Then start the app and prepare the shared database:

   ```bash
   docker compose up -d --build
   docker compose exec -T app php artisan key:generate --force
   docker compose exec -T app php artisan migrate --force
   docker compose exec -T app php artisan db:seed --force
   docker compose exec -T ollama ollama pull qwen3:1.7b
   ```

5. Verify:

   ```bash
   curl -fs http://localhost/api/health
   curl -fs http://localhost/api/docs -o /dev/null
   ```

`/api/health` must report `status: ok`, `database: ok`, and the deployed
commit.

6. The system is then reachable at `http://localhost` (staff portal) and
   `http://localhost/app/` (web client). For a real hostname, point DNS at the
   server; Caddy obtains a certificate automatically.

Only Caddy publishes ports (80/443). The application database is managed by
Supabase; Ollama is reachable only inside the Compose network.

## Environment variables (names only)

Root `.env` (Compose interpolation): `APP_DOMAIN`, `APP_COMMIT`,
`FRONTEND_URL`, `OLLAMA_BASE_URL`, `TUNNEL_TOKEN`.

`Backend/.env` (application): `APP_*`, `DB_*`, `SUPABASE_*`, `SESSION_*`,
`CACHE_STORE`, `QUEUE_CONNECTION`, `MAIL_*`, `OLLAMA_*`, `FRONTEND_URL`,
`APP_VERSION`, `APP_COMMIT`, `SANCTUM_*`. The complete list with placeholders
is in `Backend/.env.example`.

## CI/CD and access controls

`.github/workflows/ci-cd.yml` runs on pull requests to `main`, pushes to
`main`, and manual dispatch:

- `backend` - PHP syntax, Pint on the API modules, PHPUnit with a coverage gate.
- `frontend-spa` - ESLint, Vitest, production build.
- `frontend-assets` and `mobile` - asset build and Flutter analyze/test.
- `compose` - Compose configuration validation and container build.
- `migrate-check` - `migrate` and `db:seed` against an isolated PostgreSQL
  service, without changing the shared Supabase project.

Deployment runs only on a push to `main` after every job passes, on the
self-hosted runner labelled `rgv-production`. It rebuilds images, runs
migrations, then requires `/api/health` to report `status: ok` and the new
commit SHA before succeeding.

## Rollback

Images are tagged with the commit SHA (`rgv-system-app:${APP_COMMIT}`). To
roll back, check out the previous commit and redeploy, or pin `APP_COMMIT` to
the last known-good SHA and run:

```bash
docker compose up -d --build
```

Migrations are additive; a rollback of application code does not require
reverting the schema.

## Supabase PostgreSQL backup

The deployment workflow creates a PostgreSQL dump using `pg_dump`. For a
manual backup, configure `Backend/.env` and run:

```bash
./scripts/backup.sh
```

The script writes to `~/backups` by default. Encrypt and copy dumps off the
host; database backups contain sensitive employee and customer data.

## Restore and verification

Restore into a separate recovery Supabase project first. Point
`Backend/.env` at that project, verify the project URL and PostgreSQL host match,
then explicitly confirm the restore:

```bash
./scripts/restore.sh ~/backups/postgres-2026-11-20.sql \
  --database postgres --confirm-restore
```

Validate row counts and workflows in the recovery project before changing
production configuration. Do not restore into production as a routine test.

The admin UI also exposes an import/restore action backed by
`DatabaseBackupRestoreService`, which uses the PostgreSQL `psql` client.

## Monitoring

- `/api/health` reports status, version, commit and database connectivity.
- Application logs are written to the `app_logs` volume.
- Request logging records method, path, status, user and duration; bodies and
  tokens are never logged.

## Known issues

- Docker Compose, Caddy routing and the public HTTPS address have not been
  executed on the development machine (Docker is not installed there).
- A backup restore drill must still be performed and recorded on the deployed
  database.
