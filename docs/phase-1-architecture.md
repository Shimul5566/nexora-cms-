# Nexora CMS - Phase 1: System Architecture

## 1. Purpose

This document defines Nexora CMS's system architecture and PostgreSQL data model, including its content, commerce, page-building, SEO/GEO/LLMO, and AI capabilities. Phase 2 establishes the initial Laravel, Next.js, and NestJS project foundation plus authentication, RBAC, and tenant management.

## 2. Product Scope

Nexora is a multi-tenant headless CMS that provides:

- User authentication and role-based authorization
- Tenant/workspace isolation
- Configurable content types and content fields
- Draft, review, scheduled publication, and archived content states
- Localized content
- Taxonomies and tags
- Media asset metadata and transformations
- Comments and moderation
- Navigation menus
- Redirects and content settings
- Webhooks and asynchronous jobs
- API keys
- Audit history
- Product catalogs, variants, inventory, carts, checkout, orders, payments, refunds, and fulfillment
- Versioned JSON visual page layouts and tenant-configurable widgets
- SEO metadata, structured data, geographic targeting, and AI-search visibility data
- AI prompt templates and auditable content-generation runs

## 3. Architecture

### 3.1 High-level components

```mermaid
flowchart LR
    Client["Web / Mobile / External Client"]
    API["Laravel API and Auth"]
    Auth["Authentication, RBAC, and Tenant Context"]
    Content["Content and Page Builder"]
    Commerce["Commerce and Checkout"]
    Discovery["SEO / GEO / LLMO"]
    Media["Media Service"]
    AI["NestJS AI Service"]
    Web["Next.js Admin and Storefront"]
    Jobs["Job Queue Workers"]
    DB[("PostgreSQL")]
    Object["Object Storage"]
    Webhook["Webhook Destinations"]

    Client --> Web
    Web --> API
    API --> Auth
    API --> Content
    API --> Commerce
    API --> Discovery
    API --> AI
    API --> Media
    API --> DB
    Auth --> DB
    Content --> DB
    Commerce --> DB
    AI --> DB
    Media --> DB
    Media --> Object
    DB --> Jobs
    Jobs --> Webhook
    Jobs --> Object
```

### 3.2 Application services

- `apps/api`: Laravel API, authentication, tenancy, RBAC, and transactional domain services
- `apps/web`: Next.js 16 administration experience and public web surfaces
- `apps/ai-service`: NestJS service for isolated AI provider integrations and generation jobs
- PostgreSQL: source of truth for identity, tenant data, content, commerce, and audit records
- Object storage: binary media and generated assets; never store file bytes in PostgreSQL

The API keeps domain rules outside route handlers. The AI service receives narrowly scoped requests and must not own a second copy of tenant, user, or commerce state. Application code and the database both enforce tenant scoping.

### 3.3 Request flow

1. Authenticate a bearer session token or API key.
2. Resolve the tenant and verify active membership.
3. Authorize the requested operation against tenant roles and permissions.
4. Validate input using content-type field definitions and application rules.
5. Execute the operation in a transaction.
6. Create an audit record and enqueue relevant domain events.
7. Return a tenant-safe response.

## 4. Multi-tenancy

Tenants represent independent organizations or workspaces. Every tenant-owned table uses a required `tenant_id` foreign key.

Database design rules:

- A tenant-scoped request must always include and validate `tenant_id`.
- Unique constraints include `tenant_id` where data may repeat across tenants.
- Application queries must be tenant-scoped before data access.
- API keys and sessions must be bound to a tenant or membership.
- Cross-tenant joins or mutations are prohibited.

Row-Level Security is recommended for production. The schema supports it because tenant ownership is explicit, but enabling it should occur with a migration and a constrained database role after application transaction settings are finalized.

## 5. Authentication and Authorization

### 5.1 Users and sessions

Users are global identities. A membership record maps a user to a tenant and assigns one or more roles.

Sessions store a random opaque token hash rather than a reusable raw token. Password reset tokens follow the same rule. API keys store only a hash and expose a masked prefix. Webhook signing secrets must be encrypted at rest because workers need to recover them to create signatures.

### 5.2 RBAC

Authorization uses:

- `roles`
- `permissions`
- `role_permissions`
- `memberships`
- `membership_roles`

Permissions use stable action-resource names, for example `content.entry.create` or `media.asset.delete`. Applications may assign a role to several memberships and permissions to several roles.

### 5.3 Tenant status

Suspended or inactive users, memberships, tenants, or API keys must not authenticate or perform mutations. HTTP-level checks and database constraints are both required.

## 6. Content Model

### 6.1 Content types

Content types are configurable schemas for entries such as article, page, or product. Their fields are stored as JSONB definitions in `content_type_fields`.

Field definitions should include:

