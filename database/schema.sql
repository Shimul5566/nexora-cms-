-- Nexora CMS PostgreSQL schema
-- Target: PostgreSQL 15+

BEGIN;

CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS citext;

CREATE TABLE tenants (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    name varchar(200) NOT NULL,
    slug citext NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'suspended', 'archived')),
    settings jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT tenants_slug_unique UNIQUE (slug),
    CONSTRAINT tenants_slug_not_blank CHECK (btrim(slug::text) <> '')
);

CREATE TABLE users (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    email citext NOT NULL,
    display_name varchar(200) NOT NULL,
    password_hash text,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'disabled', 'pending')),
    email_verified_at timestamptz,
    last_login_at timestamptz,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT users_email_unique UNIQUE (email)
);

CREATE TABLE roles (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(100) NOT NULL,
    slug citext NOT NULL,
    description text,
    is_system boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT roles_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT roles_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT roles_slug_not_blank CHECK (btrim(slug::text) <> '')
);

CREATE TABLE permissions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    action varchar(100) NOT NULL,
    resource varchar(100) NOT NULL,
    description text,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT permissions_tenant_action_resource_unique UNIQUE (tenant_id, action, resource),
    CONSTRAINT permissions_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE role_permissions (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    role_id uuid NOT NULL,
    permission_id uuid NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT role_permissions_role_fk FOREIGN KEY (tenant_id, role_id)
        REFERENCES roles(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT role_permissions_permission_fk FOREIGN KEY (tenant_id, permission_id)
        REFERENCES permissions(tenant_id, id) ON DELETE CASCADE
);

CREATE TABLE memberships (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'invited', 'disabled')),
    invited_by uuid REFERENCES users(id) ON DELETE SET NULL,
    joined_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT memberships_tenant_user_unique UNIQUE (tenant_id, user_id),
    CONSTRAINT memberships_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE membership_roles (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    membership_id uuid NOT NULL,
    role_id uuid NOT NULL,
    PRIMARY KEY (membership_id, role_id),
    CONSTRAINT membership_roles_membership_fk FOREIGN KEY (tenant_id, membership_id)
        REFERENCES memberships(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT membership_roles_role_fk FOREIGN KEY (tenant_id, role_id)
        REFERENCES roles(tenant_id, id) ON DELETE CASCADE
);

CREATE TABLE sessions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    tenant_id uuid REFERENCES tenants(id) ON DELETE CASCADE,
    token_hash text NOT NULL,
    ip_address inet,
    user_agent text,
    expires_at timestamptz NOT NULL,
    revoked_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at timestamptz,
    CONSTRAINT sessions_token_hash_unique UNIQUE (token_hash)
);

CREATE TABLE password_reset_tokens (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash text NOT NULL,
    expires_at timestamptz NOT NULL,
    used_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT password_reset_tokens_hash_unique UNIQUE (token_hash)
);

CREATE TABLE api_keys (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    key_hash text NOT NULL,
    key_prefix varchar(20) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'revoked')),
    expires_at timestamptz,
    last_used_at timestamptz,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at timestamptz,
    CONSTRAINT api_keys_hash_unique UNIQUE (key_hash)
);

CREATE TABLE content_types (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    slug citext NOT NULL,
    description text,
    icon varchar(100),
    is_singleton boolean NOT NULL DEFAULT false,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'archived')),
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT content_types_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT content_types_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT content_types_slug_not_blank CHECK (btrim(slug::text) <> '')
);

CREATE TABLE content_type_fields (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    content_type_id uuid NOT NULL,
    key varchar(100) NOT NULL,
    label varchar(200) NOT NULL,
    field_type varchar(50) NOT NULL,
    description text,
    required boolean NOT NULL DEFAULT false,
    localized boolean NOT NULL DEFAULT false,
    repeatable boolean NOT NULL DEFAULT false,
    position integer NOT NULL DEFAULT 0,
    validation jsonb NOT NULL DEFAULT '{}'::jsonb,
    options jsonb NOT NULL DEFAULT '{}'::jsonb,
    default_value jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT content_type_fields_type_fk FOREIGN KEY (tenant_id, content_type_id)
        REFERENCES content_types(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT content_type_fields_key_unique UNIQUE (tenant_id, content_type_id, key),
    CONSTRAINT content_type_fields_position_check CHECK (position >= 0)
);

CREATE TABLE entries (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    content_type_id uuid NOT NULL,
    slug citext,
    status varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'in_review', 'scheduled', 'published', 'archived')),
    publish_at timestamptz,
    unpublish_at timestamptz,
    published_at timestamptz,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    updated_by uuid REFERENCES users(id) ON DELETE SET NULL,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT entries_content_type_fk FOREIGN KEY (tenant_id, content_type_id)
        REFERENCES content_types(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT entries_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT entries_slug_not_blank CHECK (slug IS NULL OR btrim(slug::text) <> ''),
    CONSTRAINT entries_publish_range_check CHECK (unpublish_at IS NULL OR publish_at IS NULL OR unpublish_at > publish_at)
);

CREATE UNIQUE INDEX entries_tenant_content_type_slug_unique
    ON entries(tenant_id, content_type_id, slug)
    WHERE slug IS NOT NULL;

CREATE TABLE entry_versions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entry_id uuid NOT NULL,
    locale varchar(35) NOT NULL,
    version_number integer NOT NULL,
    data jsonb NOT NULL DEFAULT '{}'::jsonb,
    change_note text,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT entry_versions_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT entry_versions_unique UNIQUE (entry_id, locale, version_number),
    CONSTRAINT entry_versions_tenant_entry_id_unique UNIQUE (tenant_id, entry_id, id),
    CONSTRAINT entry_versions_number_check CHECK (version_number > 0),
    CONSTRAINT entry_versions_locale_not_blank CHECK (btrim(locale) <> '')
);

CREATE TABLE entry_localizations (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entry_id uuid NOT NULL,
    locale varchar(35) NOT NULL,
    slug citext,
    title varchar(500),
    data jsonb NOT NULL DEFAULT '{}'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'in_review', 'published', 'archived')),
    published_version_id uuid,
    published_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT entry_localizations_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT entry_localizations_published_version_fk FOREIGN KEY (tenant_id, entry_id, published_version_id)
        REFERENCES entry_versions(tenant_id, entry_id, id) ON DELETE RESTRICT,
    CONSTRAINT entry_localizations_unique UNIQUE (entry_id, locale),
    CONSTRAINT entry_localizations_locale_not_blank CHECK (btrim(locale) <> '')
);

CREATE TABLE taxonomies (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    slug citext NOT NULL,
    description text,
    hierarchical boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT taxonomies_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT taxonomies_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT taxonomies_slug_not_blank CHECK (btrim(slug::text) <> '')
);

CREATE TABLE taxonomy_terms (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    taxonomy_id uuid NOT NULL,
    parent_id uuid,
    name varchar(200) NOT NULL,
    slug citext NOT NULL,
    description text,
    position integer NOT NULL DEFAULT 0,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT taxonomy_terms_taxonomy_fk FOREIGN KEY (tenant_id, taxonomy_id)
        REFERENCES taxonomies(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT taxonomy_terms_parent_fk FOREIGN KEY (tenant_id, taxonomy_id, parent_id)
        REFERENCES taxonomy_terms(tenant_id, taxonomy_id, id) ON DELETE CASCADE,
    CONSTRAINT taxonomy_terms_unique UNIQUE (tenant_id, taxonomy_id, slug),
    CONSTRAINT taxonomy_terms_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT taxonomy_terms_tenant_taxonomy_id_unique UNIQUE (tenant_id, taxonomy_id, id),
    CONSTRAINT taxonomy_terms_slug_not_blank CHECK (btrim(slug::text) <> ''),
    CONSTRAINT taxonomy_terms_position_check CHECK (position >= 0)
);

CREATE TABLE entry_taxonomy_terms (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entry_id uuid NOT NULL,
    term_id uuid NOT NULL,
    PRIMARY KEY (entry_id, term_id),
    CONSTRAINT entry_taxonomy_terms_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT entry_taxonomy_terms_term_fk FOREIGN KEY (tenant_id, term_id)
        REFERENCES taxonomy_terms(tenant_id, id) ON DELETE CASCADE
);

CREATE TABLE media_assets (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    filename varchar(255) NOT NULL,
    original_filename varchar(255) NOT NULL,
    mime_type varchar(150) NOT NULL,
    byte_size bigint NOT NULL,
    width integer,
    height integer,
    duration_seconds numeric(12,3),
    storage_provider varchar(50) NOT NULL,
    storage_key text NOT NULL,
    public_url text,
    alt_text text,
    caption text,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'uploaded', 'processing', 'ready', 'failed', 'deleted')),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    uploaded_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT media_assets_storage_unique UNIQUE (tenant_id, storage_provider, storage_key),
    CONSTRAINT media_assets_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT media_assets_size_check CHECK (byte_size >= 0),
    CONSTRAINT media_assets_dimensions_check CHECK (
        (width IS NULL AND height IS NULL) OR
        (width >= 0 AND height >= 0)
    )
);

