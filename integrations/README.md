# NexBook integrations

NexBook core remains provider-neutral. Integrations are adapters around versioned internal services and must never write directly to accounting tables.

Planned connector families:
- Payments: M-Pesa, Pochi la Biashara, bank transfers and card processors.
- Accounting exports/imports: Zoho Books, QuickBooks, Xero and Sage.
- Banking: statement import, matching rules and reconciliation.
- ISP edition: NexISP Books integration through a tenant-scoped API client.

Every connector must use encrypted tenant credentials, scoped permissions, idempotency keys, webhook signature validation, retry-safe jobs and auditable sync events. No live credentials belong in this repository.
