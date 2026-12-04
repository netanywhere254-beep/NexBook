# NexBook

**Standalone, multi-tenant accounting platform** from the Nexora product family.

NexBook is being separated from the Nexcorp monorepo so it can be developed, deployed, licensed and operated independently. NexISP Books will later connect to NexBook through a documented integration/API; ISP-specific workflows must not be a hard dependency of the core accounting product.

## Repository layout

- `backend/laravel` — Laravel 13 / PHP 8.3 application.
- `web` — NexBook browser interface prototype.
- `docs` — architecture, extraction notes and product decisions.
- `integrations` — connector contracts and provider adapters (being built).
- `.github/workflows` — CI checks.

## Current extracted capabilities

- Organization-scoped accounts and membership context.
- Double-entry journal posting with balanced debit/credit validation.
- Invoice drafts and issuance, Receipt Studio payment capture, idempotent receipt posting, payment allocation, credit notes and refunds.
- Tenant-scoped invoice and receipt exports in CSV and native `.xlsx`, alongside print-to-PDF layouts.
- Read-only trial balance, income statement and balance sheet reports generated from posted journals, with tenant-scoped CSV and native `.xlsx` exports, balance-sheet reconciliation checks and a responsive Reports Studio (print-to-PDF supported by the browser).
- Customer statements and receivables ageing.
- CSV exports for invoices, receipts, credit notes, refunds and reports.
- Spreadsheet formula-injection protection in text export fields.
- NexBook Writer for autosaved, versioned notes with TXT, Markdown, RTF and native Word `.docx` export.
- Resume Studio with reusable CV templates, live preview, browser print-to-PDF and tenant-scoped Word `.docx` downloads.
- File Studio with private uploads and downloads plus tenant-scoped TXT/Markdown editing with optimistic concurrency; risky Office/PDF conversions remain gated behind isolated processing and malware scanning.
- Feature-level tests carried forward from the source project.

## Document intelligence and guided import (planned delivery)

NexBook's document-intelligence roadmap covers structured CSV/XLSX import, document extraction and OCR, source-backed field review, tenant-scoped matching, duplicate detection, guided accounting/tax advice, and controlled exports. The current File Studio stores supported source files privately; storage alone does not mean a file has been parsed or converted. Financial records created from imports must remain drafts until an authorised user reviews and approves them.

See [Document Intelligence, Import/Export and Guidance](docs/DOCUMENT_INTELLIGENCE.md) for the workflow, security requirements, matching policy, supported formats and staged acceptance criteria.

## Local setup

Requirements: PHP 8.3+, Composer, the PHP ZIP extension (for `.xlsx` exports), and MySQL 8+ (SQLite can be used for local tests if configured).

```bash
cd backend/laravel
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
composer test
php artisan serve
```

Set the database credentials in `.env` before running migrations. Never commit a real `.env`, API key, database password, or production credential.

The browser prototype can be previewed by opening `web/index.html`. It is a front-end prototype and is not yet wired to every backend workflow.

## Separation and compatibility note

This first extraction preserves the proven NexBook service logic and its current database identifiers. Some legacy PHP namespaces and ledger table names still contain `Nexisp`; they are internal compatibility names inherited from the source implementation, not a requirement for NexBook tenants. They will be migrated to NexBook-owned names in a dedicated, tested refactor. No NexISP router, subscriber-management, bandwidth, billing or network-control runtime is included as a dependency.

## Security principles

- Resolve the active organization from the authenticated server-side session and verify active membership on every tenant route.
- Never trust a client-supplied organization ID as authorization.
- Keep every accounting query and mutation tenant-scoped.
- Posted journals and issued financial documents are immutable; corrections use reversal/credit/refund workflows.
- Use audit records for sensitive financial changes.
- Run the test suite before merging or deploying.

## Source provenance

Initial extraction source: `netanywhere254-beep/Nexcorp`, branch `feature/nexbook-credit-refund-exports`, commit `4a500cd06f9f2d4a07487d14aa19a869295469bd`.

The Nexcorp repository remains unchanged by this extraction.
## Tax Studio governance

See [Tax Studio governance and invoice integration](docs/TAX_STUDIO_GOVERNANCE.md) for jurisdiction setup, effective-dated rule versioning, immutable invoice tax snapshots, calculation limits, and multi-country rollout safeguards.

## Vercel frontend deployment

See [Vercel frontend deployment guide](docs/VERCEL_DEPLOYMENT.md). The Vercel project root must be set to `web`; Laravel remains a separately hosted backend.
