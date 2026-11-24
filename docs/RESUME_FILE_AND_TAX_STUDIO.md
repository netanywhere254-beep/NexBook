# NexBook Resume, File and Tax Studio

## Resume Studio

The first backend foundation stores structured, versioned resumes per organisation. Resume content is structured JSON rather than a single uneditable text blob, so templates can be changed without losing a user's information.

Planned editor sections:
- Contact details and optional profile photo.
- Professional summary, work history, education, skills, certifications, languages and references.
- Five initial template families: professional, modern, classic, creative and compact.
- Multiple CV versions, duplicate-to-tailor, cover letters and optional AI wording assistance.
- Accessible print layout and PDF/DOCX exports.

The initial API supports organisation-scoped create, list, read, update and archive/delete. DOCX/PDF generation and import are separate milestones; do not advertise them as implemented until conversion tests pass.

## File Studio

Planned capabilities:
- Upload, preview, rename, organise, download and delete user files.
- Convert DOCX/ODT/RTF/TXT/Markdown to PDF or text where fidelity is supported.
- Export documents to DOCX, RTF, TXT and Markdown.
- Spreadsheet conversions between XLSX and CSV; presentation export/import as a later phase.
- PDF merge/split, page rotation, compression, annotations and OCR.

Security requirements:
- Validate extension, MIME type and file signature together.
- Enforce file-size, page-count, decompression and processing-time limits.
- Store uploads outside the public web root with random object keys.
- Malware scan files; quarantine suspicious uploads.
- Process office/PDF files in isolated workers with no shell interpolation and no outbound network.
- Do not execute macros or embedded scripts.
- Strip active content from generated previews; escape untrusted HTML.
- Keep per-organisation ownership checks on every operation and use short-lived authorised download URLs.
- Preserve originals; provide a conversion warning when layout or formulas may change.

## Regional Tax Intelligence

### Data model and initial API foundation

Tax jurisdictions are explicit records (ISO country plus optional subdivision), not guessed from IP or device location. Each organisation has one configurable tax profile. Tax rules have tax code, rate in basis points, inclusive/exclusive treatment, effective dates, version, legal reference, source URL and publication status.

The initial calculator API uses published or superseded (retired) rule versions matching the organisation's configured jurisdiction and calculation date, selecting the highest effective version for each tax code. Superseded versions remain available for historical dates; published versions cannot be edited or deleted, and retirement requires a newer published successor. It uses integer minor-unit arithmetic and returns a line-by-line calculation with the exact rule ID and version used.

Endpoints (authenticated, verified user, active organisation):
- GET /nexbook/tax/profile
- PUT /nexbook/tax/profile
- POST /nexbook/tax/calculate

Example calculation payload:
```json
{
  "calculation_date": "2026-11-24",
  "lines": [
    {"description": "Consulting service", "amount": "1000.00", "tax_code": "STANDARD"}
  ]
}
```

### Required tax-engine roadmap

- VAT/GST/sales tax, withholding tax, income tax, payroll/PAYE, social contributions, excise and local levies where applicable.
- Registration thresholds, taxpayer categories, exemptions, zero-rated and exempt supplies, reverse charge, place-of-supply and tax-inclusive pricing.
- Filing calendars, return preparation, reconciliation to ledger, tax liability accounts, payment tracking and export-ready schedules.
- Country and subdivision packs with official authority references, effective dates, tests and release notes.
- Human-reviewed rule publishing with maker/checker approval, immutable versions, change logs and rollback.
- Store the rule version and calculation snapshot on every invoice draft before issue, and retain it when posted, so later rate changes never rewrite history.

### Governance and safety

No tax rate or filing rule is assumed from a user's IP address. A jurisdiction and taxpayer profile must be explicitly configured. Draft rules cannot be used in calculations. Every published rule must have an official legal source, effective dates, jurisdiction, review owner and test cases. Do not generate a filing submission or claim a return is compliant until that jurisdiction's full rules, validations and official integration have been reviewed and certified. Always surface uncertainty and direct users to their tax authority or qualified tax adviser for edge cases.

