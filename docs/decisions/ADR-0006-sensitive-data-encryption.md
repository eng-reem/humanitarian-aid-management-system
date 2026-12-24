# ADR-0006 — Sensitive data: field encryption, key-separated HMAC blind indexes, field-level access control

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24 (revised the same day after product-owner review)

## Context
Beneficiary phone numbers, ID document numbers, complainant contact details and complaint narratives are sensitive. Encryption protects them if the database or a backup leaks. But encrypted values cannot be compared, and deduplication relies on exactly that ("does this phone number already exist?"). Phone and ID numbers have **low entropy**, so a plain unkeyed hash is reversible by brute force. Encryption also does not help if the application shows decrypted values to everyone.

## Options considered
1. Disk/database-level encryption only. Simple, but data is readable in SQL dumps and to anyone with database access.
2. Laravel `encrypted` casts with `APP_KEY`. Protected, but no matching is possible, and `APP_KEY` is shared with sessions and cookies.
3. Unkeyed SHA-256 index beside encrypted values. Matching works, but the index is trivially reversible for phone numbers.
4. **Dedicated encryption key + HMAC-SHA256 blind indexes with per-field derived keys + a single field-access enforcement point.**

## Decision
Option 4:

1. **Field classes** (internal / personal / sensitive / restricted) are declared per column in the database design.
2. **Encryption:** sensitive and restricted fields use a custom cast backed by a dedicated `Encrypter` with `AID_DATA_KEY` (AES-256). `APP_KEY` is not used for business data. Ciphertexts carry a key id so the key can be rotated.
3. **Blind indexes:** `HMAC-SHA256(k_field, normalise(value))` stored as `BINARY(32)` in an indexed column. `k_field` is derived with **HKDF-SHA256** from `AID_BLIND_INDEX_KEY` using a versioned context label per field (`ben.phone.v1`, `ben.id_doc.v1`, `cfm.phone.v1`). Normalisation is defined per field (E.164 for phones, digits converted to Western, separators stripped, upper-case).
4. **Key separation:** three independent secrets (`APP_KEY`, `AID_DATA_KEY`, `AID_BLIND_INDEX_KEY`), held per environment, outside the database and repository, and backed up separately from data.
5. **Field-level access:** a single `FieldAccess` service, used by Resources and exporters, decides mask / show / reveal based on scoped permissions (`*.pii.view`, `*.sensitive.reveal`, `*.pii.export`, `feedback.restricted.view`). Decryption happens only there. Reveals are logged in `data_access_logs`.
6. **No leakage:** sensitive attributes are redacted from audit diffs, logs, exception reports and queue payloads.
7. Names, sex and date of birth are **personal but not encrypted**, because fuzzy matching and analytics need them. They are protected by scope, masking and access control.

## Consequences
- ✔ Exact-match duplicate detection on phone/ID still works. An attacker with the database but not the keys can neither read nor brute-force the indexes.
- ✔ Per-field keys prevent joining BEN and CFM records on the hash from the raw database.
- ✔ One enforcement point is easy to test, and every sensitive field gets mask/reveal/log tests.
- ✘ No partial (`LIKE`) search on sensitive fields. This is accepted and documented.
- ✘ Key management becomes an operational duty. Losing `AID_DATA_KEY` makes data unrecoverable, so a key-backup procedure goes into doc 12.
- ✘ Key rotation needs a re-encryption job and blind-index recomputation (versioned labels make this safe).
- ✘ The audit package must be configured to redact sensitive attributes, and a test verifies this.
