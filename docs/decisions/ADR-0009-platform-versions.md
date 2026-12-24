# ADR-0009 — Target platform: Laravel 13 on PHP 8.4, MySQL 8.4 LTS

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
The project starts in early 2027 and should stay on supported versions at least through Release 1 and Release 2. The local machine has PHP 8.2.12 and MariaDB 10.4 (XAMPP). The product owner asked for the Laravel target to be fixed **first**, and the PHP requirement derived from it, before any environment change. Full analysis: [doc 13](../13-development-environment.md).

## Facts (checked 2026-12-24)
- Laravel 12: PHP 8.2–8.5, security fixes until 2027-02-24.
- Laravel 13: PHP **8.3–8.6**, bug fixes until Q3 2027, security fixes until **2028-03-17**. Latest 13.49.0.
- Laravel 14: not released. The annual ~Q1 cadence suggests early 2027 (inference).
- Planned packages: Pest 5.5 and spatie/laravel-translatable 6.15 require **PHP ≥ 8.4**. The others need ≥ 8.2/8.3, and all support Laravel 13.
- PHP 8.4 security support runs until 2028-12-31. PHP 8.2 ends 2026-12-31.

## Options considered
1. Laravel 12 on PHP 8.2 (no local change). Security support ends in two months. ✘
2. Laravel 13 on PHP 8.3. Below the minimum of current Pest/translatable. ✘
3. **Laravel 13 on PHP 8.4.** ✔
4. Laravel 13 on PHP 8.5. Valid, slightly newer. Kept as a fallback.
5. Wait for Laravel 14. Delays the project for an unknown date. ✘

## Decision
Laravel 13.x, PHP 8.4 (`"php": "^8.4"`), MySQL 8.4 LTS, Node 24. CI runs on the same versions. Evaluate upgrading to Laravel 14 after Release 1.

## Consequences
- ✔ Supported stack until 2028 with current package majors.
- ✘ A local PHP 8.4 runtime and MySQL 8.4 are needed. Recommended setup: Herd (free) + MySQL installer, alongside XAMPP (doc 13). **Not done until approved.**
