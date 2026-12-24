# 01 — Project Vision & Scope

| | |
|---|---|
| **Document status** | Draft v0.3: direction approved 2026-12-24, hybrid API change approved |
| **Last updated** | 2026-12-24 |
| **Changes in v0.3** | REST API added to Release 1 scope (O9, §6.1 item 11) |
| **Changes in v0.2** | Real geography with fictional operations (Q1). Indicators from multiple data sources. Dashboards on real module data only. HR scope confirmed |
| **Related** | [Modules](../project-management/modules.md) · [Architecture](04-system-architecture.md) · [Roadmap](10-development-roadmap.md) · [Open questions](../project-management/open-questions.md) |

---

## 1. Purpose of this document

This document sets out **why** Aid Tracker is being built, **who** it serves, and **what is and is not** included. Every later document (requirements, database design, roadmap) must stay consistent with it. If a later decision contradicts this document, this document is updated first.

## 2. Background

### 2.1 The fictional organisation: Global Relief Initiative (GRI)

GRI is a fictional, medium-to-large international humanitarian NGO. It is **one organisation**: Aid Tracker is not a multi-tenant SaaS platform.

| Level | Description |
|---|---|
| **Head Office (HQ)** | Global strategy, donor relations, global MEAL and information management, finance oversight |
| **Country Offices (CO)** | 3 country offices in the demo. The design supports any number of countries. Each manages its own portfolio of projects, staff and partners |
| **Field / Base Offices** | 2–4 per country. They implement activities, register beneficiaries and run distributions |
| **Departments** | Programmes, MEAL, Information Management, Finance, Logistics / Supply Chain, HR & Admin, Accountability / CFM |
| **Sectors** | Food Security & Livelihoods (FSL), WASH, Health & Nutrition, Protection, Education, Shelter / NFI, Multi-Purpose Cash |

### 2.1.1 Real geography, fictional operations (decision Q1, 2026-12-24)

- **Real:** countries, administrative areas (Admin 1–3) and their P-codes, loaded from public reference datasets (e.g. OCHA Common Operational Datasets) with source and licence attribution.
- **Fictional:** GRI itself, its offices, staff, partners, donors, grants, projects, beneficiaries, households, distributions, surveys, complaints and every other operational record.
- **Flexible:** the geography model is **country-agnostic**. Each country defines its own number of admin levels and their names (e.g. *Governorate / District / Sub-district*), so a new country can be added by importing its reference data, with no code change.
- Sites (distribution points, facilities) are fictional and placed at plausible coordinates within real admin areas.
- The three demo countries are still to be chosen (open question Q14).

### 2.2 The problem

These problems are common in NGOs of GRI's size:

1. **Fragmented data.** Every project keeps its own spreadsheets. The same household is registered several times, with spelling variations.
2. **Untraceable reporting.** Indicator results in donor reports are typed in by hand. Nobody can reproduce a figure or trace it back to the records behind it.
3. **Double counting.** "People reached" is summed across activities and projects, so the same person is counted many times.
4. **Weak data quality.** There are impossible birth dates, households of 0 members and missing sex/age data, which breaks disaggregation.
5. **Sensitive data exposure.** Complaints, including allegations of sexual exploitation and abuse (SEA) or fraud, are kept in shared files that anyone can open.
6. **Slow management information.** Country Directors wait weeks for consolidated figures across offices and projects.
7. **No accountability trail.** Nobody can tell who changed a record, when, or why.

## 3. Vision statement

> **Aid Tracker gives GRI one trusted, secure and connected source of programme information. Field staff record what happens once, managers see accurate figures in real time, and every reported number can be traced back to the records that produced it, while beneficiaries' data stays protected.**

## 4. Objectives

| # | Objective | How we will know it is achieved (demo-verifiable) |
|---|---|---|
| O1 | One registry of beneficiaries and households across all projects | A person enrolled in 3 projects exists as **one** record. Potential duplicates are flagged automatically |
| O2 | Indicators computed from operational records, whatever the source | Indicator actuals are calculated from the source that measures them (distributions, activity attendance, registration/assessments, monitoring visits, surveys, feedback), with a drill-down to the underlying records. Indicators the system cannot observe are entered manually with evidence |
| O3 | Accurate reach figures | Dashboards show **unique** people reached, separate from total services delivered |
| O4 | Need-to-know access | A field officer sees only their office's projects. A sensitive complaint is visible only to designated focal points |
| O5 | Measurable data quality | Each project shows a data quality score, an open-issues list and a correction history |
| O6 | Full accountability trail | Every change to a business record has a who/when/old/new audit entry. Views of sensitive records are logged |
| O7 | Bilingual operation | Every screen works in Arabic (RTL) and English. Reference data is shown in the user's language |
| O8 | Management information on demand | Dashboards can be filtered by project, location, period, sector and donor, and exported to Excel/PDF. **Every figure is a query on records produced by implemented modules.** There are no mock or hard-coded values |
| O9 | Programmatic access through a REST API | Projects, beneficiaries and distributions can be read and written through `/api/v1` with a token. The same rules, scopes and masking apply as in the web UI, proven by parity tests. OpenAPI docs and a Postman collection are published |

