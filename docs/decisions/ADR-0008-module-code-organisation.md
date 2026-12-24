# ADR-0008 — Module code organisation without a third-party modules package

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
ADR-0001 requires code grouped by module. Packages such as `nwidart/laravel-modules` provide generators, per-module `composer.json` and asset pipelines.

## Options considered
1. `nwidart/laravel-modules`: rich tooling, extra conventions to learn, and its own upgrade cycle tied to Laravel releases.
2. **Plain PSR-4 namespaces** (`App\Modules\<Module>\…`) with one `ServiceProvider` per module that loads routes, migrations, policies and listeners.

## Decision
Option 2. The Laravel app stays standard. Inertia pages live in `resources/js/Pages/<Module>/` so the Vite and Inertia setup stays the starter-kit default.

## Consequences
- ✔ No hidden magic. Any Laravel developer understands the structure immediately.
- ✔ No dependency risk on Laravel upgrades.
- ✘ `php artisan make:*` generates into default folders, so files are moved by hand or with small custom stub commands (optional).
