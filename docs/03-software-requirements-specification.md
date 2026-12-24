# 03 — Software Requirements Specification (SRS)

| | |
|---|---|
| **Document status** | **v1.0, approved by the product owner on 2026-12-24** |
| **Last updated** | 2026-12-24 |
| **Builds on** | [02 Business Requirements v1.0](02-business-requirements.md) (approved) · [Module catalogue](../project-management/modules.md) · [Architecture](04-system-architecture.md) · ADR-0001…0011 (all accepted) |
| **Feeds into** | [05 Database Design](05-database-design.md) · [07 Roles](07-roles-and-permissions.md) · [08 Workflows](08-workflows.md) · [09 Reporting](09-reporting-and-analytics.md) · tests |
| **Scope** | **Release 1 in full detail.** Releases 2–4 summarised (§3.12) and specified in a later SRS revision |

---

## 1. Introduction

### 1.1 Purpose
This SRS specifies **what the Aid Tracker software must do** (functional requirements) and **how well** (non-functional requirements), precisely enough to design the database, write tests and implement. Every requirement traces to at least one approved business requirement (§9).

### 1.2 Conventions

| Item | Convention |
|---|---|
| Functional requirement | `FR-<MODULE>-n` (e.g. `FR-BEN-4`). `FR-API-n` = general API behaviour |
| Non-functional requirement | `NFR-<CAT>-n` (SEC security, PRV privacy, PRF performance, AVL availability, USE usability, ACC accessibility, L10N localisation, MNT maintainability, CMP compatibility, OPS operations) |
| Channel (**Ch.**) | **W** web (Inertia) · **A** API (`/api/v1`) · **B** both, using the **same** FormRequest, Policy and Action (ADR-0011) · **S** system / background |
| "must" | Mandatory for Release 1 |
| Business rules | `<MODULE>-Rn` in the module catalogue. They are **binding** and not repeated here |
| Acceptance | Key scenarios in Given/When/Then form (§3.13). Every FR is verified by at least one automated test |

