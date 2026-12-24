# Module Catalogue

| | |
|---|---|
| **Document status** | Draft v0.2: module organisation **approved 2026-12-24**. Module details in review |
| **Last updated** | 2026-12-24 |
| **Changes in v0.2** | GEO multi-country model. MEL indicator engine with pluggable data sources. Field-level access to sensitive data (BEN, CFM). RPT real-data rule. HR scope confirmed |
| **Related** | [Vision & Scope](../docs/01-project-vision-and-scope.md) · [Architecture](../docs/04-system-architecture.md) · [Roadmap](../docs/10-development-roadmap.md) |

---

## 1. From 18 ideas to 13 modules

The initial brief listed 18 module ideas. Several overlap, and some are not business domains but **cross-cutting services** that every module uses. They are reorganised as follows:

| # | Original idea | Becomes | Reasoning |
|---|---|---|---|
| 1 | Organization Management | **ORG** Organisation | Merged with #3 |
| 2 | User Management & Access Control | **CORE** (Identity & Access) | Platform service used by all modules |
| 3 | Office & Department Management | **ORG** Organisation | Same domain as #1 |
| 4 | Project & Grant Management | **PRG** Programmes & Grants | Grants move here from #12 (a grant *is* the donor agreement that funds projects) |
| 5 | Beneficiary & Household Management | **BEN** Beneficiaries | Unchanged |
| 6 | Activities & Distribution Management | **DLV** Assistance Delivery | Activities are *defined* in the logframe (PRG) and *implemented* here |
| 7 | MEAL Management | **MEL** MEAL | Accountability (complaints) split out to CFM because of its separate access rules |
| 8 | Data Collection & Surveys | **DCS** Data Collection | A tool used by MEAL and registration. Separate module, later release |
| 9 | Data Management & Data Quality | **DQM** Data Quality | Cross-domain rule engine |
| 10 | Data Analysis & BI | **RPT** Reporting & Analytics | Merged with the reporting part of #12 |
| 11 | Feedback & Complaints | **CFM** Feedback & Complaints | Kept separate: sensitivity model, SLAs, confidentiality |
| 12 | Donor Management & Reporting | split: donors/grants → **PRG**. Reports → **RPT** | Avoids two places owning "donor" |
| 13 | Finance & Project Budgets | **FIN** Project Finance | Budgets and expenses only. No accounting |
| 14 | Procurement & Inventory | **SCM** Supply Chain | Lite scope, linked to distributions |
| 15 | Human Resources | **ORG** staff directory + assignments | Full HRIS is out of scope (decision Q4) |
| 16 | Documents & Workflow | **CORE** (Attachments, Approvals) | Every module attaches files and some need approvals. These are services, not domains |
| 17 | Notifications & Audit Logs | **CORE** (Notifications, Audit) | Platform services |
| 18 | System Administration | **CORE** (Settings & Localisation) + **GEO** reference data | Reference data (locations, sectors) deserves its own module |

### Resulting structure

```
Reporting layer   RPT Reporting & Analytics
Domain layer      PRG · BEN · DLV · MEL · CFM · DQM · DCS · FIN · SCM
Foundation layer  ORG Organisation · GEO Geography & Reference Data
Platform layer    CORE (Identity & Access · Audit · Notifications · Settings & Localisation · Attachments · Approvals)
```

### Release mapping

| Module | R1 (MVP) | R2 | R3 | R4 |
|---|:-:|:-:|:-:|:-:|
| CORE: IAM, Audit, Settings, Localisation, Attachments | ● | | | |
| CORE: Notifications | in-app | | email | |
| CORE: Approvals | | | ● | |
| ORG, GEO | ● | | | |
| PRG | ● | report schedule | | |
| BEN | ● | | | |
| DLV | ● | | stock link | |
| MEL | indicators, monitoring | evaluation, learning | | |
| CFM | ● | | | |
| DQM | core rules, duplicates | import validation | | recommendations |
| RPT | dashboards, exports | donor report pack | | scheduled reports |
| DCS | | ● | | Kobo |
| FIN | | ● | | |
| SCM | | | ● | |

---

## 2. Module definitions

Each module lists: **Purpose · Main users · Main features · Business rules · Dependencies · Main entities**. Business rules are numbered (e.g. `BEN-R3`) so requirements and tests can reference them.

