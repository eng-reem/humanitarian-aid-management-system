# Aid Tracker Documentation

Documents are numbered in the order they are produced and reviewed. Each document starts with a status block. The overall state is tracked in [`../project-management/progress.md`](../project-management/progress.md).

| # | Document | Status | Answers |
|---|---|---|---|
| — | [Glossary](glossary.md) | 📝 Draft | What do our terms mean? |
| 01 | [Project Vision & Scope](01-project-vision-and-scope.md) | 📝 Draft v0.3, direction approved | Why, for whom, what is in and out |
| 02 | [Business Requirements](02-business-requirements.md) | ✅ v1.0 approved | What does the organisation need? |
| 03 | [Software Requirements Specification](03-software-requirements-specification.md) | ✅ v1.0 approved | What exactly must the software do (functional + non-functional)? |
| 04 | [System Architecture](04-system-architecture.md) | 📝 Draft v0.3, hybrid web + API approved | How is the system structured? |
| 05 | [Database Design](05-database-design.md) | ⚪ Placeholder | Which tables, columns and constraints? |
| 06 | [Entity Relationship Diagram](06-entity-relationship-diagram.md) | ⚪ Placeholder | How do entities relate? |
| 07 | [Roles & Permissions](07-roles-and-permissions.md) | ✅ v1.0 approved | Who can do what, where? |
| 08 | [Workflows](08-workflows.md) | 📝 Draft v0.1, in review | How do records move through their lifecycle? |
| 09 | [Reporting & Analytics](09-reporting-and-analytics.md) | ⚪ Placeholder | How is every KPI defined and calculated? |
| 10 | [Development Roadmap](10-development-roadmap.md) | 📝 Draft v0.2, in review | In what order do we build? |
| 11 | [Coding Standards](11-coding-standards.md) | ⚪ Placeholder | How do we write code? |
| 12 | [Security & Data Protection](12-security-and-data-protection.md) | ⚪ Placeholder | How do we protect people's data? *(added to the original structure)* |
| 13 | [Development Environment](13-development-environment.md) | 📝 Draft (assessment) | Which versions, and what local setup? *(added)* |
| — | [Architecture Decision Records](decisions/architecture-decisions.md) | ✅ 11 accepted | Why did we choose X over Y? |

## Conventions

- **Requirement IDs:** `BR-<MODULE>-n` (business), `FR-<MODULE>-n` (functional), `NFR-n` (non-functional).
- **Business rule IDs:** `<MODULE>-Rn`, defined in [`modules.md`](../project-management/modules.md).
- **Module codes:** CORE, ORG, GEO, PRG, BEN, DLV, MEL, CFM, DQM, RPT, DCS, FIN, SCM.
- **Diagrams:** Mermaid (renders natively on GitHub).
- **Spelling:** British English ("programme", "organisation"), common in international NGOs.
