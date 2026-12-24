# Progress Tracker

**Current phase:** Phase 0 — Discovery & Design
**Current step:** Release 1 MVP implemented and running (projects, households, two-step eligibility, food/hygiene/cash-code distributions, dashboard, API, audit). Next: extend to MEAL indicators, feedback & complaints, data-quality screens.
**Last updated:** 2026-12-24

## Phase status

| Phase | Status | Approved on |
|---|---|---|
| 0. Discovery & Design | 🟡 In progress | — |
| 1. Foundation | ⚪ Not started. **Blocked until docs 02 and 03 are approved** | — |
| 2. Programme Core | ⚪ Not started | — |
| 3. Delivery, MEAL & CFM | ⚪ Not started | — |
| 4. Data Quality & Analytics (Release 1) | ⚪ Not started | — |
| 5. Data Collection & Finance (Release 2) | ⚪ Not started | — |
| 6. Operations (Release 3) | ⚪ Not started | — |
| 7. Integrations & Advanced (Release 4) | ⚪ Not started | — |

## Phase 0 document status

| Document | Status |
|---|---|
| README, CHANGELOG, .gitignore, .gitattributes | ✅ Created |
| 01 Vision & Scope | 📝 Draft v0.2: direction approved, details in review |
| 02 Business Requirements | ✅ **v1.0 approved** 2026-12-24 |
| 03 SRS (functional + non-functional) | ✅ **v1.0 approved** 2026-12-24 (152 FR, 42 NFR) |
| 04 System Architecture | 📝 Draft v0.3: hybrid web + API **approved** (ADR-0002 rev. 2, ADR-0011) |
| 05 Database Design | ⚪ Placeholder (after 02/03 approval) |
| 06 ERD | ⚪ Placeholder (after 02/03 approval) |
| 07 Roles & Permissions | ✅ **v1.0 approved** 2026-12-24 (13 roles, 63 permissions) |
| 08 Workflows | 📝 Draft v0.1, **in review** (14 workflows, 18 error codes) |
| 09 Reporting & Analytics | ⚪ Placeholder |
| 10 Development Roadmap | 📝 Draft v0.2: API learning track, in review |
| 11 Coding Standards | ⚪ Placeholder |
| 12 Security & Data Protection | ⚪ Placeholder |
| 13 Development Environment | 📝 Draft v0.1: assessment only |
| ADR-0001 … 0011 | ✅ All 11 **Accepted** (2026-12-24) |
| Module catalogue | 📝 Draft v0.2: organisation approved, details in review |
| Glossary | 📝 Draft v0.1 |

## Approval log

| Date | Item | Decision | Notes |
|---|---|---|---|
| 2026-12-24 | Overall direction | ✅ Approved | Modular monolith; Core Platform + 12 business modules; Laravel + Vue 3 + Inertia |
| 2026-12-24 | Module organisation | ✅ Approved | As in modules.md §1 |
| 2026-12-24 | Q1 Geography | ✅ Decided | Real countries/admin areas, fictional operational data, flexible multi-country model |
| 2026-12-24 | Q4 HR scope | ✅ Decided | Staff directory and assignments only |
| 2026-12-24 | Dashboards in Release 1 | ✅ Approved, with condition | Built only on real data from implemented modules |
| 2026-12-24 | Hybrid web + REST API | ✅ Approved | ADR-0002 rev. 2 and ADR-0011 → **Accepted** |
| 2026-12-24 | Business Requirements | ▶ Unblocked and drafted | v0.1 submitted for review |
| 2026-12-24 | Everything pending ("موافق على كل شي") | ✅ Approved | BR v1.0; ADR-0001, 0003–0010 accepted; Q2, Q3, Q5–Q13, Q15–Q26 resolved as recommended. Q14 (countries) and Q8b (hosting provider) remain open |
| 2026-12-24 | ADRs | ⏸ Not approved | All remain *Proposed* until reviewed individually |

## Session log

### 2026-12-24 — Session 1
- Inspected workspace: the folder was empty and not a git repository. Local tooling: PHP 8.2.12, Composer 2.8.6, Node 24, Git 2.46.
- Created the documentation structure and initial drafts (see CHANGELOG).
- Reorganised the 18 initial module ideas into 1 platform module + 12 domain/foundation modules.
- Raised 13 open questions with recommendations.

