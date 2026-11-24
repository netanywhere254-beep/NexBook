# Extraction status

- Destination repository: `netanywhere254-beep/NexBook` (private).
- Source repository: `netanywhere254-beep/Nexcorp`.
- Source ref: `feature/nexbook-credit-refund-exports`.
- Source commit: `4a500cd06f9f2d4a07487d14aa19a869295469bd`.
- Extraction method: new standalone Git history and copied application files; Nexcorp is not modified.
- Included: Laravel application foundation, organization/session security foundation, NexBook invoices, payments, credit notes, refunds, statements, receivables ageing, CSV export services, ledger posting/reporting services, migrations, seed data and focused feature/unit tests; static browser prototype.
- Excluded: NexISP network management, subscriber operations, router provisioning, bandwidth plans, Loopza, Trace & Find, Nexora group governance and AI runtime features.
- Verified in GitHub Actions: Composer install, Laravel app boot/key generation, and PHPUnit suite passed (12 tests, 58 assertions). End-to-end browser/API workflow and production deployment are not yet verified.
- A NexISP subscription foreign-key dependency was removed from the extracted invoice schema; invoice source references will be modeled through provider-neutral references.
- Known follow-up: replace historical NexISP ledger identifiers with NexBook-native names through a backward-safe migration; complete tenant onboarding and full invoice/payment CRUD endpoints; wire the browser UI to authenticated APIs; add PDF/XLSX exports and accounting integrations.
