# 02 — Business Requirements

| | |
|---|---|
| **Document status** | **v1.0, approved by the product owner on 2026-12-24** |
| **Last updated** | 2026-12-24 |
| **Builds on** | [01 Vision & Scope](01-project-vision-and-scope.md) · [Module catalogue](../project-management/modules.md) · [Architecture](04-system-architecture.md) (ADR-0002 rev. 2 and ADR-0011 accepted) |
| **Feeds into** | [03 SRS](03-software-requirements-specification.md) → [07 Roles](07-roles-and-permissions.md) · [08 Workflows](08-workflows.md) · [09 Reporting](09-reporting-and-analytics.md) → [05 Database](05-database-design.md) |

---

## 1. Purpose and how to read this document

This document states **what GRI as an organisation needs**, in business terms, independent of screens, tables or code. The SRS (doc 03) will turn each business requirement into precise, testable functional and non-functional requirements.

| Convention | Meaning |
|---|---|
| `BR-<MODULE>-n` | Business requirement ID. Module codes as in the [module catalogue](../project-management/modules.md). `BR-X-n` = cross-cutting |
| `<MODULE>-Rn` | A business rule already defined in the module catalogue. Referenced, not repeated |
| **Priority** (MoSCoW, for the stated release) | **M** Must · **S** Should · **C** Could · **W** Won't in this release |
| **Rel.** | Target release (R1 = portfolio MVP, R2, R3, R4), as in the [roadmap](10-development-roadmap.md) |
| ⚠ | An unclear point that needs a product-owner decision. Collected in §11 and in [open questions](../project-management/open-questions.md) |

**Writing rule:** each requirement describes a business need ("GRI must be able to …"), not a solution. Where a solution is already decided by an accepted or proposed ADR, it is referenced instead of restated.

## 2. Business context

GRI is a single international humanitarian NGO (HQ, three country offices, several field offices) that implements donor-funded projects across sectors (food security, WASH, protection, health, education, shelter, cash). Its programme information is currently fragmented across spreadsheets. As a result it cannot reliably answer the questions management, donors and communities ask:

| Question GRI cannot answer reliably today | Business requirement area |
|---|---|
| "How many **different** people did we reach this year, by sex and age?" | Beneficiary registry (§5.5), MEAL (§5.7), Reporting (§5.10) |
| "Is this family already receiving help from another of our projects?" | Beneficiary registry, deduplication (§5.5, §5.9) |
| "Where does the number in this donor report come from?" | MEAL (§5.7), Reporting (§5.10) |
| "Which projects are behind on their targets?" | Programmes (§5.4), MEAL (§5.7) |
| "Was every complaint answered, on time, and was it handled confidentially?" | Feedback & complaints (§5.8) |
| "Who changed this record, and why?" | Accountability and audit (§4) |
| "Can our partner's / hotline's system send us data without re-typing?" | Integration via API (§4.6) |

## 3. Stakeholders and their business needs

| Stakeholder | Top business needs | Key requirements |
|---|---|---|
| Country Director / HQ Programme Director | Portfolio overview, early warning on under-performance, confidence in reported figures | BR-RPT-1…4, BR-MEL-6 |
| Project Manager | Plan, track and adjust their projects; know who is enrolled and what was delivered | BR-PRG-*, BR-DLV-*, BR-MEL-3 |
| MEAL Manager / Officer | Define indicators once, measure from real records, run monitoring, prove results | BR-MEL-* |
| IM / Data Officer | One clean registry, controlled imports, visible data quality | BR-BEN-*, BR-DQM-* |
| Field Officer / Enumerator / Distribution team | Fast, simple registration and distribution recording, in Arabic | BR-BEN-1…4, BR-DLV-3…6, BR-X-L1 |
| CFM / Accountability Officer, PSEA Focal Point | Receive and resolve feedback safely, protect complainants, meet response times | BR-CFM-* |
| Grants Officer | Know funding, obligations and deadlines per donor; produce consistent donor figures | BR-PRG-1…3, BR-PRG-9, BR-RPT-5 |
| Finance Officer (R2) | Budget vs actual per project and grant, cost per beneficiary | BR-FIN-* |
| Logistics / Supply Officer (R3) | Track relief items from purchase to distribution | BR-SCM-* |
| System Administrator | Manage users, access and reference data without developer help | BR-CORE-*, BR-GEO-* |
| **Communities / beneficiaries** *(data subjects, not users)* | Be registered once, treated fairly, protected, and heard | BR-X-P*, BR-BEN-5/6, BR-CFM-* |
| **Donors** *(external)* | Accurate, timely, disaggregated, verifiable reporting | BR-MEL-*, BR-RPT-5 |
| **Integration partners** *(external systems)* | Exchange data programmatically, securely, with the same rules | BR-X-I* |

