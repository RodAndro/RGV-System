# RGV Multi-Tech Services
## System Features and Database Guide

**Prepared:** 3 December 2026  
**System:** RGV Multi-Tech Services operations platform  
**Database:** Supabase PostgreSQL

## 1. Purpose and scope

This guide describes the implemented system as represented by the application routes, services, mobile client, migrations, and the live Supabase PostgreSQL schema inspected for this document. It covers the public booking flow, administrator and employee portals, React web client, Flutter employee app, supporting integrations, and the database tables and columns.

The database section documents schema metadata only. It contains no production records, credentials, passwords, tokens, or customer data. Names of columns are listed because they are part of the schema; sensitive column values are never included.

## 2. System overview

RGV Multi-Tech Services is a service-request and inventory operations platform. Laravel provides the server-rendered staff portal, authentication, REST API, business rules, reporting, and administration. The separate React SPA is served under `/app`; the Flutter app supports employee workflows on mobile. Supabase PostgreSQL is the shared runtime database.

| Component | Purpose |
|---|---|
| Laravel 12 | Server-rendered public and staff pages, role-protected workflows, REST API, scheduled/queued jobs, and integrations |
| React 18 + TypeScript | Authenticated SPA for dashboard, inventory, borrow requests, and profile workflows |
| Flutter | Employee mobile app with Supabase Auth, restricted database RPCs, and Realtime updates |
| Supabase PostgreSQL | Shared relational database used by Laravel and the mobile app |
| Supabase Auth | Employee mobile identity and MFA; Laravel provisions and links employee accounts |
| Caddy / Docker Compose | Reverse-proxy and container deployment; only the proxy publishes application ports |
| Ollama | Optional locally hosted model used by the administrator report chatbot |

The reverse proxy serves the SPA at `/app` and sends Laravel routes such as `/`, `/booking`, `/login`, `/admin`, `/employee`, and `/api/*` to Laravel. Laravel connects to the configured Supabase PostgreSQL project. Flutter uses Supabase Auth and approved RPC functions directly; it does not need a Laravel host URL for its core mobile workflows. The browser does not connect directly to PostgreSQL or Ollama.

There is no local database container in the Docker stack. The current application runtime is configured for Supabase PostgreSQL. Automated backend tests use isolated, disposable SQLite databases so that tests do not alter the shared Supabase project.

## 3. Roles and access

Protected access is validated by server-side middleware and database functions. Hiding a button in a client is not the security boundary.

| Role | Main interfaces | Access summary |
|---|---|---|
| Public visitor | Laravel public pages | Submit a work request, track it by reference, and use the Philippine address picker. No account is needed for these flows. |
| Employee | Laravel employee portal, React SPA, Flutter app | View available inventory and personal work/borrow records; submit, track, cancel eligible requests, and return borrowed items. |
| Administrator | Laravel admin portal and authenticated REST API | Manage users, inventory, work requests, borrow requests, reports, audit records, imports/exports, backups, notifications, and Trash/Archives. |

Laravel portal authentication uses web sessions. Protected REST API clients use Sanctum bearer tokens and role middleware. The Flutter employee app authenticates with Supabase Auth, verifies the linked active employee identity through restricted RPC functions, and uses Supabase MFA where required. Laravel employee portal routes also require the employee role and MFA middleware.

## 4. Features by role

### 4.1 Public visitor

- View the public landing page.
- Submit a service/work request without creating an account.
- Provide contact details, service purpose, reason, requested date/time, and address. The form supports structured Philippine address selection using region, province, city/municipality, and barangay data.
- Receive a generated booking reference and use it to track the request or search for a prior request.
- The requested date must be in the future; preferred time is restricted to office hours (8:00 AM–5:00 PM).

Public visitors cannot browse the inventory catalogue or resolve inventory QR codes. The public inventory-browsing and QR-lookup feature was removed. Employee-authenticated mobile lookup and administrator QR-label generation remain separate features.

### 4.2 Employee

#### Laravel employee portal

- Dashboard with the employee's borrow-request totals and statuses, recent personal requests, available inventory, low-stock items, and assigned work requests.
- Browse and search available inventory; filter by category and condition, view item details, and review low-stock items.
- Create a borrow request with one or more inventory items, quantities, reason, borrow date, and due date.
- View only the employee's own borrow-request records and their item/status details.
- Cancel an eligible pending request. A request cannot be cancelled by another employee.
- Mark an approved request as borrowed and submit returned items with returned condition, damage notes, and return location.
- View assigned work requests and their details.
- View and manage personal notifications.
- Manage profile information, enable or disable MFA, manage notification preferences, and export personal data or order history.

