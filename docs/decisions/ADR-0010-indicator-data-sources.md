# ADR-0010 — Indicator engine with pluggable data sources

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
MEAL indicators are measured from many kinds of evidence: distributions, activity attendance, registration and vulnerability assessments, monitoring visits, feedback cases, surveys (PDM, satisfaction, baseline/endline) and evaluations. Some cannot be observed by the system at all. The product owner requires the engine to support all of them, not only distribution records. At the same time, ADR-0001 forbids MEAL from reading other modules' tables directly.

## Options considered
1. **Hard-coded calculator class per indicator.** Simple, but every new indicator needs code. It can't serve as an indicator *library*.
2. **Free-form SQL stored per indicator.** Flexible, but unsafe, unscoped, untestable, and it breaks module boundaries.
3. **Pluggable data sources behind a contract** (dependency inversion), with indicators as validated configurations over those sources.

## Decision
Option 3.
- MEAL publishes an `IndicatorDataSource` contract and a registry. BEN, DLV, CFM, MEL itself and DCS (R2) implement and register sources in their own service providers.
- Each source declares: unit of measure (individual / household / record), supported filters with types and allowed values, available disaggregation dimensions, the date field used for periods, and drill-down (returns contributing record IDs).
- An **indicator version** stores a JSON configuration: measure (`count_unique`, `count_records`, `sum`, `average`, `ratio`), source(s), filters, disaggregations, period basis. The source validates it. Ratios may use different sources for numerator and denominator.
- `count_unique` takes the union of individual/household IDs across sources, so people are counted once across activities.
- All source queries pass through the user's scope.
- `manual` indicators remain available, with a mandatory means of verification.
- The configuration is frozen after the first approved period. Changes create a new version (MEL-R7).
- Approved period values are snapshots (ADR-0007).

## Consequences
- ✔ New indicators are configured, not coded, as long as a source exists. New evidence types are added by implementing one source class.
- ✔ Module boundaries are respected: MEAL knows only the contract.
- ✔ Every computed value can be drilled down to its records.
- ✘ The contract design matters. It will be specified in doc 03 (SRS) and doc 09 before implementation.
- ✘ A configuration UI with a live preview is needed. It is scoped carefully for Release 1 (sources from BEN, DLV, CFM, MEL only).
- Survey-based indicators are manual until DCS ships (R2).
