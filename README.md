# Aid Tracker — humanitarian aid management system

> An integrated programme, beneficiary, MEAL and information-management platform for a large international humanitarian NGO.
> Built for the fictional organisation **Global Relief Initiative (GRI)** as a software engineering and information management portfolio project.

[![Tests](https://github.com/eng-reem/aid-tracker/actions/workflows/ci.yml/badge.svg)](https://github.com/eng-reem/aid-tracker/actions/workflows/ci.yml)
![Status](https://img.shields.io/badge/status-release%201%20MVP-green)
![Stack](https://img.shields.io/badge/stack-Laravel%20%7C%20Inertia%20%7C%20Vue%203%20%7C%20MySQL%208-informational)
![Data](https://img.shields.io/badge/data-100%25%20synthetic-success)

**Run it in your browser, nothing to install:**

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/eng-reem/aid-tracker?quickstart=1)

The codespace installs everything, builds a SQLite database with synthetic demo data and opens the app on port 8000 (about 4 minutes the first time). Sign in with any demo account from the login page; the password is `password`. A free GitHub account is enough.

| Dashboard (Arabic, right-to-left) | Project funding (English) |
|---|---|
| ![Dashboard](docs/screenshots/dashboard-ar.jpg) | ![Project funding](docs/screenshots/project-funding-en.jpg) |
| **Household members, counts computed from the list** | **Grant: allocations and donor report deadlines** |
| ![Household members](docs/screenshots/household-members-en.jpg) | ![Grant](docs/screenshots/grant-ar.jpg) |
| **Map of households by current location** | **Duplicate review across offices** |
| ![Map](docs/screenshots/map-ar.jpg) | ![Duplicates](docs/screenshots/duplicates-ar.jpg) |

**Interview and study guides:** [features and the tools behind each one](docs/guide/features-and-tools.md) · [system explained (Arabic with English terms)](docs/guide/system-explained-ar.md) · [database and relationships](docs/guide/database-explained.md) · [interview questions and answers](docs/guide/interview-prep.md)

---

## Why this project exists

Humanitarian organisations often run their programmes on dozens of disconnected spreadsheets: one per project, per office, per donor. The results are familiar to anyone who has worked in the sector:

- the same household registered three times by three projects;
- indicator figures typed by hand into donor reports, with no link back to the records behind them;
- sensitive complaint and protection data emailed around without access control;
- no reliable answer to "how many *unique* people did we reach this year?".

Aid Tracker replaces that with **one connected database** for the whole organisation. Head office, country offices and field offices work on the same records, and each user sees only the data their role, office and projects allow.

## What it demonstrates

| Area | What the system does |
|---|---|
| **Single beneficiary registry** | One record per person and household, enrolled in many projects, with duplicate detection |
| **Results-based management** | Logframes, indicators and targets, with actuals **computed from delivery records** instead of typed in |
| **Scope-based access control** | Roles combined with office and project scopes; restricted access to sensitive complaint cases |
| **Data quality engine** | Automated checks for duplicates, missing data, impossible values and inconsistencies |
| **Accountability (CFM)** | Feedback and complaints with SLAs, referrals and confidential handling |
| **Analytics** | Filterable dashboards (project, location, period, sector, donor) and maps |
| **Auditability** | Field-level audit trail and access logs for sensitive records |
| **Bilingual** | Full Arabic (RTL) and English interface |
| **Hybrid web + REST API** | An Inertia/Vue web app and a documented, versioned REST API (`/api/v1`) that share the same validation, business rules and authorisation |

## Project status

**Release 1 MVP is working.** The system is configured for operations in the **Gaza Strip**: the five governorates (North Gaza, Gaza, Middle Area, Khan Younis, Rafah) and their localities, the **displacement** of each household (original residence vs current location and shelter type; Rafah can be a place of origin but not a current location), Palestinian mobile numbers (059/056) and 9-digit ID numbers, with every amount in **Israeli new shekels (₪)**. GRI distributes **food parcels**, **hygiene kits** and **cash through redemption codes**. The system covers the full cycle:

1. **Projects:** create, then `pipeline → approved → active → closing → closed`, with guards. For example, a project cannot be activated without a budget and at least one funding grant or closed while distributions are open.
2. **Donors and grants:** donors (government, multilateral, foundation, private), grants with the donor's reference, amount in their own currency (ILS, USD, EUR, GBP, CHF) and the shekel rate from the grant budget, period, status and conditions. A grant can fund several projects and a project several grants; **allocations can never exceed the grant** (checked under a row lock, so two people saving at once cannot both pass), the amount cannot drop below what is allocated, and closed grants or projects are locked. Each project shows funded vs budget, the gap, and a warning when part of its period is outside every grant. Donor reports (narrative, financial) are scheduled per grant, shown as upcoming, due soon, late or sent, and the morning digest alerts grants officers 7 days before, on the day and when late. Grants are visible to the managing office and to staff whose projects they fund. Same rules through the API (`/api/v1/donors`, `/api/v1/grants`).
3. **Households:** registration with consent, phone and national ID **encrypted**, duplicate detection through an HMAC blind index, masking of names and numbers by permission, and every "reveal" logged.
4. **Household members:** each person with sex, birth year, relationship to the head, disability, chronic illness, pregnancy or breastfeeding. Size, females, males, children under 5, people aged 60+ and people with a disability are **computed from the list**, and the vulnerability score follows. Births and arrivals are added; people who leave (moved, married, separated by displacement, deceased) keep their record with date and reason; another member can become head, and relationships follow. Households registered with counts only (import, rapid registration) keep their counts until their list is completed, and are listed on the data quality page. Same rules through the API (`/api/v1/households/{id}/members`).
5. **Import from Excel:** download the template, fill one household per row (Arabic or English values), save as CSV UTF-8 and upload. Every row is checked with the same rules as the form; errors are shown by row and column, rows matching an existing household or an earlier row are held back, and nothing is saved until the user confirms. Up to 1,000 rows per file; the checked rows are stored encrypted and erased after use.
6. **Eligibility in two steps:** a field officer verifies, a manager decides, and the same person can never do both.
7. **Distributions:** the recipient list is generated from eligible households only (with an optional vulnerability threshold). Each household gets a unique code and a printable voucher. Receipts are recorded by marking the list (in-kind) or by **redeeming the code** at the distribution or cash point. A code works once, can expire, and closing a distribution marks the rest absent and locks the list.
8. **Offline distribution:** the field officer opens the offline page while connected; the list for their office (reference, first name and initials, household size, and for cash a salted hash of each code, never the code) is kept on the device and a service worker lets the page open without a connection. Handovers and cash codes are recorded locally and sent when the connection returns; the server re-checks each one, never records twice (device id per receipt), keeps the device time within sensible limits, and reports what it refused.
9. **Partner coordination (de-duplication across agencies):** agencies exchange CSV files of ID numbers hashed with a key they agree between them (`AID_COORDINATION_KEY`), never names or plain IDs. Export who we assisted in a period; load a partner's list to match our households; see overlaps (same type of assistance within 30 days); optionally leave out households a partner already assisted when generating a list. Partner assistance appears in the household history.
10. **Data protection: consent withdrawal and retention:** when a household withdraws consent, a project manager records it (typing the reference to confirm) and the name, phone, ID number, address, exact birth year, proxy names, SMS numbers and texts and follow-up comments are erased; the household leaves lists not yet served, and only statistics and anonymous delivery records remain. Every night `aid:retention` does the same for households whose last project ended more than `AID_RETENTION_MONTHS` (24) ago, and removes complainant contacts from complaints closed that long ago. Counts are shown on the data quality page.
11. **Project targets:** each project records what it promised its donor (households and people reached, female-headed households, parcels, kits, cash, and quality bars from follow-up calls and complaints). Progress is calculated from real records since the project started; counts are compared with how much of the project time has passed (achieved / on track / behind), percentages are met or below. Shown on the project page and at the top of the donor report; changes are audited.
12. **Area served by each distribution:** a round can target a governorate (only those people can live in now) and optionally specific localities; the list then includes only eligible households living there now. Listed households that move away afterwards are flagged on the distribution page so they can be re-listed or sent to a nearer point.
13. **Help desk lookup and household history:** hotline staff find a household by phone, ID number or reference (sent in the request body, never stored; each search logged by type only) and see projects, next distributions with place and date, recent receipts and open complaints, with buttons to resend a cash code or record a complaint. Households registered with another office show only which office to refer to. Each household page has a timeline of registration, updates, enrolment decisions, lists, receipts, SMS, follow-up calls and the complaints the viewer is allowed to see.
14. **Post-distribution monitoring (follow-up calls):** after a round, a random sample (10% of households reached, 10–60) is drawn and the serving field offices are notified. Interviewers call with a short coded questionnaire (full entitlement, quality, waiting time, safety, how they heard, asked to pay, knows how to complain, satisfaction); no answer can be retried three times. A report of being asked to pay opens a restricted fraud case for the focal point automatically. Results are aggregated per round and in the project report; free-text comments are visible to managers only.
15. **Feedback & complaints:** intake by hotline, WhatsApp, help desk and other channels (also through the API), anonymous cases, deadlines in working days, assignment, referral, resolution and closure with "complainant informed". Fraud and sexual exploitation and abuse (SEA) cases are visible **only** to the designated focal point, not even to admins.
16. **Excel exports** (CSV, Arabic-ready) of households, distribution lists and the case register. Phone numbers, ID numbers and codes are never exported, and every export is logged.
17. **Data quality:** live checks (incomplete records, late verifications, long-running distributions) and a duplicate review that matches families across offices by ID, phone, or Arabic name spelling variants with a close birth year, and shows when both records received the same distribution. Decisions can be undone; nothing is deleted.
18. **User management:** create users, assign one role and office (role must fit the office type), reset passwords, deactivate (ends all sessions and API tokens). Privileged grants are flagged in the audit log, and the last administrator cannot be removed.
19. **Two-step sign-in:** any user can add an authenticator app (Settings → Two-step sign-in): scan a QR code, confirm with a code, and keep 8 one-time recovery codes. After the password, sign-in asks for the 6-digit code (5 tries, then a pause; the challenge expires after 5 minutes). It is required for administrators, complaint officers and the restricted focal point when `AID_ENFORCE_2FA` is on: they are sent to set it up first, and the API refuses them tokens until they have; API tokens for 2FA accounts need a current code. An administrator can reset it for someone who lost their phone. Off in the local demo so the demo accounts open with one click.
20. **Text messages to beneficiaries** (Arabic): distribution notice (date, place, entitlement) and the cash redemption code, sent in the background; resend a lost code (max 3); households can opt out. The demo gateway only logs (phone masked, code hidden); a real SMS provider plugs in behind one interface.
21. **Staff alerts** (bell): case assigned, new restricted or urgent case, new duplicates, and a 07:00 digest (overdue cases, enrolments waiting for a decision, cash codes about to expire). Alerts carry references only, never personal data.
22. **Warehouses and stock:** warehouses opened, edited and closed by managers (closing needs an empty warehouse); goods received notes, sending parcels or kits to a distribution (only what the list needs), automatic return of uncollected units at closing, losses and count corrections with a reason, a ledger that can never be edited, CSV export, and an alert when an item falls below its minimum. A distribution cannot hand out more than was sent from the warehouse.
23. **Map** (Leaflet + OpenStreetMap): households per locality by where they live now or where they came from, share in tents, and assistance coverage. Aggregated counts only; localities with fewer than 3 households are hidden.
24. **Project results report** (printable / save as PDF): reach disaggregated by sex, female-headed households, children under 5, older people, disability and displacement; what was delivered per modality; where; per month; each round's delivery rate; complaints handled on time. Aggregates only, no personal data.
25. **Dashboard:** KPIs (including displaced households and families in tents), monthly chart, origin vs current location by governorate, and project coverage, computed live from records within the user's scope.
26. **REST API `/api/v1`:** Sanctum tokens with abilities, the same Actions and rules as the web, plus a Postman collection.
27. **Audit log:** who did what, and whether through the web or the API.
28. **Arabic / English** with a full right-to-left layout.

See [`project-management/progress.md`](project-management/progress.md) for details.

## Running locally (Windows / XAMPP: PHP 8.2 + MySQL/MariaDB)

1. Start **MySQL** in the XAMPP control panel and create the database (or use phpMyAdmin → New → `aid_tracker`, collation `utf8mb4_unicode_ci`):

```bash
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE aid_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

2. Install and seed (`.env.example` already points to `aid_tracker` with user `root` and no password):

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan aid:keys              # separate data-encryption and blind-index keys
php artisan migrate:fresh --seed   # synthetic demo data (~1.5 min)
npm run build
php artisan serve --port=8010      # http://localhost:8010 (any free port)
php artisan queue:work             # sends queued text messages (demo: log driver, nothing leaves the machine)
php artisan schedule:work          # nightly duplicate scan, 07:00 staff alerts
php vendor/bin/pest                # 117 tests (in-memory SQLite, does not touch aid_tracker)
```

In phpMyAdmin, names, phone numbers, ID numbers, redemption codes and SMS texts appear encrypted: this is intended. Read them through the application, where access is checked and logged.

The demo accounts are also listed on the login page (local environment only).

### Demo accounts (password: `password`)

| Account | Role | Sees |
|---|---|---|
| `admin@gri.example` | System admin | Everything |
| `warehouse.khanyounis@gri.example` (also `.north`, `.gaza`, `.middle`) | Warehouse keeper | Own field warehouse: receive, send to distributions, losses |
| `director@gri.example` | Country director (approves projects) | All of Gaza |
| `pm.food@gri.example` | Project manager: food parcels and hygiene kits | All of Gaza |
| `pm.cash@gri.example` | Project manager: cash assistance | All of Gaza |
| `grants.hq@gri.example` | Grants officer: donors, grants, allocations, donor report deadlines | Everything |
| `cfm@gri.example` | Complaints officer (normal and sensitive cases) | Gaza country office |
| `psea@gri.example` | PSEA / fraud focal point (the only one who sees restricted cases) | Gaza country office |
| `field.north@` / `field.gaza@` / `field.middle@` / `field.khanyounis@gri.example` | Field officer (registers, verifies, redeems codes) | Households currently living in their governorate |
| `viewer@gri.example` | Viewer (reports only) | Everything, aggregated |

All people, phone numbers, IDs, donors and projects are **synthetic**. Governorates and localities are real. The operating context (governorates, localities, currency, phone prefix) is set in `config/aid.php`.

### API

Import `api/postman/AidTracker.postman_collection.json` and `api/postman/AidTracker.local.postman_environment.json` into Postman. Then run **Auth → Get token**.

## Repository structure

```
.
├── app/Modules/                  ← modular monolith, one folder per module
│   ├── Core/                     ← encryption, blind index, audit, API tokens, locale
│   ├── Organisation/             ← office tree (HQ → country → field) and scope
│   ├── Programmes/               ← projects, lifecycle, targets, donors, grants, allocations
│   ├── Beneficiaries/            ← households, members, import, eligibility, lookup, history
│   ├── Distributions/            ← parcels, kits, cash codes, receipts, offline sync
│   ├── Inventory/                ← warehouses, stock ledger
│   ├── Messaging/                ← SMS to beneficiaries (gateway interface)
│   ├── Monitoring/               ← post-distribution follow-up calls
│   ├── Feedback/                 ← complaints and feedback (CFM)
│   ├── DataQuality/              ← checks, duplicates, consent withdrawal, retention
│   ├── Coordination/             ← hashed ID lists exchanged with partners
│   └── Reporting/                ← dashboard KPIs, map, project report, exports
│       (each: Actions/, Models/, Policies/, Queries/, Http/{Controllers,Controllers/Api,Requests,Resources}, Routes/{web,api_v1}.php)
├── resources/js/pages/           ← Vue pages (Inertia)
├── lang/{ar,en}.json             ← one translation file per language, shared by PHP and Vue
├── tests/Feature/AidTracker/           ← business-rule, scope, API and parity tests
├── api/postman/                  ← Postman collection and environment
├── .devcontainer/                ← one-click GitHub Codespaces setup (SQLite + demo data)
├── .github/workflows/ci.yml      ← tests, code style and build on every push
├── docs/                         ← requirements, architecture, ADRs
└── project-management/           ← modules, backlog, progress
```

## Technology stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.2+, Laravel 12 (upgrade path to Laravel 13 / PHP 8.4 in ADR-0009) |
| Frontend | Vue 3 + TypeScript, Inertia.js 2, shadcn-vue components |
| REST API | Versioned `/api/v1`, API Resources, Sanctum tokens with abilities, Postman collection |
| Styling | Tailwind CSS with logical (RTL-aware) utilities |
| Database | MySQL 8 / MariaDB (XAMPP) for development; SQLite in tests, CI and Codespaces (same migrations) |
| Charts | ApexCharts |
| Access control | Session auth (web), Sanctum (API), `spatie/laravel-permission`, plus an office-tree scope layer |
| Testing | Pest 3 |

The rationale is in [`docs/04-system-architecture.md`](docs/04-system-architecture.md) and [`docs/decisions/`](docs/decisions/architecture-decisions.md).

## Data ethics

**All data in this repository and in any demo is synthetic.** No real beneficiary, staff or donor data is used, at any stage. The organisation, offices, people and projects are fictional. The system is designed according to humanitarian data-protection principles: data minimisation, need-to-know access, consent and accountability.

## Security notes

- No public sign-up: an administrator creates each account with a role and an office.
- Two-step sign-in (TOTP): secret encrypted, recovery codes stored as SHA-256 hashes, each code accepted once (no replay within its 30 seconds), attempts limited and audited.
- Every page sends `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` and a restrictive `Permissions-Policy`; pages for signed-in users are `Cache-Control: no-store` (HSTS when served over HTTPS).
- Every route checks permission and office scope; out-of-scope records answer 404. Sensitive reads (reveal, contact details, offline packs, exports) are audited.
- Content-Security-Policy: scripts only from the app itself, plus the inline route list (`@routes`, Ziggy) through a per-response nonce; no `unsafe-inline` or `eval` for scripts; images limited to the app and the OpenStreetMap tiles; no framing, plugins or outside form targets. Inline style attributes stay allowed (Vue bindings, Leaflet).
- Fonts (Instrument Sans, Noto Kufi Arabic, both OFL) are bundled through `@fontsource`: no third-party font host sees users' IP addresses, and the offline page keeps its fonts.

## Author

Designed and developed by a computer engineer with ~10 years of experience in PHP/Laravel, database design, business systems and data management.

## License

To be decided (see [open questions](project-management/open-questions.md)).
