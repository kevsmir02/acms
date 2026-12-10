# ACMS

Angeles City Medical Society membership management system built with Laravel 13, Inertia 3, React 19, TypeScript 7, Tailwind CSS 4, shadcn/ui, Vite+, and PostgreSQL 18.

## Prerequisites

Run PHP and Node.js natively, and run PostgreSQL 18 through Compose (`podman compose` or `docker compose`) or a compatible local PostgreSQL 18 service.

- **PHP:** `8.5` with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `xml`, `ctype`, `curl`, `fileinfo`, `bcmath`, `intl`
- **Composer:** `2.x`
- **Node.js:** `24.24.0` LTS (pinned in `package.json` `devEngines`)
- **pnpm:** `12.28.0` (pinned in `package.json` `packageManager`; install pnpm 12 directly via `https://pnpm.io/installation`)
- **PostgreSQL:** `18.x` (provided via `compose.yaml` with separate dev and test services)

## Local Setup

1. Copy the environment file and install locked dependencies:

   ```bash
   cp .env.example .env
   composer install
   pnpm install --frozen-lockfile
   php artisan key:generate
   ```

2. Start the dedicated PostgreSQL 18 development (`127.0.0.1:5432`, database `acms_dev`) and test (`127.0.0.1:5433`, database `acms_test`) services:

   ```bash
   podman compose up -d --wait
   ```

   Development, test, and production databases, credentials, and connection settings remain strictly separate (`compose.yaml`, `.env.example`, and `phpunit.xml`). Destructive test operations (`Tests\TestCase`, `acms:prepare-test-database`, `acms:clear-test-roster`) and synthetic fixture provisioning (`acms:seed-synthetic-fixtures`) pass through the shared fail-closed `DatabaseTargetGuard`, which rejects ambient `DB_URL` / `PG*` overrides and validates the resolved host, port, role, and live PostgreSQL session identity before any write or DDL runs.

3. Apply database migrations on both non-production databases:

   ```bash
   php artisan migrate
   DB_PORT=5433 DB_DATABASE=acms_test DB_USERNAME=acms_test DB_PASSWORD=acms_test_secret php artisan migrate
   ```

4. Generate Wayfinder route and form helpers:

   ```bash
   php artisan wayfinder:generate --with-form
   ```

5. Optionally seed deterministic synthetic fixtures into the approved development database (never available over HTTP and fail-closed for production or unapproved database targets):

   ```bash
   php artisan acms:seed-synthetic-fixtures
   ```

   Synthetic test credentials (non-production only, password `AcmsSynthetic!2026`):
   - Activated member: `member.santos@synthetic.acms.test`
   - Second activated member (with society designations, no roster permission): `member.reyes@synthetic.acms.test`
   - Authorized back-office operator (`roster.view` permission): `staff.roster@synthetic.acms.test`
   - Activated unlinked outsider: `outsider.unlinked@synthetic.acms.test`

6. Start the local servers:

   ```bash
   php artisan serve
   pnpm run dev
   ```

## Verification Checks

Run all checks from a clean checkout:

```bash
php artisan wayfinder:generate --with-form
composer run lint:check
composer run types:check
pnpm run check
pnpm run types:check
php artisan test
pnpm run build
pnpm run test:e2e
```