---

### CORE — Core Platform

**Purpose.** Shared services every module relies on: who the user is, what they may do, what happened, and how the system is configured.

**Main users.** System Administrator (configuration), all users (indirectly).

**Main features.**
- *Identity & Access:* login, password reset, optional 2FA, user accounts, roles, permissions, scoped role assignments (global / office / project), account deactivation.
- *Audit:* field-level change history for business records; access log for sensitive records; login history.
- *Settings & Localisation:* system settings, Arabic/English UI, per-user locale, date/number formats.
- *Attachments:* files attached to any record, with categories, access inherited from the parent record, and versioning from R3.
- *Notifications:* in-app notifications (R1), email (R3), triggered by domain events.
- *Approvals (R3):* configurable approval chains (steps by role, optional amount thresholds).

**Business rules.**
- `CORE-R1` Users are **deactivated, never deleted**, so audit history keeps referring to a real account.
- `CORE-R2` Every system user is linked to exactly one staff record (ORG).
- `CORE-R3` Role assignments may have `valid_from` / `valid_to`. Expired assignments grant nothing.
- `CORE-R4` Audit and access logs are append-only. No UI or role can edit or delete them.
- `CORE-R5` Attachments are never publicly accessible. Download requires permission on the parent record.
- `CORE-R6` Approvals: a requester cannot approve their own request (separation of duties).
- `CORE-R7` The *restricted complaints* permission is **not** included in the System Administrator role by default.
- `CORE-R8` Users cannot create, change or end their own role assignments (SOD-5, doc 07).
- `CORE-R9` Granting `system_admin` or `cfm_focal_point_restricted` notifies the country director of the scope (or HQ) and is highlighted in the audit log (SOD-6, doc 07).

**Dependencies.** None (lowest layer). It references ORG staff records via the user link.

**Main entities.** `users`, `roles`, `permissions`, `role_assignments`, `audits`, `data_access_logs`, `login_logs`, `settings`, `attachments`, `notifications`, `approval_flows`, `approval_steps`, `approval_requests`.

---

### ORG — Organisation

**Purpose.** Model GRI's structure (offices, departments, teams) and its staff, so that scope-based access and responsibility have something to attach to.

**Main users.** System Administrator, HR/Admin focal point, Country Director (read).

**Main features.** Office hierarchy (HQ → Country Office → Field/Base Office), departments catalogue and activation per office, teams, positions/job titles, staff directory, staff assignments to office and department, implementing partners register.

**Business rules.**
- `ORG-R1` The office hierarchy is a tree with exactly one HQ. A field office belongs to exactly one country office.
- `ORG-R2` An office cannot be deleted if it has projects, staff or users. It can be closed (with a closure date) instead.
- `ORG-R3` A staff member has one primary office at a time. Assignment history is retained (staff rotate often).
- `ORG-R4` Office-scope access includes child offices (a Country Director scoped to CO-A sees FO-A1 and FO-A2).

**Dependencies.** CORE, GEO (office location and country).

**Main entities.** `offices`, `departments`, `office_departments`, `teams`, `positions`, `staff`, `staff_assignments`, `partners`.

---

### GEO — Geography & Reference Data

**Purpose.** One authoritative list of places and classifications, so that data from every project can be aggregated and mapped consistently.

**Geography policy (decision Q1).** Countries and administrative areas are **real** (public reference data with P-codes). Everything operational is **fictional**. The model is **country-agnostic**: no country, level count or level name is hard-coded.

**Main users.** IM / Data Officer, System Administrator.

**Main features.**
- Countries (ISO 3166 codes) with **their own admin-level configuration**: number of levels and translatable level names (e.g. Admin 1 = *Governorate / محافظة*, Admin 2 = *District / قضاء*).
- Administrative areas as a tree per country, with P-codes, translatable names, optional centroid and simplified boundary (GeoJSON) for maps.
- **Reference dataset import** per country (CSV/GeoJSON) with a recorded source, version/date and licence attribution. Re-imports are compared with the previous version (new / renamed / retired areas).
- Sites (camps, distribution points, facilities): fictional, with coordinates validated against their admin area.
- Sectors and sub-sectors. Translatable lookup lists (ID document types, disability types, complaint categories …).

