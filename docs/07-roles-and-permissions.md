# 07 — Roles & Permissions

| | |
|---|---|
| **Document status** | **v1.0, approved by the product owner on 2026-12-24** |
| **Last updated** | 2026-12-24 |
| **Builds on** | [SRS v1.0](03-software-requirements-specification.md) §2.2, FR-CORE-6…9, FR-API-3 · [ADR-0003](decisions/ADR-0003-rbac-with-scopes.md) · [Architecture §7, §9](04-system-architecture.md) |
| **Feeds into** | Database design (doc 05), seeders, Policies, authorisation tests |

---

## 1. Principles

1. **Least privilege.** A role contains only what its job needs. System administrators manage the system, not programme data.
2. **Need-to-know by scope.** Every permission applies only within the scope of the assignment that grants it (§3).
3. **Separation of duties.** Critical decisions need two different people (§6).
4. **Personal data is a separate privilege.** Seeing records and seeing who they are are different permissions (§5).
5. **Tokens never widen access.** An API token's abilities are intersected with its user's permissions (§7).
6. **Deny by default.** No permission means no access. There are no "super-user bypasses" in code.

## 2. Model

```
User ──< RoleAssignment (scope_type, scope_id, valid_from, valid_to) >── Role ──< Permission
```

- **Permission names** follow `<area>.<action>` or `<area>.<resource>.<action>`, where the area is one of `core`, `organisation`, `geography`, `projects`, `beneficiaries`, `distributions`, `meal`, `feedback`, `data_quality`, `reports`.
- **Roles** are bundles of permissions, maintained by the system (seeded). In Release 1, administrators assign roles but do not edit role contents. This keeps the matrix in this document authoritative.
- **Assignments** bind a role to a user for a scope: `global`, `office` (the office and all descendants), or `project`.
- A user may hold several assignments, e.g. `project_manager` @ P-014 **and** `viewer` @ CO-A.

## 3. Scope rules

### 3.1 Scope coverage

| Scope type | Covers |
|---|---|
| `global` | Everything |
| `office` = HQ | Everything (HQ is the root of the office tree) |
| `office` = country office | The CO, its field offices, and all projects led by or implemented by them |
| `office` = field office | That field office and the projects it implements |
| `project` | That project only |

### 3.2 Scope anchors: how each record type is matched to a scope

