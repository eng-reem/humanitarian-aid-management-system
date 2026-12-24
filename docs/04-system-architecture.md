# 04 — System Architecture (Proposal)

| | |
|---|---|
| **Document status** | Draft v0.3: modular monolith direction **approved 2026-12-24**. Hybrid web + API **approved** (ADR-0002 rev. 2, ADR-0011 accepted). Other ADRs still *Proposed* |
| **Last updated** | 2026-12-24 |
| **Changes in v0.3** | **Hybrid architecture**: Inertia web app + versioned REST API `/api/v1` (Sanctum, OpenAPI) sharing one application layer (§5, §6, §7, §12; ADR-0002 rev. 2, ADR-0011) |
| **Changes in v0.2** | Verified versions (Laravel 13, PHP 8.4, Inertia 3). Indicator engine with pluggable data sources (§10). Key-separated HMAC blind indexes and field-level access control (§9). Real-data-only dashboards. Environment assessment moved to doc 13 |
| **Related** | [Vision & Scope](01-project-vision-and-scope.md) · [Modules](../project-management/modules.md) · [ADRs](decisions/architecture-decisions.md) |

> This document proposes the architecture **before any code is written**. Decisions marked *Proposed* in the ADR log become *Accepted* only after review.

---

## 1. Architectural style: modular monolith

Aid Tracker is **one Laravel application, one database, one deployment**, divided internally into **modules** with clear boundaries.

| Option | Verdict | Why |
|---|---|---|
| Classic Laravel app (all code in `app/Models`, `app/Http/Controllers`) | ✗ | With 12+ domains, the folders become unreadable and dependencies between domains are invisible |
| **Modular monolith** | ✔ | Domain boundaries are visible in the folder structure. Still simple to run, test, deploy and debug |
| Microservices | ✗ | Distributed transactions, network failures, multiple deployments. Huge cost, no benefit for one organisation and one developer |

The boundaries also make a future extraction possible (for example, moving Data Collection to its own service) **if** a real need ever appears. We are not designing for that today.

The single application has **two delivery channels** over **one application layer** (ADR-0002, ADR-0011):

```mermaid
flowchart TB
    B[Browser: GRI staff] -->|session cookie + CSRF| W[Web routes<br/>Inertia controllers]
    X[External clients: Postman, integrations,<br/>partner systems, future mobile app] -->|Bearer token| A["API routes /api/v1<br/>API controllers"]

    subgraph App["Shared application layer (per module)"]
        FR[FormRequests<br/>validation]
        PO[Policies + visibleTo scopes<br/>authorisation]
        AC[Actions<br/>business rules, transactions, events]
        QR[Query classes<br/>filters, sorting, pagination]
        FA[FieldAccess<br/>masking / reveal]
    end

    W --> App
    A --> App
    App --> M[(Eloquent models → MySQL)]

    W -->|Inertia page + props| B
    A -->|JSON API Resources v1| X
```

## 2. System context

```mermaid
flowchart LR
    subgraph Users["GRI staff (browser)"]
        HQ[HQ management]
        CO[Country office staff]
        FO[Field staff]
        ADM[System admin]
    end

    APP[(Aid Tracker<br/>Laravel + Inertia + Vue)]

    Users -->|HTTPS, session auth, Inertia| APP
    API[API clients<br/>Postman · integrations · partners] -->|HTTPS /api/v1, Sanctum token| APP
    APP --> DB[(MySQL 8)]
    APP --> FS[(File storage<br/>local / S3-compatible)]
    APP --> MAIL[Email / SMTP]
    APP -.->|Release 4| KOBO[KoboToolbox API]
    APP -.->|tiles| OSM[OpenStreetMap tiles]
```

## 3. Logical structure: platform and domain modules

```mermaid
flowchart TB
    subgraph Reporting["Reporting & Analytics (reads from all)"]
        RPT[Reporting]
    end

    subgraph Domain["Domain modules"]
        PRG[Programmes & Grants]
        BEN[Beneficiaries]
        DLV[Assistance Delivery]
        MEL[MEAL]
        CFM[Feedback & Complaints]
        DQM[Data Quality]
        DCS[Data Collection]
        FIN[Project Finance]
        SCM[Supply Chain]
    end

    subgraph Foundation["Foundation modules"]
        ORG[Organisation]
        GEO[Geography & Reference Data]
    end

    subgraph Platform["Core platform"]
        CORE[Identity & Access · Audit · Notifications · Settings & Localisation · Attachments · Approvals]
    end

    Reporting --> Domain
    Domain --> Foundation
    Foundation --> Platform
    Domain --> Platform
```

**Dependency rule:** modules may depend on modules **below** them, never above. Reporting may *read* every module but no module depends on Reporting. Within the domain layer, the allowed dependencies are listed per module in [`modules.md`](../project-management/modules.md).

