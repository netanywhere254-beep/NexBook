# NexBook architecture

## Product boundary
NexBook is the independent accounting system. NexISP is a future customer/integration of NexBook, not a runtime dependency. The platform supports organizations (tenants), users, memberships, accounting records and integrations through explicit APIs.

## Current application
- Laravel 13 / PHP 8.3 backend under `backend/laravel`.
- Server-side session authentication and email verification.
- Organization membership is checked in `RequireActiveOrganization`; the verified active organization is attached to the request as `activeOrganization`.
- Financial services receive the organization ID from that server-verified context.
- Double-entry posting checks account ownership and equal debit/credit totals in integer minor units.
- Issued invoices and posted journals are corrected through credit/refund workflows rather than silent mutation.
- CSV exports use spreadsheet-safe text handling.

## Tenant security rules
1. Do not accept tenant IDs from request bodies as authority.
2. Resolve active tenant from the authenticated session and confirm active membership.
3. Scope every select, update, delete, and export by the active tenant.
4. Use policies for sensitive actions and append audit records for financial mutations.
5. Add tests that attempt cross-tenant ID substitution for every new endpoint.
6. Never expose secrets in logs, exports, exceptions, or client bundles.

## Integration boundary
Accounting core owns chart of accounts, journals, periods, invoices, receipts, credits, refunds, reports, reconciliation and audit trail. External connectors must map to these domain services through versioned interfaces. Provider credentials are tenant-scoped and encrypted at rest.

## Current extraction debt
The initial code retains some historical `Nexisp*` class/table names. They are internal compatibility identifiers only and are scheduled for a forward migration after baseline extraction tests are confirmed. Avoid introducing new NexISP-specific names into NexBook core.