CREATE TABLE media_derivatives (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    media_asset_id uuid NOT NULL,
    derivative_type varchar(30) NOT NULL CHECK (derivative_type IN ('thumbnail', 'small', 'medium', 'large', 'webp', 'avif', 'custom')),
    width integer,
    height integer,
    mime_type varchar(150) NOT NULL,
    byte_size bigint NOT NULL DEFAULT 0 CHECK (byte_size >= 0),
    storage_provider varchar(50) NOT NULL,
    storage_key text NOT NULL,
    public_url text,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'ready', 'failed')),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT media_derivatives_asset_tenant_fk FOREIGN KEY (tenant_id, media_asset_id)
        REFERENCES media_assets(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT media_derivatives_asset_type_unique UNIQUE (tenant_id, media_asset_id, derivative_type)
);

CREATE TABLE reusable_content_blocks (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(200) NOT NULL,
    slug citext NOT NULL,
    description text,
    category varchar(100),
    block_layout jsonb NOT NULL DEFAULT '{"version":1,"children":[]}'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'archived')),
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    updated_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT reusable_content_blocks_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT reusable_content_blocks_layout_object CHECK (jsonb_typeof(block_layout) = 'object')
);

CREATE TABLE comments (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entry_id uuid NOT NULL,
    parent_id uuid,
    author_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
    author_name varchar(200),
    author_email citext,
    body text NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'approved', 'rejected', 'spam', 'deleted')),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT comments_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT comments_parent_fk FOREIGN KEY (tenant_id, entry_id, parent_id)
        REFERENCES comments(tenant_id, entry_id, id) ON DELETE CASCADE,
    CONSTRAINT comments_tenant_entry_id_unique UNIQUE (tenant_id, entry_id, id),
    CONSTRAINT comments_body_not_blank CHECK (btrim(body) <> ''),
    CONSTRAINT comments_author_check CHECK (
        author_user_id IS NOT NULL OR
        (author_name IS NOT NULL AND btrim(author_name) <> '')
    )
);

CREATE TABLE menus (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    slug citext NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'archived')),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT menus_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT menus_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE menu_items (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    menu_id uuid NOT NULL,
    parent_id uuid,
    entry_id uuid,
    label varchar(200) NOT NULL,
    url text,
    position integer NOT NULL DEFAULT 0,
    target varchar(20) NOT NULL DEFAULT '_self'
        CHECK (target IN ('_self', '_blank')),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT menu_items_menu_fk FOREIGN KEY (tenant_id, menu_id)
        REFERENCES menus(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT menu_items_parent_fk FOREIGN KEY (tenant_id, menu_id, parent_id)
        REFERENCES menu_items(tenant_id, menu_id, id) ON DELETE CASCADE,
    CONSTRAINT menu_items_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT menu_items_tenant_menu_id_unique UNIQUE (tenant_id, menu_id, id),
    CONSTRAINT menu_items_position_check CHECK (position >= 0),
    CONSTRAINT menu_items_destination_check CHECK (entry_id IS NOT NULL OR (url IS NOT NULL AND btrim(url) <> ''))
);

CREATE TABLE redirects (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    source_path text NOT NULL,
    destination text NOT NULL,
    status_code integer NOT NULL DEFAULT 301
        CHECK (status_code IN (301, 302, 307, 308)),
    active boolean NOT NULL DEFAULT true,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT redirects_tenant_source_unique UNIQUE (tenant_id, source_path)
);

CREATE TABLE settings (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    key varchar(200) NOT NULL,
    value jsonb NOT NULL,
    is_public boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT settings_tenant_key_unique UNIQUE (tenant_id, key),
    CONSTRAINT settings_key_not_blank CHECK (btrim(key) <> '')
);

CREATE TABLE webhook_endpoints (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    url text NOT NULL,
    secret_ciphertext text NOT NULL,
    events jsonb NOT NULL DEFAULT '[]'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'disabled')),
    consecutive_failures integer NOT NULL DEFAULT 0,
    last_success_at timestamptz,
    last_failure_at timestamptz,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT webhook_events_array_check CHECK (jsonb_typeof(events) = 'array'),
    CONSTRAINT webhook_failures_check CHECK (consecutive_failures >= 0),
    CONSTRAINT webhook_endpoints_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE webhook_deliveries (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    endpoint_id uuid NOT NULL,
    event_type varchar(150) NOT NULL,
    payload jsonb NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'delivered', 'failed')),
    attempt_count integer NOT NULL DEFAULT 0,
    response_status integer,
    response_body text,
    next_attempt_at timestamptz,
    delivered_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT webhook_deliveries_endpoint_fk FOREIGN KEY (tenant_id, endpoint_id)
        REFERENCES webhook_endpoints(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT webhook_attempt_count_check CHECK (attempt_count >= 0)
);

CREATE TABLE jobs (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid REFERENCES tenants(id) ON DELETE CASCADE,
    type varchar(150) NOT NULL,
    queue varchar(100) NOT NULL DEFAULT 'default',
    payload jsonb NOT NULL DEFAULT '{}'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'running', 'completed', 'failed', 'cancelled')),
    priority integer NOT NULL DEFAULT 100,
    attempt_count integer NOT NULL DEFAULT 0,
    max_attempts integer NOT NULL DEFAULT 5,
    scheduled_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at timestamptz,
    completed_at timestamptz,
    failed_at timestamptz,
    last_error text,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT jobs_attempt_check CHECK (attempt_count >= 0 AND attempt_count <= max_attempts),
    CONSTRAINT jobs_max_attempts_check CHECK (max_attempts > 0)
);

CREATE TABLE audit_logs (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid REFERENCES tenants(id) ON DELETE SET NULL,
    actor_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
    action varchar(150) NOT NULL,
    entity_type varchar(150) NOT NULL,
    entity_id uuid,
    ip_address inet,
    user_agent text,
    before_data jsonb,
    after_data jsonb,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- E-commerce catalog, inventory, checkout, orders, and payment records.
CREATE TABLE products (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(250) NOT NULL,
    slug citext NOT NULL,
    description text,
    product_type varchar(20) NOT NULL DEFAULT 'physical'
        CHECK (product_type IN ('physical', 'digital', 'service')),
    status varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'active', 'archived')),
    brand varchar(200),
    attributes jsonb NOT NULL DEFAULT '{}'::jsonb,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at timestamptz,
    CONSTRAINT products_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT products_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT products_slug_not_blank CHECK (btrim(slug::text) <> '')
);

