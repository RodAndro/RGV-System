# RGV Multi-Tech Services

A technology-integrated operations system for a multi-tech services business: a REST API, a
separate web client, a server-rendered staff portal, a relational database, and a locally hosted
AI assistant.

- **Live URL:** <!-- TODO(team): add the public HTTPS address -->
- **API docs:** <!-- TODO(team): https://<live-url>/api/docs --> (Swagger UI, served at `/api/docs`)
- **Team:** <!-- TODO(team): names and roles (max 3) -->
- **Section:** <!-- TODO(team): section -->
- **Adviser/Instructor:** Rinante M. Buntod

> Items marked `TODO(team)` cannot be filled in from the repository alone and must be supplied by
> the team before submission.

## Features (by role)

**Public (no account)**

- Submit a service booking and track it by reference number.

**Employee** (`employee` role)

- Sign in with Supabase Auth in the native app; the web portal retains Laravel session authentication.
- Dashboard of own borrow requests and inventory availability.
- Search and filter inventory; create borrow requests; cancel pending requests.
- Return borrowed items with recorded condition.

**Administrator** (`admin` role)

- Full CRUD over inventory items and borrow requests through the REST API.
- Approve, reject, and complete borrow requests and bookings.
- User management, reports, audit log, backups, import/export.

Role checks are enforced **on the server** for every protected endpoint. The client only decides
which controls to render.

## Architecture

```mermaid
flowchart LR
    B["Browser (phone / desktop)"] -->|HTTPS| T["Cloudflare Tunnel"]
    T --> P["Reverse proxy (Caddy)"]

    P -->|/api/*| A["Laravel 12 API + staff portal"]
    P -->|/admin, /employee, /login, ...| A
    P -->|everything else| W["React SPA (nginx)"]

    A -->|PostgreSQL| D[("Shared Supabase project")]
    M["Flutter employee app"] -->|Supabase Auth, RPC, Realtime| D
    A --> O["Ollama (local LLM)"]
```

The reverse proxy serves the SPA under **`/app`** and forwards everything else to Laravel, so every
pre-existing URL (`/`, `/booking`, `/login`, `/admin`, `/employee`, …) keeps its current behaviour.
Only the proxy publishes ports. There is no local database container or database volume: Laravel
and Flutter use the same Supabase project, and the native app connects directly without Laravel.
The browser never talks to the database or to Ollama directly.

- **Client application:** `Frontend/app` — React 18 + TypeScript, served at `/app`. All data comes from `/api/v1`.
- **Staff portal:** Laravel Blade views served by the same API container (retained, not replaced).
- **Mobile client:** `Frontend/mobile` — Flutter, employee workflows.

## Tech stack

| Layer | Choice |
|---|---|
| Client | React 18, TypeScript, Vite, React Router, TanStack Query, Tailwind CSS |
| Backend | Laravel 12 (PHP 8.2+), Sanctum tokens, Spatie permissions |
| Database | Supabase PostgreSQL, Eloquent migrations and seeders |
| Integration | Ollama (open-weight model) for the report assistant |
| Reverse proxy | Caddy 2 |
| Containers | Docker Engine + Docker Compose |
| CI/CD | GitHub Actions + self-hosted runner |
| Tests | PHPUnit, Vitest + Testing Library, Flutter test |

## Run locally

### Docker (full stack)

```bash
cp .env.example .env          # Compose reads this file for interpolation
cp Backend/.env.example Backend/.env
docker compose up -d --build
docker compose exec app php artisan key:generate
# Configure the shared Supabase PostgreSQL connection in Backend/.env first.
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed
docker compose exec ollama ollama pull qwen3:1.7b
```

The system is then reachable at `http://localhost` (staff portal) and `http://localhost/app/`
(the web client).

> Compose interpolation reads the repository-root `.env`. `Backend/.env` is loaded into the
> container as application configuration but does **not** satisfy `${...}` substitution.

### Native development

```bash
cd Backend && composer install && composer run dev     # API + Blade on :8000, Vite, and the queue worker
cd Frontend/app && npm ci && npm run dev               # SPA on :5174 (proxies /api to :8000)
cd Frontend/mobile && flutter pub get
```

### Connecting the Flutter app

The native app connects directly to the same Supabase project as Laravel.
It does not use a Laravel API URL or LAN discovery. The project URL and
publishable key below are public client configuration; never put the server-only
Supabase secret key in a Flutter build.

```bash
# Local emulator or physical device
cd Frontend/mobile
flutter run \
  --dart-define=SUPABASE_URL=https://fywtxrptaqcmkzsgfehp.supabase.co \
  --dart-define=SUPABASE_ANON_KEY=YOUR_SUPABASE_PUBLISHABLE_KEY

# Deployed build (HTTPS is required in release mode)
flutter build apk \
  --dart-define=SUPABASE_URL=https://fywtxrptaqcmkzsgfehp.supabase.co \
  --dart-define=SUPABASE_ANON_KEY=YOUR_SUPABASE_PUBLISHABLE_KEY
```

**Employee flow:** an administrator creates the employee at `/admin/users/create`, then that
employee signs into the app with the same email and password. Laravel provisions the employee in
Supabase Auth, while mobile sign-in and password changes use Supabase Auth directly.

### Supabase database

Configure `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY`, the server-only
`SUPABASE_SECRET_KEY`, and the matching Supabase PostgreSQL connection values in
`Backend/.env`. The native app uses only the URL and publishable key. Never
commit the database password or server key. Then migrate the shared project:

```bash
cd Backend && php artisan migrate --force
```

