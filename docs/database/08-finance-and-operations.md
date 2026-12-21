# Finance and operations

[Database guide](README.md)

Status — Installed by the [Operations](../../Modules/Operations/database/migrations) (2 tables: `purchase_orders`, `purchase_lines`) and [Finance](../../Modules/Finance/database/migrations) (13 tables) modules.

[fiscal_periods](08-finance-and-operations.md#fiscal_periods) · [ledger_accounts](08-finance-and-operations.md#ledger_accounts) · [journal_entries](08-finance-and-operations.md#journal_entries) · [journal_lines](08-finance-and-operations.md#journal_lines) · [invoices](08-finance-and-operations.md#invoices) · [invoice_lines](08-finance-and-operations.md#invoice_lines) · [payments](08-finance-and-operations.md#payments) · [allocations](08-finance-and-operations.md#allocations) · [vouchers](08-finance-and-operations.md#vouchers) · [purchase_orders](08-finance-and-operations.md#purchase_orders) · [purchase_lines](08-finance-and-operations.md#purchase_lines) · [fixed_assets](08-finance-and-operations.md#fixed_assets) · [depreciation_entries](08-finance-and-operations.md#depreciation_entries) · [bank_accounts](08-finance-and-operations.md#bank_accounts) · [bank_transactions](08-finance-and-operations.md#bank_transactions)

## fiscal_periods

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `status` | character varying(24) | required | — |
| `closed_by` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, starts, ends)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, closed_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [depreciation_entries](08-finance-and-operations.md#depreciation_entries) · [journal_entries](08-finance-and-operations.md#journal_entries)

## ledger_accounts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `code` | character varying(32) | required | — |
| `name` | character varying(160) | required | — |
| `category` | character varying(32) | required | — |
| `normal_side` | character varying(8) | required | — |
| `active` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `CHECK ((((category)::text = ANY ((ARRAY['asset'::character varying, 'liability'::character varying, 'equity'::character varying, 'income'::character varying, 'expense'::character varying])::text[])) AND ((normal_side)::text = ANY ((ARRAY['debit'::character varying, 'credit'::character varying])::text[]))))`
- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, parent_id` → [ledger_accounts](08-finance-and-operations.md#ledger_accounts) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [bank_accounts](08-finance-and-operations.md#bank_accounts) · [journal_lines](08-finance-and-operations.md#journal_lines) · [ledger_accounts](08-finance-and-operations.md#ledger_accounts)

## journal_entries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `period_id` | bigint | required | — |
| `reference` | character varying(48) | required | — |
| `transaction_date` | date | required | — |
| `description` | character varying(500) | required | — |
| `currency` | character(3) | required | — |
| `status` | character varying(24) | required | — |
| `posted_by` | bigint | optional | — |
| `posted_at` | timestamp with time zone | optional | — |
| `reversal_of_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((reversal_of_id <> id))`
- `CHECK ((((status)::text = ANY ((ARRAY['draft'::character varying, 'posted'::character varying, 'void'::character varying])::text[])) AND (((status)::text <> 'posted'::text) OR ((posted_at IS NOT NULL) AND (posted_by IS NOT NULL)))))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, period_id` → [fiscal_periods](08-finance-and-operations.md#fiscal_periods) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, posted_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, reversal_of_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [bank_transactions](08-finance-and-operations.md#bank_transactions) · [depreciation_entries](08-finance-and-operations.md#depreciation_entries) · [invoices](08-finance-and-operations.md#invoices) · [journal_entries](08-finance-and-operations.md#journal_entries) · [journal_lines](08-finance-and-operations.md#journal_lines) · [payments](08-finance-and-operations.md#payments) · [vouchers](08-finance-and-operations.md#vouchers)

## journal_lines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `entry_id` | bigint | required | — |
| `ledger_account_id` | bigint | required | — |
| `project_id` | bigint | optional | — |
| `unit_id` | bigint | optional | — |
| `debit` | numeric(20,4) | required | — |
| `credit` | numeric(20,4) | required | — |
| `memo` | character varying(300) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((((debit > (0)::numeric) AND (credit = (0)::numeric)) OR ((credit > (0)::numeric) AND (debit = (0)::numeric))))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, ledger_account_id` → [ledger_accounts](08-finance-and-operations.md#ledger_accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## invoices

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `project_id` | bigint | optional | — |
| `reference` | character varying(60) | required | — |
| `issued_on` | date | required | — |
| `due_on` | date | required | — |
| `currency` | character(3) | required | — |
| `status` | character varying(24) | required | — |
| `entry_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((due_on >= issued_on))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, account_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, account_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [allocations](08-finance-and-operations.md#allocations) · [invoice_lines](08-finance-and-operations.md#invoice_lines)

## invoice_lines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `invoice_id` | bigint | required | — |
| `description` | character varying(300) | required | — |
| `offer_id` | bigint | optional | — |
| `quantity` | numeric(20,6) | required | — |
| `unit_price` | numeric(20,4) | required | — |
| `tax_rate` | numeric(7,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK ((quantity > (0)::numeric))`
- `CHECK (((tax_rate >= (0)::numeric) AND (tax_rate <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, invoice_id` → [invoices](08-finance-and-operations.md#invoices) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, offer_id` → [offers](02-publishing-and-service-catalogue.md#offers) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## payments

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `reference` | character varying(80) | required | — |
| `paid_on` | date | required | — |
| `method` | character varying(32) | required | — |
| `currency` | character(3) | required | — |
| `amount` | numeric(20,4) | required | — |
| `entry_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((amount > (0)::numeric))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [allocations](08-finance-and-operations.md#allocations)

## allocations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `payment_id` | bigint | required | — |
| `invoice_id` | bigint | required | — |
| `amount` | numeric(20,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((amount > (0)::numeric))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, payment_id, invoice_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, invoice_id` → [invoices](08-finance-and-operations.md#invoices) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, payment_id` → [payments](08-finance-and-operations.md#payments) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## vouchers

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `run_id` | bigint | optional | — |
| `reference` | character varying(60) | required | — |
| `amount` | numeric(20,4) | required | — |
| `currency` | character(3) | required | — |
| `payee` | character varying(180) | required | — |
| `approval_id` | bigint | required | — |
| `entry_id` | bigint | optional | — |
| `paid_on` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, run_id` → [pay_runs](06-people-and-recruitment.md#pay_runs) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## purchase_orders

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `vendor_id` | bigint | required | — |
| `project_id` | bigint | optional | — |
| `reference` | character varying(64) | required | — |
| `approval_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `currency` | character(3) | required | — |
| `ordered_on` | date | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, vendor_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [purchase_lines](08-finance-and-operations.md#purchase_lines)

## purchase_lines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `order_id` | bigint | required | — |
| `description` | character varying(300) | required | — |
| `quantity` | numeric(20,6) | required | — |
| `unit_price` | numeric(20,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK ((quantity > (0)::numeric))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, order_id` → [purchase_orders](08-finance-and-operations.md#purchase_orders) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [fixed_assets](08-finance-and-operations.md#fixed_assets)

## fixed_assets

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `purchase_line_id` | bigint | optional | — |
| `tag` | character varying(60) | required | — |
| `name` | character varying(160) | required | — |
| `cost` | numeric(20,4) | required | — |
| `currency` | character(3) | required | — |
| `acquired_on` | date | required | — |
| `useful_months` | integer | required | — |
| `custodian_id` | bigint | optional | — |
| `location_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, tag)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, custodian_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, location_id` → [locations](01-access-and-governance.md#locations) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, purchase_line_id` → [purchase_lines](08-finance-and-operations.md#purchase_lines) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [depreciation_entries](08-finance-and-operations.md#depreciation_entries)

## depreciation_entries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `asset_id` | bigint | required | — |
| `period_id` | bigint | required | — |
| `entry_id` | bigint | required | — |
| `amount` | numeric(20,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, asset_id, period_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, asset_id` → [fixed_assets](08-finance-and-operations.md#fixed_assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, period_id` → [fiscal_periods](08-finance-and-operations.md#fiscal_periods) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## bank_accounts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `ledger_account_id` | bigint | required | — |
| `name` | character varying(140) | required | — |
| `currency` | character(3) | required | — |
| `masked_number` | character varying(40) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, ledger_account_id` → [ledger_accounts](08-finance-and-operations.md#ledger_accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [bank_transactions](08-finance-and-operations.md#bank_transactions)

## bank_transactions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `bank_id` | bigint | required | — |
| `booked_on` | date | required | — |
| `reference` | character varying(180) | required | — |
| `amount` | numeric(20,4) | required | — |
| `entry_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, bank_id, reference)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, bank_id` → [bank_accounts](08-finance-and-operations.md#bank_accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, entry_id` → [journal_entries](08-finance-and-operations.md#journal_entries) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