## 4. Cross-cutting business requirements

### 4.1 Access and need-to-know

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-A1 | GRI must control access by **role** (what a person does) **and scope** (which office(s) and/or project(s) they work on). The same person may hold different roles in different scopes | M | R1 | ADR-0003 |
| BR-X-A2 | Staff of an office must, by default, see only data of their office and its sub-offices. Project-scoped staff see only their projects | M | R1 | ORG-R4 |
| BR-X-A3 | Access must be time-bound where staff rotate (start and end dates on assignments) | S | R1 | CORE-R3 |
| BR-X-A4 | Every figure, list, export and API response must respect the requester's access, so two users may legitimately see different totals | M | R1 | RPT-R1 |
| BR-X-A5 | Deactivating a staff member's account must immediately stop all their access, including programmatic access | M | R1 | CORE-R1 |

### 4.2 Protection of personal data (humanitarian data responsibility)

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-P1 | GRI must collect only the personal data needed for a stated purpose, and record the person's **informed consent** before storing it | M | R1 | BEN-R5 |
| BR-X-P2 | Contact and identity-document numbers must be protected so that a database leak alone does not expose them, while still allowing GRI to detect duplicates | M | R1 | ADR-0006 |
| BR-X-P3 | Personal data must be hidden by default and shown only to staff who need it. Seeing sensitive values must be a deliberate, recorded act | M | R1 | BEN-R10/R11 |
| BR-X-P4 | Aggregate outputs (dashboards, exports, donor reports) must not allow individuals to be re-identified (e.g. very small counts are suppressed) | M | R1 | RPT-R2 |
| BR-X-P5 | GRI must be able to stop using, and later anonymise, the data of a person who **withdraws consent** or whose project has closed past the retention period | S | R1 (withdrawal) · R3 (anonymisation) | — |
| BR-X-P6 | All demonstration data must be synthetic. Real geography is permitted. Real people, staff, donors and operations are not | M | R1 | Q1 decision |

### 4.3 Accountability and audit

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-U1 | For every change to a business record, GRI must be able to see who changed it, when, through which channel (web or API), and what changed. Sensitive values are recorded as "changed", not shown | M | R1 | CORE-R4, ADR-0006 |
| BR-X-U2 | Access to restricted information (sensitive complaints, revealed personal data, personal-data exports) must itself be recorded | M | R1 | CFM-R7, RPT-R4 |
| BR-X-U3 | Business records must not be silently deleted. Mistakes are voided or reversed with a reason, so history stays complete | M | R1 | BEN-R9, DLV-R5 |
| BR-X-U4 | Approved figures (reporting periods) must not change without a visible, recorded re-opening | M | R1 | MEL-R4 |

### 4.4 Data quality

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-Q1 | Data must be validated when entered, through any channel (screen, import or API), against the same rules | M | R1 | ADR-0011 |
| BR-X-Q2 | Problems that cannot be blocked at entry (suspected duplicates, inconsistencies across records) must be **flagged for human decision**, never silently fixed | M | R1 | DQM-R1 |
| BR-X-Q3 | Values that should be derived (age, household size, totals, achievement rates) must be calculated by the system, not typed | M | R1 | BEN-R3/R4 |

