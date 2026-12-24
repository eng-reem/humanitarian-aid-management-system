# Architecture Decision Records (ADR)

An **ADR** records one significant technical decision: its context, the options considered, the decision and its consequences. ADRs are never deleted. If a decision changes, a new ADR *supersedes* the old one, so the history of reasoning is kept.

**Statuses:** `Proposed` → `Accepted` | `Rejected` → (later) `Superseded by ADR-XXXX`

| ADR | Title | Status | Date |
|---|---|---|---|
| [0001](ADR-0001-modular-monolith.md) | Modular monolith architecture | **Accepted** | 2026-12-24 |
| [0002](ADR-0002-hybrid-web-and-api.md) | Hybrid architecture: Inertia web application + versioned REST API (`/api/v1`, Sanctum), one backend | **Accepted** (revision 2) | 2026-12-24 |
| [0003](ADR-0003-rbac-with-scopes.md) | Role-based access with office/project scopes | **Accepted** | 2026-12-24 |
| [0004](ADR-0004-mysql-8.md) | MySQL 8 as the only supported database | **Accepted** | 2026-12-24 |
| [0005](ADR-0005-bilingual-rtl.md) | Bilingual (Arabic/English) and RTL from day one | **Accepted** | 2026-12-24 |
| [0006](ADR-0006-sensitive-data-encryption.md) | Sensitive data: field encryption, key-separated HMAC blind indexes, field-level access control | **Accepted** (revised) | 2026-12-24 |
| [0007](ADR-0007-computed-reporting.md) | Indicators and reports computed from transactional records, no mock data | **Accepted** (revised) | 2026-12-24 |
| [0008](ADR-0008-module-code-organisation.md) | Module code organisation without a third-party modules package | **Accepted** | 2026-12-24 |
| [0009](ADR-0009-platform-versions.md) | Target platform: Laravel 13 on PHP 8.4, MySQL 8.4 LTS | **Accepted** (new) | 2026-12-24 |
| [0010](ADR-0010-indicator-data-sources.md) | Indicator engine with pluggable data sources | **Accepted** (new) | 2026-12-24 |
| [0011](ADR-0011-shared-application-layer.md) | Shared application layer for web and API controllers | **Accepted** | 2026-12-24 |

> The product owner approved the overall direction (modular monolith, Core + 12 modules, Laravel + Inertia + Vue) on 2026-12-24. ADR-0002 (rev. 2) and ADR-0011 were approved individually. **ADR-0001, 0003–0010 were approved together** ("approve everything"), all on 2026-12-24. All 11 ADRs are now *Accepted*. A future change requires a new ADR that supersedes the old one.

## Template

```markdown
# ADR-XXXX — Title

- **Status:** Proposed
- **Date:** YYYY-MM-DD

## Context
What problem or force makes this decision necessary?

## Options considered
1. …
2. …

## Decision
What we chose.

## Consequences
Positive, negative, and what we must now do.
```