## 5. Stakeholders and user groups

| User group | Typical role in GRI | Main interest in Aid Tracker |
|---|---|---|
| Senior management | Country Director, HQ Programme Director | Portfolio overview, performance and risk |
| Programme staff | Project Manager, Programme Coordinator | Plan and track their projects, targets and activities |
| MEAL staff | MEAL Manager / Officer | Indicators, monitoring visits, evaluations, learning |
| Information Management | IM / Data Officer | Registration data, imports, data quality, deduplication |
| Field staff | Field Officer, Enumerator, Distribution Team | Register households, record distributions and attendance |
| Accountability | CFM / Accountability Officer, PSEA Focal Point | Receive, handle and close feedback and complaints confidentially |
| Grants / donor relations | Grants Officer | Donor agreements, reporting deadlines, report packs |
| Finance | Finance Officer | Project budgets, expenses, budget vs actual |
| Logistics | Logistics / Supply Officer | Procurement requests, warehouse stock, distribution stock |
| System administration | System Administrator | Users, roles, settings, reference data |

> **Beneficiaries are data subjects, not system users** in the first releases. They interact with GRI through field staff and feedback channels (hotline, help desk, suggestion boxes), and those channels are recorded in the system.

## 6. Scope

### 6.1 In scope: Release 1 (portfolio MVP)

Release 1 must contain a complete, credible chain from **planning** to **delivery** to **measurement** to **reporting**:

1. **Core platform**: authentication, users, roles, permissions with office/project scopes, audit log, settings, Arabic/English localisation.
2. **Organisation**: offices (HQ / country / field), departments, teams, staff directory.
3. **Geography & reference data**: administrative areas (with P-codes), sites and distribution points, sectors, lookups.
4. **Programmes & grants**: donors, grants, projects, results framework (logframe), project locations and team.
5. **Beneficiaries & households**: registration, household composition, consent, vulnerability/eligibility, enrolment into projects, duplicate detection.
6. **Assistance delivery**: activities, distributions (in-kind and cash *recorded*), entitlements, receipt confirmation, attendance, planned vs actual.
7. **MEAL (core)**: indicator engine with pluggable data sources, targets, computed and manual actuals, disaggregation, reporting periods, monitoring visits. Survey-based indicators become computed once Data Collection ships (Release 2). Until then they are entered manually with evidence.
8. **Feedback & complaints (CFM)**: intake, categorisation, sensitivity levels, assignment, referral, resolution, SLA tracking.
9. **Data quality (core)**: rule-based checks, issue list, duplicate review and merge, correction log.
10. **Reporting & analytics (core)**: executive and project dashboards, map view, indicator tracking table, Excel/PDF export. Dashboards are built **last in Release 1**, on top of modules that already produce data. A dashboard widget exists only for data an implemented module records.
11. **REST API `/api/v1`** (hybrid architecture, ADR-0002): documented, versioned, token-authenticated endpoints for Projects, Beneficiaries, Activities/Distributions, Indicators, Feedback intake, reference data and KPIs. Same rules and data as the web application.

### 6.2 Planned for later releases

| Release | Content |
|---|---|
| Release 2 | Data collection (form builder, survey responses, Excel/CSV import pipeline), evaluations and learning, donor report packs, project budgets and expenses (budget vs actual, cost per beneficiary) |
| Release 3 | Procurement and inventory (lite), approval workflows, document library with versions, notifications by email |
| Release 4 | KoboToolbox integration (webhooks), outbound webhooks, scheduled reports, automated alerts, AI-assisted narrative drafting (optional) |

### 6.3 Explicitly out of scope

