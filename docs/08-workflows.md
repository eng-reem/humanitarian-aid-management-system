# 08 — Workflows

| | |
|---|---|
| **Document status** | Draft v0.1, **awaiting product-owner review** |
| **Last updated** | 2026-12-24 |
| **Builds on** | [SRS v1.0](03-software-requirements-specification.md) · [Roles & Permissions v1.0](07-roles-and-permissions.md) · [Module catalogue](../project-management/modules.md) · ADR-0011 |
| **Feeds into** | Database design (status columns, history tables), Actions, API transition endpoints, tests |

---

## 1. Conventions

Every workflow in this document follows the same rules, so the implementation is uniform:

1. **States are stored as PHP enums** in a `status` column. Some workflows also keep a history table with every transition.
2. **One transition = one Action class** (e.g. `ActivateProject`). The web controller and the API controller both call it (ADR-0011).
3. **Guards** (preconditions) are checked inside the Action. A failed guard throws a domain exception with a stable **error code** (§12), shown as a message on the web and returned as `409` by the API.
4. **Who** is defined by a permission (doc 07). Scope always applies.
5. **Every transition is audited** (FR-CORE-10) and fires a **domain event** (`ProjectActivated`, …) that other modules and notifications can react to.
6. Transitions marked **reason** require a free-text reason, stored in the audit entry and in the history table where one exists.
7. **Derived flags** (e.g. *overdue*, *SLA breached*) are not states. They are computed from dates.

Notation in tables: **Action** = Action class · **Perm.** = permission · **API** = endpoint under `/api/v1` (— if not exposed in Release 1).

## 2. End-to-end flow (Release 1)

How the workflows connect, from planning to the dashboard:

```mermaid
flowchart LR
    G[Grant allocated] --> P[Project approved → active]
    P --> R[Household registered<br/>+ consent]
    R --> V[Enrolment verified]
    V --> D[Eligibility decided]
    D --> L[Distribution list generated]
    L --> X[Receipts recorded]
    X --> C[Distribution closed]
    D --> S[Session attendance]
    C --> I[Indicator values computed]
    S --> I
    F[Feedback case] --> I
    M[Monitoring visit] --> I
    I --> A[Period submitted → approved<br/>values snapshotted]
    A --> DB[Dashboards & donor exports]
    R -. nightly .-> Q[Data-quality checks]
    Q -. issues / duplicates .-> R
```

---

## 3. Project lifecycle (PRG)

```mermaid
stateDiagram-v2
    [*] --> pipeline : create
    pipeline --> approved : approve
    pipeline --> cancelled : cancel
    approved --> active : activate
    approved --> cancelled : cancel
    active --> closing : start closing
    closing --> closed : close
    cancelled --> [*]
    closed --> [*]
```

| From → To | Action | Perm. | Guards | Effects | API |
|---|---|---|---|---|---|
| — → `pipeline` | `CreateProject` | `projects.create` | Valid data, lead office is a country office | Code `GRI-<CO>-<YYYY>-<NNN>` generated | `POST /projects` |
| `pipeline → approved` | `ApproveProject` | `projects.approve` | ≥ 1 sector, dates valid | Notify the project team | `POST /projects/{id}/approve` |
| `approved → active` | `ActivateProject` | `projects.lifecycle` | ≥ 1 grant allocation **and** ≥ 1 location (`project_activation_requirements_not_met`) | Enrolment and distributions now allowed (PRG-R2) | `POST /projects/{id}/activate` |
| `active → closing` | `StartProjectClosing` | `projects.lifecycle` | — | No **new** enrolments or distributions. Existing ones can finish | `POST /projects/{id}/start-closing` |
| `closing → closed` | `CloseProject` | `projects.lifecycle` | No distribution `planned`/`in_progress`, no project period `submitted` (`project_has_open_work`) | Active enrolments → `exited` (reason `project_closed`). Project read-only (PRG-R7) | `POST /projects/{id}/close` |
| `pipeline/approved → cancelled` | `CancelProject` | `projects.approve` | **reason** | Allocations released | `POST /projects/{id}/cancel` |

Notes:
- `closed` and `cancelled` are final. A mistaken closure is corrected by a data fix through an audited administrative procedure, not by a user transition.
- A dates-outside-grant warning (PRG-R4) appears on create/update and activation. It never blocks.

---

## 4. Registration and enrolment (BEN)

### 4.1 Household record states

```mermaid
stateDiagram-v2
    [*] --> active : register (with consent)
    active --> consent_withdrawn : withdraw consent
    active --> void : void (reason)
    active --> merged : merged into survivor (DQ)
    merged --> active : merge reverted
    consent_withdrawn --> anonymised : retention job (R3)
```

