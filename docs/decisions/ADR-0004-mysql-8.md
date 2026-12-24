# ADR-0004 — MySQL 8 as the only supported database

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
Analytics need window functions, CTEs, JSON columns and reliable `utf8mb4` collation for Arabic text. Local Windows setups often ship **MariaDB** (e.g. XAMPP) under the name "MySQL". The two have diverged in JSON handling and some SQL behaviour.

## Options considered
1. Support MySQL and MariaDB.
2. Support MySQL 8 only (8.0 or 8.4 LTS).
3. PostgreSQL.

## Decision
Option 2: MySQL 8.4 LTS (8.0 minimum), `utf8mb4` / `utf8mb4_0900_ai_ci`. The same version runs locally, in CI and in the demo. PostgreSQL was a reasonable alternative but MySQL matches the developer's experience and the brief.

## Consequences
- ✔ One SQL dialect to test against.
- ✘ The local environment must run real MySQL 8, not XAMPP's MariaDB (see open question Q2).
- Note: `utf8mb4_0900_ai_ci` is accent- and case-insensitive, which helps name search but is **not** enough for Arabic name normalisation (أ/ا/إ, ة/ه, ى/ي). That is handled in application code for deduplication.
