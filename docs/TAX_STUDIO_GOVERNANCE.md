# Tax Studio governance and invoice integration

## Purpose

Tax Studio provides jurisdiction-aware tax configuration and calculations for NexBook invoices. It is a configurable accounting aid, not a substitute for registration advice, statutory interpretation, or a tax authority filing decision.

## Jurisdiction and organisation profile

- Each organisation has one active tax profile selecting its jurisdiction and tax regime.
- Jurisdictions carry a country code, optional subdivision code, currency, and active flag.
- Taxpayer identifiers are stored encrypted and must not be returned by ordinary profile API responses.
- Tax profile changes are restricted to the organisation owner or an authorised administrator and are audit logged.

## Rule lifecycle

A tax rule is identified by jurisdiction, tax code, and monotonically increasing version.

1. Draft rules may be prepared and corrected.
2. A published rule is immutable. Corrections require a new version.
3. A published version may be retired only after a newer published version exists.
4. Published and retired versions are retained; they are never deleted.
5. Every rule should carry its effective-from date, optional effective-to date, legal reference, and authoritative source URL.
6. The calculator selects the highest published/retired version effective on the invoice issue date. A future-dated version must not affect earlier invoices.

Rule publication should be subject to a documented review process: verify the official source, jurisdiction, taxpayer scope, tax code, rate, inclusive/exclusive treatment, effective dates, and any exemption or threshold conditions before publication.

## Invoice calculation

- Invoice lines select a tax code. A draft using Tax Studio must provide a tax code on every line.
- Tax Studio and the legacy manual percentage cannot be applied to the same invoice.
- Amounts are calculated in integer minor currency units, with half-up rounding at the line calculation boundary.
- Inclusive rules extract tax from the entered gross amount; exclusive rules add tax to the entered net amount.
- Compound rules are rejected until a dedicated compound-tax calculation model is implemented. They must never be approximated as simple percentage tax.
- A missing effective rule is a validation error. The system must not silently fall back to zero tax.

## Immutable audit snapshot

At draft creation, NexBook stores the selected rule ID and version, code, rate, inclusive flag, tax amount, legal reference, source URL, jurisdiction details, calculation date, and calculated line totals. Later rule changes must not rewrite existing invoice calculations.

Issuing an invoice posts receivable, revenue, and tax-payable journal lines atomically. A tax-payable account is mandatory when the invoice contains tax. Issued invoices are corrected through credit notes rather than editing posted records.

## Multi-country rollout checklist

Before enabling a jurisdiction in production:

- Confirm the jurisdiction against official government or tax-authority sources.
- Confirm taxpayer categories, registration thresholds, exemptions, zero-rated and exempt supplies, withholding obligations, and filing frequency.
- Model inclusive/exclusive treatment and any compound or multi-stage taxes explicitly.
- Confirm effective dates, rounding rules, currency precision, and invoice disclosure requirements.
- Have a qualified local tax professional review the rule set.
- Add regression tests for effective-date boundaries, rounding, inclusive/exclusive rules, missing rules, and journal posting.
- Record the source, reviewer, approval date, and rule version in the deployment/change record.

## Current calculation limitations

The current calculator supports one non-compound percentage rule per invoice line, with rates from 0% through 100%, and two-decimal minor currency units. It does not yet calculate compound taxes, tax-on-tax, tax brackets, turnover thresholds, exemptions requiring customer/product evidence, withholding, reverse charge, or statutory return filings. Such cases must be represented by explicit future calculation models rather than inferred from a simple rate.

## Operational safeguards

- Keep rule editing and tax-profile changes behind owner/admin authorisation.
- Preserve audit logs for profile and rule lifecycle events.
- Keep jurisdiction rule sets tenant-aware through the organisation's active profile.
- Never treat an example or synthetic test rule as an official tax rate.
- Show the calculation disclaimer and source references wherever tax estimates are presented.