| From → To | Action | Perm. | Guards | Effects | API |
|---|---|---|---|---|---|
| — → `active` | `RegisterHousehold` | `beneficiaries.register` | Consent recorded (FR-BEN-4). Exactly one head. Valid members | Duplicate check runs. Candidates created if the user continues with justification (FR-BEN-5). DQ on-save rules run | `POST /households` |
| `active → consent_withdrawn` | `WithdrawConsent` | `beneficiaries.consent.withdraw` | — | Pending enrolments cancelled. Active enrolments → `exited` (reason `consent_withdrawn`). Removed from distribution lists that are not started. Personal fields restricted to IM (BEN-R13) | `POST /households/{id}/consent-withdrawal` |
| `active → void` | `VoidHousehold` | `beneficiaries.void` | **reason**. No receipts recorded (`household_has_assistance`). Otherwise use a merge | Excluded from lists and figures | `POST /households/{id}/void` |
| `active → merged` | `MergeDuplicates` (DQM, §8.2) | `data_quality.merge` | See §9.2 | Pointer to the survivor | — |
| `consent_withdrawn → anonymised` | `AnonymiseHousehold` (job, R3) | system | Retention period elapsed | Personal fields irreversibly cleared | — |

Household **composition changes** (add/remove member, change head, move) are not state transitions. They are Actions (`AddHouseholdMember`, `RemoveHouseholdMember`, `ChangeHeadOfHousehold`, `MoveHousehold`) with history rows and the invariant "exactly one head" (BEN-R2).

### 4.2 Enrolment (two-step eligibility)

```mermaid
stateDiagram-v2
    [*] --> pending_verification : request enrolment
    pending_verification --> verified : verify ✓
    pending_verification --> not_verified : verify ✗
    not_verified --> pending_verification : re-request
    verified --> eligible : decide eligible
    verified --> ineligible : decide ineligible
    ineligible --> pending_verification : review requested (reason)
    eligible --> exited : exit
    pending_verification --> cancelled : cancel
    verified --> cancelled : cancel
```

`eligible` is the "enrolled" state. Only `eligible` enrolments can appear on distribution lists and in attendance.

| From → To | Action | Perm. | Guards | Effects | API |
|---|---|---|---|---|---|
| — → `pending_verification` | `RequestEnrolment` | `beneficiaries.register` or `beneficiaries.update` | Project `active`. Household area within project locations. Consent not withdrawn. No open enrolment in the same project (`enrolment_not_allowed` + detail) (FR-BEN-9) | Vulnerability score computed if criteria exist | `POST /enrolments` |
| `pending_verification → verified / not_verified` | `VerifyEnrolment` | `beneficiaries.enrolments.verify` | Note required for ✗ | Verifier recorded | `POST /enrolments/{id}/verify` |
| `verified → eligible / ineligible` | `DecideEligibility` | `beneficiaries.enrolments.decide` | **Decider ≠ verifier** (SOD-1, `separation_of_duties_violation`). **reason** for ineligible | Notify the verifier. `eligible` fires `BeneficiaryEnrolled` | `POST /enrolments/{id}/decide` |
| bulk of the above | `DecideEligibilityInBulk` | same | Same guards per item. Partial success reported per item | One audit entry per enrolment | `POST /enrolments/bulk-decide` |
| `ineligible → pending_verification` | `RequestEligibilityReview` | `beneficiaries.update` | **reason** | New verification cycle | — |
| `eligible → exited` | `ExitEnrolment` | `beneficiaries.update`, or system | Exit reason: `completed`, `moved`, `deceased`, `no_longer_eligible`, `consent_withdrawn`, `project_closed` | Removed from future lists | — |
| `pending/verified → cancelled` | `CancelEnrolment` | `beneficiaries.update` | **reason** | — | — |

---

## 5. Distribution (DLV)

### 5.1 Distribution

```mermaid
stateDiagram-v2
    [*] --> draft : create
    draft --> planned : generate list
    planned --> planned : regenerate / edit list
    planned --> in_progress : start
    in_progress --> closed : close
    draft --> cancelled : cancel
    planned --> cancelled : cancel
```