### Important current limitation

This foundation currently calculates simple single-rule percentage taxes only. Invoice drafts can select published Tax Studio tax codes by line, resolve the rule effective on the invoice date, and snapshot the jurisdiction, rule ID/version, rate, inclusive treatment, legal reference and source URL. Inclusive and exclusive single-rule calculations are supported. Compound taxes, tiered/progressive income tax, thresholds, exemptions, withholding, payroll, filing returns and tax-authority submission remain unsupported and require jurisdiction-specific rule packs and dedicated tested engines before being enabled.

## Implementation status — 24 November 2026

### Available in the application
- Writer: `/nexbook/writer` with autosave, Markdown/plain text, revisions and TXT/MD/RTF exports. RTF is Word-compatible; native DOCX editing/export is not yet available.
- Resume Studio: `/nexbook/resume-studio` with organisation-scoped CV records, five template styles, live preview, save/load/delete and browser print-to-PDF.
- File Studio: `/nexbook/file-studio` with private upload, list, download and delete. Uploads are limited to 25 MB and an allowlist of common document, spreadsheet, presentation, text and image formats. Files remain in private local storage; conversion and preview workers are not active.
- Tax Studio: `/nexbook/tax-studio` provides the jurisdiction profile form and line-item calculator. APIs: `/nexbook/tax/jurisdictions`, `/nexbook/tax/rules`, `/nexbook/tax/profile`, `/nexbook/tax/calculate`. Calculations use only published, effective-dated rules in the organisation's configured jurisdiction. Compound rules and rates outside the current safe range are rejected rather than approximated. Taxpayer identifiers are encrypted at rest and hidden from profile API responses.

- Central Workspace: `/nexbook` is the authenticated, organisation-scoped entry point linking the available productivity and finance modules.
- Tax Studio: `/nexbook/tax-studio` provides jurisdiction profile setup, date-aware published tax-code lookup and a line-item calculator. Supporting endpoints are `/nexbook/tax/jurisdictions` and `/nexbook/tax/rules`. The jurisdiction catalogue and tax rules must be provisioned and approved before calculations can run.

- Invoice Studio: `/nexbook/invoice-studio` supports invoice draft creation, search/filter, detail review, CSV export, and a tenant-scoped print layout that can be saved as PDF from the browser. Issue actions post to the accounting journal.\n- Receipt Studio: `/nexbook/receipt-studio` records customer payments against issued invoices, posts balanced cash/bank-to-receivables journal entries, updates invoice balances, exports receipt CSV and provides a tenant-scoped print-to-PDF receipt. The initial UI supports one invoice allocation per receipt; the service supports validated multi-invoice allocations. Payment creation requires a tenant-scoped idempotency key and canonical request fingerprint, so safe client retries return the original receipt instead of posting twice; reusing a key with a different payload is rejected. Revenue and receivable/tax-payable account choices are restricted to active accounts belonging to the current organisation. Invoice drafts support per-line published Tax Studio tax-code selection. The server resolves effective-dated rules, calculates inclusive/exclusive single-rule tax, and snapshots the exact rule metadata on each invoice line and the invoice record. The legacy manual percentage remains available only when no Tax Studio code is selected; the two modes cannot be combined. Compound and other advanced tax treatments remain unsupported.

- Chart of Accounts: the ISP-oriented default chart can be installed idempotently by an organisation owner or administrator from Invoice Studio. The chart includes cash/mobile money, bank, receivables, equipment, tax payable, equity, subscription/installation revenue and operating expense accounts. Custom existing accounts are not overwritten.

### Important production gates
- Configure malware scanning and isolated conversion workers before enabling previews, OCR, document conversion, PDF editing or archive extraction.
- Keep uploads private, enforce tenant ownership on every action, and do not execute embedded macros, scripts or active content.
- Add native DOCX/PDF generation and guided resume import only after library selection and regression testing.
- Tax rule publishing must use a maker-checker approval flow, official source evidence, effective-date validation, version history and a jurisdiction-specific test suite. No jurisdiction tax pack is represented as legally complete by this initial engine.
