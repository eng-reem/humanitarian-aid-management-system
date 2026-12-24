# Open Questions & Pending Decisions

Questions that need a decision from the product owner. Each has a **recommendation** so a decision can be quick. Once answered, the decision and date are recorded in the *Resolved* table.

**Last updated:** 2026-12-24

## Open

| # | Question | Recommendation | Affects | Blocks |
|---|---|---|---|---|
| **Q14** | Which **three real countries** should the demo use? Criteria: public admin boundaries with P-codes and an open licence (e.g. OCHA CODs on HDX), Arabic-speaking contexts (to showcase bilingual use), and contexts you are comfortable presenting to employers. | Choose countries with well-maintained CODs at Admin 1–2 (3 where available), including at least one with a **different admin depth** to prove the flexible model. I can prepare a short comparison if you name a shortlist. | GEO, seeders, maps | Phase 1 geography seeding (not the SRS or DB design, because the model is country-agnostic) |
| **Q8b** | Demo hosting **provider and domain** (the decision to host a live demo is made, see Q8). | Decide at Phase 4. | Deployment | Phase 4 |

## Resolved

All decisions below were approved by the product owner on **2026-12-24** ("approve everything").

| # | Question | Decision |
|---|---|---|
| Q1 | Geography | **Real** countries and administrative areas (public reference data with P-codes and attribution), **entirely fictional** operational data. Country-agnostic model with variable admin depth |
| Q2 | Local environment | **Laravel Herd (free) with PHP 8.4 + MySQL 8.4 LTS**, installed alongside XAMPP at the **start of Phase 1** (port 3307 or XAMPP MySQL stopped). Nothing is changed before then |
| Q3 | TypeScript or JavaScript | **TypeScript**, used lightly (starter-kit default) |
| Q4 | HR scope | **Staff directory and assignments only**. No full HR |
| Q5 | Form builder depth (R2) | Required/constraint validation + **simple show-if** on one previous answer. No calculations or repeat groups |
| Q6 | Cash assistance | **Recorded only**. No payment execution |
| Q7 | Currency | **Grant currency + USD reporting** with a monthly exchange-rate table |
| Q8 | Live demo | **Yes**: small VPS, nightly data reset. Provider and domain still open (Q8b) |
| Q9 | Numerals in Arabic UI | **Western digits (0–9)** by default |
| Q10 | Documentation language | **English** documentation. Optional `README.ar.md` summary at Release 1 |
| Q11 | Git & licence | `git init` **now** (done 2026-12-24, branch `main`). Public GitHub repo (`aid-tracker`) at Phase 1. **MIT** for code, **CC BY 4.0** for documentation (licence files added at Phase 1 with the copyright holder's name) |
| Q12 | Multi-country projects | **No**. One project per country, linked to the same grant |
| Q13 | Partner logins | Not in R1–R2. Revisit at R3. Partners may integrate through scoped API tokens |
| Q15 | Ratio indicators in R1 | **Yes**, for existing sources. Cross-source survey ratios arrive with DCS in R2 |
| Q16 | Reason for revealing sensitive data | Reason required **only** for exports and when a user exceeds **N reveals per hour** (default 20, configurable). Every reveal is logged |
| Q17 | Laravel 14 | Start on **Laravel 13**. Evaluate the upgrade after Release 1 |
| Q18 | OpenAPI tool | **`dedoc/scramble`**, with PHPDoc descriptions and examples |
| Q19 | API token issuance | **Both**: the token page in the profile (main method) and `POST /api/v1/auth/tokens` (rate-limited, refused for 2FA accounts, can be disabled by configuration) |
| Q20 | Public identifiers | **ULIDs** in URLs (web and API). Integer internal keys. Formalised in doc 05 |
| Q21 | API audience in R1 | **Postman + Pest tests**, plus one small sample integration script (hotline feedback intake) in Phase 3 |
| Q22 | Vulnerability assessment | **Organisation-wide criteria library**. Each project selects criteria, weights and an eligibility threshold |
| Q23 | Eligibility decision | **Two steps**: verification by a Field/Data Officer, decision by the Project Manager. Bulk approval allowed |
| Q24 | Consent withdrawal | **Stop further processing at once**. Keep the minimum record for audit and accountability. Anonymise personal fields after the retention period (job in R3) |
| Q25 | Complaint response times (defaults, configurable) | Acknowledge ≤ **3 working days**. Resolve ≤ **14 days** (normal) / **7 days** (high). **Restricted** cases acknowledged ≤ **24 hours** |
| Q26 | Reporting periods | **Monthly** monitoring periods organisation-wide. Donor reporting periods per grant are composed of monthly periods |

## Product-owner directives (recorded 2026-12-24)

These are requirements, not questions. They are incorporated into the documents listed.

| Directive | Incorporated in |
|---|---|
| The indicator engine must support multiple data sources (distributions, activities, surveys, assessments, monitoring visits), not only distributions | modules.md (MEL), architecture §10.1, ADR-0010, ADR-0007 |
| Sensitive data: HMAC keyed hashing with key separation, and controlled access to sensitive fields | architecture §9, ADR-0006, modules.md (BEN-R10/11, CFM-R8) |
| Fix the Laravel version and its real PHP requirement before recommending a PHP upgrade. Do not change the local environment yet | doc 13, ADR-0009 |
| Dashboards in the first release, built only on real data produced by implemented modules | Vision O8/§6.1, modules.md (RPT-R5–R7), architecture §10, ADR-0007 |
| ADRs are approved individually | ADR index (all 11 accepted on 2026-12-24) |
| No database design or code until the SRS is approved | progress.md, roadmap |
| Hybrid architecture: Inertia web app + versioned REST API `/api/v1`, with shared business logic. Learn APIs starting with Projects | ADR-0002 rev. 2, ADR-0011, architecture §5, roadmap §3 |