### 4.5 Language and usability

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-L1 | Every user-facing function must be fully usable in **Arabic (right-to-left) and English**, chosen per user | M | R1 | ADR-0005 |
| BR-X-L2 | Reference lists (sectors, categories, locations) must display in the user's language. Personal names are stored as given and never translated | M | R1 | — |
| BR-X-L3 | Exported reports (Excel/PDF) must render Arabic correctly | M | R1 | — |
| BR-X-L4 | The system must be usable by field staff with modest computer skills on a laptop or tablet browser | S | R1 | — |

### 4.6 Integration (programmatic access)

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-X-I1 | Authorised external systems (partner systems, a hotline system, BI tools) must be able to read and submit data **programmatically**, without staff re-typing | M | R1 | ADR-0002 rev. 2 |
| BR-X-I2 | Programmatic access must apply **exactly the same** business rules, validation, access scopes and privacy protections as the web application | M | R1 | ADR-0011 |
| BR-X-I3 | Each integration must use its own revocable credential, limited to the minimum data and actions it needs, with an expiry date | M | R1 | §5.3 arch. |
| BR-X-I4 | Integrators must have accurate, current documentation and examples of the programmatic interface | M | R1 | §5.6 arch. |
| BR-X-I5 | The programmatic interface must remain stable for existing integrators. Incompatible changes are introduced as a new version with notice | S | R1 | §5.4 arch. |
| BR-X-I6 | GRI must be able to import data collected in KoboToolbox | S | R4 | — |

## 5. Business requirements by module

### 5.1 CORE — Platform (identity, administration, notifications)

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-CORE-1 | Administrators must be able to create, deactivate and reactivate user accounts, each linked to a staff record | M | R1 | CORE-R1/R2 |
| BR-CORE-2 | Administrators must be able to assign roles to users for a specific scope (organisation-wide, office, project) and with optional validity dates | M | R1 | CORE-R3 |
| BR-CORE-3 | Users must be able to reset forgotten passwords themselves. Stronger sign-in (2FA) must be available to users handling sensitive data | M (reset) · S (2FA) | R1 | — |
| BR-CORE-4 | Users must be able to manage their own programmatic-access credentials (create, name, limit, revoke) | M | R1 | BR-X-I3 |
| BR-CORE-5 | Administrators must be able to adjust operational settings (e.g. complaint response times, data-quality thresholds, suppression threshold) without code changes | S | R1 | CFM-R5 |
| BR-CORE-6 | Users must be notified inside the system of things that need their action (assignment, overdue action, SLA breach, approval request) | S | R1 | — |
| BR-CORE-7 | Files (evidence, reports, signed documents) must be attachable to business records, with access following the record | M | R1 | CORE-R5 |
| BR-CORE-8 | Multi-step approvals (e.g. purchase requests) with separation of duties | M | R3 | CORE-R6 |

### 5.2 ORG — Organisation

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-ORG-1 | GRI must maintain its office structure (HQ → country offices → field offices), including opening and closing offices over time | M | R1 | ORG-R1/R2 |
| BR-ORG-2 | GRI must maintain its departments and teams, and which departments exist in each office | M | R1 | A2 |
| BR-ORG-3 | GRI must maintain a **staff directory** (name, position, office, department, contact) with assignment history | M | R1 | ORG-R3, Q4 |
| BR-ORG-4 | GRI must record its implementing partners and which projects they work on | S | R1 | — |
| BR-ORG-5 | Contracts, leave, attendance, payroll, appraisals | W | — | Q4 (out of scope) |

