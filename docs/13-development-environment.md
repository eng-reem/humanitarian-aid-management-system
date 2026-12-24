# 13 — Target Platform Versions & Development Environment

| | |
|---|---|
| **Document status** | Draft v0.1: **assessment only, no changes made to the local machine** |
| **Last updated** | 2026-12-24 |
| **Related** | [ADR-0009 Platform versions](decisions/ADR-0009-platform-versions.md) · [ADR-0004 MySQL 8](decisions/ADR-0004-mysql-8.md) · [Open question Q2](../project-management/open-questions.md) |

> The method is to pick the Laravel version first, derive the PHP requirement from Laravel **and** from the packages we plan to use, and only then assess the environment.

---

## 1. Which Laravel version?

Sources: Packagist metadata for `laravel/framework` and the Laravel 13 release notes (laravel.com/docs/13.x/releases), checked 2026-12-24.

| Version | Released | PHP supported | Bug fixes until | Security fixes until | Latest patch |
|---|---|---|---|---|---|
| Laravel 12 | 2025-02-24 | 8.2 – 8.5 | 2026-08-13 *(ended)* | **2027-02-24** | 12.78.0 |
| **Laravel 13** | 2026-03-17 | **8.3 – 8.6** | Q3 2027 | **2028-03-17** | 13.49.0 |
| Laravel 14 | not released | — | — | — | — |

**Recommendation: Laravel 13.**
- Laravel 12 receives security fixes for only two more months, so starting a new project on it makes no sense.
- Laravel 13 is the current major, mature (49 minor releases) and supported until March 2028.
- Laravel releases a new major roughly every Q1, so Laravel 14 can be expected around early 2027. That is an inference from the release cadence, not an announcement. Laravel major upgrades are usually small. We will evaluate upgrading **after Release 1** rather than waiting for it.

## 2. What PHP version does the stack actually need?

Laravel 13 alone requires **PHP ≥ 8.3**. Several planned packages require more:

| Package (latest stable) | Requires PHP | Supports Laravel 13 |
|---|---|---|
| `laravel/framework` 13.49 | ^8.3 | — |
| `inertiajs/inertia-laravel` 3.8 | ^8.2 | ✔ |
| `spatie/laravel-permission` 8.6 | ^8.3 | ✔ |
| `owen-it/laravel-auditing` 14.0 | ^8.2 | ✔ |
| `spatie/laravel-translatable` 6.15 | **^8.4** | ✔ |
| `pestphp/pest` 5.5 | **^8.4** | ✔ |
| `larastan/larastan` 3.16 | ^8.2 | ✔ |
| `maatwebsite/excel` 4.0 | ^8.3 | ✔ |
| `spatie/simple-excel` 3.11 | ^8.3 | ✔ |
| `mpdf/mpdf` 8.3 | up to 8.6 | n/a |
| `laravel/sanctum` 4.5 *(API tokens)* | ^8.2 | ✔ |
| `spatie/laravel-query-builder` 7.3 *(API filter/sort)* | **^8.4** | ✔ |
| `dedoc/scramble` 0.13 *(OpenAPI, recommended)* | ^8.1 | ✔ (pre-1.0, actively released) |
| `darkaonline/l5-swagger` 12.0 *(OpenAPI, alternative)* | ^8.3 | ✔ |
| `knuckleswtf/scribe` 5.11 *(OpenAPI + Postman, alternative)* | ≥ 8.1 | ✔ (last release 2026-06, less active) |

So the **effective minimum is PHP 8.4**, because the current Pest, laravel-translatable and laravel-query-builder releases require it. The hybrid API (ADR-0002 rev. 2) adds no higher requirement. Older versions of both run on 8.3, but starting a new project on old majors of the test framework is a poor trade.

PHP support windows (php.net):

| PHP | Active support until | Security support until | Fit |
|---|---|---|---|
| 8.2 (installed) | ended 2024-12-31 | **2026-12-31** (one week left) | ✘ Below Laravel 13 minimum, near end of life |
| 8.3 | ended 2025-12-31 | 2027-12-31 | ✘ Below the stack minimum |
| **8.4** | 2026-12-31 | **2028-12-31** | ✔ Covers Laravel 13's entire support window |
| 8.5 | 2027-12-31 | 2029-12-31 | ✔ Also valid. Slightly newer, so some packages and tooling may lag |
| 8.6 | 2028-12-31 | 2030-12-31 | Released 2026-11. Too new for a stable package ecosystem |

**Recommendation: PHP 8.4** (8.5 is an acceptable alternative). Pin it in `composer.json` (`"php": "^8.4"`) and in CI.

### Frontend versions (npm, checked 2026-12-24)