### 1.3 Definitions
See the [glossary](glossary.md). Additional terms: **scope** (the office/project set a role assignment covers), **in scope** (a record belongs to an office or project the user's assignment covers), **reveal** (an explicit, logged request to see a masked sensitive value).

## 2. Overall description

### 2.1 Product perspective
Aid Tracker is a single Laravel 13 application (modular monolith, ADR-0001) with two delivery channels over one application layer (ADR-0002 rev. 2, ADR-0011): an Inertia + Vue 3 web application for GRI staff, and a versioned REST API (`/api/v1`) for external clients.

### 2.2 User classes
Detailed role definitions and the permission matrix belong to [doc 07](07-roles-and-permissions.md). Release 1 assumes these roles:

| Role (code) | Typical scope | Summary |
|---|---|---|
| `system_admin` | Global | Users, roles, settings, reference data. **No** restricted complaint access (CORE-R7) |
| `country_director` | Country office | Read all in scope. Approves reporting periods |
| `programme_coordinator` | Office | Manages projects in scope |
| `project_manager` | Project | Manages a project, decides eligibility, approves distributions |
| `meal_manager` / `meal_officer` | Office / project | Indicators, targets, periods, monitoring visits |
| `im_officer` (data officer) | Office | Registry, verification, data quality, merges, imports |
| `field_officer` | Field office / project | Registration, verification, distributions, attendance |
| `cfm_officer` | Office | Feedback cases (normal, sensitive) |
| `cfm_focal_point_restricted` | Country office | Restricted cases (SEA, fraud) |
| `grants_officer` | Office | Donors, grants, allocations |
| `viewer` | Any | Read-only dashboards and lists, no PII |
| `auditor` *(optional)* | Global | Read-only audit and access logs |

### 2.3 Operating environment
Server: PHP 8.4, MySQL 8.4 LTS, Linux VPS (demo), Herd on Windows (development) (ADR-0009). Clients: current desktop/tablet browsers (NFR-CMP-1). API clients: any HTTPS client.

### 2.4 Design constraints
The accepted ADRs are binding: modular monolith (0001), hybrid web + API (0002), role × scope access (0003), MySQL 8 only (0004), bilingual + RTL (0005), encryption + HMAC blind indexes (0006), computed reporting without mock data (0007), plain module folders (0008), Laravel 13 / PHP 8.4 (0009), pluggable indicator data sources (0010), and the shared application layer (0011).

### 2.5 Assumptions
Vision A1–A8 and BR A9–A11 apply.

---

## 3. Functional requirements

### 3.1 CORE — Platform

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-CORE-1 | Users must sign in with email and password. After **5 failed attempts within 15 minutes** for an email/IP, further attempts are blocked for 15 minutes and the event is logged | W | BR-CORE-3, BR-X-A5 |
| FR-CORE-2 | Users must be able to request a password-reset link by email, valid for **60 minutes** and single-use. The response must not reveal whether the email exists | W | BR-CORE-3 |
| FR-CORE-3 | Users must be able to enable TOTP two-factor authentication with recovery codes. An administrator setting can make 2FA **mandatory** for roles that hold reveal or restricted permissions | W | BR-CORE-3 |
| FR-CORE-4 | Administrators must be able to create a user linked to exactly one staff record, deactivate and reactivate it. Users cannot be deleted | W | BR-CORE-1, CORE-R1/R2 |
| FR-CORE-5 | Deactivating a user must immediately end their sessions and revoke all their API tokens | S | BR-X-A5 |
| FR-CORE-6 | Administrators must be able to grant a role to a user with a scope (`global`, `office`, `project`) and optional `valid_from` / `valid_to`. Expired or future assignments grant nothing | W | BR-CORE-2, BR-X-A1, BR-X-A3 |
| FR-CORE-7 | The system must resolve permissions per request: an action is allowed if at least one active assignment grants the permission **and** its scope covers the record. Office scope includes all descendant offices and their projects | S | BR-X-A1, BR-X-A2, ORG-R4 |
| FR-CORE-8 | Every list, search, dashboard figure, export and API collection must be restricted to in-scope records (`visibleTo`) before filtering, sorting or aggregation | S | BR-X-A4 |
| FR-CORE-9 | Users must be able to create personal access tokens with a name, a set of abilities (only abilities the user could use), and an expiry (default **90 days**, maximum **365**). The plain token is displayed once. Users can list and revoke their tokens. Administrators can revoke any token | W | BR-CORE-4, BR-X-I3 |
| FR-CORE-10 | The system must record an audit entry for every create, update, void, merge and state transition of a business record: user, channel (`web`, `api`, `system`, `import`), token id (API), IP, timestamp, and old/new values. **Sensitive and restricted fields are recorded only as "changed"** | S | BR-X-U1, CORE-R4 |
| FR-CORE-11 | The system must record an access-log entry for each reveal of a sensitive field, each view of a restricted case, and each export containing personal data | S | BR-X-U2 |
| FR-CORE-12 | Authorised users (`auditor`, `system_admin`) must be able to search audit and access logs by record, user, channel and date range. Logs are read-only for everyone | W | BR-X-U1, BR-X-U2 |
| FR-CORE-13 | Administrators must be able to edit configurable settings: SLA durations, reveal threshold N, small-cell threshold, token default expiry, DQ severity weights, mandatory 2FA, achievement status bands | W | BR-CORE-5 |
| FR-CORE-14 | Each user must have a preferred locale (`ar`, `en`). The interface direction (`rtl`/`ltr`) and all UI text follow it. A header switcher changes it at once | W | BR-X-L1 |
| FR-CORE-15 | The system must create in-app notifications for: new assignment of a case, action item or issue; an approaching or breached SLA; an overdue action item; a reporting period submitted for approval. Users see an unread count and can mark notifications read | W | BR-CORE-6 |
| FR-CORE-16 | Users must be able to attach files to business records (PDF, JPG, PNG, XLSX, DOCX; max **10 MB** each) with a category. Files are stored privately and downloaded only through an authorised route that checks permission on the parent record | B | BR-CORE-7, CORE-R5 |

### 3.2 ORG — Organisation

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-ORG-1 | Administrators must be able to create and edit offices with type (`hq`, `country`, `field`), parent, country, name (ar/en), address, and opening date. Exactly one HQ must exist. A field office's parent must be a country office | W | BR-ORG-1, ORG-R1 |
| FR-ORG-2 | An office with projects, staff or users cannot be deleted. It can be **closed** with a closing date, after which no new projects or assignments can reference it | W | BR-ORG-1, ORG-R2 |
| FR-ORG-3 | Administrators must maintain an organisation-wide department catalogue and activate departments per office | W | BR-ORG-2 |
| FR-ORG-4 | Administrators must maintain teams within an office department | W | BR-ORG-2 |
| FR-ORG-5 | Administrators must maintain a position catalogue (bilingual titles) | W | BR-ORG-3 |
| FR-ORG-6 | Authorised users must maintain staff records (name, position, office, department, work email, phone). Each staff member has one **primary assignment** at a time. Changing it closes the previous one with an end date | W | BR-ORG-3, ORG-R3 |
| FR-ORG-7 | Users must be able to search the staff directory by name, office, department and position, within scope | W | BR-ORG-3 |
| FR-ORG-8 | Authorised users must maintain implementing partners (name, type, country, contact) | W | BR-ORG-4 |

### 3.3 GEO — Geography & reference data

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-GEO-1 | Administrators must define countries (ISO 3166-1 alpha-2/alpha-3, names ar/en, weekend days, phone country code) and, per country, the admin levels (1…n) with bilingual level names | W | BR-GEO-2, GEO-R5, BR-GEO-1 |
| FR-GEO-2 | Administrators must import admin areas for a country from CSV (`pcode`, `name_en`, `name_ar`, `level`, `parent_pcode`), optionally with GeoJSON boundaries/centroids. The import shows a validation preview (errors, new, changed, retired) before commit, and records source, dataset date and licence | W | BR-GEO-3, GEO-R2, GEO-R6, BR-GEO-1 |
| FR-GEO-3 | Re-importing a country must not delete areas. Areas missing from the new dataset are **retired** (with an optional successor). Records keep their original area | W | BR-GEO-4, GEO-R1 |
| FR-GEO-4 | Authorised users must maintain sites (name, type, coordinates, admin area at the country's lowest level, active flag). Coordinates outside the area's boundary trigger a warning | W | BR-GEO-5, GEO-R4 |
| FR-GEO-5 | Administrators must maintain sectors and lookup lists with bilingual labels and an active flag. Values in use can only be deactivated | W | BR-GEO-6, GEO-R3 |
| FR-GEO-6 | Forms must offer a cascading location picker driven by the selected country's levels | W | BR-GEO-2 |
| FR-GEO-7 | The API must provide read-only endpoints for countries, admin levels, admin areas (filter by country, level, parent, `pcode`, active), sites and lookups | A | BR-X-I1 |

### 3.4 PRG — Programmes & grants

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-PRG-1 | Authorised users must create and edit donors (name, type: government, multilateral, foundation, private, other; country; active flag) | B | BR-PRG-1 |
| FR-PRG-2 | Authorised users must create and edit grants: donor, donor reference, title, amount, currency (ISO 4217), start and end dates, status (`pipeline`, `active`, `closed`), conditions note | B | BR-PRG-1 |
| FR-PRG-3 | Authorised users must allocate grant amounts to projects. Saving an allocation that would make the grant's total allocations exceed its amount must fail with a validation error | B | BR-PRG-2, PRG-R3 |
| FR-PRG-4 | Authorised users must create projects with: title (en, optional ar), description, ≥ 1 sector, lead country office, implementing field offices, start and end dates. The system generates the code `GRI-<CO>-<YYYY>-<NNN>`. New projects start in `pipeline` | B | BR-PRG-3, PRG-R1 |
| FR-PRG-5 | Authorised users must add project locations at any admin level of the lead office's country. Locations outside that country must be rejected | B | BR-PRG-3, PRG-R5 |
| FR-PRG-6 | The project team must be shown from the project-scoped role assignments (single source of truth). Assigning a team member creates or ends that assignment | W | BR-PRG-3 |
| FR-PRG-7 | Projects must move only through allowed transitions: `pipeline→approved`, `approved→active`, `active→closing`, `closing→closed`, and `pipeline/approved→cancelled`. Preconditions: **activate** requires ≥ 1 allocation and ≥ 1 location; **close** requires no distribution in `planned`/`in_progress` and no open reporting period. Invalid transitions return a business-rule error (`409` in the API) | B | BR-PRG-4, PRG-R2 |
| FR-PRG-8 | A warning (not a block) must be shown when project dates fall outside every funding grant's period | B | BR-PRG-1, PRG-R4 |
| FR-PRG-9 | Authorised users must edit the results framework as a tree (one goal, outcomes, outputs, activities) with bilingual statements and ordering. Activities must belong to an output | W | BR-PRG-5, PRG-R6 |
| FR-PRG-10 | Project managers must record milestones (title, due date, status, completion date). Overdue milestones are highlighted | W | BR-PRG-6 |
| FR-PRG-11 | In `closed` projects, all edits must be rejected except final indicator values and attachments | S | BR-PRG-7, PRG-R7 |
| FR-PRG-12 | The project list must support filters (status, sector, office, donor, date overlap, text), sorting (code, title, start/end date, status) and pagination. The web table and `GET /api/v1/projects` must use the **same query class** | B | BR-PRG-8 |
| FR-PRG-13 | The project page must show summary, funding, locations, team, results framework, milestones and (when available) KPIs | W | BR-PRG-3 |
| FR-PRG-14 | The API must expose projects, their locations, results framework (read), donors, grants and allocations as specified in §4.2 | A | BR-PRG-8, BR-X-I1 |

### 3.5 BEN — Beneficiaries & households

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-BEN-1 | Authorised users must register a household with: location (lowest admin level, optional site), address description, registration date, registering staff, contact phone (optional, sensitive), and ≥ 1 member, of whom exactly one is head. The system assigns the reference `HH-<CO>-<NNNNNN>` | B | BR-BEN-1, BR-BEN-2, BEN-R2 |
| FR-BEN-2 | Each individual must have: full name as given, optional Latin transliteration, sex (`female`, `male`), date of birth **or** estimated age (stored as an estimated DOB of 1 July of the derived year, flagged estimated), relationship to head, displacement status, disability per the **Washington Group short set** (6 domains, 4 response levels), optional ID document type + number (sensitive), optional phone (sensitive) | B | BR-BEN-2, BEN-R4 |
| FR-BEN-3 | Disability status must be derived: "with disability" if any domain is "a lot of difficulty" or "cannot do at all". Age and age group must be computed at the reference date of each report | S | BR-X-Q3, BEN-R4 |
| FR-BEN-4 | Registration must not save personal data until consent is recorded: date, staff member, given by (member), form (verbal/written), and purposes (registration, assistance, follow-up contact, sharing with partners) | B | BR-BEN-3, BR-X-P1, BEN-R5 |
| FR-BEN-5 | Before saving, the system must search for potential duplicates: exact match on phone or ID blind index, and fuzzy match on normalised name (Arabic normalisation: أ/إ/آ→ا, ة→ه, ى→ي, removal of diacritics and tatweel) with similarity ≥ threshold **and** DOB within ±1 year **and** same admin level 2. Candidates are shown **masked**. The user may continue with a justification, which creates a duplicate candidate for review. Via the API, the response includes `meta.potential_duplicates` and the same candidate is created | B | BR-BEN-4, BEN-R6, BR-X-Q2, BR-X-P2 |
| FR-BEN-6 | Administrators must maintain an organisation-wide vulnerability criteria library (bilingual question, answer options with points). Each project selects criteria, weights and an eligibility threshold | W | BR-BEN-5, BEN-R12 |
| FR-BEN-7 | Authorised users must record a vulnerability assessment for a household in a project. The system computes the score, stores it with the criteria version, and keeps history | B | BR-BEN-5, BEN-R12 |
| FR-BEN-8 | Enrolment must follow the two-step process: (1) **verification** by a Field/Data Officer (verified / not verified, note), then (2) **decision** by the Project Manager (eligible / ineligible, reason). The same user cannot perform both steps for one enrolment. Bulk decisions on a filtered list must be possible | B | BR-BEN-6, BEN-R7 |
| FR-BEN-9 | Enrolment must be rejected if the project is not `active`, the household's area is not within the project's locations, consent is withdrawn, or the household is already enrolled in that project | B | BR-BEN-6, BEN-R8 |
| FR-BEN-10 | An enrolment must target the household, and optionally specific members for individual-level activities. A household may hold enrolments in several projects | B | BR-BEN-7, BR-BEN-11 |
| FR-BEN-11 | Authorised users must record household changes with history: add member, remove member (reason: moved out, deceased, recorded in error), change head (exactly one at all times), move household (location history) | B | BR-BEN-8, BEN-R2 |
| FR-BEN-12 | The household page must show the full assistance history (distributions received, sessions attended) across all in-scope projects | W | BR-BEN-9 |
| FR-BEN-13 | Users must search households/individuals by name (normalised), reference, location, project, and **exact** phone or ID number (blind index). Results are masked | B | BR-BEN-1, BR-X-P3, BR-X-P2 |
| FR-BEN-14 | Sensitive fields must be masked by default. A user with `beneficiaries.sensitive.reveal` in scope can reveal one field of one record. Each reveal is logged. A reason is required when the user exceeds **N reveals per hour** (setting, default 20) | B | BR-X-P3, BEN-R10 |
| FR-BEN-15 | Authorised users must record a **consent withdrawal** (date, given by, note). From then on, the household cannot be enrolled, put on distribution lists or contacted, and its personal fields are visible only to Data Officers | B | BR-X-P5, BEN-R13 |
| FR-BEN-16 | Records must not be deleted. An erroneous household or individual can be **voided** with a reason. Voided records are excluded from lists and figures but remain in audit | B | BR-X-U3, BEN-R9 |
| FR-BEN-17 | The API must expose households, members, enrolments, assessments, duplicate check and reveal as specified in §4.2, with the same masking | A | BR-BEN-10, BR-X-I2 |
| FR-BEN-19 | Phone and ID document numbers must be stored encrypted, with a blind index computed from the normalised value (§6.1), so exact-match search and duplicate detection work without decrypting (ADR-0006) | S | BR-X-P2, BEN-R10 |

### 3.6 DLV — Assistance delivery

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-DLV-1 | Authorised users must create a distribution: active project, activity, site, planned date (within the project period), modality (`in_kind`, `cash`, `voucher`, `service`), items (in-kind: item, unit) or currency (cash/voucher). Status flow: `draft → planned → in_progress → closed` (or `cancelled`) | B | BR-DLV-1, DLV-R6 |
| FR-DLV-2 | Authorised users must define an entitlement rule per distribution: **fixed** per household or per individual, or **household-size bands** (e.g. 1–3, 4–6, 7+) with a quantity or amount per band | W | BR-DLV-2 |
| FR-DLV-3 | The system must generate the distribution list from **eligible** enrolments of the project, optionally filtered by location and vulnerability score. Entitlements are calculated and stored per recipient at generation. Households with withdrawn consent are excluded | B | BR-DLV-3, DLV-R1, DLV-R3 |
| FR-DLV-4 | Before the distribution starts, authorised users may add or remove recipients with a reason. Only eligible enrolled recipients can be added | B | BR-DLV-3 |
| FR-DLV-5 | Users must record, per recipient: `received` (quantity/amount, defaulting to the entitlement, lower values need a reason), `received_by_proxy` (proxy name and relationship required), `absent`, or `refused`. Timestamp and recorder are stored | B | BR-DLV-4, DLV-R4 |
| FR-DLV-6 | A recipient must not be able to have more than one receipt per distribution. Concurrent duplicate submissions must result in exactly one stored receipt (DB unique constraint). The other request receives a business-rule error (`409`) | S | BR-DLV-5, DLV-R2 |
| FR-DLV-7 | The API must accept **bulk receipts** (up to **500** per request). Each item carries a client reference used for idempotency, so a retry does not create duplicates. The response reports the result per item | A | BR-DLV-9 |
| FR-DLV-8 | Closing a distribution must lock its list and receipts. After closure, corrections require the `distributions.correct` permission and a reason, and are audited | B | BR-DLV-7, DLV-R5 |
| FR-DLV-9 | Distribution and project views must show planned vs actual: recipients planned, reached, absent; quantities or amounts entitled vs delivered; completion percentage | B | BR-DLV-8 |
| FR-DLV-10 | Cash and voucher distributions must record amounts only. No payment instruction is generated | S | BR-DLV-10 |
| FR-DLV-11 | Authorised users must create activity sessions (project, activity, date, site, facilitator, topic) and record attendance (`present`, `absent`) for enrolled individuals | B | BR-DLV-6 |
| FR-DLV-12 | Users must be able to print a distribution list as PDF (Arabic-capable) with masked identifiers and a signature/thumbprint column | W | BR-DLV-4, BR-X-L3 |
| FR-DLV-13 | The API must expose distributions, lists, receipts (single and bulk), sessions and attendance as specified in §4.2 | A | BR-DLV-9, BR-X-I1 |

### 3.7 MEL — MEAL

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-MEL-1 | MEAL managers must maintain an indicator library: code, title (ar/en), definition, unit, measure type (`count_unique`, `count_records`, `sum`, `average`, `ratio`), direction (increase/decrease), required disaggregations, sector | W | BR-MEL-1 |
| FR-MEL-2 | MEAL staff must attach library indicators to a project's outcome or output nodes as project indicators | W | BR-MEL-1, PRG-R6 |
| FR-MEL-3 | Each project indicator must have a **version** with a calculation method: `computed` (source(s), filters, disaggregation mapping, period basis; ratios have numerator and denominator sources) or `manual`. The configuration is validated by the chosen source(s) | W | BR-MEL-2, MEL-R1, ADR-0010 |
| FR-MEL-4 | Release 1 must provide these data sources: `ben.enrolments`, `ben.vulnerability_assessments`, `dlv.distribution_receipts`, `dlv.session_attendance`, `mel.monitoring_visits`, `mel.action_items`, `cfm.feedback_cases`. Each declares its unit, filters, disaggregation dimensions, period field and drill-down | S | BR-MEL-2, ADR-0010 |
| FR-MEL-5 | Before saving a computed configuration, users must be able to **preview** the value for a chosen period, with disaggregation and a drill-down list of contributing records (scoped, masked) | W | BR-MEL-8 |
| FR-MEL-6 | MEAL staff must enter a baseline (value, date, source) and targets per reporting period, optionally disaggregated | B | BR-MEL-3 |
| FR-MEL-7 | The system must generate **monthly** reporting periods per year. Period status: `open → submitted → approved` (and `reopened`). Donor reporting periods per grant are defined as a sequence of monthly periods | W | BR-MEL-6, MEL-R9 |
| FR-MEL-8 | Computed values for open periods must be recalculated on demand and nightly. On **approval** (by a `country_director` or delegated role), values and the configuration version are snapshotted and become immutable. Reopening requires a reason and creates a new value version | S | BR-MEL-6, BR-MEL-7, BR-X-U4, MEL-R4 |
| FR-MEL-9 | Manual values must be entered per open period with disaggregation, a mandatory means of verification and an optional evidence attachment | B | BR-MEL-4 |
| FR-MEL-10 | `count_unique` must count distinct individuals (or households) across all sources in the configuration. `count_records` counts records. Both must be available as separate indicators | S | BR-MEL-5, MEL-R3 |
| FR-MEL-11 | The system must compute achievement (actual ÷ target, inverted for decrease-direction indicators) and status (bands from settings) per period and cumulatively | S | BR-MEL-3, MEL-R5 |
| FR-MEL-12 | After an indicator's first approved period, its configuration must not be editable. Changes require a new version applying to subsequent periods | S | BR-MEL-7, MEL-R7 |
| FR-MEL-13 | The project must have an **Indicator Performance Tracking Table** (IPTT): indicators × periods with baseline, target, actual, cumulative, achievement and status, with approved and provisional values distinguished, exportable to XLSX/PDF | W | BR-MEL-3, BR-RPT-5 |
| FR-MEL-14 | MEAL staff must record monitoring visits (project, site/area, date, type, team), findings (category, severity, description) and action items (owner, due date, status). Overdue actions notify their owner | W | BR-MEL-9, MEL-R6 |
| FR-MEL-15 | The API must expose indicators, targets and values (approved by default, provisional on request and labelled) and accept manual values, as specified in §4.2 | A | BR-MEL-12 |

### 3.8 CFM — Feedback & complaints

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-CFM-1 | Authorised users and integrations must create cases with: channel, date received, category, description (encrypted), priority (`normal`, `high`), location, optional project, optional linked beneficiary, and complainant (anonymous, or name and contact, encrypted). The reference `CFM-<CO>-<YYYY>-<NNNNN>` is returned | B | BR-CFM-1, BR-CFM-2, CFM-R1/R3, BR-X-P2 |
| FR-CFM-2 | Categories SEA and fraud must set sensitivity to `restricted` automatically. Any CFM user may raise sensitivity. Only a restricted focal point may lower it | S | BR-CFM-3, CFM-R2 |
| FR-CFM-3 | Restricted cases must be visible (in lists, search, details, exports, API) **only** to holders of `feedback.restricted.view` in scope. All other users, including `system_admin`, see them only as counts in statistics | S | BR-CFM-3, CORE-R7 |
| FR-CFM-4 | Users must be able to record staff members concerned by a case (restricted field). Assigning the case to any of them must be rejected | S | BR-CFM-4, CFM-R4 |
| FR-CFM-5 | Cases must follow `received → acknowledged → in_progress → resolved → closed`. Referral is possible from `acknowledged` or `in_progress`. A closed case can be reopened within **30 days** with a reason | B | BR-CFM-5 |
| FR-CFM-6 | Users must record referrals (internal department or external organisation, date, complainant consent to refer, outcome) and communications with the complainant | W | BR-CFM-5 |
| FR-CFM-7 | Closing must require a resolution summary and "complainant informed" (yes/no, with reason if no), with optional satisfaction | B | BR-CFM-5, CFM-R6 |
| FR-CFM-8 | The system must compute SLA due dates per priority and sensitivity from settings (defaults per CFM-R5), in **working days** using the country's weekend. It flags cases as due soon (≤ 1 day) or breached and notifies the assignee and CFM officers | S | BR-CFM-6, CFM-R5 |
| FR-CFM-9 | A statistics view must show volume by category, channel, location and month, median time to acknowledge and resolve, and SLA compliance. Restricted cases are included as counts only | W | BR-CFM-7 |
| FR-CFM-10 | The API must allow integrations with `feedback:create` to create cases and to read the status of cases **they created** by reference, never restricted content | A | BR-CFM-8, BR-X-I2 |

### 3.9 DQM — Data quality

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-DQM-1 | The system must hold a rule library (code, entity, dimension, severity `info/warning/error`, parameters, active flag) and ship at least these Release 1 rules: DOB in future; age > 110; household without active members; household with ≠ 1 head; head younger than 15; missing sex or DOB; receipt before distribution date; enrolment outside project locations; same phone in more than 3 households; distribution closed with no receipts; site coordinates outside area | S | BR-DQM-1 |
| FR-DQM-2 | Light rules must run on save (synchronously, within the Action). All rules must run nightly as a queued batch. Each run is logged | S | BR-DQM-1 |
| FR-DQM-3 | The issue register must list issues with entity link, rule, severity, status (`open`, `in_progress`, `resolved`, `accepted`), owner (defaulting to the record's project/office data officer) and comments. Issues are filterable and scoped | W | BR-DQM-2 |
| FR-DQM-4 | An issue is resolved by correcting the record through its owning module (link provided) or **accepted as valid** with a justification. An issue that re-occurs is reopened, not duplicated | W | BR-DQM-2, DQM-R1, DQM-R4 |
| FR-DQM-5 | Data officers must review duplicate candidates side by side (masked, with reveal per FR-BEN-14), and either **merge** (choose the survivor and field values; re-link enrolments, receipts and attendance; void the other with a pointer) or **dismiss** (the pair is not proposed again). A merge must be reversible by a data officer | W | BR-DQM-3, DQM-R2 |
| FR-DQM-6 | All corrections and merges must be audited (FR-CORE-10) | S | BR-DQM-4 |
| FR-DQM-7 | The system must compute a data-quality score per project, office and module using the formula defined in doc 09, and show its trend | S | BR-DQM-5, DQM-R3 |

### 3.10 RPT — Reporting & analytics

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-RPT-1 | The executive dashboard must show at least: unique individuals reached (by sex, age group, disability), households reached, active projects, distribution completion, indicators on/at-risk/off track, feedback received/resolved/SLA compliance, data-quality score | W | BR-RPT-1 |
| FR-RPT-2 | The project dashboard must show project KPIs, IPTT summary, delivery progress, milestones and open actions | W | BR-RPT-2 |
| FR-RPT-3 | A global filter bar (project, office, country, admin area, period, sector, donor) must apply to all dashboard widgets and be kept in the URL so views can be shared | W | BR-RPT-3 |
| FR-RPT-4 | The map must show unique individuals reached per admin area (choropleth at a level chosen **per country**) and sites with distribution counts. Map tiles and dataset attribution must be shown | W | BR-RPT-4, GEO-R5, GEO-R6 |
| FR-RPT-5 | Every KPI figure must offer a drill-down to the contributing records (scoped and masked) | W | BR-MEL-8, BR-RPT-6 |
| FR-RPT-6 | Users must export, to XLSX and PDF (Arabic-capable): IPTT, reach by location × sex × age group, distribution summary, feedback statistics. Disaggregated cells below the small-cell threshold (default 5) are shown as `<5` in exports. Large exports run as queued jobs, and the user is notified when ready | W | BR-RPT-5, BR-X-P4, BR-X-L3 |
| FR-RPT-7 | Exports containing personal data require `*.pii.export`, a reason, and are logged | W | BR-X-U2, RPT-R4 |
| FR-RPT-8 | Figures for approved periods must come from MEAL snapshots. Figures for open periods must be labelled "provisional" | S | BR-X-U4, BR-RPT-7, RPT-R3 |
| FR-RPT-9 | Each KPI must have one implementation (a KPI query class) reused by dashboards, exports, drill-downs and the API | S | BR-RPT-6, BR-RPT-7 |
| FR-RPT-10 | The API must expose read-only KPI endpoints with the same filters | A | BR-RPT-8 |

### 3.11 Cross-cutting functions

| ID | Requirement | Ch. | Traces |
|---|---|:-:|---|
| FR-X-1 | Every create/update operation must apply the same validation and business rules regardless of channel (web, API, import, seeder), by executing the same FormRequest rules and Action | B | BR-X-Q1, BR-X-I2 |
| FR-X-2 | Values defined as derived (age, age group, household size, disability status, entitlement, achievement, SLA due date, DQ score) must never be accepted as input | S | BR-X-Q3 |
| FR-X-3 | All list screens must support pagination, sorting and the module's filters, and remember the user's last filter per screen during the session | W | BR-X-L4 |
| FR-X-4 | Reference lists must be displayed in the user's locale. Personal names are displayed as stored | B | BR-X-L2 |
| FR-X-5 | Demo and test data must be produced by seeders and factories that call the modules' Actions, using a fixed random seed. They must generate only synthetic people, staff, donors and operations, and real geography only from public reference datasets (§8) | S | BR-X-P6, BR-X-Q1 |

### 3.12 Later releases (summary, to be detailed in a later SRS revision)

| ID | Requirement | Rel. | Traces |
|---|---|:-:|---|
| FR-DCS-1 | Form builder with question types, required/constraint validation and simple show-if logic (Q5). Published versions are immutable | R2 | BR-DCS-1, DCS-R1 |
| FR-DCS-2 | Submissions linked to project, location and optionally a household. A `dcs.submissions` indicator data source | R2 | BR-DCS-2, DCS-R3 |
| FR-DCS-3 | Staged Excel/CSV import with mapping, validation preview, commit and whole-batch rollback | R2 | BR-DCS-3, BR-DQM-6 |
| FR-FIN-1 | Budgets per project and grant with versioned lines, expenses with exchange rates, budget vs actual in grant currency and USD | R2 | BR-FIN-1, BR-FIN-3 |
| FR-FIN-2 | Burn rate and cost per unique beneficiary | R2 | BR-FIN-2 |
| FR-SCM-1 | Purchase requests with approval chains, POs, goods receipt, warehouse stock ledger, stock-out from distributions | R3 | BR-SCM-1, BR-SCM-2, BR-DLV-11 |
| FR-CORE-17 | Configurable approval workflows with separation of duties | R3 | BR-CORE-8 |
| FR-MEL-16 | Evaluations and lessons learned with action tracker | R2 | BR-MEL-10, BR-MEL-11 |
| FR-PRG-15 | Donor reporting deadlines per grant | R2 | BR-PRG-9 |
| FR-RPT-11 | Donor report pack per grant and period | R2 | BR-RPT-9 |
| FR-RPT-12 | Scheduled reports by email | R4 | BR-RPT-10 |
| FR-API-17 | KoboToolbox import via API/webhooks | R4 | BR-X-I6 |
| FR-BEN-18 | Anonymisation job after the retention period | R3 | BR-X-P5 |

### 3.13 Key acceptance scenarios

These are the minimum automated scenarios. Each runs through **both** channels where the channel is **B** (parity tests).

| # | Scenario (Given / When / Then) | Verifies |
|---|---|---|
| AC-1 | **Given** a field officer scoped to FO-A1 **when** they list households (web or API) **then** no household of FO-B1 appears, and `GET /api/v1/households/{FO-B1 household}` returns `404` | FR-CORE-7/8 |
| AC-2 | **Given** a token with `projects:read` only **when** it calls `POST /api/v1/projects` **then** `403`, even though its user may create projects on the web | FR-API-3 |
| AC-3 | **Given** a project in `pipeline` **when** a user activates it with no allocation **then** the web shows an error and the API returns `409` with code `project_activation_requirements_not_met`. Nothing changes | FR-PRG-7 |
| AC-4 | **Given** a grant of 100,000 with 80,000 allocated **when** a 30,000 allocation is saved **then** validation fails on both channels | FR-PRG-3 |
| AC-5 | **Given** an existing individual with phone +962 7X XXX 1234 **when** a new household is registered with the same phone **then** a masked duplicate candidate is shown/returned, and saving with a justification creates a duplicate candidate record | FR-BEN-5 |
| AC-6 | **Given** an enrolment verified by user U **when** U tries to make the eligibility decision **then** it is rejected | FR-BEN-8 |
| AC-7 | **Given** a household that withdrew consent **when** a distribution list is generated **then** it is excluded, and adding it manually is rejected | FR-BEN-15, FR-DLV-3 |
| AC-8 | **Given** a recipient with a receipt **when** a second receipt (same distribution) is submitted, including two concurrent requests **then** exactly one receipt exists | FR-DLV-6 |
| AC-9 | **Given** a bulk request of 3 receipts where item 2 is invalid **when** it is retried with the same client references **then** items 1 and 3 are stored once, and item 2 reports its error both times | FR-DLV-7 |
| AC-10 | **Given** an individual who attended a training and received a kit in March **when** "unique people reached" is computed for March **then** they count once, while "services delivered" counts 2 | FR-MEL-10 |
| AC-11 | **Given** an approved March period **when** a March receipt is corrected **then** the approved March value does not change until the period is reopened with a reason | FR-MEL-8 |
| AC-12 | **Given** a case with category SEA **when** a `system_admin` lists cases or calls the API **then** the case is absent and counted only in statistics. The restricted focal point sees it, and the view is logged | FR-CFM-2/3, FR-CORE-11 |
| AC-13 | **Given** a high-priority case received on the last working day before the weekend **when** SLA due dates are computed **then** weekend days of that country are skipped | FR-CFM-8 |
| AC-14 | **Given** a user with reveal permission **when** they reveal 21 phone numbers within an hour **then** the 21st requires a reason, and all 21 reveals are in the access log | FR-BEN-14 |
| AC-15 | **Given** the deterministic demo seed **when** the executive dashboard KPI "unique individuals reached" is computed for the whole organisation **then** it equals the value asserted in the KPI test fixture | FR-RPT-9, NFR-MNT-4 |

---

## 4. REST API requirements

### 4.1 General API behaviour

| ID | Requirement | Traces |
|---|---|---|
| FR-API-1 | All API endpoints must be under `/api/v1`, accept and return `application/json` (except file downloads), and be served by the same application and database as the web app | BR-X-I1, ADR-0002 |
| FR-API-2 | Requests must authenticate with a Sanctum personal access token (`Authorization: Bearer`). A missing, invalid, expired or revoked token, or a deactivated user, returns `401` | BR-X-I3, FR-CORE-5 |
| FR-API-3 | Each endpoint must require a specific token ability. Access is allowed only if the token has the ability **and** the user has the permission in scope. Otherwise `403` | BR-X-I2, BR-X-I3 |
| FR-API-4 | Requests for records outside the user's scope must return `404` (not `403`), so their existence is not revealed | BR-X-A4 |
| FR-API-5 | Validation errors must return `422` in Laravel's format `{ "message", "errors": { field: [messages] } }`. Business-rule violations return `409` with `{ "message", "code" }`, where `code` is a stable snake_case identifier | BR-X-Q1 |
| FR-API-6 | Successful creation must return `201` with a `Location` header and the resource. Successful deletion (where allowed) returns `204`. Transitions return `200` with the updated resource | BR-X-I4 |
| FR-API-7 | Collections must be paginated with `page` and `per_page` (default 25, maximum 100), returning `data`, `links` and `meta` | BR-X-I1 |
| FR-API-8 | Collections must support allow-listed `filter[...]`, `sort` (comma-separated, `-` for descending) and `include` parameters. An unknown filter, sort or include returns `400` | BR-X-I1 |
| FR-API-9 | Resources must expose public **ULIDs** as `id` (never internal integer keys), ISO 8601 UTC timestamps, `YYYY-MM-DD` dates, and money as `{ "amount": "<decimal string>", "currency": "<ISO 4217>" }` | BR-X-I4, Q20 |
| FR-API-10 | `Accept-Language: ar` or `en` must select the language of labels and messages. Default `en` | BR-X-L1 |
| FR-API-11 | Rate limits must apply per token (default **60 requests/minute**) and per IP for `POST /api/v1/auth/tokens` (**5/minute**). Exceeding them returns `429` with `Retry-After` | BR-X-I3, NFR-SEC |
| FR-API-12 | `POST /api/v1/auth/tokens` (email, password, device name, abilities) must return a token if the credentials are valid and the account is active. If the account has 2FA on, a current authenticator code or an unused recovery code (`code`) is also required; if its role requires 2FA and it is not set up, the request is refused (`403 two_factor_setup_required`). It can be disabled by configuration. *(Changed 2026-12-24: the first draft refused 2FA accounts outright, which would have kept every required role off the API.)* | BR-X-I3, Q19 |
| FR-API-13 | Every API write must be audited with channel `api` and the token id (FR-CORE-10) | BR-X-U1 |
| FR-API-14 | CORS must be disabled by default, with a configurable origin allow-list | BR-X-I3, NFR-SEC |
| FR-API-15 | The OpenAPI 3.1 specification must be generated from the code (Scramble), published at `/docs/api`, and exported to `docs/api/openapi.json` per release. A Postman collection and `local`/`demo` environments are maintained in `api/postman/` without secrets | BR-X-I4 |
| FR-API-16 | Breaking changes must only be introduced in a new version (`/api/v2`). Deprecated endpoints return `Deprecation` and `Sunset` headers for at least one release | BR-X-I5 |

### 4.2 Release 1 endpoint catalogue

The OpenAPI specification is the authoritative contract. This table fixes scope and abilities.

| Resource | Endpoints | Ability | Phase |
|---|---|---|:-:|
| Auth | `POST /auth/tokens`, `GET /me`, `DELETE /auth/tokens/current` | — / any | 2 |
| Projects | `GET /projects`, `POST /projects`, `GET /projects/{id}`, `PATCH /projects/{id}` | `projects:read` / `projects:write` | 2 |
| Project transitions | `POST /projects/{id}/approve`, `/activate`, `/start-closing`, `/close`, `/cancel` | `projects:write` | 2 |
| Project sub-resources | `GET, POST /projects/{id}/locations`, `DELETE /projects/{id}/locations/{loc}`, `GET /projects/{id}/results-framework` | `projects:read` / `projects:write` | 2 |
| Donors, grants | `GET, POST /donors`, `GET, PATCH /donors/{id}`, `GET, POST /grants`, `GET, PATCH /grants/{id}`, `GET, POST /grants/{id}/allocations` | `projects:read` / `projects:write` | 2 |
| Households | `GET, POST /households`, `GET, PATCH /households/{id}`, `POST /households/{id}/void` | `beneficiaries:read` / `beneficiaries:write` | 2 |
| Members | `GET, POST /households/{id}/members`, `PATCH /households/{id}/members/{m}`, `POST /households/{id}/change-head` | `beneficiaries:read` / `beneficiaries:write` | 2 |
| Consent | `POST /households/{id}/consent-withdrawal` | `beneficiaries:write` | 2 |
| Duplicate check | `POST /beneficiaries/duplicate-check` | `beneficiaries:read` | 2 |
| Reveal | `POST /households/{id}/reveal`, `POST /individuals/{id}/reveal` (field name, optional reason) | `beneficiaries:reveal` | 2 |
| Enrolments | `GET, POST /enrolments`, `POST /enrolments/{id}/verify`, `POST /enrolments/{id}/decide`, `POST /enrolments/bulk-decide` | `beneficiaries:read` / `beneficiaries:write` | 2 |
| Assessments | `GET, POST /households/{id}/vulnerability-assessments` | `beneficiaries:read` / `beneficiaries:write` | 2 |
| Distributions | `GET, POST /distributions`, `GET, PATCH /distributions/{id}`, `POST /distributions/{id}/generate-list`, `/start`, `/close`, `/cancel` | `distributions:read` / `distributions:write` | 3 |
| Recipients & receipts | `GET /distributions/{id}/recipients`, `POST /distributions/{id}/receipts`, `POST /distributions/{id}/receipts/bulk` | `distributions:read` / `distributions:write` | 3 |
| Sessions | `GET, POST /activity-sessions`, `GET /activity-sessions/{id}`, `PUT /activity-sessions/{id}/attendance` | `distributions:read` / `distributions:write` | 3 |
| Indicators | `GET /projects/{id}/indicators`, `GET /project-indicators/{id}/values`, `GET /project-indicators/{id}/targets`, `POST /project-indicators/{id}/manual-values` | `indicators:read` / `indicators:write` | 3 |
| Feedback intake | `POST /feedback-cases`, `GET /feedback-cases/{reference}/status` (own cases only) | `feedback:create` | 3 |
| Reference data | `GET /countries`, `/countries/{id}/admin-levels`, `/admin-areas`, `/sites`, `/sectors`, `/lookups/{type}` | `reference:read` | 4 |
| KPIs | `GET /kpis/reach`, `/kpis/delivery`, `/kpis/indicators`, `/kpis/feedback`, `/kpis/data-quality` | `reports:read` | 4 |

**Not exposed in Release 1:** user, role and settings administration; audit and access logs; restricted case content; data-quality merges; exports.

---

## 5. Non-functional requirements

### 5.1 Security (SEC)

| ID | Requirement |
|---|---|
| NFR-SEC-1 | All traffic must use HTTPS in the demo and production, with HSTS. Session cookies must be `Secure`, `HttpOnly` and `SameSite=Lax` |
| NFR-SEC-2 | Passwords must be hashed with Laravel's default algorithm (bcrypt/argon2id), be at least **12 characters**, and not match the user's email or name |
| NFR-SEC-3 | Web sessions must expire after **30 minutes** of inactivity (configurable). Sign-in regenerates the session id |
| NFR-SEC-4 | All state-changing web requests must be CSRF-protected. API routes are stateless and do not use cookies |
| NFR-SEC-5 | Authorisation must be enforced server-side on every route and every query. Each module must include automated tests proving out-of-scope data is not returned on **web and API** |
| NFR-SEC-6 | Mass assignment must be prevented (validated input only). Raw SQL must use bindings |
| NFR-SEC-7 | Secrets (`APP_KEY`, `AID_DATA_KEY`, `AID_BLIND_INDEX_KEY`, DB credentials) must not be stored in the repository or the database. Each environment has its own keys |
| NFR-SEC-8 | Responses must set security headers (CSP, `X-Content-Type-Options`, `Referrer-Policy`, frame-ancestors `none`) |
| NFR-SEC-9 | CI must run `composer audit` and `npm audit`. High or critical vulnerabilities fail the build |
| NFR-SEC-10 | The design should follow OWASP ASVS Level 2 for authentication, session management, access control and data protection. Deviations are documented in doc 12 |

### 5.2 Privacy and data protection (PRV)

| ID | Requirement |
|---|---|
| NFR-PRV-1 | Every column holding personal data must carry a classification (internal / personal / sensitive / restricted) in the database design. Behaviour follows architecture §9 |
| NFR-PRV-2 | Sensitive and restricted fields must be encrypted with `AID_DATA_KEY`. Blind indexes must use HMAC-SHA256 with per-field keys derived by HKDF from `AID_BLIND_INDEX_KEY` (ADR-0006) |
| NFR-PRV-3 | Personal data must not appear in application logs, exception reports, queue payloads, URLs or audit diffs |
| NFR-PRV-4 | All data in the repository, seeders, fixtures, screenshots and the demo must be synthetic |
| NFR-PRV-5 | Retention periods must be configurable per data type (default: beneficiary personal data 5 years after the last project closure, audit logs 7 years) |

### 5.3 Performance (PRF)

Measured on the demo server with the **10× scale test dataset** (§8.2), server-side time, 95th percentile:

| ID | Requirement |
|---|---|
| NFR-PRF-1 | List pages and API collection requests: **≤ 1 s** |
| NFR-PRF-2 | Single record pages and API resource requests: **≤ 500 ms** |
| NFR-PRF-3 | Dashboards with filters: **≤ 3 s** for the first load, **≤ 1.5 s** for filter changes |
| NFR-PRF-4 | Household registration including the duplicate check: **≤ 2 s** |
| NFR-PRF-5 | A bulk receipt request of 500 items: **≤ 10 s** |
| NFR-PRF-6 | Exports above 5,000 rows must run asynchronously. An export of 50,000 rows must complete within 5 minutes |
| NFR-PRF-7 | No N+1 query patterns on list endpoints (verified with lazy-loading prevention enabled in non-production environments) |

### 5.4 Availability, backup and operations (AVL, OPS)

| ID | Requirement |
|---|---|
| NFR-AVL-1 | Demo target availability: 99% monthly (single server, best effort) |
| NFR-AVL-2 | Daily database backup, retained 14 days, stored separately from the encryption keys. RPO 24 h, RTO 4 h (demo) |
| NFR-OPS-1 | The demo must be reset nightly from the deterministic seed (§8) |
| NFR-OPS-2 | Deployment must be automated from the `main` branch after CI passes |
| NFR-OPS-3 | Scheduled jobs (DQ batch, indicator recalculation, SLA checks, demo reset) and queue workers must be monitored, and failures logged |

### 5.5 Usability and accessibility (USE, ACC)

| ID | Requirement |
|---|---|
| NFR-USE-1 | Core field tasks (register a household, record a receipt, record attendance) must be usable on screens from **768 px** wide (tablet), and readable down to **360 px** |
| NFR-USE-2 | Forms must show validation errors next to fields, in the user's language, without losing entered data |
| NFR-USE-3 | Destructive or irreversible actions (void, close, approve, merge) must require confirmation and explain consequences |
| NFR-ACC-1 | Core flows should meet **WCAG 2.1 AA**: labelled inputs, keyboard operation, visible focus, contrast ≥ 4.5:1, and charts with a tabular alternative |

### 5.6 Localisation (L10N)

| ID | Requirement |
|---|---|
| NFR-L10N-1 | 100% of UI strings must exist in `ar` and `en`. CI fails on missing keys |
| NFR-L10N-2 | Layouts must use logical CSS properties only, and must render correctly in RTL and LTR |
| NFR-L10N-3 | Dates and numbers must be formatted per locale, with Western digits by default (Q9) |
| NFR-L10N-4 | PDF and XLSX exports must render Arabic text correctly (shaping, direction) |

### 5.7 Maintainability (MNT)

| ID | Requirement |
|---|---|
| NFR-MNT-1 | Module boundaries must be enforced by Pest architecture tests (ADR-0001, ADR-0008) |
| NFR-MNT-2 | Code must pass Laravel Pint, Larastan at **level 6 or higher**, ESLint and Prettier in CI |
| NFR-MNT-3 | Automated test coverage must be **≥ 80%** for Actions, Policies, Query classes, indicator sources and KPI queries |
| NFR-MNT-4 | Every KPI and every indicator data source must have a test that asserts exact values on a known fixture |
| NFR-MNT-5 | Commits must follow Conventional Commits. Every change goes through CI |

### 5.8 Compatibility (CMP)

| ID | Requirement |
|---|---|
| NFR-CMP-1 | The web application must support the two latest major versions of Chrome, Edge, Firefox and Safari |
| NFR-CMP-2 | The API must be usable from any HTTP client. Postman is the reference client for manual testing |

---

## 6. Data requirements

### 6.1 Validation rules (summary)

The database design (doc 05) defines every column. These rules are fixed at requirement level:

| Data | Rule |
|---|---|
| Names | 2–100 characters, Arabic or Latin letters, spaces, hyphen, apostrophe |
| Date of birth | Not in the future. Age ≤ 110 at registration |
| Estimated age | Integer 0–110 |
| Phone | Normalised to E.164 using the country's calling code. Length validated per country |
| ID document number | Normalised (spaces and dashes removed, upper-case) before blind-indexing |
| Money | Decimal(15,2), non-negative. Currency ISO 4217 |
| Coordinates | Valid WGS84 and within the country's bounding box |
| P-codes | Unique per dataset, matching the dataset's pattern |
| Dates of events | Within the related project's period (distributions, sessions, visits) |
| Files | Allowed types and size per FR-CORE-16, checked by content type, not only extension |

### 6.2 Identifiers

| Entity | Human-readable reference | Public id |
|---|---|---|
| Project | `GRI-<CO>-<YYYY>-<NNN>` | ULID |
| Household | `HH-<CO>-<NNNNNN>` | ULID |
| Feedback case | `CFM-<CO>-<YYYY>-<NNNNN>` | ULID |
| Others | — | ULID |

### 6.3 Data retention
See NFR-PRV-5. Anonymisation is a Release 3 job (FR-BEN-18).

---

## 7. External interfaces

| Interface | Description |
|---|---|
| User interface | Inertia + Vue 3 web application, Arabic/English, RTL/LTR (§3, NFR-USE, NFR-L10N) |
| REST API | `/api/v1` (§4). OpenAPI at `/docs/api` |
| Email | SMTP for password reset (R1) and notifications (R3) |
| Map tiles | OpenStreetMap tile servers, used within their usage policy with attribution. A self-hosted or commercial tile provider for heavier use is decided in Phase 4 |
| Reference data files | CSV/GeoJSON administrative boundaries from public datasets, with licence attribution |
| KoboToolbox | Release 4 |

---

## 8. Demo dataset requirements

### 8.1 Standard demo dataset
Generated by seeders that call the modules' Actions (Vision A8), with a **fixed random seed** so every reset produces identical data (required by NFR-MNT-4 and AC-15).

| Item | Quantity / shape |
|---|---|
| Countries | 3 real countries (Q14), each with real admin areas. At least one with a different admin depth |
| Offices | 1 HQ, 3 country offices, 8 field offices |
| Users | ~25 demo accounts covering every role in §2.2, with documented credentials stored in the seeder config (demo only) |
| Donors / grants | 8 fictional donors, 14 grants in several currencies |
| Projects | 12: 2 pipeline, 7 active, 1 closing, 2 closed, across ≥ 5 sectors |
| Households / individuals | ~2,000 households, ~8,500 individuals, realistic sex/age/disability distributions |
| Indicators | ~35 project indicators using all R1 data sources, plus manual ones |
| Time span | 18 months of activity, with approved and open periods |
| Distributions / sessions | ~60 distributions (all modalities), ~150 activity sessions |
| Feedback cases | ~400 across channels and categories, ~5% restricted, with open, breached and closed cases |
| Data-quality issues | ~3% of records with injected issues, including ~80 duplicate pairs |

### 8.2 Scale test dataset
The same generator with a ×10 multiplier (~20,000 households, ~85,000 individuals), used to verify NFR-PRF requirements. Not used for the public demo.

---

## 9. Traceability

The full matrix from business requirements to functional requirements is in [Appendix A](#appendix-a--traceability-matrix-br--fr). It is generated from the **Traces** columns of §3 and §4 and checked automatically: every Release 1 business requirement must be covered by at least one FR.

## 10. Open issues

| # | Issue | Impact |
|---|---|---|
| Q14 | The three demo countries are not yet chosen | Seed data only. The requirements are country-agnostic |
| — | Exact KPI formulas (including the DQ score) are defined in doc 09 | FR-DQM-7, FR-RPT-1 |
| — | The permission catalogue and role × permission matrix are defined in doc 07 | §2.2, FR-API-3 |

## 11. Review and approval

| Version | Date | Reviewer | Decision |
|---|---|---|---|
| 0.1 | 2026-12-24 | Product owner | Reviewed |
| 1.0 | 2026-12-24 | Product owner | ✅ **Approved** |

Approval of this SRS unblocks: doc 07 (roles), doc 08 (workflows), doc 09 (KPIs), and then doc 05/06 (database design and ERD).

---

## Appendix A — Traceability matrix (BR → FR)

*Generated from the **Traces** columns of §3 and §4 on 2026-12-24. Check result: **104 of 104 Release 1 business requirements are covered**. All 152 functional requirements trace to at least one business requirement.*

| BR | Pri. | Rel. | Functional requirements |
|---|:-:|:-:|---|
| BR-X-A1 | M | R1 | FR-CORE-6, FR-CORE-7 |
| BR-X-A2 | M | R1 | FR-CORE-7 |
| BR-X-A3 | S | R1 | FR-CORE-6 |
| BR-X-A4 | M | R1 | FR-API-4, FR-CORE-8 |
| BR-X-A5 | M | R1 | FR-CORE-1, FR-CORE-5 |
| BR-X-P1 | M | R1 | FR-BEN-4 |
| BR-X-P2 | M | R1 | FR-BEN-5, FR-BEN-13, FR-BEN-19, FR-CFM-1 |
| BR-X-P3 | M | R1 | FR-BEN-13, FR-BEN-14 |
| BR-X-P4 | M | R1 | FR-RPT-6 |
| BR-X-P5 | S | R1 (withdrawal) · R3 (anonymisation) | FR-BEN-15, FR-BEN-18 |
| BR-X-P6 | M | R1 | FR-X-5 |
| BR-X-U1 | M | R1 | FR-API-13, FR-CORE-10, FR-CORE-12 |
| BR-X-U2 | M | R1 | FR-CORE-11, FR-CORE-12, FR-RPT-7 |
| BR-X-U3 | M | R1 | FR-BEN-16 |
| BR-X-U4 | M | R1 | FR-MEL-8, FR-RPT-8 |
| BR-X-Q1 | M | R1 | FR-API-5, FR-X-1, FR-X-5 |
| BR-X-Q2 | M | R1 | FR-BEN-5 |
| BR-X-Q3 | M | R1 | FR-BEN-3, FR-X-2 |
| BR-X-L1 | M | R1 | FR-API-10, FR-CORE-14 |
| BR-X-L2 | M | R1 | FR-X-4 |
| BR-X-L3 | M | R1 | FR-DLV-12, FR-RPT-6 |
| BR-X-L4 | S | R1 | FR-X-3 |
| BR-X-I1 | M | R1 | FR-API-1, FR-API-7, FR-API-8, FR-DLV-13, FR-GEO-7, FR-PRG-14 |
| BR-X-I2 | M | R1 | FR-API-3, FR-BEN-17, FR-CFM-10, FR-X-1 |
| BR-X-I3 | M | R1 | FR-API-2, FR-API-3, FR-API-11, FR-API-12, FR-API-14, FR-CORE-9 |
| BR-X-I4 | M | R1 | FR-API-6, FR-API-9, FR-API-15 |
| BR-X-I5 | S | R1 | FR-API-16 |
| BR-X-I6 | S | R4 | FR-API-17 |
| BR-CORE-1 | M | R1 | FR-CORE-4 |
| BR-CORE-2 | M | R1 | FR-CORE-6 |
| BR-CORE-3 | M | R1 | FR-CORE-1, FR-CORE-2, FR-CORE-3 |
| BR-CORE-4 | M | R1 | FR-CORE-9 |
| BR-CORE-5 | S | R1 | FR-CORE-13 |
| BR-CORE-6 | S | R1 | FR-CORE-15 |
| BR-CORE-7 | M | R1 | FR-CORE-16 |
| BR-CORE-8 | M | R3 | FR-CORE-17 |
| BR-ORG-1 | M | R1 | FR-ORG-1, FR-ORG-2 |
| BR-ORG-2 | M | R1 | FR-ORG-3, FR-ORG-4 |
| BR-ORG-3 | M | R1 | FR-ORG-5, FR-ORG-6, FR-ORG-7 |
| BR-ORG-4 | S | R1 | FR-ORG-8 |
| BR-ORG-5 | W | — | — (Won't) |
| BR-GEO-1 | M | R1 | FR-GEO-1, FR-GEO-2 |
| BR-GEO-2 | M | R1 | FR-GEO-1, FR-GEO-6 |
| BR-GEO-3 | M | R1 | FR-GEO-2 |
| BR-GEO-4 | S | R1 | FR-GEO-3 |
| BR-GEO-5 | M | R1 | FR-GEO-4 |
| BR-GEO-6 | M | R1 | FR-GEO-5 |
| BR-PRG-1 | M | R1 | FR-PRG-1, FR-PRG-2, FR-PRG-8 |
| BR-PRG-2 | M | R1 | FR-PRG-3 |
| BR-PRG-3 | M | R1 | FR-PRG-4, FR-PRG-5, FR-PRG-6, FR-PRG-13 |
| BR-PRG-4 | M | R1 | FR-PRG-7 |
| BR-PRG-5 | M | R1 | FR-PRG-9 |
| BR-PRG-6 | S | R1 | FR-PRG-10 |
| BR-PRG-7 | M | R1 | FR-PRG-11 |
| BR-PRG-8 | M | R1 | FR-PRG-12, FR-PRG-14 |
| BR-PRG-9 | S | R2 | FR-PRG-15 |
| BR-BEN-1 | M | R1 | FR-BEN-1, FR-BEN-13 |
| BR-BEN-2 | M | R1 | FR-BEN-1, FR-BEN-2 |
| BR-BEN-3 | M | R1 | FR-BEN-4 |
| BR-BEN-4 | M | R1 | FR-BEN-5 |
| BR-BEN-5 | M | R1 | FR-BEN-6, FR-BEN-7 |
| BR-BEN-6 | M | R1 | FR-BEN-8, FR-BEN-9 |
| BR-BEN-7 | M | R1 | FR-BEN-10 |
| BR-BEN-8 | M | R1 | FR-BEN-11 |
| BR-BEN-9 | M | R1 | FR-BEN-12 |
| BR-BEN-10 | S | R1 | FR-BEN-17 |
| BR-BEN-11 | M | R1 | FR-BEN-10 |
| BR-DLV-1 | M | R1 | FR-DLV-1 |
| BR-DLV-2 | M | R1 | FR-DLV-2 |
| BR-DLV-3 | M | R1 | FR-DLV-3, FR-DLV-4 |
| BR-DLV-4 | M | R1 | FR-DLV-5, FR-DLV-12 |
| BR-DLV-5 | M | R1 | FR-DLV-6 |
| BR-DLV-6 | M | R1 | FR-DLV-11 |
| BR-DLV-7 | M | R1 | FR-DLV-8 |
| BR-DLV-8 | M | R1 | FR-DLV-9 |
| BR-DLV-9 | S | R1 | FR-DLV-7, FR-DLV-13 |
| BR-DLV-10 | M | R1 | FR-DLV-10 |
| BR-DLV-11 | C | R3 | FR-SCM-1 |
| BR-MEL-1 | M | R1 | FR-MEL-1, FR-MEL-2 |
| BR-MEL-2 | M | R1 | FR-MEL-3, FR-MEL-4 |
| BR-MEL-3 | M | R1 | FR-MEL-6, FR-MEL-11, FR-MEL-13 |
| BR-MEL-4 | M | R1 | FR-MEL-9 |
| BR-MEL-5 | M | R1 | FR-MEL-10 |
| BR-MEL-6 | M | R1 | FR-MEL-7, FR-MEL-8 |
| BR-MEL-7 | M | R1 | FR-MEL-8, FR-MEL-12 |
| BR-MEL-8 | M | R1 | FR-MEL-5, FR-RPT-5 |
| BR-MEL-9 | M | R1 | FR-MEL-14 |
| BR-MEL-10 | S | R2 | FR-MEL-16 |
| BR-MEL-11 | S | R2 | FR-MEL-16 |
| BR-MEL-12 | S | R1 | FR-MEL-15 |
| BR-CFM-1 | M | R1 | FR-CFM-1 |
| BR-CFM-2 | M | R1 | FR-CFM-1 |
| BR-CFM-3 | M | R1 | FR-CFM-2, FR-CFM-3 |
| BR-CFM-4 | M | R1 | FR-CFM-4 |
| BR-CFM-5 | M | R1 | FR-CFM-5, FR-CFM-6, FR-CFM-7 |
| BR-CFM-6 | M | R1 | FR-CFM-8 |
| BR-CFM-7 | M | R1 | FR-CFM-9 |
| BR-CFM-8 | S | R1 | FR-CFM-10 |
| BR-DQM-1 | M | R1 | FR-DQM-1, FR-DQM-2 |
| BR-DQM-2 | M | R1 | FR-DQM-3, FR-DQM-4 |
| BR-DQM-3 | M | R1 | FR-DQM-5 |
| BR-DQM-4 | M | R1 | FR-DQM-6 |
| BR-DQM-5 | S | R1 | FR-DQM-7 |
| BR-DQM-6 | M | R2 | FR-DCS-3 |
| BR-RPT-1 | M | R1 | FR-RPT-1 |
| BR-RPT-2 | M | R1 | FR-RPT-2 |
| BR-RPT-3 | M | R1 | FR-RPT-3 |
| BR-RPT-4 | M | R1 | FR-RPT-4 |
| BR-RPT-5 | M | R1 | FR-MEL-13, FR-RPT-6 |
| BR-RPT-6 | M | R1 | FR-RPT-5, FR-RPT-9 |
| BR-RPT-7 | M | R1 | FR-RPT-8, FR-RPT-9 |
| BR-RPT-8 | C | R1 | FR-RPT-10 |
| BR-RPT-9 | S | R2 | FR-RPT-11 |
| BR-RPT-10 | C | R4 | FR-RPT-12 |
| BR-DCS-1 | M | R2 | FR-DCS-1 |
| BR-DCS-2 | M | R2 | FR-DCS-2 |
| BR-DCS-3 | M | R2 | FR-DCS-3 |
| BR-FIN-1 | M | R2 | FR-FIN-1 |
| BR-FIN-2 | S | R2 | FR-FIN-2 |
| BR-FIN-3 | M | R2 | FR-FIN-1 |
| BR-SCM-1 | M | R3 | FR-SCM-1 |
| BR-SCM-2 | M | R3 | FR-SCM-1 |