| Out of scope | Reason |
|---|---|
| Multi-organisation / multi-tenant SaaS | GRI is one organisation. Multi-tenancy adds complexity without demonstrating domain skill |
| General ledger, accounting, payroll | NGOs use dedicated ERP/accounting systems. Aid Tracker records **project budgets and expenses** only |
| Full HRIS (leave, attendance, appraisals, contracts, payroll) | Belongs in an HR system. Aid Tracker keeps a **staff directory and assignments** only (decision Q4, 2026-12-24) |
| Real cash transfer execution (mobile money, bank APIs) | Cash distributions are **recorded**. Payments are executed outside Aid Tracker |
| Biometric registration | High data-protection risk, and not needed to demonstrate the concepts |
| Native mobile / offline app | Field collection offline is handled later via KoboToolbox integration |
| Real personal data | Never. All data is synthetic |

## 7. Guiding principles

1. **Record once, use many times.** Data entered in the field flows to MEAL, reporting and finance without re-typing.
2. **Computed, not typed.** Totals, household sizes, ages, reach and achievement rates are derived from records wherever possible. Dashboards never contain mock calculations.
3. **Traceable numbers.** Every figure on a dashboard can be drilled down to the records that produced it.
4. **Need-to-know access.** Access is the combination of *what you do* (role) and *where you work* (office/project scope).
5. **Data protection by design.** Collect the minimum, encrypt the sensitive, log access, mask personal data in aggregate outputs.
6. **Do no harm.** Sensitive cases (protection, SEA) are handled by designated people only. Complainant identity is protected.
7. **Flag, don't silently fix.** The system highlights suspected duplicates and quality issues. A person decides, and the decision is logged.
8. **Realistic, not inflated.** Every feature must map to a real NGO workflow. No feature exists just to make the system look bigger.
9. **Bilingual from day one.** Arabic/RTL is part of the design, not a later translation exercise.

## 8. Success criteria for the portfolio

The project succeeds when a reviewer (recruiter, NGO IM/MEAL manager, engineering lead) can:

- log in to the live demo with role-specific demo accounts and see **different data per role and office**;
- follow one household from registration to enrolment, distributions and indicator contribution, and see it on the dashboard;
- open the data quality screen and see real detected issues in the synthetic dataset;
- switch to Arabic and use the system fully in RTL;
- read the documentation and understand the requirements, design decisions and trade-offs;
- read the code and find a consistent modular structure, meaningful tests and clean commits.

## 9. Assumptions

| # | Assumption |
|---|---|
| A1 | A project is led by **one** country office and operates in locations within that country. Multi-country projects are modelled as separate projects linked to the same grant |
| A2 | Departments are defined organisation-wide. Each office activates the departments it actually has |
| A3 | A staff member may exist in the directory without a system login. Every system user is linked to a staff record |
| A4 | Beneficiary registration is done by GRI staff (or recorded from partner lists via import), not by beneficiaries themselves |
| A5 | Cash assistance amounts are recorded in the grant's currency. Reporting uses USD with stored exchange rates (see Q7) |
| A6 | The demo runs on a single server. High availability and horizontal scaling are documented as future considerations only |
| A7 | Implementing partners (local NGOs) are recorded as organisations linked to projects but do **not** log in during Release 1 |
| A8 | Demo data is produced by seeders that call the modules' own business Actions, so synthetic records pass the same validation and business rules as real entries, and dashboards compute from them exactly as they would in production |

## 10. Constraints

- **Solo developer**, learning Vue 3 and Inertia.js during the project. Scope and architecture must allow steady progress and avoid unnecessary complexity.
- **Open-source stack** with free hosting options for the demo.
- **Synthetic data only.** Seeders must generate realistic but fictional people, places and events.
- **Documentation and code in English.** The user interface is bilingual (Arabic/English).

## 11. Key risks

| Risk | Impact | Mitigation |
|---|---|---|
| Scope creep (18 initial module ideas) | Project never reaches a demonstrable state | Release-based scope (§6). Every release ends in a working demo |
| Learning curve of Vue 3 + Inertia | Slow early progress | Phase 1 builds simple, well-explained screens first. Reusable components are introduced gradually |
| Over-engineering (generic engines too early) | Complexity without value | Form builder and workflow engine postponed until concrete use cases exist |
| Arabic/RTL treated late | Costly rework of all screens | RTL and translation set up in Phase 1, before any domain screen |
| Synthetic data looks fake | Demo loses credibility | Dedicated seeder design with realistic distributions and deliberately injected quality issues |
| Encrypted fields break search and deduplication | Core features fail | Blind-index (hash) columns for exact matching. Fuzzy matching only on non-encrypted name fields (ADR-0006) |

## 12. Open questions

Unresolved points are tracked in [`project-management/open-questions.md`](../project-management/open-questions.md). Q1 (geography) and Q4 (HR) are resolved. The ones that still affect this document are **Q7** (currency handling) and **Q14** (choice of the three demo countries).