| From → To | Action | Perm. | Guards | Effects | API |
|---|---|---|---|---|---|
| — → `draft` | `CreateDistribution` | `distributions.manage` | Project `active`. Date within project period (DLV-R6). Site active | — | `POST /distributions` |
| `draft → planned` | `GenerateDistributionList` | `distributions.manage` | Entitlement rule defined | Recipients from **eligible** enrolments (minus consent-withdrawn). Entitlements calculated and stored (DLV-R3) | `POST /distributions/{id}/generate-list` |
| `planned → planned` | `GenerateDistributionList` / `AddRecipient` / `RemoveRecipient` | `distributions.manage` | Regenerate only if no receipts exist. Add/remove with **reason**. Only eligible recipients | List updated | `POST /distributions/{id}/generate-list` |
| `planned → in_progress` | `StartDistribution` | `distributions.lifecycle` | List not empty | Receipts can now be recorded | `POST /distributions/{id}/start` |
| `in_progress → closed` | `CloseDistribution` | `distributions.lifecycle` | Every recipient has a status, **or** the remaining ones are set to `absent` in the same action (confirmation) | List and receipts locked (DLV-R5). `DistributionClosed` event → indicator recalculation | `POST /distributions/{id}/close` |
| `draft/planned → cancelled` | `CancelDistribution` | `distributions.lifecycle` | **reason**. No receipts | — | `POST /distributions/{id}/cancel` |

### 5.2 Recipient receipt status

```mermaid
stateDiagram-v2
    [*] --> listed
    listed --> received
    listed --> received_by_proxy
    listed --> absent
    listed --> refused
    listed --> removed : removed before start (reason)
```

| Transition | Action | Perm. | Guards | API |
|---|---|---|---|---|
| `listed → received / received_by_proxy / absent / refused` | `RecordReceipt` | `distributions.receipts.record` | Distribution `in_progress`. One receipt per recipient (DLV-R2, DB unique, `receipt_already_recorded`). Proxy name and relationship required for proxy (DLV-R4). Quantity below entitlement needs a **reason** | `POST /distributions/{id}/receipts` |
| bulk | `RecordReceiptsInBulk` | same | ≤ 500 items. Idempotent per `client_reference` (FR-DLV-7). Per-item result | `POST /distributions/{id}/receipts/bulk` |
| any status after closure | `CorrectReceipt` | `distributions.correct` | Distribution `closed`. **reason** | — |

### 5.3 Activity session

| From → To | Action | Perm. | Guards | API |
|---|---|---|---|---|
| — → `scheduled` | `ScheduleSession` | `distributions.sessions.manage` | Project `active`, activity belongs to the project | `POST /activity-sessions` |
| `scheduled` (attendance editable) | `RecordAttendance` | `distributions.sessions.manage` | Only **eligible** individuals of the project | `PUT /activity-sessions/{id}/attendance` |
| `scheduled → completed` | `CompleteSession` | `distributions.sessions.manage` | Attendance recorded | — |
| `scheduled → cancelled` | `CancelSession` | `distributions.sessions.manage` | **reason** | — |
| attendance after `completed` | `CorrectAttendance` | `distributions.correct` | **reason** | — |

---

## 6. MEAL

### 6.1 Indicator version

```mermaid
stateDiagram-v2
    [*] --> draft : configure
    draft --> active : activate
    active --> locked : first period approved
    locked --> superseded : new version activated
    active --> superseded : new version activated
```

| From → To | Action | Perm. | Guards |
|---|---|---|---|
| — → `draft` | `ConfigureIndicatorVersion` | `meal.indicators.configure` | Configuration validated by its source(s) (FR-MEL-3) |
| `draft → active` | `ActivateIndicatorVersion` | `meal.indicators.configure` | Valid preview. Only one active or locked version per project indicator |
| `active → locked` | system, on period approval | — | MEL-R7: no further edits |
| `active/locked → superseded` | `ActivateIndicatorVersion` (new one) | `meal.indicators.configure` | Applies from a chosen start period onwards. Past approved values untouched |

### 6.2 Project reporting period

**Clarification of FR-MEL-7:** the **calendar** of monthly periods is organisation-wide (MEL-R9), but the **approval status** is held **per project per period**, because each project's values are reviewed and approved separately. (MEL-R9 updated accordingly.)

```mermaid
stateDiagram-v2
    [*] --> open
    open --> submitted : submit
    submitted --> open : return (reason)
    submitted --> approved : approve
    approved --> reopened : reopen (reason)
    reopened --> submitted : submit
```