#### Flutter employee app

- Sign in with Supabase Auth and complete the applicable TOTP MFA flow.
- View an employee dashboard and recent borrow-request activity.
- Search inventory and scan a printed QR code to look up an item. QR lookup is an authenticated employee operation, not a public catalogue endpoint.
- Submit multi-item borrow requests, cancel eligible requests, and view returnable items.
- Return selected items with condition and optional damage notes.
- Receive borrow-request changes through Supabase Realtime.
- Update profile name/phone and change the Supabase Auth password.
- Mobile borrow and return operations use idempotency keys to prevent duplicate processing after retries.

### 4.3 Administrator

#### Dashboard and work requests

- View aggregate counts for bookings, pending work, employees, inventory, borrowed/returned items, low stock, imports/exports, audit events, API activity, and backup status.
- Search and filter work requests by status, name, reference, letter, and date; review a calendar of pending/approved work.
- Approve or reject pending work requests, add rejection remarks, cancel eligible work, mark approved work complete, and assign an employee.
- Send status notifications to requesters and assigned employees where configured.
- Move eligible completed or rejected work requests to Trash.

#### Inventory and borrowing

- Create, view, edit, filter, and soft-delete inventory items; detect duplicate item names within a category and duplicate item codes.
- Track quantity, unit, category, item code, status, condition, date added, description, and low-stock threshold.
- Review low-stock items and generate downloadable QR labels using immutable item tokens.
- Import inventory using supported CSV/XLS/XLSX files, preview before import, choose duplicate handling, and review import progress/error reports.
- Approve or reject borrow requests, mark approved requests as borrowed, and process item returns.
- Borrow workflows reserve stock transactionally while requests are pending; rejection/cancellation releases the reservation. Returning a line restores stock once and records condition/evidence metadata.
- View item/request histories and report summaries.

Current active inventory categories are **Official Materials**, **Tools**, **Supplies**, and **Equipment**. There is no separate administrator category CRUD screen; these are the active catalogue categories maintained by the application data setup.

The administrator inventory create/edit forms no longer expose **Unit Cost** or **Location / Storage location**. The database and some API/import-export structures retain corresponding legacy fields; their presence in the schema does not mean they are visible in those forms.

#### Users, reports, and notifications

- Create and edit administrator or employee accounts, assign roles, activate/deactivate accounts, inspect account details and recent login history, force logout, and manage eligible account deletion.
- Employee provisioning links Laravel user records with Supabase Auth. Access is disabled and sessions/tokens are revoked as part of the removal flow so a soft-deleted account can be restored.
- Administrators can impersonate another account through the protected impersonation flow.
- Review booking, inventory, borrow-request, and user reports with supported filters and aggregate statistics.
- View and manage in-app notifications, mark notifications read, and clear notification lists.
- Use the administrator-only report chatbot for questions about supported live records, audit activity, backups, dashboard aggregates, and report summaries. The chatbot uses deterministic record/report handlers first and may use the locally hosted Ollama model to phrase answers from retrieved report context. It is not the removed AI-insights/forecast/recommendations feature.

#### Audit, imports/exports, backup, Trash

- Review and filter audit logs, inspect individual events, and export audit records as CSV or PDF. The audit page also summarizes suspicious rapid activity patterns.
- Import inventory and users; preview supported files, monitor progress, inspect import failures, and download error reports.
- Export inventory, bookings, and users in supported spreadsheet/CSV formats. User exports redact personally identifiable fields. Booking and inventory report PDFs include separate blank “Signed by” and “Witnessed by” signature-over-printed-name lines; booking invoices can also be generated.
- Run and export database backups, restore a backup archive, verify backup checksums, review status/retention and scheduled-task information, and configure backup notification addresses and the S3 backup option through the separately protected backup settings screen.
- Review the Trash and Archives for supported soft-deleted records. In Trash, select multiple records across types on the current page to restore or archive them together; each bulk operation is transactional. Individual restore/archive actions remain available. Permanent deletion is disabled in these screens.

The Trash currently covers six modeled record types: bookings, borrow requests, inventory items, inventory categories, notifications, and user accounts. It is not a universal recycle bin for every framework or operational table. Clearing audit logs, backup records, queue/cache data, or other technical records is a separate action and may be permanent.

## 5. Shared application workflows

### Work request lifecycle

1. A visitor submits a request and receives a reference number.
2. The request starts as `pending`.
3. An administrator reviews it and may approve, reject (with remarks), or cancel it; an approved request may be assigned to an employee.
4. An approved request can be marked `completed`.
5. Eligible completed/rejected records can be soft-deleted into Trash and restored by an administrator.

