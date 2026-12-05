# Nexora Setup and Deployment Guide

## 1. Requirements

### Local or Docker

- Docker Engine with Docker Compose
- Git
- Node.js 20.11 or newer
- PHP 8.2 or newer
- Composer 2
- PostgreSQL 16
- Redis 7

Optional:

- k6 for load testing
- A Stripe or PayPal account for provider integration
- An object-storage provider for production media

## 2. Local setup

1. Clone the repository and enter it.

   ```sh
   git clone <repository-url> nexora-cms
   cd nexora-cms
   ```

2. Copy environment defaults.

   ```sh
   cp .env.example .env
   ```

3. Replace `DB_PASSWORD`, `APP_KEY`, provider secrets, and signing keys. For the Laravel API, generate an app key after dependencies are installed:

   ```sh
   cd apps/api
   composer install
   cp .env.example .env
   php artisan key:generate
   cd ../..
   ```

4. Install Node workspaces.

   ```sh
   npm install
   ```

5. Start PostgreSQL, Redis, Laravel, Next.js, and NestJS:

   ```sh
   docker compose up --build
   ```

The schema in `database/schema.sql` is mounted into PostgreSQL's initialization directory. It runs only when the named `nexora-postgres` volume is first created.

Local URLs:

- Nexora web: `http://localhost:3000`
- Laravel API: `http://localhost:8000`
- NestJS AI service: `http://localhost:3001`
- PostgreSQL: `localhost:5432`
- Redis: `localhost:6379`

## 3. Run without Docker

### PostgreSQL and Redis

Create a database and role, then apply the schema:

```sh
createdb nexora
psql -d nexora -f database/schema.sql
redis-server
```

Configure the Laravel database and Redis variables. Laravel uses Redis for tags and cache invalidation when `CACHE_STORE=redis`.

### Laravel API

```sh
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --host=0.0.0.0 --port=8000
```

The API uses `sessions.token_hash`, tenant membership, and RBAC middleware for protected resources. Public store, sitemap, robots, metadata, LLM discovery, media derivative, and redirect endpoints use tenant context headers.

### Next.js web application

```sh
npm run dev:web
```

Set:

- `API_INTERNAL_URL=http://localhost:8000/api`
- `AI_SERVICE_INTERNAL_URL=http://localhost:3001`
- `NEXT_PUBLIC_TENANT_SLUG` to the development tenant slug

The web API routes proxy bearer operations and set the opaque Nexora session cookie with `HttpOnly`, `Secure` in production, and `SameSite=Strict`.

### NestJS AI service

```sh
npm run dev:ai
```

The service is a structured-layout and extractive-assistant foundation. Add provider SDK credentials and policy controls before routing real model calls to production.

## 4. Database migrations and reset

The delivered baseline is a complete `database/schema.sql` bootstrap. In production, import it through a reviewed migration process and use a separate migration role:

```sh
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f database/schema.sql
```

Do not treat Docker volume recreation as the migration mechanism. Version migrations, backup-first deployment, and schema checksums should be introduced before the first production release.

To recreate a local Docker database:

```sh
docker compose down -v
docker compose up --build
```

This is destructive and removes local PostgreSQL and Redis volumes.

## 5. Testing

### Laravel feature tests

```sh
cd apps/api
composer install
php artisan test
```

The PostgreSQL test service must already contain `database/schema.sql`. The test database settings are in `apps/api/phpunit.xml`.

Covered baseline cases include:

- Health endpoint
- Missing tenant context
- Security headers
- Protected CMS session requirement

### Next.js component tests

```sh
npm run test:web
```

Vitest and Testing Library cover the optimization dashboard in `apps/web/src/test`.

### NestJS unit tests

```sh
npm run test:ai
```

Vitest covers layout generation, layout iteration, semantic chunking, question analysis, and SEO audit calculations.

### k6 load testing

Start the application, then run:

```sh
K6_BASE_URL=http://localhost:8000 \
K6_TENANT_SLUG=nexora \
k6 run tests/load/k6-script.js
```

The script verifies the store catalog, tenant sitemap, and tenant robots endpoint. It includes 95th-percentile latency and error thresholds.

## 6. Production deployment

### Domain and TLS