| Record | In scope if… |
|---|---|
| Office, staff | The office (or the staff member's primary office) is covered |
| Donor | Always visible to holders of `projects.view` (donors are organisation-wide master data) |
| Grant | Its managing office is covered, **or** it funds an in-scope project |
| Project and its children (locations, logframe, milestones, indicators, values, periods, distributions, sessions, visits) | The project, its lead office or one of its implementing offices is covered |
| Household / individual | Its **registering office** is covered, **or** it has an enrolment in an in-scope project |
| Enrolment, assessment | Its project is covered |
| Feedback case | Its receiving office is covered, or its linked project is covered. **Restricted** cases additionally require `feedback.restricted.view` (§5.3) |
| Data-quality issue | The record it concerns is in scope |
| Reference data (countries, areas, sites, sectors, lookups) | Visible to every authenticated user |
| Audit and access logs | Only `global` scope |

> A household is **shared master data**. A field officer in FO-A1 sees a household enrolled in one of FO-A1's projects even if FO-A2 registered it. They see **only** the enrolments, receipts and attendance of their in-scope projects. Assistance history from other projects is summarised ("assisted by 1 other project") without details.

## 4. Permission catalogue

Every authenticated user may also: view reference data, manage their own profile, locale and 2FA, manage their **own** API tokens, and read their own notifications. These need no permission.

### 4.1 Core & organisation

| Permission | Allows |
|---|---|
| `core.users.view` | View user accounts and their role assignments |
| `core.users.manage` | Create, deactivate and reactivate users |
| `core.roles.assign` | Grant and end role assignments (subject to SOD-5, SOD-6) |
| `core.settings.manage` | Edit system settings (FR-CORE-13) |
| `core.audit.view` | Search audit and access logs |
| `core.tokens.revoke_any` | Revoke any user's API token |
| `organisation.view` | View offices, departments, teams, positions, staff directory, partners |
| `organisation.manage` | Manage offices, departments, teams, positions |
| `organisation.staff.manage` | Manage staff records and assignments |
| `organisation.partners.manage` | Manage implementing partners |
| `geography.manage` | Import admin areas, manage countries, sectors and lookups |
| `geography.sites.manage` | Manage sites |

### 4.2 Programmes

| Permission | Allows |
|---|---|
| `projects.view` | View projects, donors, grants, allocations, logframes, milestones |
| `projects.create` | Create projects (in `pipeline`) |
| `projects.update` | Edit project details and locations |
| `projects.approve` | `pipeline → approved`, and cancel |
| `projects.lifecycle` | Activate, start closing, close |
| `projects.results_framework.manage` | Edit the logframe and activities |
| `projects.milestones.manage` | Manage milestones |
| `projects.team.manage` | Add and remove project team members (project-scoped assignments of team roles only, §6) |
| `projects.donors.manage` | Create and edit donors |
| `projects.grants.manage` | Create and edit grants and allocations |

### 4.3 Beneficiaries

| Permission | Allows |
|---|---|
| `beneficiaries.view` | View households and individuals **masked** (§5.1) |
| `beneficiaries.pii.view` | View personal fields unmasked (full name, exact DOB, exact location) |
| `beneficiaries.sensitive.reveal` | Reveal phone and ID numbers one by one (logged, FR-BEN-14) |
| `beneficiaries.pii.export` | Export lists containing personal data (with reason, logged) |
| `beneficiaries.register` | Register households and individuals, record consent |
| `beneficiaries.update` | Update household data and composition |
| `beneficiaries.void` | Void erroneous records |
| `beneficiaries.consent.withdraw` | Record consent withdrawal |
| `beneficiaries.criteria.manage` | Manage the vulnerability criteria library |
| `beneficiaries.assess` | Record vulnerability assessments |
| `beneficiaries.enrolments.verify` | Step 1 of enrolment: verification |
| `beneficiaries.enrolments.decide` | Step 2 of enrolment: eligibility decision (single and bulk) |

### 4.4 Delivery

| Permission | Allows |
|---|---|
| `distributions.view` | View distributions, lists, receipts, sessions, attendance |
| `distributions.manage` | Create and edit distributions, entitlement rules, generate and edit lists |
| `distributions.lifecycle` | Start, close and cancel distributions |
| `distributions.receipts.record` | Record receipts (single and bulk) |
| `distributions.correct` | Correct receipts after closure (with reason) |
| `distributions.sessions.manage` | Manage activity sessions and record attendance |

### 4.5 MEAL

| Permission | Allows |
|---|---|
| `meal.view` | View indicators, targets, values, IPTT, monitoring visits |
| `meal.library.manage` | Manage the indicator library |
| `meal.indicators.configure` | Attach indicators to projects and configure versions and sources |
| `meal.targets.manage` | Manage baselines and targets |
| `meal.values.manual` | Enter manual values |
| `meal.periods.submit` | Submit a reporting period for approval |
| `meal.periods.approve` | Approve a submitted period |
| `meal.periods.reopen` | Reopen an approved period (with reason) |
| `meal.visits.manage` | Record monitoring visits, findings and action items |

### 4.6 Feedback & complaints

| Permission | Allows |
|---|---|
| `feedback.create` | Create cases (intake) |
| `feedback.view` | View **normal** cases |
| `feedback.sensitive.view` | View **sensitive** cases |
| `feedback.manage` | Acknowledge, assign, refer, respond, resolve, close and reopen normal/sensitive cases |
| `feedback.contact.reveal` | Reveal complainant contact details (logged) |
| `feedback.restricted.view` | View **restricted** cases (SEA, fraud). Every view is logged |
| `feedback.restricted.manage` | Manage restricted cases and lower sensitivity |
| `feedback.statistics.view` | View aggregate feedback statistics (restricted cases as counts only) |

### 4.7 Data quality & reporting

| Permission | Allows |
|---|---|
| `data_quality.view` | View issues and DQ scores |
| `data_quality.resolve` | Work on issues, accept issues with justification |
| `data_quality.merge` | Merge, unmerge and dismiss duplicate candidates |
| `data_quality.rules.manage` | Activate rules and set parameters |
| `reports.view` | View dashboards, map and KPI drill-downs (masked per §5) |
| `reports.export` | Export aggregate reports (small-cell suppression applies) |

**Total: 63 permissions.**

## 5. Personal and sensitive data access

### 5.1 What a user sees in beneficiary records

| Data | `beneficiaries.view` only | + `beneficiaries.pii.view` | + `beneficiaries.sensitive.reveal` |
|---|---|---|---|
| Household reference, size, project enrolments | ✔ | ✔ | ✔ |
| Name | Initials (e.g. "A. K.") | Full name | Full name |
| Date of birth | Age group | Exact DOB / age | Exact |
| Location | Admin level 2 | Full location and address | Full |
| Sex, disability status | ✔ (needed for SADD) | ✔ | ✔ |
| Phone, ID number | Masked (`07•• ••• 123`) | Masked | **Reveal on request** (logged) |
| Consent-withdrawn household | Reference only | Data Officer (`im_officer`) only | Data Officer only |

### 5.2 Reports and exports
Dashboards and aggregate exports never show personal fields. Drill-down lists follow §5.1. Exports with personal data require `beneficiaries.pii.export` and a reason, and are logged.

### 5.3 Complaint sensitivity

| Sensitivity | Who sees the case content |
|---|---|
| `normal` | `feedback.view` in scope, plus the assignee |
| `sensitive` | `feedback.sensitive.view` in scope, plus the assignee |
| `restricted` | `feedback.restricted.view` in scope **only**. An assignee must also hold it. Admins and directors see counts only |

## 6. Separation of duties

| ID | Rule | Source |
|---|---|---|
| SOD-1 | The user who **verifies** an enrolment cannot **decide** it | BEN-R7 |
| SOD-2 | The user who **submits** a reporting period cannot **approve** it | MEL-R4 |
| SOD-3 | A complaint cannot be assigned to a staff member it concerns | CFM-R4 |
| SOD-4 | A requester cannot approve their own request (R3 approvals) | CORE-R6 |
| SOD-5 | Users cannot create, change or end **their own** role assignments | CORE-R8 (new) |
| SOD-6 | Granting `system_admin` or `cfm_focal_point_restricted` triggers a notification to the country director of the scope (or HQ) and is highlighted in the audit log | CORE-R9 (new) |
| SOD-7 | `projects.team.manage` can assign **only** project-scoped team roles (`project_manager`, `meal_officer`, `field_officer`, `viewer`), never office-level or admin roles | — |
| SOD-8 | The `system_admin` role does not include programme, beneficiary or feedback data permissions. Administrators who also work on programmes need a separate programme role | CORE-R7 |

## 7. API token abilities

A token request is allowed only if **both** the token has the ability **and** the user holds the mapped permission in scope (FR-API-3).

| Ability | Maps to permissions |
|---|---|
| `projects:read` | `projects.view` |
| `projects:write` | `projects.create`, `projects.update`, `projects.approve`, `projects.lifecycle`, `projects.donors.manage`, `projects.grants.manage` |
| `beneficiaries:read` | `beneficiaries.view` (and `beneficiaries.pii.view` if the user holds it) |
| `beneficiaries:write` | `beneficiaries.register`, `beneficiaries.update`, `beneficiaries.void`, `beneficiaries.consent.withdraw`, `beneficiaries.assess`, `beneficiaries.enrolments.verify`, `beneficiaries.enrolments.decide` |
| `beneficiaries:reveal` | `beneficiaries.sensitive.reveal` |
| `distributions:read` | `distributions.view` |
| `distributions:write` | `distributions.manage`, `distributions.lifecycle`, `distributions.receipts.record`, `distributions.sessions.manage` |
| `indicators:read` | `meal.view` |
| `indicators:write` | `meal.values.manual` |
| `feedback:create` | `feedback.create` |
| `reference:read` | *(any authenticated user)* |
| `reports:read` | `reports.view` |

Not available through tokens in Release 1: `core.*`, `organisation.*` management, `geography.*` management, `distributions.correct`, `meal.periods.*`, `meal.library.manage`, `meal.indicators.configure`, all `feedback.*` except `create`, `data_quality.*`, `beneficiaries.pii.export`, `reports.export`.

## 8. Roles

| Code | Role | Typical scope | 2FA | Purpose |
|---|---|---|:-:|---|
| SA | `system_admin` | global | **Required** | Users, roles, settings, reference data. No programme data |
| AU | `auditor` | global | Required | Read-only audit, access logs and aggregate figures |
| CD | `country_director` | CO (or HQ) | Optional | Oversight, project approval, period approval |
| PC | `programme_coordinator` | CO / FO | Optional | Manage the project portfolio of an office |
| PM | `project_manager` | project | Optional | Run a project, decide eligibility, run distributions |
| GO | `grants_officer` | CO / HQ | Optional | Donors, grants, allocations |
| MM | `meal_manager` | CO | Optional | Indicator library and configuration, targets, MEAL oversight |
| MO | `meal_officer` | FO / project | Optional | Manual values, monitoring visits |
| IM | `im_officer` | CO / FO | **Required** | Registry quality, verification, merges, personal-data exports |
| FO | `field_officer` | FO / project | Optional | Registration, verification, receipts, attendance |
| CF | `cfm_officer` | CO / FO | **Required** | Normal and sensitive feedback cases |
| CR | `cfm_focal_point_restricted` | CO | **Required** | Restricted cases (SEA, fraud) |
| VW | `viewer` | any | Optional | Read-only aggregate view, no personal data |

"Required" applies when the administrator setting "mandatory 2FA for sensitive roles" is on (FR-CORE-3). It is on by default, except in the public demo, where it is switched off so visitors can log in.

## 9. Role × permission matrix

✔ = granted within the assignment's scope. Blank = not granted.

### 9.1 Core, organisation, geography

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `core.users.view` | ✔ | ✔ | | | | | | | | | | | |
| `core.users.manage` | ✔ | | | | | | | | | | | | |
| `core.roles.assign` | ✔ | | | | | | | | | | | | |
| `core.settings.manage` | ✔ | | | | | | | | | | | | |
| `core.audit.view` | ✔ | ✔ | | | | | | | | | | | |
| `core.tokens.revoke_any` | ✔ | | | | | | | | | | | | |
| `organisation.view` | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| `organisation.manage` | ✔ | | | | | | | | | | | | |
| `organisation.staff.manage` | ✔ | | | | | | | | | | | | |
| `organisation.partners.manage` | ✔ | | | ✔ | | | | | | | | | |
| `geography.manage` | ✔ | | | | | | | | ✔ | | | | |
| `geography.sites.manage` | ✔ | | | | | | | | ✔ | | | | |

### 9.2 Programmes

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `projects.view` | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| `projects.create` | | | | ✔ | | | | | | | | | |
| `projects.update` | | | | ✔ | ✔ | | | | | | | | |
| `projects.approve` | | | ✔ | | | | | | | | | | |
| `projects.lifecycle` | | | ✔ | ✔ | ✔ | | | | | | | | |
| `projects.results_framework.manage` | | | | ✔ | ✔ | | ✔ | | | | | | |
| `projects.milestones.manage` | | | | ✔ | ✔ | | | | | | | | |
| `projects.team.manage` | ✔ | | | ✔ | | | | | | | | | |
| `projects.donors.manage` | | | | | | ✔ | | | | | | | |
| `projects.grants.manage` | | | | | | ✔ | | | | | | | |

### 9.3 Beneficiaries

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `beneficiaries.view` | | | ✔ | ✔ | ✔ | | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | |
| `beneficiaries.pii.view` | | | | | ✔ | | | | ✔ | ✔ | | | |
| `beneficiaries.sensitive.reveal` | | | | | ✔ | | | | ✔ | ✔ | | | |
| `beneficiaries.pii.export` | | | | | | | | | ✔ | | | | |
| `beneficiaries.register` | | | | | | | | | ✔ | ✔ | | | |
| `beneficiaries.update` | | | | | | | | | ✔ | ✔ | | | |
| `beneficiaries.void` | | | | | | | | | ✔ | | | | |
| `beneficiaries.consent.withdraw` | | | | | | | | | ✔ | ✔ | | | |
| `beneficiaries.criteria.manage` | | | | | | | ✔ | | | | | | |
| `beneficiaries.assess` | | | | | | | | | ✔ | ✔ | | | |
| `beneficiaries.enrolments.verify` | | | | | | | | | ✔ | ✔ | | | |
| `beneficiaries.enrolments.decide` | | | | ✔ | ✔ | | | | | | | | |

### 9.4 Delivery

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `distributions.view` | | | ✔ | ✔ | ✔ | | ✔ | ✔ | ✔ | ✔ | | | ✔ |
| `distributions.manage` | | | | ✔ | ✔ | | | | | | | | |
| `distributions.lifecycle` | | | | ✔ | ✔ | | | | | | | | |
| `distributions.receipts.record` | | | | | | | | | ✔ | ✔ | | | |
| `distributions.correct` | | | | | ✔ | | | | ✔ | | | | |
| `distributions.sessions.manage` | | | | | ✔ | | | | | ✔ | | | |

### 9.5 MEAL

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `meal.view` | | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | | | ✔ |
| `meal.library.manage` | | | | | | | ✔ | | | | | | |
| `meal.indicators.configure` | | | | | | | ✔ | | | | | | |
| `meal.targets.manage` | | | | | ✔ | | ✔ | | | | | | |
| `meal.values.manual` | | | | | | | ✔ | ✔ | | | | | |
| `meal.periods.submit` | | | | ✔ | ✔ | | ✔ | | | | | | |
| `meal.periods.approve` | | | ✔ | | | | | | | | | | |
| `meal.periods.reopen` | | | ✔ | | | | | | | | | | |
| `meal.visits.manage` | | | | | | | ✔ | ✔ | | | | | |

### 9.6 Feedback

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `feedback.create` | | | | ✔ | ✔ | | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | |
| `feedback.view` | | | | | ✔ | | | | | | ✔ | ✔ | |
| `feedback.sensitive.view` | | | | | | | | | | | ✔ | ✔ | |
| `feedback.manage` | | | | | | | | | | | ✔ | ✔ | |
| `feedback.contact.reveal` | | | | | | | | | | | ✔ | ✔ | |
| `feedback.restricted.view` | | | | | | | | | | | | ✔ | |
| `feedback.restricted.manage` | | | | | | | | | | | | ✔ | |
| `feedback.statistics.view` | | ✔ | ✔ | ✔ | ✔ | | ✔ | | | | ✔ | ✔ | ✔ |

### 9.7 Data quality & reports

| Permission | SA | AU | CD | PC | PM | GO | MM | MO | IM | FO | CF | CR | VW |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| `data_quality.view` | | | ✔ | ✔ | ✔ | | ✔ | ✔ | ✔ | ✔ | | | |
| `data_quality.resolve` | | | | | ✔ | | | | ✔ | ✔ | | | |
| `data_quality.merge` | | | | | | | | | ✔ | | | | |
| `data_quality.rules.manage` | ✔ | | | | | | | | ✔ | | | | |
| `reports.view` | | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| `reports.export` | | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | | | | |

### 9.8 Design notes

- **PM** has `beneficiaries.pii.view` and `reveal` because project managers resolve individual cases and contact households. Their scope is their project only.
- **FO** can register and verify, but never decide eligibility (SOD-1 by design: decide is PM/PC only).
- **CD** approves periods. **MM/PM/PC** submit them (SOD-2 is guaranteed by role design and also enforced in code).
- **CF/CR** see beneficiaries masked (to link a case) but have no PII view. Complainant contact is revealed separately.
- **VW** sees aggregates and distribution summaries without any personal data.
- **SA** is deliberately excluded from all programme and feedback data (SOD-8).

## 10. Demo accounts

Countries are placeholders until Q14 is decided (`CO-A`, `CO-B`, `CO-C`). Emails use the reserved `.example` domain. Passwords are set in the seeder configuration for the demo only and shown on the demo login page, never reused elsewhere.

| # | Account | Role @ scope |
|---|---|---|
| 1 | `admin@gri.example` | SA @ global |
| 2 | `auditor@gri.example` | AU @ global |
| 3 | `hq.director@gri.example` | CD @ HQ (whole organisation) |
| 4–6 | `cd.a@` / `cd.b@` / `cd.c@gri.example` | CD @ CO-A / CO-B / CO-C |
| 7–8 | `pc.a@`, `pc.b@gri.example` | PC @ CO-A, CO-B |
| 9–12 | `pm.a1@`, `pm.a2@`, `pm.b1@`, `pm.c1@gri.example` | PM @ one project each |
| 13 | `grants.hq@gri.example` | GO @ HQ |
| 14–15 | `meal.a@`, `meal.b@gri.example` | MM @ CO-A, CO-B |
| 16 | `mo.a1@gri.example` | MO @ FO-A1 |
| 17–18 | `im.a@`, `im.b@gri.example` | IM @ CO-A, CO-B |
| 19–21 | `fo.a1@`, `fo.a2@`, `fo.b1@gri.example` | FO @ FO-A1, FO-A2, FO-B1 |
| 22–23 | `cfm.a@`, `cfm.b@gri.example` | CF @ CO-A, CO-B |
| 24 | `psea.a@gri.example` | CR @ CO-A |
| 25 | `viewer@gri.example` | VW @ HQ |

Combined-role example: `pm.a1@` also holds `viewer` @ CO-A, to demonstrate multiple assignments.

## 11. Required tests

1. **Matrix tests:** for every permission, at least one role that has it succeeds and one that lacks it is denied, on the web and (where exposed) the API.
2. **Scope tests:** per module, an in-scope user sees records and an out-of-scope user gets empty lists, `404` in the API, and no contribution to KPI totals.
3. **Masking tests:** §5.1 columns per permission combination, on web props, API Resources and exports.
4. **SoD tests:** SOD-1 to SOD-8.
5. **Token tests:** ability ∩ permission (FR-API-3) for every ability in §7.
6. **Seeder test:** the seeded roles exactly match this matrix (the matrix is also stored as a PHP config array, and the test compares them).

## 12. Review and approval

| Version | Date | Reviewer | Decision |
|---|---|---|---|
| 0.1 | 2026-12-24 | Product owner | Reviewed |
| 1.0 | 2026-12-24 | Product owner | ✅ **Approved** |