### Borrow lifecycle and stock safety

1. An employee requests available stock for a date range and supplies a reason.
2. The system validates each item and reserves/decrements quantities in a database transaction to avoid over-requesting.
3. An administrator approves or rejects the request. Rejection releases reserved quantities.
4. An approved request is marked borrowed. The employee or administrator records item returns and conditions.
5. Returned quantities are restored once; complete requests become `returned`. Overdue state is derived from borrowed status and due date.

### Data recovery

- Soft-deletable business records are placed in Trash by the application models and can be restored by an administrator.
- Archiving changes the visibility grouping from Trash to Archives without permanently deleting the record.
- The Trash UI currently disables permanent deletion for the six supported types.
- Database backups are separate archive files stored on the Laravel configured local storage disk; the `backup_monitoring` table records backup metadata/status. Backup files are not rows in Supabase PostgreSQL.

## 6. API and integrations

- Health check: `GET /api/health` returns application status/version/commit and database connectivity.
- Versioned REST API base: `/api/v1`. Login issues a Sanctum bearer token; authenticated reads are role-limited, and inventory/borrow-request mutations plus booking reads are administrator-only where defined.
- Mobile Supabase backend: restricted RPC operations support employee identity/profile, dashboard, inventory lookup/search, borrow requests, cancellation, returns, and recent-request dismissal. Realtime publishes borrow-request changes subject to the configured database policies.
- Public Philippine location endpoints provide address-picker data.
- Admin report chatbot endpoint: `POST /api/chatbot/query`, authenticated, administrator-only, and rate-limited.

Swagger/OpenAPI routes are configured, but the OpenAPI specification file was absent from the inspected checkout. The routes return `404` when that file is missing, so this guide does not claim that interactive API documentation is currently available.

## 7. Data, security, and operational notes

- The current runtime database is Supabase PostgreSQL. Laravel Eloquent migrations define application schema; the native app uses the same Supabase project.
- Never put a Supabase server secret, database password, or private credentials in the Flutter client. The mobile app uses only public client configuration and a signed-in employee session.
- Server-side middleware, Sanctum abilities/roles, Supabase Auth identity linking, restricted security-definer RPCs, and Row Level Security policies govern access.
- Authentication material such as password hashes, MFA secrets/recovery codes, and access-token values is not included in this document.
- Import files, generated exports, evidence files, and backup archives may be held in Laravel file storage. These are files, not PostgreSQL rows; deployments must configure their storage and retention separately.
- Backend automated tests use disposable SQLite, while CI also validates migrations against an isolated PostgreSQL service. Do not run seeders or migrations against production without confirming the target project and credentials.
- This guide describes implemented behavior and inspected schema as of **3 December 2026**. Environment-specific live URL, team names, adviser details beyond those supplied in the repository, and demo credentials are deliberately omitted.

## 8. Implemented scope and exclusions

| Capability | Current status |
|---|---|
| Public work-request submission and reference tracking | Implemented |
| Public inventory browsing / public QR lookup | Removed |
| Admin-generated QR labels and employee-authenticated mobile lookup | Implemented |
| Admin inventory and borrow management | Implemented |
| Four active inventory categories | Implemented; no separate category CRUD screen |
| Unit Cost and Location on the admin inventory forms | Removed from those forms; legacy schema/API/import-export fields remain |
| Admin system settings page and system-health page | Removed |
| Admin AI insights, forecast, and inventory recommendations | Removed |
| Admin report chatbot | Retained; separate from removed insight features |
| Supabase PostgreSQL as the shared runtime database | Implemented |
| Trash/Archives for supported soft-deleted records | Implemented for six modeled record types |

## 9. Database design overview

The live Supabase `public` schema inspected for this guide contains **41 tables and 396 columns**. The catalog below was generated from PostgreSQL `information_schema`; the foreign-key notes show actual declared relationships and delete behavior. Columns are listed in ordinal order. Types are PostgreSQL types; nullable indicates whether the database permits `NULL`. Key notes identify primary keys, unique constraints, and foreign keys.

No sample rows or live record values are included. Some tables are framework infrastructure (for example queues, cache, sessions, and migration history) rather than end-user features.

### Relationship summary

