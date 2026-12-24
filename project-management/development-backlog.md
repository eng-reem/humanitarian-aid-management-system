# Development Backlog

| | |
|---|---|
| **Document status** | Epic-level draft. User stories will be added after requirements (docs 02/03) are approved |
| **Last updated** | 2026-12-24 |

Epic IDs: `E<phase>.<n>`. Story IDs (later): `<MODULE>-<n>`, e.g. `BEN-12`.

## Phase 0 — Discovery & Design
| ID | Epic | Status |
|---|---|---|
| E0.1 | Documentation structure, README, project-management files | Done (draft) |
| E0.2 | Vision & Scope | Draft, in review |
| E0.3 | Architecture proposal and ADRs | Draft, in review |
| E0.4 | Business requirements and SRS | To do |
| E0.5 | Roles & permissions matrix | To do |
| E0.6 | Workflows | To do |
| E0.7 | KPI and indicator definitions | To do |
| E0.8 | Database design and ERD | To do |
| E0.9 | Security & data protection, coding standards | To do |

## Phase 1 — Foundation
| ID | Epic |
|---|---|
| E1.1 | Environment setup (PHP 8.4, MySQL 8, Node), Laravel + Vue starter kit scaffold, Git/GitHub |
| E1.2 | CI pipeline: Pint, Larastan, ESLint, Pest, architecture tests |
| E1.3 | Module skeleton convention (service providers, folders) |
| E1.4 | Localisation & RTL: translations, locale switcher, logical CSS, translatable models |
| E1.5 | Base UI kit: layout, navigation by permission, data table, filters, forms, modals, toasts |
| E1.6 | Identity & Access: users, roles, permissions, scoped role assignments, `visibleTo` scopes |
| E1.7 | Audit trail and access log |
| E1.8 | Organisation: offices, departments, teams, positions, staff, partners |
| E1.9 | Geography: countries, admin areas (CSV import), sites, sectors, lookups |
| E1.10 | Demo users and roles seeder |

## Phase 2 — Programme Core
| ID | Epic |
|---|---|
| E2.1 | Donors and grants, grant allocations |
| E2.2 | Projects: lifecycle, locations, team, partners |
| E2.3 | Results framework (logframe tree) and activities |
| E2.4 | Household and individual registration with consent |
| E2.5 | Vulnerability assessment and eligibility |
| E2.6 | Enrolment into projects |
| E2.7 | Duplicate flagging at entry (blind index + name matching with Arabic normalisation) |
| E2.8 | **API reference slice: Projects**: `/api/v1/projects` read, filter/sort/include, Sanctum tokens + abilities, write + transitions, rate limits, error format, OpenAPI, Postman, parity tests (roadmap §3) |
| E2.9 | **Beneficiaries API**: households/individuals (masked), audited reveal endpoint, enrolment, duplicate check |

## Phase 3 — Delivery, MEAL & CFM
| ID | Epic |
|---|---|
| E3.1 | Distributions, entitlement rules, distribution lists |
| E3.2 | Receipt recording, closure, planned vs actual |
| E3.3 | Activity sessions and attendance |
| E3.4 | Indicators, disaggregations, targets, reporting periods |
| E3.5 | Computed indicator calculators and manual values, period approval and snapshots |
| E3.6 | Monitoring visits, findings, action items |
| E3.7 | Feedback & complaints: intake, sensitivity, assignment, referral, SLA, closure |
| E3.8 | **Delivery API**: activities, distributions, lists, bulk receipt recording, attendance |
| E3.9 | **Indicators API** (read values/targets, submit manual values) and **Feedback intake API** (`POST` cases) |

## Phase 4 — Data Quality & Analytics → Release 1
| ID | Epic |
|---|---|
| E4.1 | DQ rule engine, scheduled runs, issue register |
| E4.2 | Duplicate review and merge (reversible) |
| E4.3 | Executive and project dashboards with global filters |
| E4.4 | Map view (Leaflet) |
| E4.5 | Drill-down, Excel/PDF exports (Arabic-capable), export log |
| E4.6 | Full synthetic demo dataset with injected data quality issues |
| E4.7 | Demo deployment and nightly reset |
| E4.8 | **Reference data and KPI read APIs**. Public API docs and Postman collection for the demo |

## Later phases
Phases 5–7 will be broken into epics after Release 1 (see [roadmap](../docs/10-development-roadmap.md)).