### 2026-12-24 — Session 1, review round 1
- Recorded the product owner's approvals and directives (above).
- Verified versions against Packagist, npm and laravel.com: Laravel 13 (PHP 8.3–8.6) is the target. The effective PHP minimum for the stack is 8.4 (Pest 5, laravel-translatable 6). Inertia is now 3.x (corrected).
- Read-only environment check: XAMPP PHP 8.2.12 + MariaDB 10.4, no Docker/Herd, 7.9 GB RAM, WSL 2 configured. **No changes made.** Assessment in doc 13.
- Redesigned the MEAL indicator engine around pluggable data sources (ADR-0010).
- Strengthened sensitive data protection: separate keys, HKDF-derived per-field HMAC keys, field classification, single field-access enforcement point, redaction from audit/logs (ADR-0006 revised).
- Added the multi-country geography model (GEO-R5/R6, `country_admin_levels`, dataset provenance).
- Added the no-mock-data rules for dashboards (RPT-R5–R7, ADR-0007).
- Verified the file tree: 34 files (31 from the first round + doc 13 + ADR-0009 + ADR-0010), with no broken internal links.

### 2026-12-24 — Session 1, review round 2 (hybrid architecture)
- Product owner requested a hybrid architecture: Inertia web app + versioned REST API `/api/v1` with shared business logic, and REST API development as a core learning objective.
- Checked package versions: Sanctum 4.5, laravel-query-builder 7.3 (PHP ≥ 8.4), Scramble 0.13, l5-swagger 12, Scribe 5.11, all compatible with Laravel 13.
- Rewrote ADR-0002 (revision 2; file renamed to `ADR-0002-hybrid-web-and-api.md`) and added ADR-0011 (shared application layer). Both are Proposed.
- Architecture v0.3: two delivery channels over one application layer; web vs API authentication; REST conventions; API scope per module; OpenAPI/Postman; token abilities; parity tests.
- Roadmap v0.2: API learning path with Projects as the 10-step reference slice, then Beneficiaries, Delivery, Indicators/Feedback, reference data/KPIs.
- Backlog: API epics E2.8, E2.9, E3.8, E3.9, E4.8. Stack updated (README, architecture §4, doc 13). Open questions Q18–Q21 added.
- Business Requirements postponed until the architecture is approved.

### 2026-12-24 — Session 1, review round 3
- Product owner approved ADR-0002 (rev. 2) and ADR-0011, now **Accepted**.
- Drafted **02 Business Requirements** v0.1: 122 business requirements (Release 1: 89 Must, 14 Should, 1 Could), cross-cutting requirements for access, privacy, audit, data quality, language and integration, and five new decision points (Q22–Q26). All 55 business-rule references verified against the module catalogue.

### 2026-12-24 — Session 1, review round 4
- Product owner approved everything pending: BR v1.0, all remaining ADRs (all 11 now Accepted), and all open questions as recommended except Q14 (demo countries) and Q8b (hosting provider).
- Applied Q22–Q26 to business rules (BEN-R7, BEN-R12, BEN-R13, CFM-R5, MEL-R9) and to the BR document.
- Initialised the git repository on branch `main` (Q11). Nothing committed yet.
- Drafted **03 SRS** v0.1: 152 functional requirements (FR), 42 non-functional requirements (NFR), REST API behaviour and Release 1 endpoint catalogue, 15 acceptance scenarios, data rules, demo dataset spec, and a generated BR→FR traceability matrix (104/104 Release 1 BRs covered).

### 2026-12-24 — Session 1, review round 5
- Product owner approved **03 SRS → v1.0**.
- Drafted **07 Roles & Permissions** v0.1: scope coverage and scope anchors per record type, 63-permission catalogue, personal-data visibility rules, complaint sensitivity, 8 separation-of-duties rules, API token ability mapping, 13 roles with a full role × permission matrix, 25 demo accounts, required tests. Automated checks: catalogue = matrix, every permission granted, SoD holds at role level, names consistent with other docs.
- New business rules CORE-R8 (no self-assignment) and CORE-R9 (alert on privileged grants).

### 2026-12-24 — Session 1, review round 6
- Product owner approved **07 Roles & Permissions → v1.0**.
- Drafted **08 Workflows** v0.1: conventions (one transition = one Action, guards → domain exceptions → 409), end-to-end flow, state machines for project, household, enrolment, distribution, receipt, session, indicator version, reporting period, monitoring visit, feedback case (with sensitivity and SLA), DQ issue, duplicate candidate, user/role/token; notifications; 18 stable business-rule error codes. Checked against the permission catalogue, API catalogue, FRs and rules.
- Clarified MEL-R9: the period calendar is organisation-wide, but approval status is per project per period.