- **Work requests:** `bookings.employee_id` optionally links a booking to `users.id`.
- **Inventory:** `inventories.category_id` links an item to `inventory_categories.id`; `borrow_items` joins inventory items to borrow requests.
- **Borrowing:** `borrow_requests.employee_id` links to the requester; `approved_by` links to an administrator; item return evidence can be attached to a borrow line/request.
- **Accounts and governance:** roles and permissions use Spatie's polymorphic user-role join and role-permission joins; notification preferences, notifications, login history, audit records, imports, exports, and chatbot interactions relate to users where applicable.
- **Mobile safeguards:** idempotency and recent-request dismissal records are scoped to employee/request IDs and cascade with their parent records.
- Foreign-key deletion rules are listed on the affected column in the full catalog. Soft deletion in application code is distinct from a PostgreSQL `ON DELETE` action.

## 10. Complete database table and column catalog

### Schema source and notation
The following catalog lists every table and column found in the live Supabase `public` schema during inspection. Foreign-key notes include the target and PostgreSQL delete rule. Defaults are intentionally omitted; only structure is documented.

### Service operations

#### `bookings`
Public work requests, requester contact/address details, lifecycle timestamps, and optional employee assignment.

Relationships: `employee_id` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `reference_number` | `varchar(255)` | No | UNIQUE |
| `full_name` | `varchar(255)` | No | - |
| `email` | `varchar(255)` | No | - |
| `contact_number` | `varchar(255)` | No | - |
| `address` | `text` | No | - |
| `preferred_date` | `date` | No | - |
| `preferred_time` | `time without time zone` | No | - |
| `purpose_category` | `varchar(255)` | No | - |
| `reason` | `text` | Yes | - |
| `status` | `varchar(255)` | No | - |
| `employee_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `remarks` | `text` | Yes | - |
| `attachment_path` | `varchar(255)` | Yes | - |
| `approved_at` | `timestamp` | Yes | - |
| `rejected_at` | `timestamp` | Yes | - |
| `completed_at` | `timestamp` | Yes | - |
| `cancelled_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `deleted_at` | `timestamp` | Yes | - |
| `lock_version` | `integer` | No | - |
| `archived_at` | `timestamp` | Yes | - |
| `first_name` | `varchar(100)` | Yes | - |
| `middle_initial` | `varchar(10)` | Yes | - |
| `surname` | `varchar(100)` | Yes | - |
| `street_address` | `varchar(255)` | Yes | - |
| `street_address_line2` | `varchar(255)` | Yes | - |
| `barangay` | `varchar(150)` | Yes | - |
| `city_municipality` | `varchar(150)` | Yes | - |
| `province` | `varchar(150)` | Yes | - |
| `region` | `varchar(150)` | Yes | - |
| `postal_code` | `varchar(10)` | Yes | - |
| `region_code` | `varchar(10)` | Yes | - |
| `province_code` | `varchar(10)` | Yes | - |
| `city_municipality_code` | `varchar(10)` | Yes | - |
| `barangay_code` | `varchar(10)` | Yes | - |

### Inventory and borrowing

#### `borrow_items`
Line items connecting a borrow request to inventory, quantities, conditions, and return evidence.

Relationships: `borrow_request_id` -> `borrow_requests.id` (on delete cascade); `inventory_id` -> `inventories.id` (on delete cascade); `return_evidence_id` -> `borrow_return_evidences.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `borrow_request_id` | `bigint` | No | FK -> borrow_requests.id (on delete cascade) |
| `inventory_id` | `bigint` | No | FK -> inventories.id (on delete cascade) |
| `quantity` | `integer` | No | - |
| `condition_borrowed` | `varchar(255)` | No | - |
| `condition_returned` | `varchar(255)` | Yes | - |
| `is_returned` | `boolean` | No | - |
| `returned_at` | `timestamp` | Yes | - |
| `damage_notes` | `text` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `reserved_quantity` | `integer` | No | - |
| `return_evidence_id` | `bigint` | Yes | FK -> borrow_return_evidences.id (on delete set null) |

#### `borrow_requests`
Employee requests for inventory with approval, due date, return, and soft-delete/archive state.

Relationships: `employee_id` -> `users.id` (on delete cascade); `approved_by` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `request_number` | `varchar(255)` | No | UNIQUE |
| `employee_id` | `bigint` | No | FK -> users.id (on delete cascade) |
| `approved_by` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `status` | `varchar(255)` | No | - |
| `reason` | `text` | No | - |
| `borrow_date` | `date` | No | - |
| `due_date` | `date` | No | - |
| `return_date` | `date` | Yes | - |
| `admin_remarks` | `text` | Yes | - |
| `approved_at` | `timestamp` | Yes | - |
| `rejected_at` | `timestamp` | Yes | - |
| `borrowed_at` | `timestamp` | Yes | - |
| `returned_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `deleted_at` | `timestamp` | Yes | - |
| `lock_version` | `integer` | No | - |
| `cancelled_at` | `timestamp` | Yes | - |
| `return_location` | `varchar(255)` | Yes | - |
| `archived_at` | `timestamp` | Yes | - |