## 4. Technology stack

> Versions were checked against Packagist, npm and laravel.com on 2026-12-24. The full analysis (support windows, package PHP requirements, environment options) is in [13 — Development Environment](13-development-environment.md). Exact versions are pinned in lock files at scaffolding time.

| Concern | Choice | Notes / rationale |
|---|---|---|
| Framework | **Laravel 13.x** (13.49 current) | Supported until 2028-03 (security). Laravel 12's security support ends 2027-02. Use the official **Vue starter kit** |
| Language | **PHP 8.4** | Laravel 13 needs ≥ 8.3. Pest 5 and laravel-translatable 6 need **≥ 8.4**. PHP 8.4 security support runs to 2028-12. The local machine currently has 8.2.12 (XAMPP), which is **not changed yet** (Q2) |
| Frontend | **Vue 3.5** (Composition API, `<script setup>`) | TypeScript vs JavaScript: see Q3 |
| Laravel ↔ Vue | **Inertia.js 3.x** (`inertiajs/inertia-laravel` 3.8, `@inertiajs/vue3` 3.12) | See §5 |
| Styling | **Tailwind CSS 4** | Logical utilities (`ms-*`, `pe-*`, `start-*`) for RTL |
| Database | **MySQL 8.0+ / 8.4 LTS** | Window functions, CTEs and JSON are used in analytics. MariaDB is **not** targeted (ADR-0004) |
| Roles & permissions | `spatie/laravel-permission` 8.x | Roles and permissions only. Scope is our own layer (ADR-0003) |
| Audit trail | `owen-it/laravel-auditing` 14.x *(proposed)* | Stores old/new values per model change. **Sensitive attributes are redacted** (§9). Custom table for *access* logs of sensitive records |
| Translatable reference data | `spatie/laravel-translatable` 6.x | JSON columns for `{ "en": "...", "ar": "..." }` on lookup tables only |
| UI translations in Vue | `laravel-vue-i18n` | Reuses Laravel `lang/*.json` files in Vue, so there is one source of translations |
| Excel import/export | `maatwebsite/excel` or `spatie/simple-excel` | Decide in Phase 4. `simple-excel` streams large files with low memory |
| PDF | **mPDF** or Browsershot *(not DomPDF)* | DomPDF does not shape Arabic text correctly. Must be validated with an Arabic report early |
| Charts | ApexCharts (`vue3-apexcharts`) | RTL-capable, good interactivity |
| Maps | Leaflet + OpenStreetMap tiles | A thin Vue wrapper component written by us, which keeps dependencies minimal |
| Queues | Laravel queues, `database` driver | Imports, data quality runs, exports. Redis only if needed later |
| Testing | **Pest 5** | Feature tests for business rules and authorisation. Unit tests for calculators. `arch()` tests for module boundaries |
| Code quality | Laravel Pint, Larastan (PHPStan), ESLint + Prettier | Enforced in CI |
| CI | GitHub Actions | Lint, static analysis, tests on every push |
| **Web authentication** | Starter-kit auth controllers, `web` session guard; TOTP via `pragmarx/google2fa`, QR via `bacon/bacon-qr-code` | Login, password reset, two-step sign-in (TOTP + recovery codes), CSRF |
| **API authentication** | **`laravel/sanctum` 4.x**, personal access tokens | Bearer tokens with abilities and expiry, for external clients only (§5.3) |
| **API filtering / sorting** | **`spatie/laravel-query-builder` 7.x** | Allow-listed `filter[]`, `sort`, `include` parameters. Used by **both** API and web lists (ADR-0011) |
| **API documentation** | **OpenAPI 3.1**, generated from code: `dedoc/scramble` 0.13 *(recommended)* or `darkaonline/l5-swagger` 12 | Q18. Published at `/docs/api`, and the exported `openapi.json` is committed |
| **API manual testing** | **Postman** collection + environments in `api/postman/` (no secrets) | Optional Newman run in CI later |

## 5. Delivery channels: web application and REST API

Aid Tracker serves two kinds of clients from the same backend:

| | Web application | REST API |
|---|---|---|
| Who | GRI staff in a browser | External/programmatic clients: Postman, integrations (Kobo, hotline, BI), partner systems, a future mobile app |
| Routes | `web` route files (`/projects`, `/households` …) | `api` route files under **`/api/v1`** |
| Controllers | `Http/Web/Controllers` (return Inertia pages or redirects) | `Http/Api/V1/Controllers` (return JSON) |
| Authentication | Session cookie (`web` guard, Fortify) | Sanctum personal access token (`Authorization: Bearer`) |
| Output | Inertia props (shape follows the UI) | Versioned API Resources (a **stable contract**) |
| Validation, rules, authorisation | **Shared** (§5.2, ADR-0011) | **Shared** |