- Stable field key
- Field type
- Label and description
- Required status
- Validation rules
- Default value
- Ordering
- Repeatable/localizable flags

The application validates field definitions and entry payloads. A database JSONB payload is intentionally flexible so content fields can evolve without repeated migrations.

### 6.2 Entries and versions

An entry represents the shared identity of a piece of content. Localization is separated into `entry_localizations`.

Version rows capture immutable snapshots of localization data and metadata. Publishing creates or promotes a version, while draft editing creates a new version. A localization has a unique `locale` per entry.

Entry states are:

- `draft`
- `in_review`
- `scheduled`
- `published`
- `archived`

Publication and expiry timestamps are indexed for scheduled worker operations.

### 6.3 Taxonomies

Taxonomies describe grouping systems. Terms support a hierarchy using `parent_id`. Term membership is stored as explicit entry-term relationships.

## 7. Media

Media assets contain storage metadata, MIME type, size, dimensions, and optional alt text. The database stores no binary content.

Uploads use the following conceptual flow:

1. Create an asset record in `media_assets`.
2. Generate a short-lived provider upload URL.
3. Mark upload status after provider verification.
4. Optionally enqueue processing and variant generation.

The media provider and object-storage bucket are configurable. Asset deletion should prefer soft deletion and remove provider objects only after an application safety window.

## 8. Delivery and Async Processing

Webhooks deliver domain events outside the database transaction. Job rows or an external queue may carry payload and retry metadata.

Webhook delivery rules:

- Sign payloads with each endpoint secret, encrypted at rest using an application key held outside PostgreSQL
- Include timestamp and delivery ID headers
- Apply exponential backoff
- Preserve delivery attempt history
- Disable endpoints after a configurable failure threshold

Recommended events include content published, content archived, content deleted, and membership changed.

## 9. E-Commerce Engine

### 9.1 Catalog and variations

`products` hold tenant-owned catalog identities and product-level attributes. A product may have one or more `product_variants`; each variant has a tenant-unique SKU, option selections, and shipping attributes. `product_options` and `product_option_values` define variant dimensions such as size and color. The application validates that a variant's selected option values belong to its product.

Prices are separate, currency-specific records in `product_prices`, with validity windows and optional comparison prices. Monetary amounts use integer minor currency units, not floating-point values. Currency codes are three-letter ISO-style uppercase codes.

### 9.2 Inventory and carts

`inventory_locations`, `inventory_levels`, and append-only `inventory_movements` represent stock by location. Inventory changes and reservations must execute transactionally; a database check prevents negative or over-reserved quantities.

`carts` can belong to a user or an anonymous session. Anonymous session identifiers are stored as hashes. Cart items reference variants and retain a price snapshot for checkout review; the server revalidates price, currency, availability, discounts, tax, and shipping before order placement.

### 9.3 Orders, payments, and fulfillment

`orders` are immutable commercial records with unique tenant order numbers and monetary totals. `order_items` and `order_addresses` preserve product, price, quantity, and address snapshots so later catalog changes do not rewrite order history. `payments` record provider references and lifecycle state only; raw card numbers, CVVs, and provider credentials must never be stored. Provider callbacks are deduplicated using `payment_events`. `refunds`, `shipments`, and `shipment_items` track post-purchase operations.

Order creation, inventory reservation, and payment-intent creation use idempotency and transaction boundaries. Payment-provider webhooks are verified, deduplicated, and processed asynchronously. Tax calculation and payment capture are provider integrations and are not implemented by SQL constraints alone.

Discount codes and applied order discounts are persisted separately. All checkout totals are recalculated server-side; client-submitted prices are untrusted.

## 10. Visual Page Builder

`page_builder_pages` store draft and published layouts as versioned JSON documents. A document has a top-level `version` and ordered `children`; nodes identify a registered widget and contain validated configuration and child nodes. `page_builder_widgets` stores tenant-specific widget registration and JSON Schema configuration. `page_builder_revisions` preserves immutable snapshots for rollback and audit.

The database enforces JSON object shape and schema-version positivity. The application validates document size/depth, allowed widget keys, widget configuration schemas, and publication permissions. Rendering uses an explicit registry of trusted renderers; persisted JSON is data and must never be evaluated as code or arbitrary HTML.

## 11. SEO, GEO, LLMO, and AI Builder

- `seo_metadata` stores localized titles, descriptions, canonical URLs, robots directives, social metadata, and focus terms against tenant-owned entities. `structured_data_templates` define validated JSON-LD templates.
- `geo_profiles` describe market context (country, region, locale, currency, and timezone); `geo_targeting_rules` attach prioritized conditions to content. The server determines the effective profile from trusted request context, not arbitrary client-supplied country claims.
- `llmo_profiles` hold concise answer summaries, key facts, citation URLs, entity relationships, and AI crawler policy. `llmo_visibility_snapshots` store timestamped external visibility observations; these are analytics, not authoritative rankings.
- `ai_prompt_templates` store tenant-configurable prompt and input/output schemas. `ai_generation_runs` track provider/model, lifecycle, token counts, costs, and structured input/output for review.

