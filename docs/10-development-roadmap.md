# 10 — Development Roadmap

| | |
|---|---|
| **Document status** | Draft v0.2: hybrid web + API learning track **in review** |
| **Last updated** | 2026-12-24 |
| **Changes in v0.2** | REST API track added (ADR-0002 rev. 2). Projects is the reference vertical slice for web + API. External API no longer deferred to Phase 7 |
| **Related** | [Vision & Scope](01-project-vision-and-scope.md) · [Modules](../project-management/modules.md) · [Architecture §5](04-system-architecture.md#5-delivery-channels-web-application-and-rest-api) · [Backlog](../project-management/development-backlog.md) |

---

## 1. Approach

- **Releases are demonstrable.** Each release ends with a working, seeded demo that tells a complete story, not a set of half-built modules.
- **Vertical slices.** Each feature is built end to end: migration → model → FormRequest → Policy → Action → **web controller + Vue page** → **API controller + Resource** (where the module has an API) → tests (web, API, parity) → OpenAPI/Postman → translations → seed data.
- **Two learning tracks, one codebase.** Inertia/Vue is learned on simple screens first (Phase 1). REST API development is learned on **Projects** (Phase 2), then repeated with growing difficulty on Beneficiaries, Activities/Distributions and others.
- **No dates yet.** Durations depend on available time per week, so phases are sequenced and dated only after Phase 0 approval.

## 2. Phases

```mermaid
flowchart LR
    P0[Phase 0<br/>Discovery & Design] --> P1[Phase 1<br/>Foundation]
    P1 --> P2[Phase 2<br/>Programme Core<br/>+ API reference slice]
    P2 --> P3[Phase 3<br/>Delivery, MEAL & CFM]
    P3 --> P4[Phase 4<br/>Data Quality & Analytics]
    P4 --> R1{{Release 1<br/>Portfolio MVP}}
    R1 --> P5[Phase 5<br/>Data Collection & Finance]
    P5 --> P6[Phase 6<br/>Operations]
    P6 --> P7[Phase 7<br/>Integrations & Advanced]
```

| Phase | Goal | Web (Inertia) | REST API (`/api/v1`) | Exit criteria |
|---|---|---|---|---|
| **0. Discovery & Design** | Agree what to build and how | — | API conventions (architecture §5.4) | All Phase 0 docs approved in `progress.md` |
| **1. Foundation** | A secure, bilingual, scoped shell | Scaffold, CI, Fortify auth, CORE (IAM + scopes, audit, settings, locale/RTL), ORG, GEO, base layout and UI components, demo users | *None.* Phase 1 focuses on learning Inertia/Vue. The shared-layer conventions (FormRequest + Action + Policy) are applied from the first screen so the API can reuse them later | A user logs in, switches AR/EN, and sees only their office's data. Authorisation tests pass |
| **2. Programme Core** | Plan projects and register people. **Learn REST APIs** | PRG (donors, grants, projects, logframe), BEN (households, individuals, consent, enrolment, duplicate flagging) | **Projects: full reference slice** (§3). Then **Beneficiaries API** (masking, reveal, enrolment) | A household is registered once and enrolled in two projects. Projects and Beneficiaries work identically via web and API (parity tests). OpenAPI + Postman published |
| **3. Delivery, MEAL & CFM** | Deliver, measure, be accountable | DLV, MEL (indicator engine, periods, monitoring visits), CFM | **Activities & distributions API** (lists, receipts, attendance). **Indicators** read + manual values. **Feedback intake** (`POST` cases) | A distribution recorded via the API updates a computed indicator shown in the web UI. A restricted complaint is hidden from an admin on both channels |
| **4. Data Quality & Analytics** | Trust and see the data | DQM, RPT (dashboards, filters, map, drill-down, exports), full synthetic dataset | **Reference data** (geography, lookups) read-only. **KPI endpoints** read-only | **Release 1** demo deployed with role-based demo accounts, public API docs and a Postman collection |
| **5. Data Collection & Finance** | Collect and fund | DCS (form builder, submissions, imports), MEL evaluation & learning, FIN, donor report pack | Survey submissions API. Budgets/expenses read API | Release 2 |
| **6. Operations** | Supply and approvals | CORE Approvals, SCM, document versions, email notifications | Purchase request / stock read API (if a real client exists) | Release 3 |
| **7. Integrations & Advanced** | Extend | Scheduled reports, alerts, optional AI-assisted narrative drafts | KoboToolbox integration (webhooks), outbound webhooks, `v2` only if breaking changes are needed | Release 4 |

> **Changes from earlier drafts:** "Multi-organisation support" has been removed from Phase 7, because it contradicts the single-organisation scope (Vision §6.3). Analytics ships in Release 1. **The external API is no longer deferred to Phase 7.** It is built progressively from Phase 2 (ADR-0002 rev. 2).

## 3. API learning path: Projects as the reference slice (Phase 2)

Each step is small, testable and builds on the previous one. Every later module follows the same pattern.

| Step | What you build | What you learn | Done when |
|---|---|---|---|
| 1 | Projects **web** CRUD with Inertia + Vue (list, filters, create, edit, show) | FormRequest, Policy, Action, Query class, Inertia pages and forms | Web tests pass for rules and scope |
| 2 | `GET /api/v1/projects` and `GET /api/v1/projects/{project}` | API routes, API controllers, **API Resources**, pagination meta, `404` handling | JSON shape matches the conventions. Out-of-scope project → `404` |
| 3 | Filtering, sorting, includes on the list | `spatie/laravel-query-builder` allow-lists, eager loading, N+1 prevention. **The same Query class powers the web table** | `filter[status]`, `sort=-start_date`, `include=donor` work and are tested |
| 4 | **Sanctum** personal access tokens: token page in the profile, abilities, expiry. `GET /api/v1/me` | Guards, `auth:sanctum`, abilities, hashing, revocation | Requests without a token → `401`. Wrong ability → `403` |
| 5 | `POST`, `PATCH /api/v1/projects…` | Reusing the **same FormRequest and Action** as the web, `201` + `Location`, `422` format | Web and API create identical records |
| 6 | `POST /api/v1/projects/{project}/activate`, `/close` | Business commands as endpoints, domain exceptions → `409` | Invalid transition → `409` with an error `code` |
| 7 | Rate limiting, `Accept-Language`, consistent error rendering | `RateLimiter::for()`, middleware, exception rendering per channel | `429` with `Retry-After`. Arabic messages when requested |
| 8 | **OpenAPI** documentation at `/docs/api`, exported `openapi.json` | OpenAPI 3.1 structure, documenting parameters, responses and auth | Spec covers all Projects endpoints with examples |
| 9 | **Postman** collection + environments, demo flows | Collections, environments, variables, token handling, tests in Postman | Collection runs end to end against the local app |
| 10 | **Parity tests** | Pest datasets running the same scenario through both channels | The same rule violations are rejected on both channels |

Then **Beneficiaries** adds sensitive-data concerns (masked fields, audited reveal endpoint, `beneficiaries:reveal` ability). **Activities/Distributions** adds bulk operations (recording many receipts) and concurrency (double-receipt prevention). **Feedback intake** adds a write-only integration scenario.

## 4. Phase 0 sequence (current)

1. ✅ Workspace inspection and documentation structure
2. ✅ Vision & Scope (draft)
3. ✅ Architecture proposal and module organisation (draft)
4. ✅ Direction and module organisation approved (2026-12-24). Q1 and Q4 decided
5. ✅ Hybrid web + API architecture approved (ADR-0002 rev. 2, ADR-0011 accepted, 2026-12-24). The remaining ADRs are reviewed individually
6. ✅ Business requirements (02) v1.0 approved. All ADRs accepted. Open questions resolved except Q14 and Q8b
7. ✅ Software requirements specification (03) v1.0 approved (2026-12-24)
8. ✅ Roles & permissions (07) v1.0 approved (2026-12-24)
9. ⏳ **Workflows (08): draft v0.1 in review** ← we are here
10. Reporting & analytics requirements: KPI definitions (09)
11. Database design (05) and ERD (06)
12. Security & data protection (12), including the API threat model
13. Coding standards (11), including API conventions
14. Phase 0 sign-off → start Phase 1 (environment setup per doc 13, then scaffold)