- Terminate TLS at a load balancer or ingress.
- Configure explicit CORS origins; never use `*` for credentialed APIs.
- Set the application URL and internal service URLs as private network addresses.
- Route Next.js server components and API routes through the web origin.
- Ensure API and AI service ports are not publicly exposed unless intentionally protected.

### Environment variables

Required:

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_KEY=<strong Laravel key>`
- `APP_URL=<public HTTPS URL>`
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `DB_SSLMODE=require`
- `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_CACHE_DB`
- `CACHE_STORE=redis`
- `CORS_ALLOWED_ORIGINS=<comma-separated HTTPS origins>`
- `API_INTERNAL_URL=<private API URL>`
- `AI_SERVICE_INTERNAL_URL=<private AI service URL>`

Provider-specific variables:

- `STRIPE_WEBHOOK_SECRET`
- `PAYPAL_WEBHOOK_SECRET`
- `LOCAL_PAYMENT_WEBHOOK_SECRET`
- `OBJECT_STORAGE_*`
- `AI_*` provider credentials

Store credentials in a secret manager or runtime secret injection. Never commit `.env`, private keys, webhook signing secrets, or payment credentials.

### PostgreSQL

- Use PostgreSQL 16 or newer.
- Enable TLS and require encrypted connections.
- Run migrations and schema bootstrap as a migration role.
- Use least-privilege application credentials.
- Configure connection limits, statement timeout, lock timeout, and backups.
- Restore a backup into a staging database before major upgrades.
- Consider enabling tenant RLS after transaction-local tenant context is finalized.

### Redis

- Require a Redis password/TLS in production.
- Use a dedicated cache database.
- Cache tags are namespaced by tenant and domain.
- Use invalidation endpoints after metadata, redirect, commerce, and LLMO mutations.
- Do not store raw bearer tokens or payment card data in Redis.

### Laravel API

```sh
composer install --no-dev --classmap-authoritative --prefer-dist
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
php artisan serve --host=0.0.0.0 --port=8000
```

In containers, run migrations separately rather than as each API pod starts:

```sh
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f database/schema.sql
```

Configure:

- API rate-limit cache
- HTTPS-only cookies and CSRF policy
- Mutation audit logging
- CSP and security headers
- Centralized logs and traces
- Queue worker for webhooks, publications, derivatives, and AI jobs

### Next.js web

```sh
npm ci
npm run build:web
npm run start --workspace @nexora/web
```

Set `NEXT_PUBLIC_TENANT_SLUG` only for the public tenant-context route. Private API operations derive tenant context from the authenticated session.

### NestJS AI service

```sh
npm ci
npm run build:ai
npm run start --workspace @nexora/ai-service
```

The service should be private. It must never accept arbitrary tenant bypass headers. Laravel validates tenant authorization and sends tenant identity in a signed internal request in the production design.

## 7. Security checklist

- Rotate all example and development credentials.
- Confirm CSP allows only required origin and inline-runtime exceptions.
- Confirm CORS origins do not include wildcard patterns.
- Disable Laravel debug mode.
- Confirm secrets are absent from logs and audit records.
- Confirm session tokens are random, 24-hour or shorter, and stored only as hashes.
- Require HTTPS for all authenticated and payment callbacks.
- Verify Stripe/PayPal signature rules with provider-issued secrets.
- Use Idempotency-Key for checkout and provider callbacks.
- Verify webhook event IDs are not replayed.
- Verify cross-tenant reads/writes at the middleware and database boundaries.
- Configure malware/EXIF scanning and object-storage lifecycle policies for uploads.
- Disable public object listing and use signed/private URLs.
- Apply AI prompt injection, output citation, and human-review policy.
- Establish content/data retention and tenant deletion runbooks.

## 8. Backup and disaster recovery

- Take encrypted PostgreSQL backups on a 24-hour minimum schedule.
- Set point-in-time recovery for PostgreSQL.
- Test restore into an isolated database every quarter.
- Back up object storage separately and verify checksums.
- Version application images and database migration IDs.
- Maintain rollback commands and provider feature flags.
- Define RTO/RPO targets and notify operators on backup or restore failures.

## 9. CI/CD

`.github/workflows/ci.yml` runs:

- Web lint and TypeScript tests
- Next.js production build
- NestJS tests and build
- Laravel feature tests against PostgreSQL
- Docker Compose configuration/build validation
- Production dependency audit

Deployment should proceed only after all jobs pass. Use environment-specific approval and a database backup gate before applying migrations.