The Inertia frontend **does not call `/api/v1`**. It remains a normal Inertia application. The API is a separate, documented channel for machines, not a replacement for Inertia.

### 5.1 How Inertia works (mentor notes)

You already know the **Blade** flow: route → controller → `return view('projects.index', $data)` → the server renders HTML.

Inertia keeps **everything except the last step**:

```php
// Controller: almost identical to Blade
public function index(Request $request)
{
    return Inertia::render('Programmes/Projects/Index', [
        'projects' => Web\ProjectListResource::collection(
            ProjectIndexQuery::for($request->user())->paginate(20)   // same query class as the API
        ),
        'filters' => $request->only('status', 'sector'),
    ]);
}
```

```vue
<!-- resources/js/Pages/Programmes/Projects/Index.vue -->
<script setup>
defineProps({ projects: Object, filters: Object })
</script>

<template>
  <ProjectTable :projects="projects.data" />
</template>
```

What happens:

1. **First visit:** Laravel returns a normal HTML page containing the Vue app and the page's data (props) as JSON.
2. **Later clicks** on `<Link href="/projects/5">`: Inertia sends an XHR request, Laravel returns **only JSON** (`component` + `props`), and Vue swaps the page without a full reload.
3. **Forms** use Inertia's `useForm()`. Laravel validation errors come back automatically as `form.errors.field`, just like `$errors` in Blade.

For the **web pages** you don't need API tokens, client-side routing, a separate frontend project, or CORS. Routes, middleware, policies, validation and sessions stay in Laravel, where you already have 10 years of experience. The REST API (§5.3–5.6) is built **next to** this, for other clients.

> **Security note:** every prop sent to a page is visible in the browser's page source. Never pass a full model. Always pass a Resource (or an explicit array) that contains only the fields the user may see. Masking of personal data is enforced there, through `FieldAccess` (§9).

### 5.2 One operation, two channels

The same business operation, "create a project", looks like this in both channels. Everything except the last line of each controller is shared:

```
POST /projects  (web, session)                POST /api/v1/projects  (API, token)
          │                                              │
          ▼                                              ▼
   Web\ProjectController@store                 Api\V1\ProjectController@store
          │                                              │
          └──────────────┬───────────────────────────────┘
                         ▼
   StoreProjectRequest     → authorize(): ProjectPolicy@create (+ scope)
                           → rules(): one set of validation rules
                         ▼
   CreateProject Action    → business rules (code generation, office/country checks),
                             DB transaction, audit, ProjectCreated event
                         ▼
   ┌─────────────────────┴───────────────────────┐
   ▼                                             ▼
 redirect → projects.show + flash          201 Created + Location header
 (Inertia shows the page)                  + V1\ProjectResource JSON
```

Failures are also shared and only rendered differently:

