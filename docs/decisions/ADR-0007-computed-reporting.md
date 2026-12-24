# ADR-0007 — Indicators and reports computed from transactional records

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
The main credibility problem of NGO reporting is that numbers are typed into spreadsheets and cannot be traced. Aid Tracker's core promise is that figures come from records.

## Decision
1. Dashboards and lists query operational tables, through scoped query classes.
2. Each indicator has a **calculation method**:
   - `computed`: calculated by the indicator engine from one or more registered data sources: distributions, activity attendance, registration/assessments, monitoring visits, feedback cases, surveys (R2) (see [ADR-0010](ADR-0010-indicator-data-sources.md));
   - `manual`: a value entered with a mandatory means-of-verification note (for things the system cannot observe, e.g. survey-based percentages before the survey module exists).
3. When a **reporting period is approved**, the values are stored as immutable snapshots in `indicator_values`. Later data corrections do not silently change past reports. A re-calculation creates a new, audited version.
4. Unique reach and services delivered are always two separate measures.
5. Pre-aggregated summary tables are introduced only when real performance measurements justify them.
6. **No mock calculations.** Dashboard widgets exist only for data produced by implemented modules. Demo data is generated through module Actions, and every KPI has a test asserting its exact value on a known dataset.

## Consequences
- ✔ Traceability: any figure can be drilled down to its records.
- ✔ Historical reports stay stable.
- ✘ Calculators must be carefully tested (unit tests with fixed datasets).