#### `borrow_return_evidences`
Evidence metadata associated with borrow returns and the uploading user.

Relationships: `uploaded_by` -> `users.id` (on delete set null); `borrow_request_id` -> `borrow_requests.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `borrow_request_id` | `bigint` | No | FK -> borrow_requests.id (on delete cascade) |
| `idempotency_key` | `varchar(255)` | No | UNIQUE |
| `drive_file_id` | `varchar(255)` | Yes | - |
| `file_name` | `varchar(255)` | No | - |
| `mime_type` | `varchar(255)` | Yes | - |
| `uploaded_by` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `uploaded_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `inventories`
Inventory catalogue items, category, stock quantity, status, condition, QR token, and soft-delete/archive data.

Relationships: `category_id` -> `inventory_categories.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `item_code` | `varchar(255)` | No | UNIQUE |
| `name` | `varchar(255)` | No | - |
| `description` | `text` | Yes | - |
| `category_id` | `bigint` | No | FK -> inventory_categories.id (on delete cascade) |
| `quantity` | `integer` | No | - |
| `unit` | `varchar(255)` | No | - |
| `unit_cost` | `numeric(10,2)` | Yes | - |
| `status` | `varchar(255)` | No | - |
| `condition` | `varchar(255)` | No | - |
| `location` | `varchar(255)` | Yes | - |
| `image_path` | `varchar(255)` | Yes | - |
| `low_stock_threshold` | `integer` | No | - |
| `date_added` | `date` | No | - |
| `is_active` | `boolean` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `deleted_at` | `timestamp` | Yes | - |
| `lock_version` | `integer` | No | - |
| `brand` | `varchar(255)` | Yes | - |
| `qr_token` | `varchar(255)` | Yes | UNIQUE |
| `archived_at` | `timestamp` | Yes | - |

#### `inventory_categories`
Inventory category names and active/soft-delete/archive state.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `name` | `varchar(255)` | No | - |
| `slug` | `varchar(255)` | No | UNIQUE |
| `description` | `text` | Yes | - |
| `icon` | `varchar(255)` | Yes | - |
| `is_active` | `boolean` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `deleted_at` | `timestamp` | Yes | - |
| `archived_at` | `timestamp` | Yes | - |

### Accounts and permissions

#### `login_history`
User login events and request metadata.

Relationships: `user_id` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | No | FK -> users.id (on delete cascade) |
| `ip_address` | `varchar(45)` | Yes | - |
| `user_agent` | `text` | Yes | - |
| `logged_in_at` | `timestamp` | Yes | - |
| `logged_out_at` | `timestamp` | Yes | - |
| `session_id` | `varchar(255)` | Yes | - |
| `is_impersonation` | `boolean` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `model_has_permissions`
Polymorphic model-to-permission assignments managed by Spatie permissions.

Relationships: `permission_id` -> `permissions.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `permission_id` | `bigint` | No | PK; FK -> permissions.id (on delete cascade) |
| `model_type` | `varchar(255)` | No | PK |
| `model_id` | `bigint` | No | PK |

#### `model_has_roles`
Polymorphic model-to-role assignments managed by Spatie permissions.

Relationships: `role_id` -> `roles.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `role_id` | `bigint` | No | PK; FK -> roles.id (on delete cascade) |
| `model_type` | `varchar(255)` | No | PK |
| `model_id` | `bigint` | No | PK |

#### `permissions`
Permission names and guards.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `name` | `varchar(255)` | No | UNIQUE |
| `guard_name` | `varchar(255)` | No | UNIQUE |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `role_has_permissions`
Role-to-permission assignments managed by Spatie permissions.

Relationships: `permission_id` -> `permissions.id` (on delete cascade); `role_id` -> `roles.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `permission_id` | `bigint` | No | PK; FK -> permissions.id (on delete cascade) |
| `role_id` | `bigint` | No | PK; FK -> roles.id (on delete cascade) |