| From → To | Action | Perm. | Guards | Effects |
|---|---|---|---|---|
| `open → submitted` | `SubmitReportingPeriod` | `meal.periods.submit` | Period month has ended. Required manual values entered (`period_incomplete`) | Values recalculated. Notify approvers |
| `submitted → open` | `ReturnReportingPeriod` | `meal.periods.approve` | **reason** | Notify the submitter |
| `submitted → approved` | `ApproveReportingPeriod` | `meal.periods.approve` | **Approver ≠ submitter** (SOD-2) | Values and configuration version **snapshotted** (immutable). Active indicator versions → `locked` |
| `approved → reopened` | `ReopenReportingPeriod` | `meal.periods.reopen` | **reason** | New value version on resubmission. The old snapshot is kept |
| `reopened → submitted` | `SubmitReportingPeriod` | `meal.periods.submit` | as above | — |

### 6.3 Monitoring visit and action items

| Record | States | Transitions and rules |
|---|---|---|
| Monitoring visit | `draft → completed` | `CompleteMonitoringVisit` (`meal.visits.manage`): requires date, team and ≥ 1 finding or "no findings". Completed visits are read-only except action items |
| Action item | `open → in_progress → done`, or `cancelled` | Owner and due date required (MEL-R6). The owner or `meal.visits.manage` updates the status. **Overdue** is a derived flag, and notifies the owner daily until done |

---

## 7. Feedback & complaints (CFM)

### 7.1 Case lifecycle

```mermaid
stateDiagram-v2
    [*] --> received : intake
    received --> acknowledged : acknowledge
    acknowledged --> in_progress : assign
    acknowledged --> referred : refer
    in_progress --> referred : refer
    referred --> in_progress : referral outcome received
    in_progress --> resolved : resolve
    referred --> resolved : resolve
    resolved --> closed : close
    resolved --> in_progress : not satisfied
    closed --> in_progress : reopen (≤ 30 days, reason)
```

| From → To | Action | Perm. | Guards | Effects | API |
|---|---|---|---|---|---|
| — → `received` | `RegisterFeedbackCase` | `feedback.create` | Valid channel/category. Anonymous allowed | Reference `CFM-<CO>-<YYYY>-<NNNNN>`. Sensitivity auto-set (SEA/fraud → `restricted`, CFM-R2). SLA due dates computed (CFM-R5) | `POST /feedback-cases` |
| `received → acknowledged` | `AcknowledgeCase` | `feedback.manage` (restricted: `feedback.restricted.manage`) | — | Acknowledgement SLA met or breached | — |
| `acknowledged → in_progress` | `AssignCase` | same | Assignee not among concerned staff (SOD-3, `assignee_concerned_by_case`). Restricted cases: assignee holds `feedback.restricted.view` | Notify the assignee | — |
| `→ referred` | `ReferCase` | same | Referral target and complainant consent to refer recorded | Notify the referral focal point | — |
| `referred → in_progress` | `RecordReferralOutcome` | same | Outcome text | — | — |
| `→ resolved` | `ResolveCase` | same | Resolution summary | Resolution SLA evaluated | — |
| `resolved → closed` | `CloseCase` | same | "Complainant informed" yes/no (+ reason if no) (CFM-R6) | `FeedbackCaseClosed` event | — |
| `resolved → in_progress` | `ReopenCase` | same | Complainant not satisfied, **reason** | — | — |
| `closed → in_progress` | `ReopenCase` | same | ≤ 30 days after closure, **reason** | SLA restarts for resolution | — |

### 7.2 Sensitivity (independent of status)

| Change | Who | Rule |
|---|---|---|
| raise (`normal → sensitive → restricted`) | Any user with `feedback.manage` or `feedback.restricted.manage` | Always allowed. Logged |
| lower | `feedback.restricted.manage` only | **reason**. Logged. Never automatic |
| automatic | system | Category SEA or fraud → `restricted` at intake or on recategorisation |

### 7.3 SLA (derived, not states)

Due dates come from priority and sensitivity (CFM-R5 defaults), counted in **working days** using the country's weekend (FR-CFM-8). A scheduled job marks cases **due soon** (≤ 1 working day) and **breached**, and notifies the assignee and the CFM officers of the scope. Restricted-case notifications go only to restricted focal points.

---

## 8. Data quality (DQM)

### 8.1 Issue lifecycle

```mermaid
stateDiagram-v2
    [*] --> open : rule fires
    open --> in_progress : take
    open --> resolved : condition no longer holds
    in_progress --> resolved : condition no longer holds
    open --> accepted : accept (justification)
    in_progress --> accepted : accept (justification)
    resolved --> open : rule fires again
```

| Transition | By | Rule |
|---|---|---|
| `→ open` | system (on save or nightly) | One open issue per rule × record. A recurrence reopens the existing issue (DQM-R4) |
| `open → in_progress` | `data_quality.resolve` | Sets the owner |
| `→ resolved` | **system** | The next check finds the condition gone, because the record was corrected through its own module (DQM-R1) |
| `→ accepted` | `data_quality.resolve` | Justification required. An accepted issue is not reopened unless the record changes again |

