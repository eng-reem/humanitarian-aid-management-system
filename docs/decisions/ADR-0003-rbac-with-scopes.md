# ADR-0003 — Role-based access with office/project scopes

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
GRI users need access defined by **what they do** (role) and **where** (office, possibly including child offices, or specific projects). A user may hold different roles in different places (e.g. Project Manager of P-014, MEAL viewer for the whole country office). Complaint cases add a third dimension: **sensitivity**.

## Options considered
1. **Spatie permission with global roles only.** Cannot express "Project Manager *of P-014*".
2. **Spatie "teams" feature.** Scopes roles by one `team_id` column. That is a single dimension and cannot mix office- and project-level assignments cleanly.
3. **Spatie for role and permission definitions + a custom `role_assignments` table** (`user_id`, `role_id`, `scope_type` = global|office|project, `scope_id`, `valid_from`, `valid_to`).

## Decision
Option 3. Permissions are checked in three layers: Policies (actions), query scopes such as `visibleTo($user)` (lists, reports, exports), and Resources (field masking). Restricted complaint access is a dedicated permission that **System Administrators do not hold by default**.

## Consequences
- ✔ Realistic NGO access model. A strong portfolio talking point.
- ✔ Time-bound assignments support staff rotation (common in the sector).
- ✘ Custom code to maintain, so it needs thorough feature tests per module ("out-of-scope data is invisible").
- ✘ Scope resolution must be cached per request to avoid repeated queries.
