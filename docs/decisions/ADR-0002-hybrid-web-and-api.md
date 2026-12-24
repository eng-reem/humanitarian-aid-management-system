# ADR-0002 — Hybrid architecture: Inertia web application + versioned REST API, one backend

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24 (revision 2. Revision 1, "Inertia only, API deferred to Release 4", was never accepted and is replaced by this text)

## Context
1. Browser users need a rich, bilingual UI. The product owner is strong in Laravel/Blade and new to Vue 3 and Inertia.
2. **Building RESTful APIs is now an explicit learning and portfolio objective.** REST APIs appear in most Laravel backend and full-stack job descriptions.
3. Real NGO systems also need machine access: integration with data-collection tools (KoboToolbox), partner reporting, hotline systems logging complaints, BI tools reading indicators, and a possible future mobile app.
4. The project must remain **one Laravel application** (ADR-0001), with no duplicated business logic.

## Options considered
1. **Inertia only, API later (revision 1).** Simplest, but misses the API learning objective and makes the API an afterthought.
2. **API-only backend + Vue SPA.** Every screen goes through the API. Requires SPA routing, token or cookie auth for the browser, CORS, and duplicated state handling. It throws away Inertia's productivity, and the product owner explicitly rejected it.
3. **Separate Laravel application for the API.** Two codebases and two deployments, with duplicated models and rules. ✘
4. **Hybrid: Inertia web application + versioned REST API in the same application, sharing one application layer.** ✔

## Decision
Option 4.

**Web application (browser users)**
- Routes in `routes/web.php` (and module `web` route files). Session authentication (`web` guard) with Laravel Fortify, as provided by the Vue starter kit. CSRF protection.
- Inertia + Vue 3 for page navigation. Page data comes from the controllers as props.
- **Inertia pages do not call `/api/v1`.** Small asynchronous needs (autocomplete, previews) use session-authenticated web routes that return JSON.

**REST API (external and programmatic clients)**
- Routes under **`/api/v1`** (module `api` route files). Stateless and token-authenticated with **Laravel Sanctum personal access tokens** (`Authorization: Bearer …`). Sanctum's cookie-based SPA mode is **not** used, because the browser UI is Inertia.
- REST conventions: plural resource nouns, standard methods (`GET`, `POST`, `PUT`/`PATCH`, `DELETE`), at most one level of nesting, and **explicit state-transition endpoints** (`POST /api/v1/projects/{project}/activate`) for business commands that are not simple field edits.
- JSON through **versioned API Resources** (`App\Modules\<M>\Http\Api\V1\Resources`), consistent pagination (`data`, `links`, `meta`), filtering and sorting via query parameters (`filter[status]=active`, `sort=-start_date`), and a consistent error format with correct status codes.
- OpenAPI 3.1 specification generated from the code and published at `/docs/api` (generator choice: open question Q18). A Postman collection and environment are kept in the repository (without secrets).
- Per-token rate limiting. Additive changes stay in `v1`. Breaking changes create `v2`.

**Shared application layer (see [ADR-0011](ADR-0011-shared-application-layer.md))**
- Web and API controllers are thin adapters. Both call the **same** FormRequests (validation), Policies and scopes (authorisation), Actions (writes and business rules), Query classes (lists, filters, sorting) and `FieldAccess` (masking).
- Only the response differs: an Inertia page or redirect versus a JSON Resource with a status code.

**Starting scope for the API (learning path):** Projects first (full reference implementation: web + API + tests + OpenAPI + Postman), then Beneficiaries, then Activities/Distributions, then other modules where a real client would need them. See the roadmap.

## Consequences
- ✔ The API is a first-class, tested part of the product. The portfolio demonstrates both Inertia full-stack work and REST API design.
- ✔ Web and API cannot drift on rules, because they execute the same classes. Parity tests prove it.
- ✔ The API is ready when integrations arrive (Kobo, hotline intake, BI).
- ✘ More work per module (two controllers, API Resources, API tests, documentation). This is mitigated by applying the API only to modules with a realistic client, and by thin controllers.
- ✘ Two authentication mechanisms to secure and test (session and tokens). Both resolve to the **same user, roles and scopes**.
- ✘ API Resources are a public contract. They are versioned and kept separate from Inertia page props, so UI changes never break API clients.
- ✘ A larger attack surface: token management, rate limiting, CORS closed by default, and API activity included in the audit trail.