**Business rules.**
- `GEO-R1` P-codes are unique and immutable. Changes create a new area and retire the old one (with a successor link), so historical records keep their original location.
- `GEO-R2` An admin area's parent must be exactly one level up, in the same country.
- `GEO-R3` Reference values in use are deactivated, never deleted.
- `GEO-R4` Every site is linked to the lowest admin level configured for its country. Its coordinates should fall inside that area's boundary (warning if no boundary is loaded).
- `GEO-R5` Countries can have different depths (e.g. 2 levels in one country, 3 in another). Reports aggregate at a **chosen level per country**, never by assuming a global depth.
- `GEO-R6` Every imported reference dataset keeps its source and licence, shown on map and export footers where required.

**Dependencies.** CORE.

**Main entities.** `countries`, `country_admin_levels`, `admin_areas`, `geo_datasets` (import provenance), `sites`, `sectors`, `lookup_types`, `lookup_values`.

---

### PRG — Programmes & Grants

**Purpose.** Manage what GRI plans to do, with whose money, and how success is defined.

**Main users.** Project Manager, Programme Coordinator, Grants Officer, Country Director, MEAL Manager (logframe), Finance Officer (read).

**Main features.** Donor profiles, grants (amount, currency, period, donor requirements), grant-to-project allocations, projects (code, sector(s), lead office, locations, dates, status, team), results framework (Goal → Outcomes → Outputs → Activities), workplan milestones, reporting obligations generated from the grant schedule (R2), project documents (via CORE attachments), implementing partners per project.

**Business rules.**
- `PRG-R1` Project codes are unique and follow a pattern (e.g. `GRI-<CO>-<YYYY>-<NNN>`), generated by the system.
- `PRG-R2` Project lifecycle: `pipeline → approved → active → closing → closed` (or `cancelled`). Only **active** projects accept new enrolments and distributions.
- `PRG-R3` The sum of a grant's allocations to projects cannot exceed the grant amount.
- `PRG-R4` Project dates must fall within the period of at least one funding grant (warning, not block, for bridge funding).
- `PRG-R5` A project is led by one country office (assumption A1). Its locations must be within that country.
- `PRG-R6` Indicators can attach only to Outcome or Output nodes. Activities are linked to Outputs.
- `PRG-R7` A closed project becomes read-only, except for MEAL final values and attachments.

**Dependencies.** CORE, ORG, GEO.

**Main entities.** `donors`, `grants`, `grant_allocations`, `projects`, `project_sectors`, `project_locations`, `project_partners`, `project_team`, `result_nodes` (logframe tree), `activities`, `milestones`, `reporting_obligations`.

---

### BEN — Beneficiaries & Households

**Purpose.** Maintain **one** registry of the people and households GRI serves, and their participation in projects.

**Main users.** Field Officer / Enumerator (register), IM / Data Officer (verify, deduplicate), Project Manager (enrol, approve eligibility), MEAL Officer (read).

**Main features.** Household registration with members, head of household, location and contact; individual details (sex, date of birth or estimated age, disability using the Washington Group short set, displacement status); consent capture; vulnerability assessment and score; enrolment of households/individuals into projects with eligibility decision; status lifecycle; assistance history (from DLV); potential duplicate flagging at entry; household moves and member changes with history; search with masked PII.