### 2026-12-24 — Session 1, adapted to the Gaza Strip (product owner request)
- Operating context is now the **Gaza Strip**: one country office (CO-GZ) with one field office per governorate (North Gaza, Gaza, Deir al-Balah, Khan Younis, Rafah). Governorates and their localities are stored as codes, chosen from dependent lists, and translated in `lang/`. This replaces the earlier Jordan/Lebanon/Yemen demo (Q14 answered: Gaza).
- **Currency fixed to ILS (₪)**: removed from forms, set by the Actions from `config/aid.php`.
- **Phone**: Palestinian mobiles (059 Jawwal / 056 Ooredoo), accepted as 059…, +970…, +972… or with Arabic-Indic digits, and stored as +970… so the blind index matches every format. **National ID**: 9 digits.
- References now use the `GZ` prefix (GRI-GZ-2026-001, HH-GZ-000001, DST-GZ-…). Demo users default to Arabic.
- Donors, grants, allocations and donor report deadlines, web + API (2026-12-25). Tests: 117 passing.
- Household members with computed counts, web + API (2026-12-25). Tests: 110 passing.
- Two-step sign-in (TOTP, recovery codes, required roles, API, admin reset) (same day). Tests: 102 passing.
- Hardening: N+1 fixes, security headers, public sign-up closed, CSP, self-hosted fonts (same day). Tests: 95 passing.
- Offline distribution with local queue and sync (same day). Tests: 92 passing.
- Partner coordination with hashed ID lists (same day). Tests: 89 passing.
- Data protection: consent withdrawal and retention (same day). Tests: 86 passing.
- Project targets (same day). Tests: 84 passing.
- Area served by each distribution (same day). Tests: 82 passing.
- Help desk lookup and household history (same day). Tests: 79 passing.
- Post-distribution monitoring (same day): sampled follow-up calls, coded questionnaire, automatic restricted fraud case, results in the project report. Tests: 76 passing.
- Excel import and warehouse management (same day): bulk household registration with review before saving, Arabic validation messages, open/close warehouses. Tests: 73 passing.
- Warehouses and stock (same day): stock ledger linked to in-kind distributions, returns at closing, losses, low-stock alerts, warehouse keeper role. Tests: 70 passing.
- Map and donor report (same day): locality map with privacy threshold, printable disaggregated project report. Tests: 66 passing.
- Text messages and staff alerts (same day): Arabic SMS notices and cash codes through a queued, swappable gateway (log-only in the demo, codes never written in clear to logs), message log, opt-out, resend limit; in-app alerts with bell and a daily digest. Tests: 64 passing.
- User management and data quality (same day): admin user screens with safety rules (no self-lockout, last admin, role/office fit, privileged grants flagged), deactivation ends sessions and tokens; duplicate scan across offices with Arabic name normalisation and a reversible review; data-quality checks page. Tests: 61 passing.
- Feedback & complaints module and Excel exports (same day): three sensitivity levels with restricted cases hidden from admins (BR-CFM-3), working-day deadlines, assignment guard (CFM-R4), API intake only (BR-CFM-8), audited CSV exports without phone/ID/codes. Tests: 55 passing.
- Displacement (same day): households keep origin and current location; Deir al-Balah became the **Middle Area** governorate; Rafah is origin-only (inaccessible), so the demo has four field offices (North Gaza, Gaza, Middle Area, Khan Younis) serving households by current location. Demo now has 360 households, about 84% displaced. Tests: 48 passing.
- Earlier demo data: 450 households (90 per governorate), 4 projects (food parcels, hygiene kits, cash at 750 ₪, plus winterisation in the pipeline). Tests: 43 passing.

### 2026-12-24 — Session 1, implementation (product owner: "stop documents, start coding, decide yourself")
Built the Release 1 MVP. Decisions taken during implementation:
- **Laravel 12 + PHP 8.2** (the installed XAMPP version) instead of Laravel 13 / PHP 8.4, so nothing had to be installed or changed on the machine. Upgrade path unchanged (ADR-0009).
- **SQLite** for development and tests. Migrations stay MySQL-compatible.
- **Scope:** a user sees their office and everything below it. Projects run by a country office are also visible to its field offices, but households stay limited to the user's own office subtree.
- **5 roles in this release** (system_admin, country_director, project_manager, field_officer, viewer), with names taken from doc 07. In the MVP, system_admin holds all permissions, which simplifies the demo (a deviation from SOD-8).
- **Assistance types:** food parcel and hygiene kit (quantity per household), and cash (amount + currency). **Every recipient gets a unique 8-character redemption code** (no ambiguous characters), stored encrypted and searchable by blind index. One redemption per household per distribution, enforced by an atomic update and a unique index.
- Demo data generated through the Actions with a fixed seed: 3 countries (Jordan, Lebanon, Yemen; answers Q14), 6 field offices, 14 users, 12 projects, 420 households, ~90 distributions, ~4,000 receipts.
- Tests: 43 passing (scope web+API, token abilities, parity, lifecycle guards, encryption/blind index, duplicates, masking/reveal audit, separation of duties, the full cash-code flow, in-kind double receipt, KPIs).

