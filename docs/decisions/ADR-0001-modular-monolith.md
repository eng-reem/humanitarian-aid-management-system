# ADR-0001 — Modular monolith architecture

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
Aid Tracker covers 12+ business domains (programmes, beneficiaries, delivery, MEAL, complaints, finance …) for **one** organisation, and is built by one developer. The structure must stay understandable as the code grows, without operational overhead.

## Options considered
1. **Standard Laravel structure.** Simple at first. Becomes a tangle at 100+ models, and domain boundaries are invisible.
2. **Modular monolith.** One app and one database, with code grouped by domain module and explicit dependency rules.
3. **Microservices.** Independent deployment and scaling. Brings distributed transactions, network failure modes, duplicated auth, and many deployments.

## Decision
Option 2. One Laravel application with modules under `app/Modules/<Module>`. Each module owns its tables, models, actions, policies, routes and Vue pages. Modules depend only on lower layers (Platform ← Foundation ← Domain ← Reporting).

## Consequences
- ✔ Boundaries are visible in the folder tree and easy to explain in a portfolio review.
- ✔ Single deployment, single transaction scope, simple debugging.
- ✘ Boundaries are enforced by convention, not by the runtime. We will add an architecture test (Pest `arch()`) to forbid illegal cross-module dependencies.