Provider API keys live in a secret manager or environment, not these tables. AI runs require tenant authorization, provider timeouts, rate/usage limits, output validation, and human review before publishing. Avoid retaining sensitive personal data in prompts and outputs; document retention and deletion behavior before enabling production providers.

## 12. Audit and Observability

Audit logs record actor, tenant, action, entity type, entity ID, IP address, user agent, and before/after metadata.

Recommended operational signals:

- Structured JSON application logs
- Trace and request IDs
- API latency and error metrics
- Database query and connection metrics
- Job queue depth and age
- Webhook success/failure metrics
- Scheduled publication task success

Audit logs are append-only from application code. No user-facing API should allow direct modification or deletion.

## 13. API Contract Principles

Phase 2 HTTP resources should follow these conventions:

- Bearer session or API-key authentication
- Tenant supplied by authenticated membership context
- Cursor or keyset pagination for large collections
- Stable field IDs and slugs
- Consistent `400`, `401`, `403`, `404`, `409`, `422`, and `500` error envelopes
- Idempotency keys for mutation endpoints that may be retried
- `POST`, `PUT`, and `PATCH` behavior documented with explicit partial-update semantics

Public content delivery APIs should have no write operations and should avoid leaking drafts or unpublished data.

## 14. PostgreSQL Schema Summary

The complete initial schema is in [database/schema.sql](../database/schema.sql).

Core table groups:

| Domain | Tables |
|---|---|
| Identity | `users`, `sessions`, `password_reset_tokens`, `api_keys` |
| Tenancy | `tenants`, `memberships`, `membership_roles` |
| Authorization | `roles`, `permissions`, `role_permissions` |
| Content | `content_types`, `content_type_fields`, `entries`, `entry_versions`, `entry_localizations` |
| Taxonomy | `taxonomies`, `taxonomy_terms`, `entry_taxonomy_terms` |
| Media | `media_assets` |
| Delivery | `menus`, `menu_items`, `redirects`, `comments` |
| Integration | `webhook_endpoints`, `webhook_deliveries`, `jobs` |
| Operations | `settings`, `audit_logs` |
| Commerce | `products`, `product_options`, `product_option_values`, `product_variants`, `product_prices`, inventory tables, `carts`, `cart_items`, `orders`, `order_items`, `order_addresses`, `payments`, `payment_events`, `refunds`, shipment tables, discount tables |
| Page builder | `page_builder_widgets`, `page_builder_pages`, `page_builder_revisions` |
| Discovery and AI | `seo_metadata`, `structured_data_templates`, `geo_profiles`, `geo_targeting_rules`, `llmo_profiles`, `llmo_visibility_snapshots`, `ai_prompt_templates`, `ai_generation_runs` |

### 14.1 Key indexes

The schema includes indexes for:

- Tenant and status filtering
- Slug and locale uniqueness
- Membership and role lookup
- Scheduled publication
- Product JSONB attribute filtering
- Term hierarchy and entry membership
- Asset ordering and deletion
- Webhook delivery retry processing
- Audit entity and actor lookup
- Job queue execution
- Commerce checkout, order history, payment callbacks, and inventory movements
- Builder revision lookup and AI-generation queue processing

### 14.2 Data integrity rules

- Foreign keys prevent orphaned tenant-owned records.
- Unique constraints include tenant identity where tenant-local values are valid.
- `CHECK` constraints reject empty slugs and invalid state combinations.
- JSONB fields require valid JSON and application-side schema validation.
- Default and updated timestamps use database/server defaults.
- A shared trigger automatically updates `updated_at` for tables that need it.
- Monetary values use integer minor units with currency stored alongside them.
- Order item and address snapshots preserve checkout-time values.
- Payment records contain provider references and statuses, never raw card data.
- Tenant-scoped foreign keys prevent cross-tenant references between related domain records.
- Page-builder JSON is validated by trusted application schemas and renderer registries.

## 15. Deployment Baseline

Recommended runtime:

- PostgreSQL 15 or newer
- PHP 8.2+ and Laravel API
- Node.js 20.11+ for the Next.js and NestJS workspaces
- Docker Compose for local application, PostgreSQL, and optional Redis services
- TLS for database connections
- Managed or private object storage
- Separate migration role and application role
- Least-privilege application database user
- Automated encrypted backups with restore testing
- Migration checksum/version tracking
- Secret manager for database credentials and signing keys

The application and database should share no superuser credentials. Migration execution is a separate deployment step.