**Business rules.**
- `BEN-R1` A person exists **once** in the registry. Participation in projects is recorded as an **enrolment**, never as a new person.
- `BEN-R2` A household has exactly one active head of household. An individual belongs to at most one household at a time, with membership history.
- `BEN-R3` Household size is **derived** from active members, never typed.
- `BEN-R4` Date of birth can be exact or estimated (`dob_is_estimated`). Age is always computed, and age groups are derived for disaggregation.
- `BEN-R5` Registration requires recorded consent (date, staff member, purposes). No consent means personal data is not stored.
- `BEN-R6` On save, potential duplicates are checked (phone/ID blind index, normalised name + DOB + location similarity) and **flagged, not blocked or auto-merged**.
- `BEN-R7` Status: `registered → verified → enrolled (per project) → exited`. Enrolment is a **two-step decision** (Q23): a Field/Data Officer verifies the household against the project's criteria, then the Project Manager decides eligible / ineligible with a reason. The same person cannot do both steps for the same enrolment. Bulk decisions are allowed.
- `BEN-R8` A household can be enrolled only in an **active** project operating in the household's location.
- `BEN-R9` Records are not hard-deleted. Erroneous records are marked `void` with a reason, and merges keep a link to the merged record.
- `BEN-R10` Personal fields are classified (see [architecture §9](../docs/04-system-architecture.md#9-data-protection)). Phone and ID document numbers are encrypted, with HMAC blind indexes for exact matching. They are **masked by default**, revealed only to users with the reveal permission **in scope**, and every reveal is written to the access log.
- `BEN-R12` Vulnerability criteria come from an **organisation-wide library** (Q22). Each project selects criteria, sets weights and an eligibility threshold. The score is computed and stored with the criteria version used, so later changes to weights do not alter past scores.
- `BEN-R13` **Consent withdrawal** (Q24) immediately blocks new enrolments, distributions and contact. Existing records remain for audit and accountability, restricted to Data Officers. Personal fields are anonymised after the retention period (R3 job).
- `BEN-R11` Personal fields are excluded from lists, search results, exports and audit diffs unless the user's permission explicitly allows them. Audit entries record *that* a sensitive field changed, not its plaintext value.

**Dependencies.** CORE, ORG, GEO, PRG (enrolment). MEL indicator data-source contract (provides the Enrolments / Assessments source).

**Main entities.** `households`, `individuals`, `household_members`, `consents`, `vulnerability_assessments`, `enrolments`, `household_location_history`.

---

### DLV — Assistance Delivery

**Purpose.** Plan and record what was actually delivered, to whom, where and when.

**Main users.** Project Manager (plan), Field Officer / Distribution team (record), Logistics (stock, R3), MEAL Officer (verify).

**Main features.** Activity implementation records (trainings, sessions, campaigns) with attendance; distribution planning (project, activity, site, date, modality: in-kind / cash / voucher / service); entitlement rules (fixed, or by household-size bands); distribution lists generated from eligible enrolments; receipt recording (received / absent / proxy / refused) with recorder and timestamp; distribution closure; planned vs actual; beneficiary assistance history.

**Business rules.**
- `DLV-R1` Only households/individuals **enrolled and eligible** in the distribution's project can be on its list.
- `DLV-R2` A beneficiary can receive a given distribution round **once**. Duplicates are blocked.
- `DLV-R3` Entitlement is calculated by the rule at list-generation time and stored. Later rule changes do not alter past entitlements.
- `DLV-R4` Receipt by proxy requires the proxy's name and relationship.
- `DLV-R5` A **closed** distribution is locked. Corrections require a reason and are audited.
- `DLV-R6` Distribution date must be within the project's active period.
- `DLV-R7` When SCM is enabled, confirmed in-kind receipts generate stock-out movements from the distribution's warehouse.

**Dependencies.** CORE, GEO (sites), PRG (activities), BEN (enrolments). Optionally SCM (stock). MEL indicator data-source contract (provides the Distribution receipts and Activity attendance sources).

**Main entities.** `distributions`, `distribution_items`, `entitlement_rules`, `distribution_beneficiaries` (list + receipt), `activity_sessions`, `session_attendance`.

---

### MEL — MEAL

**Purpose.** Measure progress against targets, run monitoring and evaluation, and capture learning.

**Main users.** MEAL Manager / Officer, Project Manager, Country Director, Grants Officer (read).

#### Indicator engine: multiple data sources

Indicators are **not** tied to distributions. Each module that produces measurable records registers one or more **indicator data sources**. MEAL composes indicators from them without querying other modules' tables directly (ADR-0010).

| Data source (provided by) | Release | Example indicators |
|---|---|---|
| Distributions / receipts (DLV) | R1 | # households receiving food assistance; total cash transferred (USD) |
| Activity sessions & attendance (DLV) | R1 | # people trained on hygiene promotion; % participants attending ≥ 3 of 4 sessions |
| Registration & vulnerability assessments (BEN) | R1 | # persons with disabilities enrolled; % female-headed households among enrolled |
| Monitoring visits & findings (MEL) | R1 | # monitoring visits conducted; % of visit actions closed on time |
| Feedback cases (CFM) | R1 | % of complaints resolved within SLA; # feedback cases received by channel |
| Surveys & assessment forms (DCS) | R2 | % households with acceptable Food Consumption Score (PDM); % satisfied with assistance; baseline/endline values |
| Evaluations (MEL) | R2 | Endline values entered from evaluation reports, linked to the report |
| Manual entry | R1 | Anything the system cannot observe, with a mandatory means of verification |

**How an indicator is defined:**
- **Measure type:** `count_unique` (distinct individuals or households), `count_records` (services, sessions, visits), `sum` (e.g. cash amount), `average`, or `ratio` (numerator ÷ denominator, shown as a percentage). Each part of a ratio can come from a **different** source, e.g. numerator from survey responses and denominator from enrolments.
- **Filters** defined by the source (e.g. distribution modality = cash; activity type = training; survey question X ≥ 42; visit type = PDM).
- **Disaggregations** chosen from the dimensions the source supports (sex, age group, disability, location level, displacement status, channel …).
- **Period basis:** which date counts (distribution date, session date, submission date …).
- **Baseline**, targets per period, and the means of verification.

**Main features.**
- *Monitoring (R1):* indicator library (reusable definitions) and project indicators linked to logframe nodes; configuration of measure, source, filters and disaggregations; **preview of the computed value with drill-down before saving**; targets per period; reporting periods with review and approval; indicator tracking table (IPTT); monitoring visits with findings and follow-up actions.
- *Evaluation (R2):* baseline / midline / endline / final evaluations, key findings, values linked to indicators and the evaluation report.
- *Learning (R2):* lessons learned, recommendations, action tracker (owner, due date, status).

**Business rules.**
- `MEL-R1` Each indicator has a calculation method: `computed` (one or two registered data sources with a validated configuration) or `manual` (requires a means-of-verification note and optional evidence attachment).
- `MEL-R2` Targets and actuals are per project, per reporting period, with the indicator's required disaggregations (default: sex × age group). A source that cannot provide a required disaggregation cannot be selected.
- `MEL-R3` `count_unique` indicators count **distinct** people/households, also across sources (a person attending a training *and* receiving a kit counts once in "people reached"). Services delivered use `count_records` and are a separate indicator.
- `MEL-R4` When a reporting period is approved, values are snapshotted and locked with the configuration used. A re-opened period creates a new audited version.
- `MEL-R5` Achievement rate = actual ÷ target. Status bands (e.g. < 60% off-track, 60–89% at risk, ≥ 90% on-track) are configurable.
- `MEL-R6` Monitoring visit actions must have an owner and due date. Overdue actions notify the owner.
- `MEL-R7` An indicator's configuration cannot change after its first approved period. A change requires a new indicator version, so past values stay comparable.
- `MEL-R9` Reporting periods are **monthly, organisation-wide** (Q26). The period calendar is shared, but submission and approval status is held **per project per period** (doc 08 §6.2). Donor reporting periods (quarterly, semi-annual, final) are composed of monthly periods per grant.
- `MEL-R8` Survey-based indicators are `manual` until DCS is available (R2). They are then switched to `computed` by creating a new version (MEL-R7).

**Dependencies.** CORE, PRG (logframe). Consumes data sources registered by BEN, DLV, CFM and DCS (R2) through the indicator data-source contract only.

**Main entities.** `indicators` (library), `project_indicators`, `indicator_versions` (source configuration), `indicator_disaggregations`, `indicator_baselines`, `indicator_targets`, `reporting_periods`, `indicator_values`, `monitoring_visits`, `visit_findings`, `action_items`, `evaluations`, `lessons_learned`.

---

### CFM — Feedback & Complaints

**Purpose.** Give communities a safe way to give feedback and complain, and make sure every case is handled, on time and confidentially.

**Main users.** CFM / Accountability Officer, PSEA Focal Point (restricted cases), Project Manager (assigned cases), Country Director (aggregate stats only).

**Main features.** Case intake from multiple channels (hotline, help desk, suggestion box, email, community meeting, staff-reported); anonymous cases; categories (information request, assistance-related, staff conduct, fraud, SEA, positive feedback …); priority and sensitivity (`normal`, `sensitive`, `restricted`); assignment and referral (internal department / external organisation); response and resolution; closure with complainant feedback; SLA tracking; trend statistics.

**Business rules.**
- `CFM-R1` Every case gets a reference number at intake (e.g. `CFM-<CO>-2027-00042`) that can be given to the complainant.
- `CFM-R2` Category **SEA** or **fraud** sets sensitivity to `restricted` automatically. Restricted cases are visible only to users holding the restricted-cases permission in scope. Other users, admins included, see only that a restricted case exists in aggregate counts.
- `CFM-R3` Complainant identity can be withheld (anonymous). Contact details are encrypted.
- `CFM-R4` A case cannot be assigned to a staff member named as the subject of the complaint.
- `CFM-R5` SLAs per priority, configurable. Defaults (Q25): acknowledge ≤ **3 working days**, resolve ≤ **14 days** (normal) / **7 days** (high). **Restricted** cases acknowledged ≤ **24 hours**. Working days follow each country's weekend setting. Breaches are flagged and notified.
- `CFM-R6` Closure requires a resolution summary and whether the complainant was informed (or why not).
- `CFM-R7` Every view of a restricted case is written to the access log.
- `CFM-R8` Complainant contact details and case narratives are encrypted at rest. Complainant phone numbers also have an HMAC blind index (so repeat complainants can be linked) using a key separate from the beneficiary indexes.

**Dependencies.** CORE, ORG, GEO, PRG (optional project link), BEN (optional beneficiary link). MEL indicator data-source contract (provides the Feedback cases source).

**Main entities.** `feedback_cases`, `case_categories`, `case_assignments`, `case_referrals`, `case_responses`, `sla_policies`.

---

### DQM — Data Quality

**Purpose.** Detect, track and correct data problems systematically, and make data quality visible and measurable.

**Main users.** IM / Data Officer, MEAL Officer, Project Manager (their project's issues).

**Main features.** Rule library (completeness, validity, consistency, uniqueness, timeliness); rules run on save (light) and in scheduled batches (heavy); issue register with severity, owner and status; duplicate candidate review (side-by-side compare, merge or dismiss); correction log; data quality score per project/office/module; import validation report (R2).

Example rules shipped with the demo:
- DOB in the future, or age > 110;
- household with no active members, or with 2 heads;
- head of household younger than 15 (warning);
- distribution receipt recorded before the distribution date;
- enrolment in a project outside the household's location;
- missing sex/age, which blocks SADD disaggregation;
- same phone number in more than N households.

**Business rules.**
- `DQM-R1` Issues are **flagged, not auto-fixed**. Every resolution is either a correction (audited) or "accepted as valid" with a justification.
- `DQM-R2` Merging duplicates keeps the surviving record, re-links enrolments and assistance history, voids the other with a pointer, and is reversible by a Data Officer.
- `DQM-R3` The DQ score is computed from open issues weighted by severity, relative to record count.
- `DQM-R4` A resolved issue that re-occurs on the next run is re-opened, not duplicated.

**Dependencies.** CORE, and read access to BEN, DLV, MEL, CFM. Corrections call the owning module's Actions (never direct writes).

**Main entities.** `dq_rules`, `dq_runs`, `dq_issues`, `duplicate_candidates`, `merge_logs`, `import_batches` (R2).

---

### RPT — Reporting & Analytics

**Purpose.** Turn operational data into management information: accurate, filterable and traceable.

**Main users.** Country Director, HQ management, Project Manager, MEAL Manager, Grants Officer.

**Main features.** Executive dashboard (portfolio KPIs); project dashboard; global filters (project, office, location, period, sector, donor); KPIs: unique beneficiaries reached (by sex/age/disability), households reached, distribution completion, indicator achievement, feedback resolution rate and SLA compliance, data quality score, budget utilisation (R2); map view (reach by admin area, sites); drill-down from figure to record list (permission-aware); Excel/PDF export; donor report pack (R2); scheduled reports (R4).

**Business rules.**
- `RPT-R1` Every figure respects the viewer's scope. Two users can see different totals on the same dashboard.
- `RPT-R2` Small-cell suppression: counts below a threshold (default 5) in disaggregated tables are shown as `<5` in exports.
- `RPT-R3` Reports for approved periods use MEAL snapshots. "Live" views are labelled as provisional.
- `RPT-R4` Exports containing personal data require a specific permission and are logged.
- `RPT-R5` **No mock data.** Every KPI is a tested query on records produced by implemented modules. A widget is added only when the module behind it is implemented, so there are no placeholders showing invented numbers.
- `RPT-R6` Each KPI has one written definition (doc 09) and one implementation, reused by dashboards, exports and drill-downs, so the same number never comes from two different calculations.
- `RPT-R7` Every KPI has an automated test that seeds a known dataset and asserts the exact expected figure, including scope filtering.

**Dependencies.** Reads from all modules. No module depends on RPT.

**Main entities.** `saved_reports`, `export_logs`, optional summary tables (only if performance requires).

---

### DCS — Data Collection (Release 2)

**Purpose.** Collect structured data (assessments, PDM, satisfaction surveys) and import external datasets.

**Main users.** MEAL Officer (design forms), Enumerators (submit), IM Officer (imports).

**Main features.** Form builder (question types: text, number, date, single/multiple choice, location, beneficiary lookup); required fields and validation constraints; simple skip logic (R2 scope to be confirmed, Q5); versions of a form; submissions linked to project, location and optionally a household; Excel/CSV import with column mapping, validation preview and rollback; KoboToolbox import (R4).

**Business rules.**
- `DCS-R1` A published form version is immutable. Changes create a new version, and submissions keep their version.
- `DCS-R2` Imports are staged, validated and previewed before commit. A committed import batch can be rolled back as a whole.
- `DCS-R3` DCS registers an indicator data source for submissions. Questions can be tagged as indicator variables, and submissions linked to a household/individual provide sex/age/disability disaggregation from the registry.

**Dependencies.** CORE, GEO, PRG, BEN. DQM (import validation). MEL indicator data-source contract (provides the Survey submissions source).

**Main entities.** `forms`, `form_versions`, `form_questions`, `question_options`, `submissions`, `submission_answers`, `import_batches`, `import_rows`.

---

### FIN — Project Finance (Release 2)

**Purpose.** Track project budgets against actual spending. This is **not** an accounting system.

**Main users.** Finance Officer, Project Manager, Grants Officer, Country Director.

**Main features.** Project budget per grant with budget lines (categories, linked to logframe outputs optionally); budget revisions; expenses (entered or imported from the accounting system) with date, line, amount, currency and exchange rate; budget vs actual; burn rate vs time elapsed; cost per beneficiary reached; over-spend warnings.

**Business rules.**
- `FIN-R1` Expenses are recorded in transaction currency with the exchange rate used. Reporting converts to the grant currency and USD.
- `FIN-R2` A budget revision creates a new version. Previous versions are retained.
- `FIN-R3` Spending above 90% of a budget line raises a warning, and above 100% requires a justification note.
- `FIN-R4` Cost per beneficiary = expenses ÷ **unique** individuals reached in the same scope and period.

**Dependencies.** CORE, PRG, and read access to DLV/BEN (cost per beneficiary).

**Main entities.** `budgets`, `budget_versions`, `budget_lines`, `budget_categories`, `expenses`, `exchange_rates`.

---

### SCM — Supply Chain (Release 3, lite)

**Purpose.** Follow relief items from purchase request to warehouse to distribution.

**Main users.** Logistics / Supply Officer, Project Manager (requests), Finance Officer (approval step).

**Main features.** Item catalogue (units, kits), purchase requests (with approval chain via CORE Approvals), suppliers, simple purchase orders, goods receipt, warehouses, stock movement ledger (in / out / transfer / adjustment / loss), stock balance per warehouse and project, distribution stock-out link.

**Business rules.**
- `SCM-R1` Stock balance is **derived** from the movement ledger. Movements are never edited, only reversed by a counter-movement.
- `SCM-R2` Stock cannot go negative.
- `SCM-R3` A purchase request needs approval before a PO is issued. Approval steps depend on amount thresholds.
- `SCM-R4` Stock is tracked per project (commodities are donor-funded and not interchangeable without a recorded transfer).

**Dependencies.** CORE (Approvals), ORG, PRG, DLV (stock-out events).

**Main entities.** `items`, `suppliers`, `purchase_requests`, `purchase_request_lines`, `purchase_orders`, `goods_receipts`, `warehouses`, `stock_movements`.

---

### Out of scope: Human Resources (decision Q4, 2026-12-24)

A staff directory, positions and assignments are covered by **ORG**, which is what Aid Tracker actually needs for access control and responsibility. Contracts, leave, attendance, payroll and performance appraisals are HRIS functions and are **out of scope**.
