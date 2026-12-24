# Glossary

Terms used consistently across Aid Tracker documentation and code. When a term appears in code, the **code name** column gives the identifier to use.

| Term | Meaning in Aid Tracker | Code name |
|---|---|---|
| **Beneficiary** | A person who receives assistance or services from a GRI project. Some agencies prefer "participant" or "person served" | `Individual` (the person) |
| **Household (HH)** | A group of people living together and sharing resources. Often the unit of assistance (e.g. one food basket per household) | `Household` |
| **Head of household (HoH)** | The household member registered as the main contact and recipient | `household_members.is_head` |
| **Registration** | Capturing a household's or person's data in the registry, once | `Household`, `Individual` |
| **Enrolment** | Linking a registered household/person to a specific project after eligibility is confirmed | `Enrolment` |
| **Vulnerability criteria** | Characteristics used to prioritise assistance (e.g. female-headed household, disability, elderly) | `VulnerabilityAssessment` |
| **Eligibility** | Whether a household meets a project's targeting criteria | `Enrolment.eligibility_status` |
| **Deduplication** | Detecting and resolving records that represent the same real person or household | `DuplicateCandidate` |
| **Distribution** | A planned event where assistance (in-kind or cash) is delivered to a list of beneficiaries | `Distribution` |
| **Entitlement** | What one beneficiary/household should receive in a distribution (e.g. 1 food basket, USD 120) | `Entitlement` |
| **CVA / MPCA** | Cash and Voucher Assistance / Multi-Purpose Cash Assistance | `modality = cash` |
| **NFI** | Non-Food Items (blankets, kitchen sets, hygiene kits) | — |
| **Logframe / Results framework** | The hierarchy Goal → Outcome → Output → Activity that describes how a project achieves change | `ResultNode` |
| **Indicator** | A measurable variable showing progress toward a result (e.g. "# households receiving food baskets") | `Indicator` |
| **Target / Actual** | Planned and achieved indicator values for a period | `IndicatorTarget`, `IndicatorValue` |
| **Disaggregation** | Breaking a figure down by sex, age group, disability, location, etc. | `disaggregation` |
| **SADD** | Sex- and Age-Disaggregated Data | — |
| **Reach (unique)** | The number of **distinct** people who received at least one service: counted once, however many services they received | — |
| **MEAL** | Monitoring, Evaluation, Accountability and Learning | `Meal` module |
| **PDM** | Post-Distribution Monitoring: a survey after a distribution checking receipt, quality and satisfaction | — |
| **Baseline / Midline / Endline** | Assessments at the start, middle and end of a project to measure change | `Evaluation.type` |
| **CFM** | Complaints and Feedback Mechanism | `Feedback` module |
| **PSEA / SEA** | Protection from Sexual Exploitation and Abuse / the abuse itself. SEA cases are always *highly sensitive* | `sensitivity = restricted` |
| **Referral** | Passing a case to another organisation or service better placed to respond | `Referral` |
| **P-code** | Standard place code for administrative areas (OCHA Common Operational Datasets) | `admin_areas.pcode` |
| **Admin 1/2/3** | Administrative levels (e.g. governorate / district / sub-district) | `admin_areas.level` |
| **Site** | A physical location with coordinates: camp, distribution point, health facility, school | `Site` |
| **Donor** | An institution funding GRI work (fictional in the demo) | `Donor` |
| **Grant** | A funding agreement with a donor: amount, currency, period, reporting obligations | `Grant` |
| **Implementing partner (IP)** | A local organisation implementing part of a project | `Partner` |
| **Country Office (CO) / Field Office (FO)** | Organisational units below HQ | `Office.type` |
| **Scope** | The office(s) and/or project(s) a user's role applies to | `RoleAssignment` |
| **Blind index** | A keyed hash of a sensitive value stored beside its encrypted form so exact matches can be searched without decrypting | `*_bidx` columns |
