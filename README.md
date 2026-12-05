# Nexora CMS

Nexora is a multi-tenant CMS and commerce platform with content, page building, store operations, and AI-assisted discovery capabilities.

## Architecture and database

- [System architecture](docs/phase-1-architecture.md)
- [PostgreSQL schema](database/schema.sql)

## Project foundation

The monorepo contains:

- `apps/api`: Laravel 12 API (PHP 8.2+)
- `apps/web`: Next.js 16 web application
- `apps/ai-service`: NestJS AI-service foundation

## CMS and media

- `/dashboard/cms` provides custom content types, localized rich/block field editing, author metadata, scheduled publishing, revisions, and reusable content blocks.
- `/dashboard/media` provides tenant media upload, metadata editing, soft deletion, search, image metadata, and WebP/AVIF/thumbnail derivative records.

## SEO, GEO, LLMO, and AIO

- `/dashboard/seo` provides metadata, redirects, technical audits, GEO profiles and questions, LLMO semantic chunks, and the AIO assistant.
- Public discovery documents include tenant-scoped sitemap XML, `robots.txt`, and `llms.txt`.

## Phase 7 AI builder and plugins

- `/dashboard/ai-builder` generates structured visual layouts from prompts and preserves generation versions.
- `/dashboard/plugins` manages plugin lifecycle, granular permissions, custom widgets, and gateway adapters.

## Phase 8 and 9 operations

- Redis-backed tag caching is available for tenant and discovery responses.
- Security headers, CORS, rate limiting, mutation audit logging, and tenant-isolation middleware are configured.
- k6 load checks are in `tests/load/k6-script.js`.
- CI/CD workflow: `.github/workflows/ci.yml`.
- Production setup: `docs/deployment-and-setup.md`.
- Public discovery endpoints include `/api/seo/sitemap.xml`, `/api/seo/robots.txt`, `/api/seo/llms.txt`, and tenant-scoped metadata/redirect resolution.
- `/dashboard/seo` provides metadata, redirect management, technical SEO audits, GEO question analysis, LLMO semantic chunks, and AIO assistant tools.

The Node.js workspaces require Node.js 20.11 or newer.

Copy `.env.example` to `.env`, update local credentials, and start the services:

```sh
docker compose up --build
```

The initial PostgreSQL schema is applied automatically when the database volume is first created. Registration provisions a workspace and owner role. The web app stores the opaque API session in an HttpOnly cookie; the API stores only its SHA-256 hash.

For local Node.js development, install dependencies with `npm install`, then run `npm run dev:web` and `npm run dev:ai`. Run the Laravel API in an environment with PHP and Composer using `composer install` from `apps/api`, followed by `php artisan serve --host=0.0.0.0`.

The first development credentials are chosen at registration. Do not use the example database password or debug settings in production.