CREATE TABLE product_options (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    product_id uuid NOT NULL,
    name varchar(100) NOT NULL,
    position integer NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT product_options_product_fk FOREIGN KEY (tenant_id, product_id)
        REFERENCES products(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT product_options_product_name_unique UNIQUE (product_id, name),
    CONSTRAINT product_options_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT product_options_position_check CHECK (position >= 0)
);

CREATE TABLE product_option_values (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    product_option_id uuid NOT NULL,
    value varchar(150) NOT NULL,
    position integer NOT NULL DEFAULT 0,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT product_option_values_option_fk FOREIGN KEY (tenant_id, product_option_id)
        REFERENCES product_options(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT product_option_values_unique UNIQUE (product_option_id, value),
    CONSTRAINT product_option_values_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT product_option_values_position_check CHECK (position >= 0)
);

CREATE TABLE product_variants (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    product_id uuid NOT NULL,
    sku citext NOT NULL,
    barcode varchar(100),
    title varchar(250),
    option_values jsonb NOT NULL DEFAULT '{}'::jsonb,
    weight_grams integer,
    requires_shipping boolean NOT NULL DEFAULT true,
    is_default boolean NOT NULL DEFAULT false,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'archived')),
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT product_variants_product_fk FOREIGN KEY (tenant_id, product_id)
        REFERENCES products(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT product_variants_tenant_sku_unique UNIQUE (tenant_id, sku),
    CONSTRAINT product_variants_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT product_variants_tenant_product_id_unique UNIQUE (tenant_id, product_id, id),
    CONSTRAINT product_variants_sku_not_blank CHECK (btrim(sku::text) <> ''),
    CONSTRAINT product_variants_weight_check CHECK (weight_grams IS NULL OR weight_grams >= 0),
    CONSTRAINT product_variants_options_object_check CHECK (jsonb_typeof(option_values) = 'object')
);

CREATE TABLE product_variant_option_values (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    variant_id uuid NOT NULL,
    option_value_id uuid NOT NULL,
    PRIMARY KEY (variant_id, option_value_id),
    CONSTRAINT product_variant_option_values_variant_fk FOREIGN KEY (tenant_id, variant_id)
        REFERENCES product_variants(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT product_variant_option_values_value_fk FOREIGN KEY (tenant_id, option_value_id)
        REFERENCES product_option_values(tenant_id, id) ON DELETE CASCADE
);

CREATE TABLE product_prices (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    variant_id uuid NOT NULL,
    currency char(3) NOT NULL,
    amount_minor bigint NOT NULL,
    compare_at_minor bigint,
    active_from timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    active_until timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT product_prices_variant_fk FOREIGN KEY (tenant_id, variant_id)
        REFERENCES product_variants(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT product_prices_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT product_prices_amount_check CHECK (amount_minor >= 0),
    CONSTRAINT product_prices_compare_at_check CHECK (compare_at_minor IS NULL OR compare_at_minor >= amount_minor),
    CONSTRAINT product_prices_period_check CHECK (active_until IS NULL OR active_until > active_from),
    CONSTRAINT product_prices_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE inventory_locations (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    code citext NOT NULL,
    address jsonb NOT NULL DEFAULT '{}'::jsonb,
    active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT inventory_locations_tenant_code_unique UNIQUE (tenant_id, code),
    CONSTRAINT inventory_locations_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE inventory_levels (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    location_id uuid NOT NULL,
    variant_id uuid NOT NULL,
    quantity_on_hand integer NOT NULL DEFAULT 0,
    quantity_reserved integer NOT NULL DEFAULT 0,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (location_id, variant_id),
    CONSTRAINT inventory_levels_location_fk FOREIGN KEY (tenant_id, location_id)
        REFERENCES inventory_locations(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT inventory_levels_variant_fk FOREIGN KEY (tenant_id, variant_id)
        REFERENCES product_variants(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT inventory_levels_quantity_check CHECK (
        quantity_on_hand >= 0 AND quantity_reserved >= 0 AND quantity_reserved <= quantity_on_hand
    )
);

CREATE TABLE inventory_movements (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    location_id uuid NOT NULL,
    variant_id uuid NOT NULL,
    quantity_delta integer NOT NULL,
    reason varchar(30) NOT NULL
        CHECK (reason IN ('receipt', 'sale', 'return', 'adjustment', 'reservation', 'release')),
    reference_type varchar(50),
    reference_id uuid,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT inventory_movements_location_fk FOREIGN KEY (tenant_id, location_id)
        REFERENCES inventory_locations(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT inventory_movements_variant_fk FOREIGN KEY (tenant_id, variant_id)
        REFERENCES product_variants(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT inventory_movements_nonzero_check CHECK (quantity_delta <> 0)
);

CREATE TABLE carts (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id uuid REFERENCES users(id) ON DELETE SET NULL,
    session_key_hash text,
    currency char(3) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'converted', 'abandoned', 'expired')),
    expires_at timestamptz,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT carts_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT carts_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT carts_owner_check CHECK (user_id IS NOT NULL OR session_key_hash IS NOT NULL)
);

CREATE TABLE cart_items (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    cart_id uuid NOT NULL,
    variant_id uuid NOT NULL,
    quantity integer NOT NULL,
    price_minor bigint NOT NULL,
    currency char(3) NOT NULL,
    attributes jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT cart_items_cart_fk FOREIGN KEY (tenant_id, cart_id)
        REFERENCES carts(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT cart_items_variant_fk FOREIGN KEY (tenant_id, variant_id)
        REFERENCES product_variants(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT cart_items_quantity_check CHECK (quantity > 0),
    CONSTRAINT cart_items_price_check CHECK (price_minor >= 0),
    CONSTRAINT cart_items_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT cart_items_variant_unique UNIQUE (cart_id, variant_id)
);

CREATE TABLE orders (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_number varchar(50) NOT NULL,
    user_id uuid REFERENCES users(id) ON DELETE SET NULL,
    cart_id uuid,
    email citext NOT NULL,
    status varchar(25) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'confirmed', 'processing', 'partially_fulfilled', 'fulfilled', 'cancelled', 'refunded')),
    payment_status varchar(20) NOT NULL DEFAULT 'unpaid'
        CHECK (payment_status IN ('unpaid', 'authorized', 'partially_paid', 'paid', 'partially_refunded', 'refunded', 'failed')),
    fulfillment_status varchar(20) NOT NULL DEFAULT 'unfulfilled'
        CHECK (fulfillment_status IN ('unfulfilled', 'partially_fulfilled', 'fulfilled', 'returned')),
    currency char(3) NOT NULL,
    subtotal_minor bigint NOT NULL,
    discount_minor bigint NOT NULL DEFAULT 0,
    tax_minor bigint NOT NULL DEFAULT 0,
    shipping_minor bigint NOT NULL DEFAULT 0,
    total_minor bigint NOT NULL,
    customer_note text,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    placed_at timestamptz,
    cancelled_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT orders_tenant_number_unique UNIQUE (tenant_id, order_number),
    CONSTRAINT orders_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT orders_cart_fk FOREIGN KEY (tenant_id, cart_id)
        REFERENCES carts(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT orders_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT orders_amounts_check CHECK (
        subtotal_minor >= 0 AND discount_minor >= 0 AND tax_minor >= 0 AND
        shipping_minor >= 0 AND total_minor >= 0 AND discount_minor <= subtotal_minor AND
        total_minor = subtotal_minor - discount_minor + tax_minor + shipping_minor
    )
);

CREATE TABLE order_items (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    product_id uuid,
    variant_id uuid,
    sku varchar(100),
    product_name varchar(250) NOT NULL,
    variant_name varchar(250),
    quantity integer NOT NULL,
    unit_price_minor bigint NOT NULL,
    discount_minor bigint NOT NULL DEFAULT 0,
    tax_minor bigint NOT NULL DEFAULT 0,
    total_minor bigint NOT NULL,
    product_snapshot jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT order_items_order_fk FOREIGN KEY (tenant_id, order_id)
        REFERENCES orders(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT order_items_product_fk FOREIGN KEY (tenant_id, product_id)
        REFERENCES products(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT order_items_variant_fk FOREIGN KEY (tenant_id, product_id, variant_id)
        REFERENCES product_variants(tenant_id, product_id, id) ON DELETE RESTRICT,
    CONSTRAINT order_items_tenant_order_id_unique UNIQUE (tenant_id, order_id, id),
    CONSTRAINT order_items_product_variant_check CHECK (product_id IS NOT NULL OR variant_id IS NULL),
    CONSTRAINT order_items_quantity_check CHECK (quantity > 0),
    CONSTRAINT order_items_amounts_check CHECK (
        unit_price_minor >= 0 AND discount_minor >= 0 AND tax_minor >= 0 AND total_minor >= 0 AND
        total_minor = unit_price_minor * quantity - discount_minor + tax_minor
    )
);

CREATE TABLE order_addresses (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    address_type varchar(12) NOT NULL CHECK (address_type IN ('billing', 'shipping')),
    recipient_name varchar(200) NOT NULL,
    company varchar(200),
    phone varchar(50),
    address_line_1 varchar(250) NOT NULL,
    address_line_2 varchar(250),
    locality varchar(150),
    region varchar(150),
    postal_code varchar(40),
    country_code char(2) NOT NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT order_addresses_order_fk FOREIGN KEY (tenant_id, order_id)
        REFERENCES orders(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT order_addresses_type_unique UNIQUE (order_id, address_type),
    CONSTRAINT order_addresses_country_check CHECK (country_code ~ '^[A-Z]{2}$')
);

CREATE TABLE payments (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    provider varchar(80) NOT NULL,
    provider_payment_id varchar(200),
    idempotency_key varchar(200),
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'requires_action', 'authorized', 'captured', 'partially_refunded', 'refunded', 'failed', 'cancelled')),
    currency char(3) NOT NULL,
    amount_minor bigint NOT NULL,
    captured_minor bigint NOT NULL DEFAULT 0,
    refunded_minor bigint NOT NULL DEFAULT 0,
    failure_code varchar(100),
    failure_message text,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT payments_order_fk FOREIGN KEY (tenant_id, order_id)
        REFERENCES orders(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT payments_amounts_check CHECK (
        amount_minor >= 0 AND captured_minor >= 0 AND refunded_minor >= 0 AND
        refunded_minor <= captured_minor AND captured_minor <= amount_minor
    ),
    CONSTRAINT payments_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
    CONSTRAINT payments_idempotency_unique UNIQUE (tenant_id, provider, idempotency_key),
    CONSTRAINT payments_provider_payment_unique UNIQUE (tenant_id, provider, provider_payment_id),
    CONSTRAINT payments_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE refunds (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    payment_id uuid NOT NULL,
    provider_refund_id varchar(200),
    amount_minor bigint NOT NULL,
    reason text,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'succeeded', 'failed', 'cancelled')),
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT refunds_payment_fk FOREIGN KEY (tenant_id, payment_id)
        REFERENCES payments(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT refunds_amount_check CHECK (amount_minor > 0),
    CONSTRAINT refunds_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE payment_events (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    payment_id uuid,
    provider varchar(80) NOT NULL,
    provider_event_id varchar(200) NOT NULL,
    event_type varchar(150) NOT NULL,
    payload jsonb NOT NULL,
    processed_at timestamptz,
    processing_error text,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT payment_events_provider_event_unique UNIQUE (tenant_id, provider, provider_event_id),
    CONSTRAINT payment_events_payment_fk FOREIGN KEY (tenant_id, payment_id)
        REFERENCES payments(tenant_id, id) ON DELETE RESTRICT
);

CREATE TABLE shipments (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    carrier varchar(100),
    tracking_number varchar(200),
    tracking_url text,
    status varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'shipped', 'in_transit', 'delivered', 'exception', 'returned', 'cancelled')),
    shipped_at timestamptz,
    delivered_at timestamptz,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT shipments_order_fk FOREIGN KEY (tenant_id, order_id)
        REFERENCES orders(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT shipments_tenant_order_id_unique UNIQUE (tenant_id, order_id, id)
);

CREATE TABLE shipment_items (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    shipment_id uuid NOT NULL,
    order_item_id uuid NOT NULL,
    quantity integer NOT NULL,
    PRIMARY KEY (shipment_id, order_item_id),
    CONSTRAINT shipment_items_shipment_fk FOREIGN KEY (tenant_id, order_id, shipment_id)
        REFERENCES shipments(tenant_id, order_id, id) ON DELETE CASCADE,
    CONSTRAINT shipment_items_order_item_fk FOREIGN KEY (tenant_id, order_id, order_item_id)
        REFERENCES order_items(tenant_id, order_id, id) ON DELETE RESTRICT,
    CONSTRAINT shipment_items_quantity_check CHECK (quantity > 0)
);

CREATE TABLE discount_codes (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    code citext NOT NULL,
    discount_type varchar(12) NOT NULL CHECK (discount_type IN ('percentage', 'fixed_amount')),
    value numeric(12,4) NOT NULL,
    currency char(3),
    minimum_subtotal_minor bigint NOT NULL DEFAULT 0,
    usage_limit integer,
    usage_count integer NOT NULL DEFAULT 0,
    starts_at timestamptz,
    ends_at timestamptz,
    active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT discount_codes_tenant_code_unique UNIQUE (tenant_id, code),
    CONSTRAINT discount_codes_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT discount_codes_value_check CHECK (value > 0),
    CONSTRAINT discount_codes_usage_check CHECK (usage_count >= 0 AND (usage_limit IS NULL OR usage_limit >= usage_count)),
    CONSTRAINT discount_codes_period_check CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at),
    CONSTRAINT discount_codes_currency_check CHECK (currency IS NULL OR currency ~ '^[A-Z]{3}$')
);

CREATE TABLE order_discounts (
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT,
    order_id uuid NOT NULL,
    discount_code_id uuid,
    code_snapshot varchar(100) NOT NULL,
    amount_minor bigint NOT NULL,
    PRIMARY KEY (order_id, code_snapshot),
    CONSTRAINT order_discounts_order_fk FOREIGN KEY (tenant_id, order_id)
        REFERENCES orders(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT order_discounts_code_fk FOREIGN KEY (tenant_id, discount_code_id)
        REFERENCES discount_codes(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT order_discounts_amount_check CHECK (amount_minor >= 0)
);

-- Visual page builder documents are versioned, schema-validated JSON layouts.
CREATE TABLE page_builder_widgets (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    widget_key citext NOT NULL,
    name varchar(150) NOT NULL,
    configuration_schema jsonb NOT NULL DEFAULT '{}'::jsonb,
    renderer varchar(200) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'disabled')),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT page_builder_widgets_key_unique UNIQUE (tenant_id, widget_key),
    CONSTRAINT page_builder_widgets_schema_object CHECK (jsonb_typeof(configuration_schema) = 'object')
);

CREATE TABLE page_builder_pages (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entry_id uuid,
    slug citext NOT NULL,
    locale varchar(35) NOT NULL DEFAULT 'en',
    title varchar(250) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'in_review', 'published', 'archived')),
    draft_layout jsonb NOT NULL DEFAULT '{"version":1,"children":[]}'::jsonb,
    published_layout jsonb,
    layout_schema_version integer NOT NULL DEFAULT 1,
    published_at timestamptz,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    updated_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT page_builder_pages_entry_fk FOREIGN KEY (tenant_id, entry_id)
        REFERENCES entries(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT page_builder_pages_slug_locale_unique UNIQUE (tenant_id, slug, locale),
    CONSTRAINT page_builder_pages_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT page_builder_pages_layout_object CHECK (jsonb_typeof(draft_layout) = 'object'),
    CONSTRAINT page_builder_pages_published_layout_object CHECK (
        published_layout IS NULL OR jsonb_typeof(published_layout) = 'object'
    ),
    CONSTRAINT page_builder_pages_schema_version_check CHECK (layout_schema_version > 0)
);

CREATE TABLE page_builder_revisions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    page_id uuid NOT NULL,
    revision_number integer NOT NULL,
    layout jsonb NOT NULL,
    change_note text,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT page_builder_revisions_page_fk FOREIGN KEY (tenant_id, page_id)
        REFERENCES page_builder_pages(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT page_builder_revisions_unique UNIQUE (page_id, revision_number),
    CONSTRAINT page_builder_revisions_tenant_page_id_unique UNIQUE (tenant_id, page_id, id),
    CONSTRAINT page_builder_revisions_number_check CHECK (revision_number > 0),
    CONSTRAINT page_builder_revisions_layout_object CHECK (jsonb_typeof(layout) = 'object')
);

CREATE TABLE theme_settings (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    preset_name varchar(100) NOT NULL DEFAULT 'default',
    colors jsonb NOT NULL DEFAULT '{}'::jsonb,
    typography jsonb NOT NULL DEFAULT '{}'::jsonb,
    spacing jsonb NOT NULL DEFAULT '{}'::jsonb,
    breakpoints jsonb NOT NULL DEFAULT '{"desktop":1440,"tablet":768,"mobile":375}'::jsonb,
    custom_css text,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT theme_settings_tenant_unique UNIQUE (tenant_id),
    CONSTRAINT theme_settings_colors_object CHECK (jsonb_typeof(colors) = 'object'),
    CONSTRAINT theme_settings_typography_object CHECK (jsonb_typeof(typography) = 'object'),
    CONSTRAINT theme_settings_spacing_object CHECK (jsonb_typeof(spacing) = 'object'),
    CONSTRAINT theme_settings_breakpoints_object CHECK (jsonb_typeof(breakpoints) = 'object')
);

CREATE TABLE page_builder_regions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    region_type varchar(20) NOT NULL
        CHECK (region_type IN ('header', 'footer')),
    name varchar(150) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'published', 'archived')),
    draft_layout jsonb NOT NULL DEFAULT '{"version":1,"children":[]}'::jsonb,
    published_layout jsonb,
    conditions jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    updated_by uuid REFERENCES users(id) ON DELETE SET NULL,
    published_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT page_builder_regions_type_name_unique UNIQUE (tenant_id, region_type, name),
    CONSTRAINT page_builder_regions_draft_object CHECK (jsonb_typeof(draft_layout) = 'object'),
    CONSTRAINT page_builder_regions_published_object CHECK (
        published_layout IS NULL OR jsonb_typeof(published_layout) = 'object'
    ),
    CONSTRAINT page_builder_regions_conditions_object CHECK (jsonb_typeof(conditions) = 'object')
);

-- Search visibility, geographic targeting, AI discoverability, and generation history.
CREATE TABLE seo_metadata (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_type varchar(80) NOT NULL,
    entity_id uuid NOT NULL,
    locale varchar(35) NOT NULL DEFAULT 'en',
    title varchar(300),
    description varchar(500),
    canonical_url text,
    robots_directives jsonb NOT NULL DEFAULT '[]'::jsonb,
    open_graph jsonb NOT NULL DEFAULT '{}'::jsonb,
    social_metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    focus_terms jsonb NOT NULL DEFAULT '[]'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT seo_metadata_entity_locale_unique UNIQUE (tenant_id, entity_type, entity_id, locale),
    CONSTRAINT seo_metadata_json_types CHECK (
        jsonb_typeof(robots_directives) = 'array' AND
        jsonb_typeof(open_graph) = 'object' AND
        jsonb_typeof(social_metadata) = 'object' AND
        jsonb_typeof(focus_terms) = 'array'
    )
);

CREATE TABLE structured_data_templates (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    entity_type varchar(80) NOT NULL,
    schema_type varchar(100) NOT NULL,
    template jsonb NOT NULL,
    active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT structured_data_templates_template_object CHECK (jsonb_typeof(template) = 'object')
);

CREATE TABLE geo_profiles (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    country_code char(2),
    region_code varchar(20),
    locale varchar(35),
    currency char(3),
    timezone varchar(100),
    settings jsonb NOT NULL DEFAULT '{}'::jsonb,
    active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT geo_profiles_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT geo_profiles_country_check CHECK (country_code IS NULL OR country_code ~ '^[A-Z]{2}$'),
    CONSTRAINT geo_profiles_currency_check CHECK (currency IS NULL OR currency ~ '^[A-Z]{3}$')
);

CREATE TABLE geo_targeting_rules (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_type varchar(80) NOT NULL,
    entity_id uuid NOT NULL,
    geo_profile_id uuid,
    conditions jsonb NOT NULL DEFAULT '{}'::jsonb,
    priority integer NOT NULL DEFAULT 0,
    active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT geo_targeting_rules_profile_fk FOREIGN KEY (tenant_id, geo_profile_id)
        REFERENCES geo_profiles(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT geo_targeting_rules_conditions_object CHECK (jsonb_typeof(conditions) = 'object')
);

CREATE TABLE llmo_profiles (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_type varchar(80) NOT NULL,
    entity_id uuid NOT NULL,
    locale varchar(35) NOT NULL DEFAULT 'en',
    answer_summary text,
    key_facts jsonb NOT NULL DEFAULT '[]'::jsonb,
    citation_urls jsonb NOT NULL DEFAULT '[]'::jsonb,
    entity_relationships jsonb NOT NULL DEFAULT '[]'::jsonb,
    ai_crawl_policy jsonb NOT NULL DEFAULT '{}'::jsonb,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT llmo_profiles_entity_locale_unique UNIQUE (tenant_id, entity_type, entity_id, locale),
    CONSTRAINT llmo_profiles_json_types CHECK (
        jsonb_typeof(key_facts) = 'array' AND
        jsonb_typeof(citation_urls) = 'array' AND
        jsonb_typeof(entity_relationships) = 'array' AND
        jsonb_typeof(ai_crawl_policy) = 'object'
    )
);

CREATE TABLE llmo_visibility_snapshots (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    provider varchar(100) NOT NULL,
    subject varchar(500) NOT NULL,
    visibility_score numeric(5,2),
    citations integer NOT NULL DEFAULT 0,
    results jsonb NOT NULL DEFAULT '{}'::jsonb,
    measured_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT llmo_visibility_score_check CHECK (visibility_score IS NULL OR visibility_score BETWEEN 0 AND 100),
    CONSTRAINT llmo_visibility_citations_check CHECK (citations >= 0)
);

CREATE TABLE ai_prompt_templates (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name varchar(150) NOT NULL,
    purpose varchar(100) NOT NULL,
    system_prompt text,
    user_prompt_template text NOT NULL,
    input_schema jsonb NOT NULL DEFAULT '{}'::jsonb,
    output_schema jsonb NOT NULL DEFAULT '{}'::jsonb,
    model_provider varchar(100),
    model_name varchar(150),
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'disabled')),
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ai_prompt_templates_name_unique UNIQUE (tenant_id, name),
    CONSTRAINT ai_prompt_templates_tenant_id_unique UNIQUE (tenant_id, id)
);

CREATE TABLE ai_generation_runs (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    template_id uuid,
    requested_by uuid REFERENCES users(id) ON DELETE SET NULL,
    purpose varchar(100) NOT NULL,
    provider varchar(100) NOT NULL,
    model varchar(150) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'queued'
        CHECK (status IN ('queued', 'running', 'succeeded', 'failed', 'cancelled')),
    input_data jsonb NOT NULL DEFAULT '{}'::jsonb,
    output_data jsonb,
    error_code varchar(100),
    input_tokens integer,
    output_tokens integer,
    estimated_cost numeric(14,6),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at timestamptz,
    CONSTRAINT ai_generation_runs_template_fk FOREIGN KEY (tenant_id, template_id)
        REFERENCES ai_prompt_templates(tenant_id, id) ON DELETE RESTRICT,
    CONSTRAINT ai_generation_tokens_check CHECK (
        (input_tokens IS NULL OR input_tokens >= 0) AND
        (output_tokens IS NULL OR output_tokens >= 0)
    ),
    CONSTRAINT ai_generation_cost_check CHECK (estimated_cost IS NULL OR estimated_cost >= 0)
);

CREATE TABLE seo_audits (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    target_type varchar(80) NOT NULL,
    target_id uuid,
    target_url text,
    status varchar(20) NOT NULL DEFAULT 'queued'
        CHECK (status IN ('queued', 'running', 'passed', 'warnings', 'failed')),
    score integer,
    summary jsonb NOT NULL DEFAULT '{}'::jsonb,
    started_at timestamptz,
    completed_at timestamptz,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT seo_audits_score_check CHECK (score IS NULL OR score BETWEEN 0 AND 100)
);

CREATE TABLE seo_audit_issues (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    audit_id uuid NOT NULL,
    category varchar(50) NOT NULL,
    severity varchar(20) NOT NULL CHECK (severity IN ('info', 'low', 'medium', 'high', 'critical')),
    code varchar(100) NOT NULL,
    title varchar(250) NOT NULL,
    message text NOT NULL,
    recommendation text,
    affected_url text,
    evidence jsonb NOT NULL DEFAULT '{}'::jsonb,
    resolved_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT seo_audit_issues_audit_fk FOREIGN KEY (tenant_id, audit_id)
        REFERENCES seo_audits(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT seo_audit_issues_evidence_object CHECK (jsonb_typeof(evidence) = 'object')
);

CREATE TABLE geo_entities (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_type varchar(80) NOT NULL,
    entity_id uuid,
    canonical_name varchar(300) NOT NULL,
    primary_topic varchar(300),
    alternate_names jsonb NOT NULL DEFAULT '[]'::jsonb,
    authority_score numeric(5,2),
    authority_sources jsonb NOT NULL DEFAULT '[]'::jsonb,
    factual_claims jsonb NOT NULL DEFAULT '[]'::jsonb,
    related_entities jsonb NOT NULL DEFAULT '[]'::jsonb,
    verified_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT geo_entities_authority_score_check CHECK (authority_score IS NULL OR authority_score BETWEEN 0 AND 100),
    CONSTRAINT geo_entities_tenant_identity_unique UNIQUE (tenant_id, entity_type, entity_id, canonical_name)
);

CREATE TABLE geo_topic_questions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_id uuid,
    topic varchar(300) NOT NULL,
    question text NOT NULL,
    intent varchar(30) NOT NULL CHECK (intent IN ('informational', 'navigational', 'commercial', 'transactional', 'local')),
    answer_status varchar(20) NOT NULL DEFAULT 'missing'
        CHECK (answer_status IN ('missing', 'draft', 'review', 'answered')),
    recommended_heading varchar(500),
    answer_excerpt text,
    source_urls jsonb NOT NULL DEFAULT '[]'::jsonb,
    authority_score numeric(5,2),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT geo_topic_questions_authority_check CHECK (authority_score IS NULL OR authority_score BETWEEN 0 AND 100)
);

CREATE TABLE llmo_semantic_chunks (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    entity_type varchar(80) NOT NULL,
    entity_id uuid NOT NULL,
    locale varchar(35) NOT NULL DEFAULT 'en',
    chunk_index integer NOT NULL,
    heading varchar(500),
    summary text,
    content text NOT NULL,
    entities jsonb NOT NULL DEFAULT '[]'::jsonb,
    questions jsonb NOT NULL DEFAULT '[]'::jsonb,
    embedding jsonb NOT NULL DEFAULT '[]'::jsonb,
    content_hash varchar(64) NOT NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT llmo_semantic_chunks_entity_locale_unique UNIQUE (tenant_id, entity_type, entity_id, locale, chunk_index),
    CONSTRAINT llmo_semantic_chunks_index_check CHECK (chunk_index >= 0),
    CONSTRAINT llmo_semantic_chunks_entities_array CHECK (jsonb_typeof(entities) = 'array'),
    CONSTRAINT llmo_semantic_chunks_questions_array CHECK (jsonb_typeof(questions) = 'array')
);

CREATE TABLE ai_assistant_sessions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id uuid REFERENCES users(id) ON DELETE SET NULL,
    purpose varchar(100) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'completed', 'expired', 'blocked')),
    model_provider varchar(100),
    model_name varchar(150),
    context jsonb NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ai_assistant_sessions_context_object CHECK (jsonb_typeof(context) = 'object')
);

CREATE TABLE ai_assistant_messages (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    session_id uuid NOT NULL,
    role varchar(20) NOT NULL CHECK (role IN ('system', 'user', 'assistant', 'tool')),
    content text NOT NULL,
    citations jsonb NOT NULL DEFAULT '[]'::jsonb,
    metadata jsonb NOT NULL DEFAULT '{}'::jsonb,
    safety_flags jsonb NOT NULL DEFAULT '[]'::jsonb,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ai_assistant_messages_session_fk FOREIGN KEY (tenant_id, session_id)
        REFERENCES ai_assistant_sessions(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT ai_assistant_messages_citations_array CHECK (jsonb_typeof(citations) = 'array'),
    CONSTRAINT ai_assistant_messages_metadata_object CHECK (jsonb_typeof(metadata) = 'object'),
    CONSTRAINT ai_assistant_messages_safety_array CHECK (jsonb_typeof(safety_flags) = 'array')
);

CREATE TABLE plugins (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    slug citext NOT NULL,
    name varchar(200) NOT NULL,
    package_name varchar(250) NOT NULL,
    version varchar(50) NOT NULL,
    description text,
    manifest jsonb NOT NULL DEFAULT '{}'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'installed'
        CHECK (status IN ('installed', 'enabled', 'disabled', 'error', 'uninstalled')),
    install_error text,
    installed_by uuid REFERENCES users(id) ON DELETE SET NULL,
    enabled_at timestamptz,
    disabled_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT plugins_tenant_slug_unique UNIQUE (tenant_id, slug),
    CONSTRAINT plugins_tenant_id_unique UNIQUE (tenant_id, id),
    CONSTRAINT plugins_manifest_object CHECK (jsonb_typeof(manifest) = 'object')
);

CREATE TABLE plugin_permissions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    plugin_id uuid NOT NULL,
    permission_key varchar(150) NOT NULL,
    label varchar(200) NOT NULL,
    description text,
    granted_by_default boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT plugin_permissions_plugin_fk FOREIGN KEY (tenant_id, plugin_id)
        REFERENCES plugins(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT plugin_permissions_plugin_key_unique UNIQUE (tenant_id, plugin_id, permission_key)
);

CREATE TABLE plugin_widgets (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    plugin_id uuid NOT NULL,
    widget_key varchar(100) NOT NULL,
    name varchar(200) NOT NULL,
    configuration_schema jsonb NOT NULL DEFAULT '{}'::jsonb,
    renderer varchar(250) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'registered'
        CHECK (status IN ('registered', 'disabled', 'removed')),
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT plugin_widgets_plugin_fk FOREIGN KEY (tenant_id, plugin_id)
        REFERENCES plugins(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT plugin_widgets_plugin_key_unique UNIQUE (tenant_id, plugin_id, widget_key),
    CONSTRAINT plugin_widgets_schema_object CHECK (jsonb_typeof(configuration_schema) = 'object')
);

CREATE TABLE plugin_gateways (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    plugin_id uuid NOT NULL,
    gateway_key varchar(100) NOT NULL,
    name varchar(200) NOT NULL,
    gateway_type varchar(30) NOT NULL CHECK (gateway_type IN ('payment', 'shipping', 'tax', 'notification', 'custom')),
    configuration jsonb NOT NULL DEFAULT '{}'::jsonb,
    active boolean NOT NULL DEFAULT false,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT plugin_gateways_plugin_fk FOREIGN KEY (tenant_id, plugin_id)
        REFERENCES plugins(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT plugin_gateways_plugin_key_unique UNIQUE (tenant_id, plugin_id, gateway_key),
    CONSTRAINT plugin_gateways_configuration_object CHECK (jsonb_typeof(configuration) = 'object')
);

CREATE TABLE plugin_lifecycle_events (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    plugin_id uuid NOT NULL,
    event varchar(50) NOT NULL CHECK (event IN ('install', 'enable', 'disable', 'upgrade', 'uninstall', 'rollback', 'error')),
    from_version varchar(50),
    to_version varchar(50),
    status varchar(20) NOT NULL CHECK (status IN ('started', 'succeeded', 'failed')),
    details jsonb NOT NULL DEFAULT '{}'::jsonb,
    performed_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT plugin_lifecycle_plugin_fk FOREIGN KEY (tenant_id, plugin_id)
        REFERENCES plugins(tenant_id, id) ON DELETE CASCADE,
    CONSTRAINT plugin_lifecycle_details_object CHECK (jsonb_typeof(details) = 'object')
);

CREATE TABLE ai_layout_generations (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    page_id uuid,
    parent_generation_id uuid,
    prompt text NOT NULL,
    model_provider varchar(100) NOT NULL,
    model_name varchar(150),
    layout jsonb NOT NULL DEFAULT '{"version":1,"children":[]}'::jsonb,
    explanation jsonb NOT NULL DEFAULT '{}'::jsonb,
    status varchar(20) NOT NULL DEFAULT 'generated'
        CHECK (status IN ('queued', 'generating', 'generated', 'applied', 'failed')),
    version_number integer NOT NULL DEFAULT 1,
    created_by uuid REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ai_layout_generations_layout_object CHECK (jsonb_typeof(layout) = 'object'),
    CONSTRAINT ai_layout_generations_explanation_object CHECK (jsonb_typeof(explanation) = 'object'),
    CONSTRAINT ai_layout_generations_version_check CHECK (version_number > 0)
);

CREATE INDEX idx_tenants_status ON tenants(status);
CREATE INDEX idx_users_status_deleted ON users(status, deleted_at);
CREATE INDEX idx_memberships_user ON memberships(user_id);
CREATE INDEX idx_memberships_tenant_status ON memberships(tenant_id, status);
CREATE INDEX idx_membership_roles_role ON membership_roles(role_id);
CREATE INDEX idx_sessions_user ON sessions(user_id);
CREATE INDEX idx_sessions_tenant ON sessions(tenant_id);
CREATE INDEX idx_sessions_expires ON sessions(expires_at) WHERE revoked_at IS NULL;
CREATE INDEX idx_password_reset_tokens_user ON password_reset_tokens(user_id);
CREATE INDEX idx_password_reset_tokens_expires ON password_reset_tokens(expires_at) WHERE used_at IS NULL;
CREATE INDEX idx_api_keys_tenant_status ON api_keys(tenant_id, status);
CREATE INDEX idx_roles_tenant ON roles(tenant_id);
CREATE INDEX idx_permissions_tenant ON permissions(tenant_id);

CREATE INDEX idx_content_types_tenant_status ON content_types(tenant_id, status);
CREATE INDEX idx_content_type_fields_type_position ON content_type_fields(content_type_id, position);
CREATE INDEX idx_entries_tenant_status ON entries(tenant_id, status);
CREATE INDEX idx_entries_type_status ON entries(content_type_id, status);
CREATE INDEX idx_entries_scheduled ON entries(publish_at)
    WHERE status = 'scheduled' AND deleted_at IS NULL;
CREATE INDEX idx_entries_deleted ON entries(tenant_id, deleted_at);
CREATE INDEX idx_entry_versions_entry_locale_number ON entry_versions(entry_id, locale, version_number DESC);
CREATE INDEX idx_entry_localizations_entry_status ON entry_localizations(entry_id, status);
CREATE INDEX idx_entry_localizations_tenant_locale ON entry_localizations(tenant_id, locale);

CREATE INDEX idx_taxonomies_tenant ON taxonomies(tenant_id);
CREATE INDEX idx_taxonomy_terms_taxonomy_parent ON taxonomy_terms(taxonomy_id, parent_id);
CREATE INDEX idx_entry_taxonomy_terms_term ON entry_taxonomy_terms(term_id);
CREATE INDEX idx_entry_taxonomy_terms_tenant ON entry_taxonomy_terms(tenant_id);

CREATE INDEX idx_media_assets_tenant_status ON media_assets(tenant_id, status);
CREATE INDEX idx_media_assets_created ON media_assets(tenant_id, created_at DESC);
CREATE INDEX idx_media_assets_deleted ON media_assets(tenant_id, deleted_at);
CREATE INDEX idx_media_derivatives_asset ON media_derivatives(tenant_id, media_asset_id);
CREATE INDEX idx_reusable_content_blocks_tenant_status ON reusable_content_blocks(tenant_id, status);
CREATE INDEX idx_comments_entry_status ON comments(entry_id, status);
CREATE INDEX idx_comments_parent ON comments(parent_id);
CREATE INDEX idx_menus_tenant ON menus(tenant_id);
CREATE INDEX idx_menu_items_menu_position ON menu_items(menu_id, position);
CREATE INDEX idx_menu_items_parent ON menu_items(parent_id);
CREATE INDEX idx_redirects_tenant_active ON redirects(tenant_id, active);
CREATE INDEX idx_settings_tenant_public ON settings(tenant_id, is_public);

CREATE INDEX idx_webhook_endpoints_tenant_status ON webhook_endpoints(tenant_id, status);
CREATE INDEX idx_webhook_deliveries_pending ON webhook_deliveries(next_attempt_at)
    WHERE status = 'pending';
CREATE INDEX idx_webhook_deliveries_endpoint_created ON webhook_deliveries(endpoint_id, created_at DESC);
CREATE INDEX idx_jobs_queue_scheduled ON jobs(queue, scheduled_at)
    WHERE status = 'pending';
CREATE INDEX idx_jobs_status_scheduled ON jobs(status, scheduled_at);
CREATE INDEX idx_jobs_tenant ON jobs(tenant_id);
CREATE INDEX idx_audit_logs_tenant_created ON audit_logs(tenant_id, created_at DESC);
CREATE INDEX idx_audit_logs_actor_created ON audit_logs(actor_user_id, created_at DESC);
CREATE INDEX idx_audit_logs_entity ON audit_logs(entity_type, entity_id);

CREATE INDEX idx_products_tenant_status ON products(tenant_id, status);
CREATE INDEX idx_products_attributes ON products USING gin(attributes);
CREATE INDEX idx_product_variants_product_status ON product_variants(product_id, status);
CREATE INDEX idx_product_variants_barcode ON product_variants(barcode) WHERE barcode IS NOT NULL;
CREATE INDEX idx_product_prices_active ON product_prices(tenant_id, variant_id, currency, active_from DESC);
CREATE INDEX idx_inventory_levels_variant ON inventory_levels(tenant_id, variant_id);
CREATE INDEX idx_inventory_movements_variant_created ON inventory_movements(variant_id, created_at DESC);
CREATE INDEX idx_carts_tenant_status_updated ON carts(tenant_id, status, updated_at DESC);
CREATE INDEX idx_carts_user_status ON carts(user_id, status) WHERE user_id IS NOT NULL;
CREATE INDEX idx_cart_items_cart ON cart_items(cart_id);
CREATE INDEX idx_orders_tenant_status_created ON orders(tenant_id, status, created_at DESC);
CREATE INDEX idx_orders_user_created ON orders(user_id, created_at DESC) WHERE user_id IS NOT NULL;
CREATE INDEX idx_orders_tenant_email ON orders(tenant_id, email);
CREATE INDEX idx_order_items_order ON order_items(order_id);
CREATE INDEX idx_payments_order_status ON payments(order_id, status);
CREATE INDEX idx_payment_events_unprocessed ON payment_events(created_at) WHERE processed_at IS NULL;
CREATE INDEX idx_shipments_order_status ON shipments(order_id, status);
CREATE INDEX idx_discount_codes_active_period ON discount_codes(tenant_id, active, starts_at, ends_at);

CREATE INDEX idx_page_builder_pages_tenant_status ON page_builder_pages(tenant_id, status);
CREATE INDEX idx_page_builder_pages_entry ON page_builder_pages(entry_id) WHERE entry_id IS NOT NULL;
CREATE INDEX idx_page_builder_revisions_page_number ON page_builder_revisions(page_id, revision_number DESC);
CREATE INDEX idx_theme_settings_tenant ON theme_settings(tenant_id);
CREATE INDEX idx_page_builder_regions_tenant_status ON page_builder_regions(tenant_id, status);
CREATE INDEX idx_seo_metadata_entity ON seo_metadata(tenant_id, entity_type, entity_id);
CREATE INDEX idx_geo_targeting_entity_priority ON geo_targeting_rules(tenant_id, entity_type, entity_id, priority DESC)
    WHERE active = true;
CREATE INDEX idx_llmo_profiles_entity ON llmo_profiles(tenant_id, entity_type, entity_id);
CREATE INDEX idx_llmo_visibility_provider_measured ON llmo_visibility_snapshots(tenant_id, provider, measured_at DESC);
CREATE INDEX idx_ai_generation_queue ON ai_generation_runs(status, created_at)
    WHERE status IN ('queued', 'running');
CREATE INDEX idx_ai_generation_tenant_created ON ai_generation_runs(tenant_id, created_at DESC);
CREATE INDEX idx_seo_audits_tenant_created ON seo_audits(tenant_id, created_at DESC);
CREATE INDEX idx_seo_audit_issues_audit_resolved ON seo_audit_issues(audit_id, resolved_at);
CREATE INDEX idx_geo_entities_tenant_authority ON geo_entities(tenant_id, authority_score DESC);
CREATE INDEX idx_geo_topic_questions_tenant_status ON geo_topic_questions(tenant_id, answer_status);
CREATE INDEX idx_llmo_semantic_chunks_entity_locale ON llmo_semantic_chunks(tenant_id, entity_type, entity_id, locale);
CREATE INDEX idx_ai_assistant_sessions_tenant_created ON ai_assistant_sessions(tenant_id, created_at DESC);
CREATE INDEX idx_ai_assistant_messages_session_created ON ai_assistant_messages(session_id, created_at);
CREATE INDEX idx_plugins_tenant_status ON plugins(tenant_id, status);
CREATE INDEX idx_plugin_widgets_tenant_status ON plugin_widgets(tenant_id, status);
CREATE INDEX idx_plugin_gateways_tenant_active ON plugin_gateways(tenant_id, active);
CREATE INDEX idx_plugin_lifecycle_plugin_created ON plugin_lifecycle_events(plugin_id, created_at DESC);
CREATE INDEX idx_ai_layout_generations_tenant_created ON ai_layout_generations(tenant_id, created_at DESC);
CREATE INDEX idx_ai_layout_generations_page_created ON ai_layout_generations(page_id, created_at DESC);

CREATE INDEX idx_seo_audits_tenant_created ON seo_audits(tenant_id, created_at DESC);
CREATE INDEX idx_seo_audit_issues_audit_resolved ON seo_audit_issues(audit_id, resolved_at);
CREATE INDEX idx_geo_entities_tenant_authority ON geo_entities(tenant_id, authority_score DESC);
CREATE INDEX idx_geo_topic_questions_tenant_status ON geo_topic_questions(tenant_id, answer_status);
CREATE INDEX idx_llmo_semantic_chunks_entity_locale ON llmo_semantic_chunks(tenant_id, entity_type, entity_id, locale);
CREATE INDEX idx_ai_assistant_sessions_tenant_created ON ai_assistant_sessions(tenant_id, created_at DESC);
CREATE INDEX idx_ai_assistant_messages_session_created ON ai_assistant_messages(session_id, created_at);

CREATE OR REPLACE FUNCTION nexora_set_updated_at()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$;

CREATE TRIGGER tenants_updated_at
BEFORE UPDATE ON tenants
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER users_updated_at
BEFORE UPDATE ON users
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER roles_updated_at
BEFORE UPDATE ON roles
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER memberships_updated_at
BEFORE UPDATE ON memberships
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER content_types_updated_at
BEFORE UPDATE ON content_types
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER content_type_fields_updated_at
BEFORE UPDATE ON content_type_fields
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER entries_updated_at
BEFORE UPDATE ON entries
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER entry_localizations_updated_at
BEFORE UPDATE ON entry_localizations
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER taxonomies_updated_at
BEFORE UPDATE ON taxonomies
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER taxonomy_terms_updated_at
BEFORE UPDATE ON taxonomy_terms
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER media_assets_updated_at
BEFORE UPDATE ON media_assets
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER comments_updated_at
BEFORE UPDATE ON comments
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER menus_updated_at
BEFORE UPDATE ON menus
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER menu_items_updated_at
BEFORE UPDATE ON menu_items
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER redirects_updated_at
BEFORE UPDATE ON redirects
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER settings_updated_at
BEFORE UPDATE ON settings
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER webhook_endpoints_updated_at
BEFORE UPDATE ON webhook_endpoints
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER webhook_deliveries_updated_at
BEFORE UPDATE ON webhook_deliveries
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER jobs_updated_at
BEFORE UPDATE ON jobs
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER products_updated_at
BEFORE UPDATE ON products
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER product_variants_updated_at
BEFORE UPDATE ON product_variants
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER inventory_locations_updated_at
BEFORE UPDATE ON inventory_locations
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER carts_updated_at
BEFORE UPDATE ON carts
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER cart_items_updated_at
BEFORE UPDATE ON cart_items
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER orders_updated_at
BEFORE UPDATE ON orders
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER payments_updated_at
BEFORE UPDATE ON payments
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER refunds_updated_at
BEFORE UPDATE ON refunds
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER shipments_updated_at
BEFORE UPDATE ON shipments
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER discount_codes_updated_at
BEFORE UPDATE ON discount_codes
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER page_builder_widgets_updated_at
BEFORE UPDATE ON page_builder_widgets
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER page_builder_pages_updated_at
BEFORE UPDATE ON page_builder_pages
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER theme_settings_updated_at
BEFORE UPDATE ON theme_settings
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER page_builder_regions_updated_at
BEFORE UPDATE ON page_builder_regions
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER seo_metadata_updated_at
BEFORE UPDATE ON seo_metadata
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER structured_data_templates_updated_at
BEFORE UPDATE ON structured_data_templates
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER geo_profiles_updated_at
BEFORE UPDATE ON geo_profiles
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER geo_targeting_rules_updated_at
BEFORE UPDATE ON geo_targeting_rules
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER llmo_profiles_updated_at
BEFORE UPDATE ON llmo_profiles
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER ai_prompt_templates_updated_at
BEFORE UPDATE ON ai_prompt_templates
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER geo_entities_updated_at
BEFORE UPDATE ON geo_entities
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER geo_topic_questions_updated_at
BEFORE UPDATE ON geo_topic_questions
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER llmo_semantic_chunks_updated_at
BEFORE UPDATE ON llmo_semantic_chunks
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER ai_assistant_sessions_updated_at
BEFORE UPDATE ON ai_assistant_sessions
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER plugins_updated_at
BEFORE UPDATE ON plugins
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER plugin_widgets_updated_at
BEFORE UPDATE ON plugin_widgets
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER plugin_gateways_updated_at
BEFORE UPDATE ON plugin_gateways
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER ai_layout_generations_updated_at
BEFORE UPDATE ON ai_layout_generations
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER media_derivatives_updated_at
BEFORE UPDATE ON media_derivatives
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

CREATE TRIGGER reusable_content_blocks_updated_at
BEFORE UPDATE ON reusable_content_blocks
FOR EACH ROW EXECUTE FUNCTION nexora_set_updated_at();

COMMIT;