## 16. Security Requirements

- Password hashes use Argon2id or an equivalent approved password KDF.
- Sessions, reset tokens, API-key secrets, and webhook secrets are never stored in plaintext.
- CSRF protection is required for browser cookie authentication.
- CORS and trusted origins are explicit allowlists.
- File uploads require allowlists and post-upload validation.
- Signed URLs expire quickly.
- Login and password reset responses avoid account-existence disclosure.
- Audit records do not store plaintext secrets.
- Backups and logs are access-controlled and retained by policy.
- Tenant deletion follows a documented retention and purge process.
- Commerce callbacks verify provider signatures and idempotency before changing order/payment state.
- AI provider credentials and payment credentials are held outside the database.
- Page layouts and generated output are sanitized/validated and rendered without executing persisted code.

## 17. Phase 2 Foundation and Boundaries

Phase 2 creates a monorepo containing `apps/api` (Laravel), `apps/web` (Next.js), and `apps/ai-service` (NestJS), with local Docker configuration. It implements the first Laravel auth endpoints, opaque bearer sessions, tenant provisioning/context, role and permission checks, and a minimal web login flow. It does not implement commerce checkout, a visual editor UI, AI provider integrations, or production payment processing.

The initial authentication transport is an opaque bearer token, whose SHA-256 hash is stored in `sessions`. Production browser applications should exchange it through an HttpOnly, Secure, SameSite cookie at the web boundary rather than exposing it to persistent browser storage. Registration bootstraps a tenant and its initial owner role. Role permissions are tenant-scoped and enforced on every protected API request.

## 18. Phase 4 Commerce Boundaries

Phase 4 adds the first functional commerce vertical slice:

- Tenant-scoped product and variant management
- Currency-specific minor-unit prices
- Inventory locations, levels, reservations, and append-only movements
- Guest and registered shopping carts
- Server-calculated subtotal, discount, tax, and shipping totals
- Idempotent checkout and order creation
- Payment-adapter dispatch for Stripe, PayPal, local test, and Cash on Delivery
- Signature- and event-ID-checked payment webhooks
- Order, invoice, shipment, and refund records
- Admin catalog, discount, inventory, and order controls
- Storefront catalog, cart, and checkout surfaces

External Stripe and PayPal SDKs remain provider credentials and redirects, not application secrets. Real tax/rate-provider configuration, payout reconciliation, carrier integration, invoice PDF generation, and PCI-sensitive payment details remain provider/configuration work outside the baseline endpoint contract.

## 19. Phase 5 CMS and Media Boundaries

Phase 5 adds functional content and media capabilities:

- Custom content types with tenant-defined fields and dynamic field definitions
- Blog/page/custom entry records with localized rich, structured, or block content
- Author and editor attribution on entries and revisions
- Draft, review, scheduled, published, and archived entry lifecycle states
- Immutable entry revision snapshots and explicit restoration
- Reusable content blocks with tenant-local slugs and layouts
- Media upload metadata, search, soft deletion, alt text, and captions
- Server-side image derivatives for thumbnails and WebP/AVIF optimization
- Automatic dimensions, MIME type, byte size, and file checksum metadata
- Tenant-scoped media and derivative delivery

Rich text is persisted as data and must be sanitized by the rendering application. Image transformation requires GD or a compatible image provider in the API runtime. Object storage, CDN delivery, EXIF stripping requirements, virus scanning, and background transcoding are deployment integrations outside the baseline database contract.

## 20. Phase 6 SEO, GEO, LLMO, and AIO Boundaries

Phase 6 provides tenant-scoped optimization APIs and dashboard tools:

- Dynamic localized SEO metadata and canonical JSON-LD template records
- XML sitemap and `robots.txt` generation
- Dynamic `llms.txt` generation with published-only semantic chunk rules
- Redirect CRUD and redirect resolution
- Technical SEO audit scores and actionable findings
- GEO profiles, entity authority records, and question/intent analysis
- LLMO semantic chunk generation and external visibility snapshots
- NestJS assistant endpoints for extractive answers, question analysis, chunking, and audits
- Laravel orchestration that persists assistant sessions and messages
- Next.js optimization dashboard and public discovery-document proxies

The baseline assistant is deterministic/extractive and does not claim generative model access. Production providers require credential configuration, tenant policy, citation grounding, retention controls, prompt injection defenses, and human review.

## 21. Remaining Product Decisions

The master requirements document was not present in the repository when this architecture was updated. Confirm its detailed acceptance criteria before implementing the later modules, especially tax providers, payment providers, product option rules, tax/shipping calculation, page-builder widget contract, GEO source data, LLM visibility providers, AI data retention, and tenant deletion policy. This schema is the proposed baseline, not a substitute for provider-specific compliance review.
