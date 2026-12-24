# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project will use [Semantic Versioning](https://semver.org/) once application releases begin.

## [Unreleased]

### Added — 2026-12-25 · Donors and grants
- `donors`, `grants` (donor reference, amount, ISO currency and shekel rate, period, status, conditions, managing office), `grant_allocations` (grant × project, unique) and `grant_reports` (type, due date, sent date and by whom). Existing free-text donor names become donor records; `projects.donor_name` stays as an optional fallback.
- `ManageGrants` action shared by web and API: allocations never exceed the grant (row lock), amount not below allocated, currency fixed once allocated, closed grants and closed/cancelled projects locked, the last grant of an active project cannot be removed. Funding summary per project (funded, gap, share, period warning, FR-PRG-8).
- Activating a project now needs at least one allocation (FR-PRG-7). Project list filter by donor (FR-PRG-12).
- Pages: grants list with deadlines panel, grant details (allocations, reports, mark as sent), grant form, donors page; funding section on the project page and in the printable report.
- Role `grants_officer` with `projects.donors.manage` and `projects.grants.manage` (doc 07); demo account `grants.hq@gri.example`. Grant visibility: managing office in scope or funds a project in scope (doc 07 §4).
- API: `GET/POST /donors`, `GET/PATCH /donors/{id}`, `GET/POST /grants`, `GET/PATCH /grants/{id}`, `GET/POST /grants/{id}/allocations`; Postman folder.
- Morning digest: donor reports due in 7 days, due today or late.
- Demo data: 8 fictional donors, 8 grants in five currencies, allocations from each project budget, quarterly reports (one sent late, one late, one due this week).
- Tests: 117 passing.

### Added — 2026-12-25 · Household members
- `household_members` (sex, birth year, relationship, disability, chronic illness, pregnant or breastfeeding, left date and reason); the head is a member kept in step with the household's head fields. Migration backfills the head of every existing household.
- Counts computed from the members living in the household when the list is complete (`members_recorded`); typed counts kept for households registered without a list, with a data-quality check and a "list is complete" step.
- Registration form: one row per member, counts shown live. Household page: add, correct, record leaving (no deletion), make another member head (relationships re-labelled when a son or daughter takes over).
- Same controller and rules for the web and the API (`/api/v1/households/{id}/members`). Names masked like the head's; erased on consent withdrawal (birth years rounded). Member changes in the household history.
- Demo data: plausible families (both parents at least 20 at the first birth, no repeated names), 12% counts-only, births, departures and two head changes after a death.
- Tests: 110 passing.

### Added — 2026-12-24 · Two-step sign-in
- TOTP with an authenticator app (`pragmarx/google2fa`, QR by `bacon/bacon-qr-code`): settings page (scan, confirm, 8 recovery codes shown once, renew, turn off), all with the current password.
- Sign-in challenge after the password (code or recovery code; 5 tries then a pause; expires after 5 minutes; a code is accepted only once). API tokens for 2FA accounts need `code`.
- Required for `system_admin`, `cfm_officer`, `cfm_focal_point_restricted` when `AID_ENFORCE_2FA` is on (docs/07 §8); `RequireTwoFactor` middleware sends them to set it up. Off in the local demo.
- Administrator reset for a lost phone (not for oneself), audited as privileged. Users list shows who has it on. Settings menu translated.
- SRS FR-API-12 and the architecture document updated: 2FA accounts get API tokens with a code instead of being refused.
- Tests: 102 passing.

### Changed — 2026-12-24 · Hardening
- Performance: the duplicates review and the follow-up surveys list no longer run one query per row (49 → 19 and 36 → 17 queries); `SurveyResults::fromCollection`.
- Security: public registration closed (routes removed, links removed, tests updated); `SecurityHeaders` middleware on web and API; route audit found every route checks permission (enrolment decisions inside the action).
- Content-Security-Policy with a per-response nonce for Ziggy's inline route list; fonts self-hosted via `@fontsource` (no more fonts.bunny.net).
- Tests: 95 passing (query-count guard, headers, CSP).