| Package | Latest | Notes |
|---|---|---|
| `vue` | 3.5.x | Composition API, `<script setup>` |
| `@inertiajs/vue3` | 3.12.x | Inertia **3.x**. The earlier draft said 2.x, which is now corrected |
| `tailwindcss` | 4.3.x | |
| `vite` | 8.x | Provided by the starter kit |
| `laravel-vue-i18n` | 2.9.x | |
| `apexcharts` / `vue3-apexcharts` | 8.10 / 1.11 | |
| `leaflet` | 1.9.4 | |
| Node.js | installed: **v24** | ✔ Sufficient |

> Exact versions are pinned in `composer.lock` / `package-lock.json` when the project is scaffolded. The Laravel Vue starter kit decides the initial frontend versions.

## 3. Current local machine (read-only inspection)

| Item | Found | Assessment |
|---|---|---|
| OS | Windows 10 Pro 22H2 (19045) | OK |
| RAM | 7.9 GB | Limited. Avoid heavy virtualisation |
| PHP | 8.2.12, from **XAMPP** (`C:\xampp\php`) | Too old for Laravel 13. Leave it untouched for any existing XAMPP projects |
| Database | **MariaDB 10.4.32** (XAMPP's "MySQL") | Not MySQL 8 (ADR-0004). MariaDB 10.4 is also end-of-life |
| Composer | 2.8.6 (`C:\composer`) | OK |
| Node.js | 24.14 | OK |
| Git | 2.46 | OK |
| Docker | not installed | — |
| Laravel Herd | not installed | — |
| WSL | WSL 2 configured as default version | No Linux distribution confirmed |
| Virtualisation | firmware flag reported as *disabled* | Needs checking in BIOS/Task Manager before considering Docker |

PHP extensions present that Laravel needs: `pdo_mysql`, `mbstring`, `openssl`, `intl`, `gd`, `zip`, `bcmath`, `fileinfo`. All of these ship with Herd's PHP builds as well.

## 4. Environment options

| Option | What it is | Pros | Cons on this machine |
|---|---|---|---|
| **A. Laravel Herd (free) + MySQL 8.4 LTS installed separately** | Herd provides PHP 8.4, Composer, Node and Nginx with `.test` domains. MySQL comes from the official MySQL Windows installer (or DBngin) | Laravel's officially recommended Windows path. Native speed. Low RAM use. Easy switching between PHP versions | Herd's free tier does not include managed MySQL (that is Herd Pro), so MySQL is installed separately. Must coexist with XAMPP (see §5) |
| B. Herd Pro | Herd with built-in MySQL/Redis/mail viewer | Everything in one tool | Paid. Not necessary |
| C. Docker Desktop + Laravel Sail (WSL 2) | Containers identical to CI and production | Exact parity with Linux servers | Needs hardware virtualisation (reported disabled) and ~4 GB+ RAM for Docker on an 8 GB machine. Slower file I/O on Windows-mounted folders |
| D. Upgrade XAMPP | Replace XAMPP PHP/MariaDB | Familiar | XAMPP still ships MariaDB, not MySQL 8. Replacing its PHP risks breaking existing XAMPP projects |
| E. php.new PowerShell installer + MySQL installer | Laravel's minimal "PHP + Composer" installer | Lightweight | No web server or `.test` domains. Manual PATH management |

## 5. Recommendation

**Option A: Laravel Herd (free) with PHP 8.4, plus MySQL 8.4 LTS from the official installer, both alongside the existing XAMPP.**

Things to plan for when we do set it up (not now):

1. **PATH order.** `php` currently resolves to `C:\xampp\php\php.exe`. Herd's PHP must come first in PATH for this project. We verify with `php -v` after installation.
2. **Port 3306.** XAMPP's MariaDB uses 3306. Either keep XAMPP MySQL stopped while working on Aid Tracker, or run MySQL 8.4 on **3307** and set `DB_PORT=3307` in `.env`.
3. **Composer.** Herd ships its own Composer. The existing `C:\composer` can stay, but we use one consistently.
4. **CI parity.** GitHub Actions runs PHP 8.4 + MySQL 8.4 on Linux, which catches Windows-only differences (case sensitivity, line endings via `.gitattributes`).
5. **API tooling.** Postman desktop app (free) for manual API testing. No server-side change is needed: the API is served by the same Herd site as the web app (`http://aid-tracker.test/api/v1`).
6. **Docker later, optional.** If virtualisation is enabled and RAM allows, Sail can be added later for parity testing. The project will not depend on it.

> **Nothing has been installed or changed.** The local setup happens at the start of Phase 1, after you approve ADR-0009 and Q2.