### 5.3 GEO — Geography & reference data

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-GEO-1 | GRI must use **real, standard administrative areas** (with P-codes) for every country it works in, so its data can be aggregated and compared with other humanitarian actors | M | R1 | Q1, GEO-R1 |
| BR-GEO-2 | Each country must be able to have its own number and naming of administrative levels. Adding a country must not require system changes | M | R1 | GEO-R5 |
| BR-GEO-3 | GRI must be able to load and update a country's administrative areas from a reference file, keeping a record of source, date and licence | M | R1 | GEO-R6 |
| BR-GEO-4 | When reference areas change, historical records must keep their original location | S | R1 | GEO-R1 |
| BR-GEO-5 | GRI must record its operational sites (distribution points, facilities, camps) with map coordinates | M | R1 | GEO-R4 |
| BR-GEO-6 | Administrators must maintain shared lists (sectors, disability types, complaint categories …) in both languages | M | R1 | GEO-R3 |

### 5.4 PRG — Programmes & grants

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-PRG-1 | GRI must record its donors and each **grant** (amount, currency, period, conditions, reporting obligations) | M | R1 | — |
| BR-PRG-2 | A grant may fund several projects and a project may be funded by several grants. Allocations must never exceed the grant | M | R1 | PRG-R3 |
| BR-PRG-3 | GRI must record each project's code, sectors, lead office, locations, period, team and partners | M | R1 | PRG-R1/R5 |
| BR-PRG-4 | Projects must follow a lifecycle (pipeline → approved → active → closing → closed / cancelled). Only active projects can register participants or deliver assistance | M | R1 | PRG-R2 |
| BR-PRG-5 | Each project must have a **results framework** (goal, outcomes, outputs, activities) to which indicators and activities are linked | M | R1 | PRG-R6 |
| BR-PRG-6 | Project managers must be able to track key milestones in a simple workplan | S | R1 | — |
| BR-PRG-7 | Closed projects must become read-only, except for final MEAL results and documents | M | R1 | PRG-R7 |
| BR-PRG-8 | Project information must be available to authorised integrations (e.g. donor/BI tools) | M | R1 | BR-X-I1, API reference slice |
| BR-PRG-9 | Grants Officers must see upcoming and overdue donor reporting deadlines | S | R2 | — |

### 5.5 BEN — Beneficiaries & households

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-BEN-1 | GRI must keep **one registry** of the households and individuals it serves, across all projects and offices | M | R1 | BEN-R1 |
| BR-BEN-2 | Staff must be able to register a household with its members, head of household, location, contact and key characteristics (sex, age or estimated age, disability, displacement status) | M | R1 | BEN-R2/R4 |
| BR-BEN-3 | Registration must capture consent and its purposes before personal data is stored | M | R1 | BEN-R5 |
| BR-BEN-4 | When registering, staff must be warned of possible existing records of the same person or household | M | R1 | BEN-R6 |
| BR-BEN-5 | GRI must be able to assess a household's vulnerability against criteria (organisation-wide library, project-specific selection, weights and threshold), and keep assessment history | M | R1 | — |
| BR-BEN-6 | Enrolment in a project must follow an explicit two-step eligibility decision (verification, then decision by the Project Manager), based on the project's criteria | M | R1 | BEN-R7/R8 |
| BR-BEN-7 | A household or individual must be enrollable in several projects, while remaining one record | M | R1 | BEN-R1 |
| BR-BEN-8 | Household changes (members joining or leaving, moves, change of head) must be recorded with history | M | R1 | BEN-R2 |
| BR-BEN-9 | Staff must be able to see a household's full assistance history across projects, within their access | M | R1 | — |
| BR-BEN-10 | Partner registration systems must be able to submit and look up beneficiary records programmatically, with the same duplicate checks and masking | S | R1 | BR-X-I2 |
| BR-BEN-11 | Both household-level and individual-level assistance must be supported (e.g. a food basket per household; a training per person) | M | R1 | — |