### Added — 2026-12-24 · Offline distribution
- `GET distributions/{d}/offline` (pack for the user's offices, audited) and `POST distributions/{d}/offline/sync` (up to 500 receipts, idempotent through `distribution_recipients.offline_ref`, channel `offline`, time clamped between list creation and now, per-item results).
- `Distributions/Offline.vue`: local queue in the browser, online/offline state, auto-send on reconnect, cash code check against salted SHA-256 hashes, list of refused receipts, clear device. `public/sw.js` caches built files and this page only.
- Tests: 92 passing.

### Added — 2026-12-24 · Partner coordination
- New **Coordination** module: `households.coordination_hash` (HMAC-SHA256 of the normalised ID number with the shared `AID_COORDINATION_KEY`, separate from the internal blind index), `partner_imports`, `partner_assistance`.
- Export (`id_hash, assistance_type, assisted_on`) and import with validation; matching by hash; overlaps in the last 90 days; option on list generation to leave out households a partner assisted with the same type within `AID_COORDINATION_WINDOW_DAYS` (30). All exchanges audited. Permission `coordination.manage`.
- Anonymisation now also erases the shelter name and the coordination hash. Tests: 89 passing.

### Added — 2026-12-24 · Data protection
- `AnonymiseHousehold` (consent withdrawn or retention): erases personal fields, removes unserved list places, undecided enrolments, pending follow-up calls and open duplicate checks; keeps statistics and anonymous delivery records. Audited without personal data. Permission `beneficiaries.erase` (project manager, admin).
- `aid:retention` (daily 03:00, `--dry-run`): households out of every project for `AID_RETENTION_MONTHS` (default 24), and complainant contacts of complaints closed that long ago.
- Household page: erase form (type the reference to confirm) and banner; history entry; anonymised households cannot be edited, revealed or found by the lookup. Data quality page: retention card.
- Fixed: translations replaced only the first occurrence of a placeholder. Tests: 86 passing.

### Added — 2026-12-24 · Project targets
- `project_targets` table and indicator catalogue in `config('aid.indicators')` (6 counts, 3 percentages). `ProjectIndicators` calculates progress project-wide from the start; "on track" means within 10 points of the time passed.
- Set targets on the project page (project editors; not for closed or cancelled projects); progress panel on the project page and in the donor report; `project.targets_updated` audit with before and after.
- Demo: targets for active projects, complaints linked to projects. Tests: 84 passing.

### Added — 2026-12-24 · Area served by a distribution
- `distributions.target_governorate` and `target_localities` (validated: accessible governorates only, localities inside the governorate). List generation uses them by default; the API `governorate` parameter still overrides.
- Distribution page shows the area and warns when listed households have moved out of it.
- Demo rounds now serve the governorate of their distribution point. Tests: 82 passing.

### Added — 2026-12-24 · Help desk lookup and household history
- `/lookup` (permission `beneficiaries.lookup`: PM, field officer, CFM officer, focal point): search by phone, ID number or HH reference; shows eligibility, upcoming distributions, recent receipts, open complaints; resend cash code and record a complaint from the card. Out-of-scope matches show only the office to refer to. Searched values are not logged; throttled to 30 per minute.
- Household timeline on the household page, built from existing records; restricted complaints appear only for users who may see them.
- Demo round titles are now Arabic. Tests: 79 passing.

### Added — 2026-12-24 · Post-distribution monitoring
- New **Monitoring** module: random sample per distribution (one survey per round), interview list per field office, 8-question coded questionnaire with phone or visit, up to 3 attempts, declined calls, close survey. Opening an interview logs that the contact was viewed.
- "Asked to pay" creates a restricted `fraud` case (channel `monitoring_call`) linked to the household; results show only the count.
- Results: response rate, received in full, quality, waiting time, safety, information channel, complaint awareness, satisfaction. New section in the project report. Alert to field offices when a sample is drawn.
- Permissions `monitoring.view`, `monitoring.manage`, `monitoring.collect`. Demo data: about 30 surveys and 400+ interviews. Tests: 76 passing.

### Added — 2026-12-24 · Excel import and warehouse management
- Household import from CSV (Excel "CSV UTF-8"): template with Arabic headers, Arabic or English values, row-by-row validation with the registration form's own rules, duplicate hold-back (existing households and repeated rows), review page, confirm or discard, 24-hour expiry. Issues store row, column and message only; parsed rows are encrypted and erased after use. Audited.
- Arabic validation messages (`lang/ar/validation.php`) for all forms.
- Warehouses: create, edit, close and reopen (`inventory.warehouses.manage`, project managers and admins). Closing requires zero stock and no planned or running distribution.
- Tests: 73 passing.

### Added — 2026-12-24 · Warehouses and stock
- New **Inventory** module: items (food parcel, hygiene kit) with minimum stock, warehouses per field office, append-only stock ledger (receipt, dispatch, return, loss, adjustment). Every change locks the warehouse row; balances can never go below zero.
- Distribution page: stock panel (needed, sent, handed over, still to send) and "send from warehouse". Receipts cannot exceed what was sent; uncollected units return automatically when the distribution closes.
- Warehouse list and ledger pages, CSV export, `warehouse_keeper` role (field office), permissions `inventory.view` / `inventory.manage`, low-stock alert in the 07:00 digest.
- Demo data: four warehouses and keepers, goods received notes, dispatches, returns and losses. Tests: 70 passing.

### Changed — 2026-12-24 · Name, logo and MySQL
- The system is now called **Aid Tracker** (نظام متابعة المساعدات). Renamed everywhere: app name, `config/aid.php` and `config/aid_geo.php` (config keys `aid.*`), env keys `AID_DATA_KEY`, `AID_BLIND_INDEX_KEY`, `AID_SMS_*`, commands `aid:keys` and `aid:daily-alerts`, tests in `tests/Feature/AidTracker`, shared Vue components in `components/shared`, Postman files, docs. Existing `.env` files must rename `HMIS_*` keys to `AID_*`.
- New fictional logo for Global Relief Initiative (shelter roof, heart, open hands): sidebar, login page, favicon, and `public/gri-logo.svg` with the full name.
- Local database moved from SQLite to MySQL (XAMPP MariaDB 10.4), database `aid_tracker`, so it can be opened in phpMyAdmin. Tests keep using in-memory SQLite.
- Login page lists the seeded demo accounts (local environment only; click to fill).

### Added — 2026-12-24 · Map and project report
- Map page (`/map`, `reports.view`): approximate locality centre points (`config/aid_geo.php`), current vs origin view, layers for households, share in tents and coverage; small-count suppression (< 3). New npm dependency: `leaflet`.
- Project results report (`/projects/{id}/report`): period filter, disaggregated reach, delivery by modality, governorate and month, round completion rates, feedback summary (restricted cases as one number), print stylesheet for A4 / PDF. Viewing is audited.
- Tests: 66 passing.

### Added — 2026-12-24 · Text messages and staff alerts
- New **Messaging** module: Arabic SMS templates (distribution notice, cash code), bulk send per distribution (skips no phone / opted out / already sent), resend code to one household (limit 3, audited), queued job `SendSmsBatch`, `SmsGateway` interface with a log-only driver (`AID_SMS_DRIVER=log`) that masks the phone and hides codes, message log page, household SMS opt-out.
- Staff in-app notifications (database channel) with a bell and a notifications page: feedback assigned, restricted/urgent case received, new duplicates, and `aid:daily-alerts` (scheduled 07:00): overdue cases, enrolments waiting > 3 days, cash codes expiring within 2 days.
- Demo data: SMS history for every past round. Tests: 64 passing.

### Added — 2026-12-24 · User management and data quality
- **Users** (`core.users.manage`): list with filters, create, edit, reset password, deactivate/reactivate. Role must fit the office type; you cannot deactivate or demote yourself; the last active administrator cannot be removed; privileged grants (`system_admin`, `cfm_focal_point_restricted`) flagged in the audit log (SOD-6).
- Deactivated accounts cannot sign in; open sessions end at the next request; API tokens are revoked (401 `account_inactive`).
- New **DataQuality** module: nightly and on-demand duplicate scan across all offices (same ID 60, same phone 40, same normalised Arabic name with birth year ±1 = 30), Arabic name normaliser (hamza forms, ta marbuta, alef maqsura, diacritics, "عبد"/"أبو" spacing, "ال"); review screen side by side with "received the same distribution" warning; keep one / not a duplicate / undo. Confirmed duplicates get status `duplicate` and are excluded from lists and counts.
- Data-quality checks page with drill-down links (`/households?issue=…`). Permissions `data_quality.view` and `data_quality.review`.
- Demo data: 12 re-registrations with spelling variants after displacement, some incomplete records, some reviewed pairs. Tests: 61 passing.

### Added — 2026-12-24 · Feedback & complaints, Excel exports
- New **Feedback** module: cases with channel, category, priority, three sensitivity levels (normal / sensitive / restricted), anonymous intake, encrypted contact details and description, due dates in working days (Friday weekend), assignment (never to the staff member concerned), referral, notes timeline, resolution, closure with "complainant informed", reopen with reason.
- Restricted cases (fraud, SEA) are visible only to `cfm_focal_point_restricted`, hidden from admins; every view is logged. Statistics show them as counts only.
- `POST /api/v1/feedback-cases` (ability `feedback:create`): intake only, tokens cannot read cases.
- Roles `cfm_officer` and `cfm_focal_point_restricted`; permissions `feedback.*`, `reports.export`, `beneficiaries.pii.export`.
- CSV exports (UTF-8 BOM for Excel, formula-injection safe, streamed): households with current filters, distribution recipient lists, case register. No phone, ID or redemption codes; names only with personal-data export permission; every export audited.
- Dashboard feedback section; demo data with 140 fictional cases. Tests: 55 passing.

### Added — 2026-12-24 · Displacement
- Each household now records its original residence and its current (displacement) location: governorate, locality, shelter type, shelter name and date of displacement. Inaccessible governorates (Rafah) are allowed as origin only (`aid.inaccessible_governorates`).
- Being displaced (+10) and living in a tent or collective centre (+5) raise the vulnerability score.
- Distribution lists can target households currently living in one governorate (web and `POST /api/v1/distributions/{id}/generate-list` with `governorate`).
- Household filters by current governorate, origin and displacement status. Dashboard: displaced households, households in tents, origin vs current chart.

### Changed — 2026-12-24 · Middle Area governorate
- Deir al-Balah is a locality of the **Middle Area** governorate (with Nuseirat, Bureij, Maghazi, Zawaida, Al-Musaddar, Wadi al-Salqa). The Rafah field office was removed from the demo data; demo households (360, about 84% displaced) are served by the office of their current governorate. Tests: 48 passing.

### Changed — 2026-12-24 · Gaza Strip context
- Gaza governorates and localities (dependent selects), ILS as the fixed currency, Palestinian mobile and 9-digit ID validation, `GZ` reference prefix, Gaza demo dataset.

### Added — 2026-12-24 · Release 1 MVP (code)
- Laravel 12 + Inertia 2 + Vue 3 application, modular monolith in `app/Modules` (Core, Organisation, Programmes, Beneficiaries, Distributions, Reporting).
- Projects with lifecycle and guards. Households with encrypted phone and ID, blind-index search and duplicate detection, masking and logged reveal. Two-step eligibility with separation of duties.
- Distributions of food parcels, hygiene kits and cash with unique redemption codes, printable vouchers, a code redemption point, list-based receipts and close/lock.
- Live dashboard (KPIs, monthly chart, governorates, project coverage). Audit log. Arabic/English with RTL.
- REST API `/api/v1` (Sanctum tokens with abilities) and a Postman collection.
- Synthetic demo seeder (through Actions, fixed seed) and 43 Pest tests.

### Added — 2026-12-24 · Phase 0, review round 6
- **08 Workflows** draft v0.1: state machines, guards, permissions, effects and API endpoints for every Release 1 workflow; notifications; business-rule error codes.

### Changed — 2026-12-24 · Phase 0, review round 6
- **07 Roles & Permissions → v1.0 approved.**
- MEL-R9 clarified (approval status per project per period).

### Added — 2026-12-24 · Phase 0, review round 5
- **07 Roles & Permissions** draft v0.1: scopes and scope anchors, 63 permissions, 13 roles, role × permission matrix, personal-data visibility, separation of duties, API token abilities, demo accounts, required tests.

### Changed — 2026-12-24 · Phase 0, review round 5
- **03 SRS → v1.0 approved.**
- Business rules CORE-R8 and CORE-R9 added.

### Added — 2026-12-24 · Phase 0, review round 4
- **03 Software Requirements Specification** draft v0.1: 152 FRs (Release 1 in detail, later releases summarised), REST API requirements and endpoint catalogue, 42 NFRs (security, privacy, performance, availability, usability, accessibility, localisation, maintainability, compatibility), data rules, external interfaces, demo dataset spec, acceptance scenarios, generated traceability matrix.
- Git repository initialised (`main`).

### Changed — 2026-12-24 · Phase 0, review round 4
- **02 Business Requirements → v1.0 approved.**
- All ADRs (0001–0011) → **Accepted**.
- Open questions Q2, Q3, Q5–Q13, Q15–Q26 resolved as recommended. Q14 and Q8b remain open.
- Business rules updated: BEN-R7 (two-step eligibility), new BEN-R12 (vulnerability scoring), new BEN-R13 (consent withdrawal), CFM-R5 (SLA defaults, working days), new MEL-R9 (monthly periods).

### Added — 2026-12-24 · Phase 0, review round 3
- **02 Business Requirements** draft v0.1: stakeholders and needs, cross-cutting requirements (access, data protection, audit, data quality, language, integration), requirements per module with MoSCoW priority and release, reporting needs, Release 1 summary, decision points Q22–Q26.

### Changed — 2026-12-24 · Phase 0, review round 3
- ADR-0002 (rev. 2) and ADR-0011 → **Accepted**.

### Changed — 2026-12-24 · Phase 0, review round 2 (hybrid web + REST API)
- **ADR-0002 revision 2**: hybrid architecture. Inertia web app (session auth) + versioned REST API `/api/v1` (Sanctum tokens, API Resources, OpenAPI, Postman), one backend. File renamed to `ADR-0002-hybrid-web-and-api.md`.
- Architecture v0.3: delivery-channel diagram, web vs API flows and authentication, REST conventions, API scope per module, token abilities, Laravel concepts to learn, API and parity testing, module folder layout with `Http/Web` and `Http/Api/V1`.
- Roadmap v0.2: API learning path (Projects reference slice in 10 steps), API work per phase. The external API is no longer deferred to Phase 7.
- Technology stack: Fortify, Sanctum 4, spatie/laravel-query-builder 7, OpenAPI generator (Scramble recommended), Postman.
- Open questions Q18–Q21 added. Backlog API epics added. Business Requirements postponed until the architecture is approved.

### Added — 2026-12-24 · Phase 0, review round 2
- ADR-0011: shared application layer (FormRequests, Policies, Actions, Query classes, FieldAccess) for web and API controllers. *Proposed*.

### Changed — 2026-12-24 · Phase 0, review round 1
- Recorded approval of the overall direction and module organisation. ADRs remain *Proposed*.
- Vision v0.2: real geography with fictional operations (Q1), HR scope confirmed (Q4), indicators from multiple data sources, dashboards on real data only.
- Modules v0.2: multi-country GEO model; MEL indicator engine with pluggable data sources; field-level protection rules (BEN-R10/R11, CFM-R8); no-mock-data rules (RPT-R5–R7).
- Architecture v0.2: verified versions (Laravel 13, PHP 8.4, Inertia 3, Pest 5); new §9 data protection (field classes, key separation, HKDF-derived HMAC blind indexes, FieldAccess service); new §10.1 indicator engine.
- ADR-0006 revised; ADR-0007 and ADR-0002 updated.
- Open questions: Q1 and Q4 resolved; Q2 rewritten with analysis; Q14–Q17 added.

### Added — 2026-12-24 · Phase 0, review round 1
- `docs/13-development-environment.md`: version and environment assessment (no local changes made).
- ADR-0009 (platform versions) and ADR-0010 (indicator data sources), both *Proposed*.

### Added — 2026-12-24 · Phase 0 (Discovery & Design)
- Repository skeleton: `README.md`, `CHANGELOG.md`, `.gitignore`, `.gitattributes`.
- Documentation structure under `docs/`, with an index and a status for each document.
- Draft **Project Vision & Scope** (`docs/01`).
- Draft **System Architecture** proposal (`docs/04`) and initial ADRs (status: *Proposed*).
- Draft **Development Roadmap** (`docs/10`).
- Glossary of humanitarian and system terms.
- Project-management files: module catalogue, backlog (epic level), open questions, progress tracker.