#### `roles`
Role names and guards, including administrator and employee roles.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `name` | `varchar(255)` | No | UNIQUE |
| `guard_name` | `varchar(255)` | No | UNIQUE |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `users`
Staff profiles, role-linked identity, account status, MFA metadata, and soft-delete/archive state.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `name` | `varchar(255)` | No | - |
| `email` | `varchar(255)` | No | UNIQUE |
| `email_verified_at` | `timestamp` | Yes | - |
| `password` | `varchar(255)` | No | - |
| `remember_token` | `varchar(100)` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `phone` | `varchar(255)` | Yes | - |
| `address` | `text` | Yes | - |
| `avatar_path` | `varchar(255)` | Yes | - |
| `is_active` | `boolean` | No | - |
| `last_login_at` | `timestamp` | Yes | - |
| `mfa_enabled` | `boolean` | No | - |
| `mfa_secret` | `varchar(255)` | Yes | - |
| `mfa_type` | `varchar(255)` | No | - |
| `mfa_verified_at` | `timestamp` | Yes | - |
| `mfa_recovery_codes` | `json` | Yes | - |
| `lock_version` | `integer` | No | - |
| `supabase_auth_id` | `uuid` | Yes | UNIQUE |
| `deleted_at` | `timestamp` | Yes | - |
| `archived_at` | `timestamp` | Yes | - |

### Notifications

#### `notification_preferences`
Per-user email and in-app notification preferences by notification type.

Relationships: `user_id` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | No | UNIQUE; FK -> users.id (on delete cascade) |
| `type` | `varchar(255)` | No | UNIQUE |
| `email_enabled` | `boolean` | No | - |
| `in_app_enabled` | `boolean` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `notifications`
In-app notification payload, read state, recipient, and soft-delete/archive state.

Relationships: `user_id` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete cascade) |
| `type` | `varchar(255)` | No | - |
| `title` | `varchar(255)` | Yes | - |
| `message` | `text` | Yes | - |
| `link` | `varchar(255)` | Yes | - |
| `is_read` | `boolean` | No | - |
| `read_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `deleted_at` | `timestamp` | Yes | - |
| `archived_at` | `timestamp` | Yes | - |

### Reports

#### `reports`
Generated report metadata and the user who generated it.

Relationships: `generated_by` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `report_number` | `varchar(255)` | No | UNIQUE |
| `generated_by` | `bigint` | No | FK -> users.id (on delete cascade) |
| `type` | `varchar(255)` | No | - |
| `title` | `varchar(255)` | No | - |
| `summary` | `text` | Yes | - |
| `data` | `json` | Yes | - |
| `file_path` | `varchar(255)` | Yes | - |
| `file_format` | `varchar(255)` | No | - |
| `report_date` | `date` | No | - |
| `start_date` | `date` | Yes | - |
| `end_date` | `date` | Yes | - |
| `is_ai_generated` | `boolean` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

### Audit and security

#### `audit_logs`
Application audit events with actor, auditable record, request context, and integrity metadata.

Relationships: `user_id` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `event` | `varchar(255)` | No | - |
| `auditable_type` | `varchar(255)` | Yes | - |
| `auditable_id` | `bigint` | Yes | - |
| `old_values` | `json` | Yes | - |
| `new_values` | `json` | Yes | - |
| `ip_address` | `varchar(255)` | Yes | - |
| `user_agent` | `text` | Yes | - |
| `url` | `varchar(255)` | Yes | - |
| `checksum` | `varchar(64)` | No | - |
| `previous_checksum` | `varchar(64)` | Yes | - |
| `archived_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `chatbot_interactions`
Administrator report-chatbot requests, outcomes, sources, and model metadata.

Relationships: `user_id` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `question_hash` | `char(64)` | No | - |
| `page_type` | `varchar(32)` | No | - |
| `source_refs` | `json` | Yes | - |
| `response` | `text` | Yes | - |
| `model_name` | `varchar(100)` | Yes | - |
| `response_time_ms` | `integer` | No | - |
| `outcome` | `varchar(32)` | No | - |
| `created_at` | `timestamp` | No | - |
| `confidence` | `numeric(4,3)` | Yes | - |

### Import and export

#### `data_migration_mappings`
Mappings used to track or reconcile imported/migrated data identifiers.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `source_fingerprint` | `varchar(64)` | No | UNIQUE |
| `source_table` | `varchar(255)` | No | UNIQUE |
| `source_key` | `text` | No | UNIQUE |
| `target_key` | `text` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `export_logs`
Export job type, filters, status, output metadata, and requesting user.

Relationships: `user_id` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `type` | `varchar(255)` | No | - |
| `format` | `varchar(255)` | No | - |
| `status` | `varchar(255)` | No | - |
| `filters` | `json` | Yes | - |
| `columns` | `json` | Yes | - |
| `record_count` | `integer` | No | - |
| `file_path` | `varchar(255)` | Yes | - |
| `failure_message` | `text` | Yes | - |
| `started_at` | `timestamp` | Yes | - |
| `completed_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

### API and mobile controls

#### `api_rate_limits`
Recorded API rate-limit or request-control events associated with a user where available.

Relationships: `user_id` -> `users.id` (on delete set null).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `tier` | `varchar(255)` | No | - |
| `key` | `varchar(255)` | No | - |
| `ip_address` | `varchar(255)` | Yes | - |
| `limit_per_minute` | `integer` | No | - |
| `remaining` | `integer` | No | - |
| `blocked` | `boolean` | No | - |
| `reset_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `mobile_api_rate_limits`
Legacy mobile rate-limit counter table found in the schema; no active application or RPC reference was found in the inspected code.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `key` | `char(64)` | No | PK |
| `hits` | `integer` | No | - |
| `window_started_at` | `timestamptz` | No | - |
| `updated_at` | `timestamptz` | No | - |