### 8.2 Duplicate candidate

```mermaid
stateDiagram-v2
    [*] --> pending : candidate detected
    pending --> merged : merge
    pending --> dismissed : not a duplicate
    merged --> reverted : revert merge
    reverted --> pending
```

| Transition | Action | Perm. | Rule |
|---|---|---|---|
| `pending → merged` | `MergeDuplicates` | `data_quality.merge` | The user chooses the survivor and per-field values. Enrolments, receipts, attendance and cases are re-linked to the survivor. The other record → `merged` with a pointer. **Guard:** both records are not enrolled in the same project with receipts in the same distribution (`merge_conflict`), which must be corrected first |
| `pending → dismissed` | `DismissDuplicateCandidate` | `data_quality.merge` | The pair is never proposed again |
| `merged → reverted` | `RevertMerge` | `data_quality.merge` | **reason**. Restores links from the merge log. Possible only if no new assistance was recorded on the survivor that depends on the merged links (`merge_not_reversible`) |

---

## 9. Access workflows (CORE)

| Record | States | Rules |
|---|---|---|
| User account | `active ↔ deactivated` | `core.users.manage`. Deactivation ends sessions and revokes tokens (FR-CORE-5). Never deleted (CORE-R1) |
| Role assignment | `scheduled → active → expired`, or `ended` | Derived from `valid_from`/`valid_to`. `core.roles.assign` (or `projects.team.manage` for team roles, SOD-7). No self-assignment (SOD-5). Privileged grants notify (SOD-6) |
| API token | `active → expired` / `revoked` | Created by the owner (abilities ⊆ owner's, expiry ≤ 365 days). Revoked by the owner or `core.tokens.revoke_any`, or automatically on user deactivation |

---

## 10. Later releases (outline)

| Workflow | States | Release |
|---|---|---|
| Import batch (DCS) | `uploaded → validated → committed` (or `rejected`), `committed → rolled_back` | R2 |
| Form version (DCS) | `draft → published → retired` | R2 |
| Budget version (FIN) | `draft → approved → superseded` | R2 |
| Purchase request (SCM, CORE Approvals) | `draft → submitted → department_approved → finance_reviewed → approved` (or `rejected` / `returned`) → `ordered → received → closed` | R3 |

## 11. Notifications triggered by workflows

| Event | Recipients |
|---|---|
| Project approved / activated / closing | Project team |
| Enrolment decided | Verifier |
| Distribution closed | Project manager, MEAL officers of the project |
| Period submitted | Approvers in scope |
| Period returned / approved | Submitter |
| Action item assigned / overdue | Owner |
| Case assigned / SLA due soon / breached | Assignee and CFM officers (restricted: focal points only) |
| DQ issue assigned | Owner |
| Privileged role granted | Country director of the scope / HQ (SOD-6) |

## 12. Business-rule error codes

Returned as `code` with `409` in the API, and as translated messages on the web. Codes are stable once published (FR-API-5).

| Code | Raised by |
|---|---|
| `invalid_state_transition` | Any transition from a state that does not allow it |
| `project_activation_requirements_not_met` | `ActivateProject` |
| `project_has_open_work` | `CloseProject` |
| `project_not_active` | Enrolment, distribution and session creation |
| `enrolment_not_allowed` | `RequestEnrolment` (detail: `location_outside_project`, `consent_withdrawn`, `already_enrolled`) |
| `separation_of_duties_violation` | `DecideEligibility`, `ApproveReportingPeriod`, approvals |
| `household_has_assistance` | `VoidHousehold` |
| `receipt_already_recorded` | `RecordReceipt` |
| `recipient_not_eligible` | `AddRecipient`, `RecordAttendance` |
| `distribution_locked` | Edits after closure without the correct permission |
| `period_incomplete` | `SubmitReportingPeriod` |
| `period_locked` | Manual value entry in an approved period |
| `indicator_version_locked` | Editing a locked version |
| `assignee_concerned_by_case` | `AssignCase` |
| `reopen_window_expired` | `ReopenCase` after 30 days |
| `merge_conflict` / `merge_not_reversible` | `MergeDuplicates` / `RevertMerge` |
| `grant_over_allocated` | Allocation create/update (returned as `422` validation, FR-PRG-3) |

## 13. Review and approval

| Version | Date | Reviewer | Decision |
|---|---|---|---|
| 0.1 | 2026-12-24 | Product owner | *Pending* |