### 5.6 DLV — Assistance delivery (activities & distributions)

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-DLV-1 | GRI must plan distributions (project, activity, site, date, modality: in-kind, cash, voucher, service) | M | R1 | — |
| BR-DLV-2 | Entitlements must be defined by rule (fixed, or by household size) and calculated automatically per recipient | M | R1 | DLV-R3 |
| BR-DLV-3 | Distribution lists must contain only eligible, enrolled recipients of that project | M | R1 | DLV-R1 |
| BR-DLV-4 | Staff must be able to record, per recipient, whether assistance was received, by whom (including proxies) and when | M | R1 | DLV-R4 |
| BR-DLV-5 | A recipient must not be able to receive the same distribution twice | M | R1 | DLV-R2 |
| BR-DLV-6 | GRI must record activity sessions (trainings, awareness sessions) and individual attendance | M | R1 | — |
| BR-DLV-7 | Closed distributions must be locked. Corrections need a reason | M | R1 | DLV-R5 |
| BR-DLV-8 | Managers must see planned vs actual delivery (recipients, quantities, amounts) per distribution and project | M | R1 | — |
| BR-DLV-9 | Field or partner devices must be able to submit receipts and attendance programmatically, including many at once | S | R1 | BR-X-I1 |
| BR-DLV-10 | Cash amounts are **recorded only**. Payments are executed outside Aid Tracker | M | R1 | Q6 |
| BR-DLV-11 | In-kind distributions reduce warehouse stock | C | R3 | DLV-R7 |