#### `mobile_borrow_idempotency`
Idempotency keys and response metadata for employee borrow submissions.

Relationships: `employee_id` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `employee_id` | `bigint` | No | PK; FK -> users.id (on delete cascade) |
| `idempotency_key` | `varchar(64)` | No | PK |
| `request_hash` | `char(64)` | No | - |
| `response_payload` | `jsonb` | Yes | - |
| `created_at` | `timestamptz` | No | - |

#### `mobile_login_attempts`
Legacy mobile login-attempt counter table found in the schema; no active application or RPC reference was found in the inspected code.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `key` | `char(64)` | No | PK |
| `attempts` | `smallint` | No | - |
| `window_started_at` | `timestamptz` | No | - |
| `updated_at` | `timestamptz` | No | - |

#### `mobile_recent_request_dismissals`
Employee dismissals of recent borrow requests from the mobile dashboard.

Relationships: `borrow_request_id` -> `borrow_requests.id` (on delete cascade); `employee_id` -> `users.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `employee_id` | `bigint` | No | PK; FK -> users.id (on delete cascade) |
| `borrow_request_id` | `bigint` | No | PK; FK -> borrow_requests.id (on delete cascade) |
| `dismissed_at` | `timestamptz` | No | - |

#### `mobile_return_idempotency`
Idempotency keys and saved outcomes for mobile item-return submissions.

Relationships: `employee_id` -> `users.id` (on delete cascade); `borrow_request_id` -> `borrow_requests.id` (on delete cascade).

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `employee_id` | `bigint` | No | PK; FK -> users.id (on delete cascade) |
| `borrow_request_id` | `bigint` | No | PK; FK -> borrow_requests.id (on delete cascade) |
| `idempotency_key` | `varchar(64)` | No | PK |
| `request_payload` | `jsonb` | No | - |
| `response_payload` | `jsonb` | No | - |
| `created_at` | `timestamptz` | No | - |

### Reference data

#### `ph_locations`
Philippine region, province, city/municipality, and barangay address-picker reference data.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `psgc_id` | `varchar(10)` | No | UNIQUE |
| `name` | `varchar(255)` | No | - |
| `type` | `varchar(32)` | No | - |
| `parent_psgc_id` | `varchar(10)` | Yes | - |
| `region_psgc_id` | `varchar(10)` | Yes | - |
| `province_psgc_id` | `varchar(10)` | Yes | - |
| `city_psgc_id` | `varchar(10)` | Yes | - |
| `postal_code` | `varchar(10)` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

### Operations and retention

#### `backup_monitoring`
Status and file metadata for database backup runs.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `disk` | `varchar(255)` | No | - |
| `status` | `varchar(255)` | No | - |
| `file_path` | `varchar(255)` | Yes | - |
| `size_bytes` | `bigint` | No | - |
| `message` | `text` | Yes | - |
| `started_at` | `timestamp` | Yes | - |
| `completed_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `checksum` | `varchar(64)` | Yes | - |

#### `scheduled_tasks`
Scheduled task execution records, including command, status, timestamps, duration, output, and failure information.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `command` | `varchar(255)` | No | - |
| `status` | `varchar(255)` | No | - |
| `started_at` | `timestamp` | Yes | - |
| `finished_at` | `timestamp` | Yes | - |
| `duration_ms` | `integer` | Yes | - |
| `output` | `text` | Yes | - |
| `failure_message` | `text` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `settings`
Legacy settings table present in the database schema. No active System Settings page or application lookup for this table was found in the inspected route/controller code; backup settings are handled separately through environment configuration.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `key` | `varchar(255)` | No | UNIQUE |
| `value` | `text` | Yes | - |
| `type` | `varchar(255)` | No | - |
| `group` | `varchar(255)` | No | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

### Laravel framework

#### `cache`
Laravel cache entries.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `key` | `varchar(255)` | No | PK |
| `value` | `text` | No | - |
| `expiration` | `integer` | No | - |