Apply `Backend/database/supabase/mobile_backend.sql` in the Supabase SQL Editor
to enable mobile account linking, RPC workflows, and Realtime policies. Do not
run migrations or seeders against production until the configured project and
database credentials have been verified.

## Test

```bash
# Backend (REST API + portal)
cd Backend && php artisan test

# SPA client
cd Frontend/app && npm run lint && npm run test && npm run build

# Blade asset pipeline
cd Frontend/web && npm run build

# Flutter
cd Frontend/mobile && flutter analyze && flutter test
```

Backend unit/feature tests use disposable in-memory SQLite and do not touch the shared Supabase
project. CI also runs migrations and seeders against an isolated PostgreSQL service before deploy.

## Deployment

### Public deployment with Cloudflare Tunnel

The Compose stack includes an opt-in `cloudflared` service. In Cloudflare Zero Trust,
create a tunnel, add a public hostname, and set its service to `http://caddy:80`.
`caddy` is the proxy's service name on the private Compose network; do not forward
the tunnel to `localhost` or expose port 80/443 to the internet.

On the deployment host:

1. Copy `.env.example` to `.env` and `Backend/.env.example` to `Backend/.env`.
2. In the root `.env`, set `APP_ENV=production` and `APP_DEBUG=false`, set
   `APP_DOMAIN` to the public hostname, set `APP_URL` and
   `FRONTEND_URL` to `https://<public-hostname>`, and set `TUNNEL_TOKEN` to the
   tunnel token from Cloudflare. Keep the token private.
3. Configure `Backend/.env` with the production `APP_KEY`, Supabase/database
   credentials, and other required production settings. Do not use the example
   credentials in production.
4. Start the stack with the tunnel profile:

   ```bash
   docker compose --profile tunnel up -d --build
   ```

Cloudflare provides public HTTPS; Caddy accepts the forwarded HTTP traffic only
inside Docker. The host's port 80 binding is limited to loopback for local checks.
The deployment workflow also starts the tunnel profile; its host must have
`TUNNEL_TOKEN` in the root `.env`, the tunnel's public-hostname route configured,
and `APP_DOMAIN` set in the GitHub production environment.

Every merge to `main` triggers `.github/workflows/ci-cd.yml`:

1. `backend` — PHP syntax, Pint on the API modules, PHPUnit with a 60% coverage gate.
2. `frontend-spa` — ESLint, Vitest, production build.
3. `frontend-assets`, `mobile` — asset build and Flutter analyze/test.
4. `compose` — Compose configuration validation and container build.
5. `deploy` — on a self-hosted runner: compose rebuild, migrations, then a health check that
   requires `/api/health` to report the new commit ID.

Hosting uses a self-hosted server plus a Cloudflare Tunnel for a public HTTPS address. Runbooks:
[docs/deployment.md](docs/deployment.md), [docs/cicd-runbook.md](docs/cicd-runbook.md).

## Demo accounts

Sample data only. Created by `php artisan db:seed` when the `DEMO_*` variables are set:

| Role | Email | Password |
|---|---|---|
| Administrator | <!-- TODO(team): demo admin email --> | <!-- TODO(team): demo admin password --> |
| Employee | <!-- TODO(team): demo employee email --> | <!-- TODO(team): demo employee password --> |

## API

- Base path: `/api/v1`. Resources are plural and hyphenated.
- API clients use `Authorization: Bearer <token>` from `POST /api/v1/auth/login`. The native
  employee app authenticates directly with Supabase Auth instead.
- Errors share one envelope: `{"error": {"code", "message", "details"}}`.
- List endpoints accept `page`, `limit`, `sort`, `q` and return `meta` with `total` and
  `total_pages`.
- Interactive reference: `/api/docs` (Swagger UI). Machine-readable:
  [docs/api/openapi.yaml](docs/api/openapi.yaml).
- Health: `GET /api/health` → status, version, commit ID, database connectivity.

## Documentation

| Document | Location |
|---|---|
| System features and database guide | [PDF](docs/RGV-System-Features-and-Database-Guide.pdf); [editable source](docs/RGV-System-Features-and-Database-Guide.md) |
| System documentation (D1) | [docs/01-system-documentation](docs/01-system-documentation) |
| User manual (D2) | [docs/02-user-manual](docs/02-user-manual) |
| API reference (D3) | [docs/03-api/openapi.yaml](docs/03-api/openapi.yaml) |
| Research paper (D4) | [docs/04-paper](docs/04-paper) |
| Architecture | [docs/architecture.md](docs/architecture.md) |
| Deployment and recovery | [docs/deployment.md](docs/deployment.md) |
| CI/CD runbook | [docs/cicd-runbook.md](docs/cicd-runbook.md) |
| Backup/restore drill record | [docs/evaluation/backup-restore-drill.md](docs/evaluation/backup-restore-drill.md) |
| Branch ruleset | [.github/rulesets/protect-main.json](.github/rulesets/protect-main.json) |
| Lint baseline | [docs/lint-baseline.md](docs/lint-baseline.md) |
| ITSD 85 compliance matrix | [docs/ITSD85-final-project-compliance.md](docs/ITSD85-final-project-compliance.md) |

## Operations scripts

| Script | Purpose |
|---|---|
| `scripts/backup.sh` | Consistent MySQL dump outside the database volume |
| `scripts/restore.sh` | Restore into a separate database and verify row counts |
| `scripts/setup-branch-ruleset.sh` | Apply the committed `main` branch ruleset |

## License and credits

MIT License — see [LICENSE](LICENSE).

Third-party components keep their own licenses: Laravel, React, MySQL, Caddy, Ollama and the
selected open-weight model. AI assistance used while developing this system is declared in the
acknowledgement sections of the system documentation and the research paper.
