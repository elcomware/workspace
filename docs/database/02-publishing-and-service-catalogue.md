# Publishing and service catalogue

[Database guide](README.md)

Status — Installed by the [Publishing](../../Modules/Publishing/database/migrations) and [Catalogue](../../Modules/Catalogue/database/migrations) migrations.

[locales](02-publishing-and-service-catalogue.md#locales) · [sites](02-publishing-and-service-catalogue.md#sites) · [site_locales](02-publishing-and-service-catalogue.md#site_locales) · [pages](02-publishing-and-service-catalogue.md#pages) · [page_routes](02-publishing-and-service-catalogue.md#page_routes) · [page_versions](02-publishing-and-service-catalogue.md#page_versions) · [content_blocks](02-publishing-and-service-catalogue.md#content_blocks) · [menus](02-publishing-and-service-catalogue.md#menus) · [menu_items](02-publishing-and-service-catalogue.md#menu_items) · [resources](02-publishing-and-service-catalogue.md#resources) · [questionnaires](02-publishing-and-service-catalogue.md#questionnaires) · [questions](02-publishing-and-service-catalogue.md#questions) · [service_groups](02-publishing-and-service-catalogue.md#service_groups) · [offers](02-publishing-and-service-catalogue.md#offers) · [offer_prices](02-publishing-and-service-catalogue.md#offer_prices) · [offer_outputs](02-publishing-and-service-catalogue.md#offer_outputs)

## locales

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `tag` | character varying(35) | required | — |
| `direction` | character varying(8) | required | — |
| `currency` | character(3) | required | — |
| `timezone` | character varying(64) | required | — |
| `decimal_mark` | character varying(8) | required | — |
| `group_mark` | character varying(8) | required | — |
| `precision_digits` | smallint | required | — |
| `date_pattern` | character varying(64) | required | — |
| `percent_pattern` | character varying(48) | required | — |
| `fallback_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((((direction)::text = ANY ((ARRAY['ltr'::character varying, 'rtl'::character varying])::text[])) AND ((precision_digits >= 0) AND (precision_digits <= 10))))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, tag)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, fallback_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [locales](02-publishing-and-service-catalogue.md#locales) · [media_translations](10-shared-media-library.md#media_translations) · [menus](02-publishing-and-service-catalogue.md#menus) · [page_routes](02-publishing-and-service-catalogue.md#page_routes) · [site_locales](02-publishing-and-service-catalogue.md#site_locales) · [sites](02-publishing-and-service-catalogue.md#sites)

## sites

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `hostname` | character varying(253) | required | — |
| `default_locale_id` | bigint | required | — |
| `name` | character varying(120) | required | — |
| `contacts` | jsonb | required | — |
| `social_links` | jsonb | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, hostname)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, default_locale_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [enquiries](03-sales-and-relationships.md#enquiries) · [media_publications](10-shared-media-library.md#media_publications) · [menus](02-publishing-and-service-catalogue.md#menus) · [page_routes](02-publishing-and-service-catalogue.md#page_routes) · [pages](02-publishing-and-service-catalogue.md#pages) · [site_locales](02-publishing-and-service-catalogue.md#site_locales)

## site_locales

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `site_id` | bigint | required | — |
| `locale_id` | bigint | required | — |
| `enabled` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, site_id, locale_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, locale_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [page_routes](02-publishing-and-service-catalogue.md#page_routes)

## pages

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `site_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `kind` | character varying(32) | required | — |
| `internal_name` | character varying(180) | required | — |
| `template` | character varying(64) | required | — |
| `author_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, site_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, author_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, parent_id` → [pages](02-publishing-and-service-catalogue.md#pages) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id, parent_id` → [pages](02-publishing-and-service-catalogue.md#pages) `organization_id, site_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION

**Referenced by** [page_routes](02-publishing-and-service-catalogue.md#page_routes) · [pages](02-publishing-and-service-catalogue.md#pages)

## page_routes

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `site_id` | bigint | required | — |
| `page_id` | bigint | required | — |
| `locale_id` | bigint | required | — |
| `path` | character varying(512) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, page_id, locale_id)`
- `UNIQUE (organization_id, site_id, locale_id, path)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, locale_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, page_id` → [pages](02-publishing-and-service-catalogue.md#pages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id, locale_id` → [site_locales](02-publishing-and-service-catalogue.md#site_locales) `organization_id, site_id, locale_id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, site_id, page_id` → [pages](02-publishing-and-service-catalogue.md#pages) `organization_id, site_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION

**Referenced by** [menu_items](02-publishing-and-service-catalogue.md#menu_items) · [page_versions](02-publishing-and-service-catalogue.md#page_versions)

## page_versions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `route_id` | bigint | required | — |
| `revision` | integer | required | — |
| `title` | character varying(200) | required | — |
| `description` | character varying(320) | optional | — |
| `status` | character varying(24) | required | — |
| `published_at` | timestamp with time zone | optional | — |
| `author_id` | bigint | required | — |
| `review_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, route_id, revision)`
- `PRIMARY KEY (id)`
- `CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'review'::character varying, 'scheduled'::character varying, 'published'::character varying, 'archived'::character varying])::text[])))`

### Foreign keys

- `organization_id, author_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, review_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, route_id` → [page_routes](02-publishing-and-service-catalogue.md#page_routes) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [content_blocks](02-publishing-and-service-catalogue.md#content_blocks) · [questionnaires](02-publishing-and-service-catalogue.md#questionnaires) · [resources](02-publishing-and-service-catalogue.md#resources) · [vacancies](06-people-and-recruitment.md#vacancies)

## content_blocks

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `position` | integer | required | — |
| `kind` | character varying(40) | required | — |
| `settings` | jsonb | required | — |
| `body` | jsonb | required | — |
| `media_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, "position")`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, media_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [page_versions](02-publishing-and-service-catalogue.md#page_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## menus

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `site_id` | bigint | required | — |
| `locale_id` | bigint | required | — |
| `placement` | character varying(40) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, site_id, locale_id, placement)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, locale_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [menu_items](02-publishing-and-service-catalogue.md#menu_items)

## menu_items

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `menu_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `label` | character varying(100) | required | — |
| `position` | integer | required | — |
| `icon` | character varying(60) | optional | — |
| `route_id` | bigint | optional | — |
| `external_url` | character varying(2048) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `CHECK ((num_nonnulls(route_id, external_url) <= 1))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, menu_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, menu_id` → [menus](02-publishing-and-service-catalogue.md#menus) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, menu_id, parent_id` → [menu_items](02-publishing-and-service-catalogue.md#menu_items) `organization_id, menu_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, parent_id` → [menu_items](02-publishing-and-service-catalogue.md#menu_items) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, route_id` → [page_routes](02-publishing-and-service-catalogue.md#page_routes) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [menu_items](02-publishing-and-service-catalogue.md#menu_items)

## resources

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `asset_id` | bigint | required | — |
| `kind` | character varying(32) | required | — |
| `download_name` | character varying(180) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, asset_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, asset_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [page_versions](02-publishing-and-service-catalogue.md#page_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## questionnaires

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `title` | character varying(160) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [page_versions](02-publishing-and-service-catalogue.md#page_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [questions](02-publishing-and-service-catalogue.md#questions)

## questions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `questionnaire_id` | bigint | required | — |
| `prompt` | character varying(500) | required | — |
| `kind` | character varying(24) | required | — |
| `choices` | jsonb | optional | — |
| `position` | integer | required | — |
| `required` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, questionnaire_id, "position")`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, questionnaire_id` → [questionnaires](02-publishing-and-service-catalogue.md#questionnaires) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [answers](03-sales-and-relationships.md#answers)

## service_groups

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(40) | required | — |
| `name` | character varying(140) | required | — |
| `description` | text | required | — |
| `strategy` | character varying(48) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [offers](02-publishing-and-service-catalogue.md#offers)

## offers

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `group_id` | bigint | required | — |
| `code` | character varying(48) | required | — |
| `name` | character varying(180) | required | — |
| `description` | text | required | — |
| `before_sale` | text | required | — |
| `after_sale` | text | required | — |
| `delivery_kind` | character varying(24) | required | — |
| `active` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, group_id` → [service_groups](02-publishing-and-service-catalogue.md#service_groups) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [invoice_lines](08-finance-and-operations.md#invoice_lines) · [offer_outputs](02-publishing-and-service-catalogue.md#offer_outputs) · [offer_prices](02-publishing-and-service-catalogue.md#offer_prices) · [offer_strategies](07-strategy-and-performance.md#offer_strategies) · [proposal_lines](03-sales-and-relationships.md#proposal_lines)

## offer_prices

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `offer_id` | bigint | required | — |
| `currency` | character(3) | required | — |
| `amount` | numeric(20,4) | required | — |
| `effective_from` | date | required | — |
| `effective_to` | date | optional | — |
| `unit` | character varying(32) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((amount >= (0)::numeric) AND ((effective_to IS NULL) OR (effective_to >= effective_from))))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, offer_id, currency, effective_from, unit)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, offer_id` → [offers](02-publishing-and-service-catalogue.md#offers) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## offer_outputs

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `offer_id` | bigint | required | — |
| `title` | character varying(180) | required | — |
| `medium` | character varying(32) | required | — |
| `acceptance` | text | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, offer_id` → [offers](02-publishing-and-service-catalogue.md#offers) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [deliverables](04-delivery-and-client-portal.md#deliverables)