#### `cache_locks`
Laravel distributed cache-lock records.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `key` | `varchar(255)` | No | PK |
| `owner` | `varchar(255)` | No | - |
| `expiration` | `integer` | No | - |

#### `failed_jobs`
Queue jobs that exhausted their retry policy.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `uuid` | `varchar(255)` | No | UNIQUE |
| `connection` | `text` | No | - |
| `queue` | `text` | No | - |
| `payload` | `text` | No | - |
| `exception` | `text` | No | - |
| `failed_at` | `timestamp` | No | - |

#### `job_batches`
Laravel queue batch progress and completion metadata.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `varchar(255)` | No | PK |
| `name` | `varchar(255)` | No | - |
| `total_jobs` | `integer` | No | - |
| `pending_jobs` | `integer` | No | - |
| `failed_jobs` | `integer` | No | - |
| `failed_job_ids` | `text` | No | - |
| `options` | `text` | Yes | - |
| `cancelled_at` | `integer` | Yes | - |
| `created_at` | `integer` | No | - |
| `finished_at` | `integer` | Yes | - |

#### `jobs`
Queued Laravel jobs awaiting processing.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `queue` | `varchar(255)` | No | - |
| `payload` | `text` | No | - |
| `attempts` | `smallint` | No | - |
| `reserved_at` | `integer` | Yes | - |
| `available_at` | `integer` | No | - |
| `created_at` | `integer` | No | - |

#### `migrations`
Laravel migration names and batch sequence.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `integer` | No | PK |
| `migration` | `varchar(255)` | No | - |
| `batch` | `integer` | No | - |

#### `password_reset_tokens`
Password-reset token records.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `email` | `varchar(255)` | No | PK |
| `token` | `varchar(255)` | No | - |
| `created_at` | `timestamp` | Yes | - |

#### `personal_access_tokens`
Sanctum personal access token metadata; token secrets are not documented.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `tokenable_type` | `varchar(255)` | No | - |
| `tokenable_id` | `bigint` | No | - |
| `name` | `text` | No | - |
| `token` | `varchar(64)` | No | UNIQUE |
| `abilities` | `text` | Yes | - |
| `last_used_at` | `timestamp` | Yes | - |
| `expires_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

#### `sessions`
Laravel web-session records.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `varchar(255)` | No | PK |
| `user_id` | `bigint` | Yes | - |
| `ip_address` | `varchar(45)` | Yes | - |
| `user_agent` | `text` | Yes | - |
| `payload` | `text` | No | - |
| `last_activity` | `integer` | No | - |

### Activity tracking and import processing

#### `activity_log`
Tracked model changes and application activity recorded by the activity-log package.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `log_name` | `varchar(255)` | Yes | - |
| `description` | `text` | No | - |
| `subject_type` | `varchar(255)` | Yes | - |
| `subject_id` | `bigint` | Yes | - |
| `causer_type` | `varchar(255)` | Yes | - |
| `causer_id` | `bigint` | Yes | - |
| `properties` | `json` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |
| `event` | `varchar(255)` | Yes | - |
| `batch_uuid` | `uuid` | Yes | - |

#### `import_logs`
Import type, source file, progress, duplicate policy, results, errors, and requesting user.

| Column | PostgreSQL type | Nullable | Key / relationship |
|---|---|---|---|
| `id` | `bigint` | No | PK |
| `user_id` | `bigint` | Yes | FK -> users.id (on delete set null) |
| `type` | `varchar(255)` | No | - |
| `file_name` | `varchar(255)` | Yes | - |
| `status` | `varchar(255)` | No | - |
| `total_rows` | `integer` | No | - |
| `processed_rows` | `integer` | No | - |
| `successful_rows` | `integer` | No | - |
| `failed_rows` | `integer` | No | - |
| `duplicate_strategy` | `varchar(255)` | No | - |
| `errors` | `json` | Yes | - |
| `error_report_path` | `varchar(255)` | Yes | - |
| `started_at` | `timestamp` | Yes | - |
| `completed_at` | `timestamp` | Yes | - |
| `created_at` | `timestamp` | Yes | - |
| `updated_at` | `timestamp` | Yes | - |

## 11. Reading the catalog

- **PK** means primary key; **UNIQUE** means a unique database constraint; **FK** identifies a declared foreign key and its target.
- The `Nullable` column reflects PostgreSQL `is_nullable`. A nullable field can still have application-level validation rules.
- Database columns may support compatibility, mobile workflows, imports/exports, auditability, or framework infrastructure even when they are not editable in a particular screen.
- The database schema is authoritative for persisted structure; route and controller behavior is authoritative for which user-facing features are currently exposed.