### 5.7 MEL — Monitoring, evaluation, accountability & learning

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-MEL-1 | GRI must maintain an **indicator library** (definition, unit, type, required disaggregations) reusable across projects | M | R1 | — |
| BR-MEL-2 | Indicators must be measurable from **the records that actually evidence them**: distributions, activity attendance, registration and assessments, monitoring visits, feedback cases, and (R2) surveys and evaluations | M | R1 | ADR-0010, MEL-R1 |
| BR-MEL-3 | Projects must set targets per reporting period and see actuals, achievement rates and status | M | R1 | MEL-R2/R5 |
| BR-MEL-4 | Indicators that the system cannot observe must be reportable manually, with a means of verification | M | R1 | MEL-R1 |
| BR-MEL-5 | "People reached" must count each person once, however many services they received. Services delivered are reported separately | M | R1 | MEL-R3 |
| BR-MEL-6 | Reporting periods must be reviewed and approved. Approved figures are frozen | M | R1 | MEL-R4 |
| BR-MEL-7 | Changing how an indicator is calculated must not alter previously approved results | M | R1 | MEL-R7 |
| BR-MEL-8 | Every computed value must be traceable to the list of records behind it (within the viewer's access) | M | R1 | ADR-0007 |
| BR-MEL-9 | MEAL staff must record monitoring visits, findings and follow-up actions with owners and due dates | M | R1 | MEL-R6 |
| BR-MEL-10 | Baseline, midline, endline and final evaluations with findings linked to indicators | S | R2 | — |
| BR-MEL-11 | Lessons learned and recommendations with an action tracker | S | R2 | — |
| BR-MEL-12 | Indicator values must be available to authorised BI/donor tools programmatically | S | R1 | BR-X-I1 |

### 5.8 CFM — Feedback & complaints

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-CFM-1 | GRI must receive feedback and complaints through several channels (hotline, help desk, suggestion box, email, community meeting, staff-reported) and record each with a reference number | M | R1 | CFM-R1 |
| BR-CFM-2 | People must be able to complain anonymously | M | R1 | CFM-R3 |
| BR-CFM-3 | Sexual exploitation and abuse (SEA) and fraud allegations must be visible **only** to designated focal points, including hidden from system administrators | M | R1 | CFM-R2, CORE-R7 |
| BR-CFM-4 | A complaint must never be assigned to a person it concerns | M | R1 | CFM-R4 |
| BR-CFM-5 | Cases must be assigned, referred (internally or to another organisation), resolved and closed, with the complainant informed where possible | M | R1 | CFM-R6 |
| BR-CFM-6 | GRI must define response-time standards by priority and be alerted to breaches | M | R1 | CFM-R5 |
| BR-CFM-7 | Management must see feedback trends (volume, categories, channels, resolution times) without seeing restricted content | M | R1 | — |
| BR-CFM-8 | An external hotline system must be able to log new cases programmatically, without being able to read restricted cases | S | R1 | BR-X-I1/I2 |

### 5.9 DQM — Data quality

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-DQM-1 | GRI must check its data regularly against defined quality rules (completeness, validity, consistency, uniqueness, timeliness) | M | R1 | — |
| BR-DQM-2 | Detected issues must be listed with severity and an owner, and tracked to resolution | M | R1 | DQM-R1/R4 |
| BR-DQM-3 | Data Officers must review suspected duplicates side by side and either merge or dismiss them. A merge must be reversible | M | R1 | DQM-R2 |
| BR-DQM-4 | Corrections must be logged | M | R1 | BR-X-U1 |
| BR-DQM-5 | Each project and office must have a visible data-quality score | S | R1 | DQM-R3 |
| BR-DQM-6 | Imported files must be validated and previewed before being accepted, and removable as a whole if wrong | M | R2 | DCS-R2 |

### 5.10 RPT — Reporting & analytics

| ID | Requirement | Pri. | Rel. | Refs |
|---|---|:-:|:-:|---|
| BR-RPT-1 | Management must have a portfolio dashboard: unique people and households reached (by sex, age, disability), delivery completion, indicator performance, feedback performance, data quality | M | R1 | — |
| BR-RPT-2 | Project managers must have a project dashboard | M | R1 | — |
| BR-RPT-3 | All dashboards must be filterable by project, office, location, period, sector and donor | M | R1 | — |
| BR-RPT-4 | Reach and activity must be viewable on a **map** by administrative area and site | M | R1 | — |
| BR-RPT-5 | Standard tables (indicator tracking, reach by location/sex/age) must be exportable to Excel and PDF | M | R1 | BR-X-L3 |
| BR-RPT-6 | Every figure must come from data recorded in the system. No figure is entered or invented for display | M | R1 | RPT-R5 |
| BR-RPT-7 | A figure must mean the same thing everywhere it appears (dashboard, export, API) | M | R1 | RPT-R6 |
| BR-RPT-8 | Key figures must be available to authorised external BI tools | C | R1 | BR-X-I1 |
| BR-RPT-9 | Donor report pack per grant and period | S | R2 | — |
| BR-RPT-10 | Scheduled reports delivered by email | C | R4 | — |

### 5.11 Later-release modules (summary)

| ID | Requirement | Pri. | Rel. |
|---|---|:-:|:-:|
| BR-DCS-1 | MEAL staff must design questionnaires (assessments, post-distribution monitoring, satisfaction) and collect responses linked to projects, locations and optionally households | M | R2 |
| BR-DCS-2 | Survey results must be usable as indicator evidence | M | R2 |
| BR-DCS-3 | Spreadsheet data from partners must be importable with validation | M | R2 |
| BR-FIN-1 | Finance must see each project's budget (per grant, by line) against recorded expenses, in grant currency and USD | M | R2 |
| BR-FIN-2 | Management must see burn rate vs time elapsed and **cost per unique beneficiary** | S | R2 |
| BR-FIN-3 | Budget revisions must keep history | M | R2 |
| BR-SCM-1 | Logistics must track purchase requests (with approvals), suppliers, goods received and warehouse stock per project | M | R3 |
| BR-SCM-2 | Stock must never go negative and must reconcile with distributions | M | R3 |

## 6. Reporting needs of management and donors

| Consumer | Typical need | Frequency | Delivered through |
|---|---|---|---|
| Country Director | Portfolio KPIs, under-performing projects, CFM and DQ status | Weekly / on demand | Executive dashboard |
| HQ | Cross-country comparison, global reach | Monthly / quarterly | Executive dashboard, exports |
| Project Manager | Targets vs actuals, delivery progress, open actions | Daily / weekly | Project dashboard |
| MEAL | Indicator tracking table (IPTT), disaggregated results, evidence | Per reporting period | IPTT, exports |
| Donor (via Grants Officer) | Indicator results by period with disaggregation, narrative inputs | Per grant schedule (monthly, quarterly, final), composed of monthly periods | Exports (R1), donor report pack (R2) |
| External BI / donor tools | Indicator values, KPIs, project data | On demand | API (read-only) |

The exact definition and formula of every KPI is specified in [09 Reporting & Analytics](09-reporting-and-analytics.md), not here.

## 7. Release 1 summary

| Area | Must | Should | Could |
|---|:-:|:-:|:-:|
| Cross-cutting (§4) | 23 | 4 | 0 |
| CORE, ORG, GEO | 13 | 4 | 0 |
| PRG, BEN, DLV | 26 | 3 | 0 |
| MEL, CFM | 16 | 2 | 0 |
| DQM, RPT | 11 | 1 | 1 |
| **Release 1 total** | **89** | **14** | **1** |

*(Counted automatically from the tables for items targeted at R1. A split priority such as "M (reset) · S (2FA)" counts as M. The document holds 122 business requirements in total, including R2–R4 items and one "Won't".)*

## 8. Business rules

Business rules are maintained in one place, the [module catalogue](../project-management/modules.md) (`<MODULE>-Rn`). This document references them. If a requirement here and a rule there disagree, the rule is corrected after review.

## 9. Assumptions and dependencies

All assumptions A1–A8 in the [Vision](01-project-vision-and-scope.md#9-assumptions) apply. In addition:

| # | Assumption |
|---|---|
| A9 | Field staff work online with a browser in Release 1. Offline field collection arrives through KoboToolbox (R4) |
| A10 | Exchange rates for cash amounts are entered by Finance (no automatic feed) |
| A11 | Each implementing partner that integrates via the API does so through a GRI-issued credential linked to a named GRI focal point (partners have no own logins, Q13) |

## 10. Out of scope (business view)

These are confirmed in Vision §6.3: multi-tenancy, accounting/payroll, full HR, executing payments, biometrics, a native mobile app, and real personal data.

## 11. Points needing a decision (raised by this document)

**All five were decided on 2026-12-24 as recommended** (see [open questions](../project-management/open-questions.md), Q22–Q26) and are now reflected in the requirements above and in business rules BEN-R7, BEN-R12, BEN-R13, CFM-R5 and MEL-R9.

| Ref | Question | Recommendation |
|---|---|---|
| BQ-1 (Q22) | **Vulnerability assessment:** a fixed set of criteria for all of GRI, or criteria and weights configurable per project? | Organisation-wide criteria library. Each project selects criteria and weights and sets an eligibility threshold (realistic, and demonstrates configurable scoring without a rule engine) |
| BQ-2 (Q23) | **Eligibility decision:** who decides, one person or a two-step check (e.g. field verification, then Project Manager approval)? | Two steps: verification by a Field/Data Officer, decision by the Project Manager. Bulk approval allowed |
| BQ-3 (Q24) | **Consent withdrawal:** what happens to the record? | Stop all further processing immediately (no new enrolments or distributions). Keep the minimum record needed for audit and donor accountability. Anonymise personal fields after the retention period (R3 job) |
| BQ-4 (Q25) | **Complaint response times:** default service levels? | Acknowledge within 3 working days. Resolve within 14 days (normal) or 7 days (high). Restricted cases are acknowledged within 24 h. All configurable |
| BQ-5 (Q26) | **Reporting periods:** one organisation-wide calendar (e.g. monthly), or per grant? | Monthly periods organisation-wide for monitoring. Donor reporting periods per grant are built from monthly periods |

## 12. Review and approval

| Version | Date | Reviewer | Decision |
|---|---|---|---|
| 0.1 | 2026-12-24 | Product owner | Reviewed |
| 1.0 | 2026-12-24 | Product owner | ✅ **Approved**, with BQ-1…BQ-5 decided as recommended |

Approving this document means its requirement IDs become the reference for the SRS (doc 03). The SRS is drafted only after this approval.