| Failure | Web (Inertia) | API |
|---|---|---|
| Validation error | Redirect back, `form.errors.*` filled | `422` `{ "message", "errors": { field: [..] } }` |
| Not authenticated | Redirect to login | `401` |
| Policy denies / out of scope | 403 page | `403` (or `404` for out-of-scope records, so their existence isn't revealed) |
| Business rule violated (e.g. project not active) | Flash error / field error | `409 Conflict` with an error `code` |
| Too many requests | — | `429` with `Retry-After` |

### 5.3 Authentication: web vs API

**Web: session-based (stateful)**
1. The user submits the login form (Fortify). Laravel checks the password hash, regenerates the session id and stores the user id in the server-side session.
2. The browser receives an **HttpOnly, Secure, SameSite=Lax session cookie**. JavaScript cannot read it.
3. Every Inertia request sends the cookie automatically. Laravel loads the user from the session. State-changing requests also carry the **CSRF token** (handled by Laravel and Inertia), which blocks cross-site form attacks.
4. Logout destroys the session. Idle timeout, password reset and two-step sign-in apply.

**API: token-based (stateless)**
1. A user creates a **personal access token** in their profile page ("API tokens"), giving it a name, the **abilities** it needs (e.g. `projects:read`, `beneficiaries:write`) and an expiry date. The plain token is shown **once**. Sanctum stores only its SHA-256 hash.
   - *Optional, for learning (Q19):* `POST /api/v1/auth/tokens` with email + password + device name returns a token. It is heavily rate-limited; accounts with 2FA on must also send a current code (`code`).
2. The client sends `Authorization: Bearer <token>` on every request. There is no cookie and no CSRF, because nothing is sent automatically by a browser, so cross-site attacks don't apply. That is exactly why the token must be kept secret.
3. The `auth:sanctum` middleware resolves the token to its **user**.
4. Revocation: the user or an admin deletes the token. Deactivating a user invalidates all their tokens.

**What is the same for both:** after authentication, both channels have the **same user** object, with the same roles, **office/project scopes**, policies, `visibleTo()` filtering, field masking and audit trail. A token can never give more access than its user has:

```
effective permission = user's role permissions (in scope) ∩ token abilities
```

| Aspect | Web | API |
|---|---|---|
| Credential | Session cookie | Bearer token |
| State | Stateful (server session) | Stateless (token checked per request) |
| CSRF protection | Required | Not applicable |
| Lifetime | Session / idle timeout | Token expiry (default 90 days, configurable) + revocation |
| Granularity | Full user permissions | User permissions **∩** token abilities |
| Rate limiting | Login throttling | Per-token limit (e.g. 60 req/min) + login throttling |
| CORS | Not needed (same origin) | Closed by default. Server-to-server clients and Postman don't need it |
| Audit | Records user, `channel=web` | Records user, `channel=api` and token id |

### 5.4 REST API design conventions

| Topic | Convention |
|---|---|
| Base path & versioning | `/api/v1/…`. Additive changes (new fields, endpoints) stay in v1. Breaking changes → `/api/v2`, with v1 deprecated via a `Deprecation` header and a sunset date |
| Resources | Plural nouns, kebab-case: `/projects`, `/households`, `/admin-areas`. At most one nesting level: `/projects/{project}/locations` |
| Identifiers | Public ULIDs in URLs rather than auto-increment ids (no enumeration). Applies to web routes too. Final decision in DB design (Q20) |
| Methods | `GET` list/show · `POST` create (`201` + `Location`) · `PATCH` partial update · `PUT` full replace (rarely needed) · `DELETE` (`204`) only where the business allows it. Most records are voided or closed, not deleted |
| Business commands | Explicit transition endpoints: `POST /projects/{project}/activate`, `POST /distributions/{distribution}/close`. They map 1:1 to Actions and return the updated resource |
| Response body | API Resources: `{ "data": {...} }`, and for lists `{ "data": [...], "links": {...}, "meta": {...} }` |
| Pagination | `page` + `per_page` (default 25, max 100). Cursor pagination for large exports |
| Filtering | `filter[status]=active&filter[sector]=wash&filter[office]=…` (allow-listed per endpoint) |
| Sorting | `sort=-start_date,code` (allow-listed) |
| Includes | `include=donor,locations` (allow-listed, to avoid N+1 and over-fetching) |
| Dates & money | ISO 8601 UTC timestamps. Dates as `YYYY-MM-DD`. Money as `{ "amount": "1200.00", "currency": "USD" }` (string decimals) |
| Language | `Accept-Language: ar|en` selects translated labels and messages. Data values are never translated |
| Errors | Laravel's native 422 format for validation. Other errors use `{ "message": "...", "code": "project_not_active" }` with the status codes in §5.2 |
| Sensitive data | Masked by default (same `FieldAccess` rules). Reveal is a separate audited endpoint. **Restricted complaint content is not exposed via the API in Release 1** |

### 5.5 Which modules get an API, and when

The API is added where a real client would plausibly use it, not to every module automatically.

| Module | API scope | Realistic client | Release |
|---|---|---|---|
| **PRG Projects** (reference implementation) | CRUD, status transitions, locations | Donor/BI tools, partner portals | R1, Phase 2 |
| PRG Donors & grants | Read, create/update | Grants/finance integrations | R1 |
| GEO reference data | Read-only: countries, admin areas, sites | Any client needing location codes | R1 |
| **BEN Beneficiaries** | Households/individuals CRUD (masked), enrolment, duplicate check | Partner registration systems, Kobo sync (R4) | R1, Phase 2 |
| **DLV Activities & distributions** | Distributions, lists, receipt recording, attendance | Field devices, partner distribution apps | R1, Phase 3 |
| MEL Indicators | Read indicator values and targets. Submit manual values | Donor dashboards, BI | R1, Phase 3 |
| CFM Feedback | **Create** cases (intake), read non-restricted status | Hotline / call-centre system, web feedback form | R1, Phase 3 |
| RPT KPIs | Read-only KPI endpoints | Power BI / external dashboards | R1, Phase 4 |
| Not exposed (R1) | User/role administration, audit logs, restricted cases, DQ merges | — | — |

### 5.6 API documentation and Postman

- The **OpenAPI 3.1** specification is generated from routes, FormRequests and API Resources, so it cannot drift from the code. It is enriched with PHPDoc descriptions and examples, published at `/docs/api`, and exported to `docs/api/openapi.json` on each release.
- A **Postman** collection (`api/postman/AidTracker.postman_collection.json`) plus `local` and `demo` environments, with tokens kept as Postman secrets (never committed). It is used for exploration and demos. It can be regenerated from `openapi.json`.
- Pest API tests are the automated equivalent and run in CI. A Newman run of the Postman collection can be added later.

### 5.7 Laravel concepts you will learn through this architecture (mentor notes)

| Area | Concepts / packages |
|---|---|
| Routing | `web` vs `api` route groups, prefixes, versioned route files per module, route model binding by ULID, `apiResource()`, named routes |
| Authentication | Guards (`web`, `sanctum`), Fortify, **Sanctum** personal access tokens, token abilities (`tokenCan`), expiry and revocation |
| Authorisation | Policies, Gates, `authorize()` in FormRequests, query scopes for data-level access |
| Validation | FormRequests shared by both channels, custom Rule objects, conditional rules, localised messages |
| Responses | **API Resources** and Resource Collections, conditional attributes (`whenLoaded`, `when`), pagination meta, status codes, `Location` headers |
| Query features | `spatie/laravel-query-builder`: filtering, sorting, includes, allow-lists. Eager loading and N+1 prevention |
| Errors | Exception rendering per channel in `bootstrap/app.php`, domain exceptions, consistent JSON errors |
| Middleware | `auth:sanctum`, `throttle` / `RateLimiter::for()`, locale from `Accept-Language`, `abilities` checks |
| Application design | Actions, domain services, events and listeners, DB transactions |
| Documentation | OpenAPI 3.1, Scramble (or swagger-php attributes), Postman collections and environments |
| Testing | Pest HTTP tests (`getJson`, `postJson`, `assertJsonPath`, `assertStatus`), `Sanctum::actingAs()` with abilities, **web/API parity tests**, `arch()` tests |
| Security | CSRF vs token auth, CORS config, rate limiting, mass-assignment protection, enumeration-safe 404s |
| Frontend | Inertia 3 + Vue 3: pages, layouts, `useForm`, shared props, partial reloads |

## 6. Code organisation

```
app/
├── Modules/
│   ├── Core/                    # platform: IAM, audit, settings, localisation, attachments, approvals
│   ├── Organisation/
│   ├── Geography/
│   ├── Programmes/
│   ├── Beneficiaries/
│   ├── Delivery/
│   ├── Meal/
│   ├── Feedback/
│   ├── DataQuality/
│   ├── DataCollection/          # Release 2
│   ├── Finance/                 # Release 2
│   ├── SupplyChain/             # Release 3
│   └── Reporting/
│
├── Support/                     # truly generic helpers (no business logic)
└── Providers/

resources/js/
├── Pages/<Module>/...           # Inertia pages, one folder per module
├── Components/ui/               # generic UI (buttons, tables, modals)
├── Components/<Module>/         # module-specific components
├── Layouts/
├── Composables/                 # reusable Vue logic (useFilters, usePermissions, …)
└── lang/ (or root lang/)

tests/
├── Feature/<Module>/Web/        # Inertia/web HTTP tests
├── Feature/<Module>/Api/V1/     # API HTTP tests
├── Feature/<Module>/Parity/     # same scenario through web and API
└── Unit/<Module>/

docs/api/openapi.json            # exported OpenAPI spec (per release)
api/postman/                     # Postman collection + environments (no secrets)
```

### 6.1 Inside a module

```
app/Modules/Beneficiaries/
├── BeneficiariesServiceProvider.php   # registers web + API routes, policies, migrations, listeners
├── Routes/
│   ├── web.php            # Inertia routes  (/households …)
│   └── api_v1.php         # API routes      (/api/v1/households …)
├── Models/                # Household, Individual, Enrolment, …
├── Actions/               # SHARED: one class per business operation: RegisterHousehold, EnrolHousehold, MergeDuplicates
├── Exceptions/            # SHARED: domain exceptions (HouseholdNotEligible, DuplicateEnrolment)
├── Http/
│   ├── Requests/          # SHARED: FormRequests used by BOTH web and API controllers
│   ├── Web/
│   │   ├── Controllers/   # thin: call Action → Inertia page / redirect
│   │   └── Resources/     # page props shaped for Vue (with masking)
│   └── Api/
│       └── V1/
│           ├── Controllers/   # thin: call Action → JSON + status code
│           └── Resources/     # versioned public contract (with masking)
├── Policies/              # SHARED
├── Queries/               # SHARED: list/filter/sort queries (spatie/laravel-query-builder) used by web, API and reports
├── Events/                # HouseholdRegistered, BeneficiaryEnrolled, …
├── Enums/                 # statuses as PHP enums
└── Database/
    ├── Migrations/
    ├── Factories/
    └── Seeders/
```

**Why Actions?** Business logic does not belong in controllers (they are HTTP-specific) or scattered in models. An Action such as `EnrolHousehold` is one testable class that a **web controller, an API controller**, an import job or a seeder can all call, so the business rules are enforced in one place (ADR-0011).

**Why not one `HouseholdService` class?** A service per module tends to collect every operation of that module (20+ methods, many dependencies). One Action per operation keeps each rule easy to find, test and review. Domain services are still used where a calculation is genuinely shared by several operations (`EntitlementCalculator`, `IndicatorEngine`). Repositories and DTOs are not added by default (ADR-0011).

**Why separate Web and API Resources?** The API Resources are a **versioned public contract**: once v1 is published, its fields must not change in breaking ways. Inertia props follow the UI and change often. Keeping them separate lets the UI evolve freely. The **security logic is not duplicated**, because both use `FieldAccess` for masking.

**Why no third-party "modules" package?** Packages such as `nwidart/laravel-modules` add generators and conventions you would need to learn on top of Laravel. Plain PSR-4 namespaces plus one service provider per module achieve the same separation with no magic (ADR-0008).

### 6.2 Rules between modules

1. A module **writes only its own tables**. Delivery never updates `households` directly. It calls a Beneficiaries Action or reacts to an event.
2. Cross-module **reads** go through the other module's Models or `Queries` classes, not raw SQL against its tables. Reporting is the exception: it may use optimised read-only queries across modules.
3. Side-effects across modules use **events** (e.g. `DistributionItemReceived` → Supply Chain records a stock movement, if enabled).
4. Foreign keys across modules are allowed (one database). Business rules stay in the owning module.

## 7. Authorisation model (overview)

Access = **Role** (what you can do) × **Scope** (where you can do it) × **Sensitivity** (special rules for sensitive data).

```
User ──< RoleAssignment >── Role ──< Permission
              │
              └── scope: global | office (incl. child offices) | project
```

Examples:

| User | Role assignment | Effect |
|---|---|---|
| Country Director, CO-A | `country_director` @ office CO-A | Reads every project of CO-A and its field offices |
| Project Manager | `project_manager` @ project P-014 | Manages P-014 only |
| MEAL Officer | `meal_officer` @ office FO-A2 | MEAL data for projects run by FO-A2 |
| PSEA Focal Point | `cfm_focal_point_restricted` @ office CO-A | The only role that sees restricted complaint content in CO-A |

Enforcement happens in **three places**, all server-side:

1. **Policies** (`can('update', $project)`): action-level checks.
2. **Query scopes** (`Project::visibleTo($user)`): lists and reports only ever contain in-scope records. This is the most important layer, because a missing check here leaks data into lists and exports.
3. **Resources** (web and API) via `FieldAccess`: field-level masking (e.g. phone number shown as `07•• ••• 123`).

The **same three layers apply to API requests**. An API token adds a fourth, narrowing check: the token's **abilities** (e.g. `projects:read`). Access requires both the user's scoped permission **and** the token ability, so a token can only ever reduce what its user may do.

The Vue side receives the user's permissions only to **hide buttons**. It is never trusted for security.

| Ability (token) | Allows (if the user also has the permission in scope) |
|---|---|
| `projects:read` / `projects:write` | Read / create, update and transition projects |
| `beneficiaries:read` / `beneficiaries:write` | Read (masked) / register, update and enrol |
| `beneficiaries:reveal` | Reveal sensitive fields (always logged) |
| `distributions:read` / `distributions:write` | Read / record receipts and attendance |
| `indicators:read` / `indicators:write` | Read values / submit manual values |
| `feedback:create` | Create feedback cases (intake only) |
| `reference:read` | Geography and lookup lists |
| `reports:read` | KPI endpoints |

Full detail: [07 — Roles & Permissions](07-roles-and-permissions.md) (pending).

## 8. Bilingual Arabic / English

| Layer | Approach |
|---|---|
| UI text | `lang/en.json`, `lang/ar.json`, shared with Vue via `laravel-vue-i18n` |
| Layout direction | `<html dir="rtl" lang="ar">` set from the user's locale. Tailwind logical properties only (`ms-4` not `ml-4`) |
| Reference data (sectors, categories, admin areas) | Translatable JSON columns: `name->en`, `name->ar` |
| Personal data (names) | Stored **as entered** (usually Arabic script), with an optional Latin transliteration field for donor reporting. Names are **not** translated |
| Numbers & dates | Formatted per locale in the UI (Western digits by default, see Q9). Stored as ISO / numeric |
| PDF / Excel | Must render Arabic correctly, which is validated early (§4, PDF) |

## 9. Data protection

### 9.1 Field classification

Every personal or sensitive column is classified in the database design (doc 05). The class decides storage, display, export and audit behaviour.

| Class | Examples | Stored as | Default display | Searchable by |
|---|---|---|---|---|
| Internal | Project names, distribution totals | Plain | Visible in scope | Normal queries |
| Personal | Beneficiary name, sex, date of birth, household location | Plain (needed for fuzzy matching and analytics) | Visible only with `*.pii.view` in scope, otherwise initials / age group | Normal queries, within scope |
| **Sensitive** | Phone number, ID document number, complainant contact | **Encrypted** + **HMAC blind index** | **Masked** (`07•• ••• 123`). Full value only via explicit *reveal*, which is logged | Exact match via blind index only |
| **Restricted** | Complaint narrative, SEA case details, protection notes | **Encrypted**, no index | Only holders of the restricted permission in scope | Not searchable |

### 9.2 Keys and key separation

| Key | Purpose | Never used for |
|---|---|---|
| `APP_KEY` | Laravel sessions, cookies, signed URLs (framework default) | Business data |
| `AID_DATA_KEY` (+ previous keys for rotation) | Field encryption (AES-256 via a dedicated `Encrypter` instance used by a custom cast) | Hashing, sessions |
| `AID_BLIND_INDEX_KEY` | **Master** key for blind indexes. Per-field sub-keys are derived with HKDF-SHA256 using a context label (`ben.phone.v1`, `ben.id_doc.v1`, `cfm.phone.v1`) | Encryption |

- **Blind index = HMAC-SHA256(sub-key, normalised value)**, stored as `BINARY(32)` in an indexed `*_bidx` column. Normalisation runs first: phone numbers to E.164, ID numbers stripped of spaces and dashes and upper-cased, Arabic digits converted to Western digits.
- **Why separate keys:** a leaked database plus `APP_KEY` (which is more widely handled, e.g. by every server) does not expose field data. Per-field sub-keys mean the same phone number produces different hashes in BEN and CFM, so the tables cannot be joined on the hash by someone reading the raw database.
- **Why HMAC and not a plain hash:** phone and ID numbers have low entropy. Without a secret key, anyone could hash every possible phone number and reverse the index. With HMAC, that attack also requires the key.
- **Key storage:** environment variables / server secret store only, never in the database, the repository or backups of the database. Each environment (local, CI, demo) has its own keys. Keys are backed up separately from data.
- **Rotation:** ciphertexts carry a key id, so a queued job re-encrypts with the new key. Blind indexes carry a version (`v1`) in their context label, so a key change recomputes the column (from decrypted values) before the old version is dropped.
- **Known limitation (documented):** blind indexes allow **exact** matches only. Partial search on phone/ID is not possible by design.

### 9.3 Controlling access to sensitive fields

0. **Same rules on every channel:** Inertia props, API Resources and exports all pass through the same `FieldAccess` checks. The API never returns more than the web UI would show the same user.
1. **Permissions per field class, per scope:** `beneficiaries.pii.view`, `beneficiaries.sensitive.reveal`, `beneficiaries.pii.export`, `feedback.restricted.view`. They are evaluated with the same office/project scope as every other permission (ADR-0003).
2. **One enforcement point:** a `FieldAccess` service is used by API Resources and exporters. Decryption happens **only** there, and only when the check passes. Controllers and Vue never decide this.
3. **Masked by default, reveal on demand:** a sensitive value is revealed through a separate request (e.g. clicking *Show phone number*), which is checked, rate-limited and written to `data_access_logs` (who, what record, which field, when). An optional reason is required for bulk or repeated reveals.
4. **No leakage paths:** sensitive attributes are excluded from the audit diff (the audit records only *"phone changed"*), from logs and exception reports (`$hidden`, log redaction), from queue payloads (jobs receive IDs, not values), and from exports unless the export permission is held.
5. **Tests:** every sensitive field has feature tests proving it is masked without permission, revealed with permission, and logged on reveal.

### 9.4 Other measures

| Measure | Implementation |
|---|---|
| Access logging | Viewing a restricted complaint or revealing a sensitive field writes to `data_access_logs` (append-only) |
| Aggregate safety | Small-cell suppression (default < 5) in disaggregated exports |
| Consent | Registration records consent (who, when, for what purpose) |
| Retention | Configurable retention per data type. Anonymisation job for closed projects (later release) |

Full detail: [12 — Security & Data Protection](12-security-and-data-protection.md) (pending). Decision record: [ADR-0006](decisions/ADR-0006-sensitive-data-encryption.md).

## 10. Reporting & analytics data strategy

1. **Operational tables are the source of truth.** Dashboards query them through scoped `Queries` classes. **No mock or hard-coded figures:** a dashboard widget is built only after the module producing its data exists, and every KPI has a test asserting its exact value on a known dataset.
2. **Demo data goes through the business layer.** Seeders call module Actions (e.g. `RegisterHousehold`, `RecordReceipt`), so synthetic records obey the same rules as real ones, and dashboards compute from them exactly as in production.
3. **Indicator actuals** come from the indicator engine (§10.1). They are stored as `indicator_values` snapshots once a reporting period is **approved**, so historical reports never change silently.
4. **Summary tables** (e.g. monthly reach per project/location) are added only when measured performance requires it, refreshed by queued jobs.
5. **Unique reach vs services delivered** are always separate measures.

### 10.1 Indicator engine: pluggable data sources

Indicators can be measured from distributions, activity attendance, registration and assessments, monitoring visits, feedback cases, surveys (R2) and evaluations (R2), or entered manually. To support this **without MEAL querying other modules' tables**, the engine uses dependency inversion:

```mermaid
flowchart LR
    subgraph MEL["MEAL module"]
        C[[IndicatorDataSource contract]]
        R[Data source registry]
        E[Indicator engine]
    end
    DLVd[DLV: DistributionReceipts source] -.implements.-> C
    DLVa[DLV: ActivityAttendance source] -.implements.-> C
    BENs[BEN: Enrolments / Assessments source] -.implements.-> C
    CFMs[CFM: FeedbackCases source] -.implements.-> C
    MELs[MEL: MonitoringVisits source] -.implements.-> C
    DCSs[DCS: SurveySubmissions source · R2] -.implements.-> C
    C --> R --> E
    E --> V[(indicator_values snapshots)]
```

- Each module **implements** the contract published by MEAL and **registers** its sources in its own service provider. MEAL depends only on the contract, so it has no dependency on DLV, BEN, CFM or DCS. Those modules depend on MEAL's contract, which is allowed because MEAL publishes it as a stable interface.
- A data source **describes itself**: its measurable unit (individual / household / record), the filters it accepts (with types and allowed values), the disaggregation dimensions it can provide, its date field for periods, and how to return the list of contributing record IDs for **drill-down**.
- An indicator version stores a **validated JSON configuration**: measure type (`count_unique`, `count_records`, `sum`, `average`, `ratio`), source(s), filters, disaggregations and period basis. Validation is done by the source itself, so an invalid configuration cannot be saved.
- `count_unique` across sources works because every source can return **individual/household IDs** from the same registry. The engine takes the union and counts distinct IDs, which is how cross-activity double counting is avoided.
- `ratio` indicators may use different sources for numerator and denominator (e.g. survey responses ÷ enrolled households).
- Sources run through the same **scope** layer as everything else, so a preview or drill-down never shows records outside the user's access.

Decision record: [ADR-0010](decisions/ADR-0010-indicator-data-sources.md).

## 11. Background processing & files

- **Queued jobs:** Excel/CSV imports, data quality batch runs, large exports, scheduled indicator calculations.
- **Scheduler:** daily DQ checks, SLA breach detection for complaints, reporting-deadline reminders.
- **Files:** Laravel filesystem (local disk in development, S3-compatible storage in the demo). Files are served through authorised controller routes and are **never** publicly linked.

## 12. Testing strategy

| Level | What we test | Example |
|---|---|---|
| Unit | Pure calculations | Age from DOB, household size bands, indicator calculators |
| Feature: web | Business rules + authorisation through Inertia routes | "A field officer of FO-A1 cannot see households of FO-B1"; "A household cannot receive the same distribution twice" |
| Feature: API | Status codes, JSON structure, pagination/filter/sort, token abilities | `postJson('/api/v1/projects')` → `201` + `Location`; a token without `projects:write` → `403`; `filter[status]=active` returns only active in-scope projects |
| **Parity** | The same scenario gives the same outcome on both channels | A Pest dataset runs "enrol household in a closed project" through web and API: both are rejected by the same rule, and no record is created |
| Contract | API Resources match the published OpenAPI spec | Responses validated against `openapi.json` (where tooling allows) |
| Manual / exploratory | Postman collection | Demo flows, token handling, error cases |
| Database | Seeders produce consistent data | Demo dataset passes its own integrity checks |
| Browser (later) | Critical journeys | Pest browser testing for the registration → distribution flow |

**Authorisation tests are mandatory** for every module and **for both channels**: each module ships tests proving that out-of-scope data is invisible on the web and in the API.

## 13. Environments & deployment

| Environment | Purpose | Notes |
|---|---|---|
| Local | Development | Recommended: Laravel Herd (free) with PHP 8.4 + MySQL 8.4 LTS, alongside the existing XAMPP. Full assessment in [doc 13](13-development-environment.md) (Q2). **Nothing changed yet** |
| CI | Automated checks | GitHub Actions with PHP 8.4 and a MySQL 8.4 service container |
| Demo | Public portfolio demo | Small VPS (or similar). Nightly reset of demo data so visitors can experiment safely |

## 14. Decisions requested from the product owner

These are listed in [open questions](../project-management/open-questions.md): Q2 (local environment), Q3 (TypeScript), Q18–Q21 (API documentation tool, token issuance, public IDs, API audience), and **individual approval of ADR-0001 to ADR-0011** (all still *Proposed*).
