# ADR-0005 — Bilingual (Arabic/English) and RTL from day one

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
GRI operates in Arabic-speaking contexts and reports to international donors in English. Adding RTL after dozens of screens exist means re-styling every one of them.

## Decision
- UI strings live in `lang/{en,ar}.json` and are shared with Vue via `laravel-vue-i18n`. No hard-coded UI text in components.
- Direction is set on `<html dir>` per user locale. Only **logical** Tailwind utilities are used (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`, `text-start`).
- Admin-managed reference data is translatable (JSON columns via `spatie/laravel-translatable`).
- Personal names are stored as entered, with an optional transliteration. They are never machine-translated.
- PDF generation must support Arabic shaping, so DomPDF is excluded (mPDF or headless Chrome).
- The locale is per user (profile setting), with a switcher in the header.

## Consequences
- ✔ Every screen is bilingual from its first commit.
- ✘ Small overhead on every UI change (two translation keys). A CI check for missing keys will be added.
