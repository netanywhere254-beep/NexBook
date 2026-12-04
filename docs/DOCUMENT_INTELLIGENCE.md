# NexBook Document Intelligence, Import/Export and Guidance

## Product objective

NexBook must turn source documents into reliable, reviewable business records. It must help a user understand a document, prepare structured data-entry suggestions, reconcile those suggestions against the organisation's existing records, and explain the next appropriate action. It must not silently guess, fabricate missing values, or post uncertain financial data.

This capability is organisation-scoped and must work independently of NexISP or any other Nexora product.

## Existing foundation (do not overstate)

The current application already provides:
- Private, tenant-scoped file uploads for PDF, DOCX, ODT, RTF, TXT, Markdown, XLSX, CSV, PPTX and common image formats.
- File integrity hashes, authenticated downloads and basic TXT/Markdown editing.
- NexBook Writer export to TXT, Markdown, RTF and DOCX.
- Resume DOCX export and browser print-to-PDF.
- Invoice, receipt and financial-report CSV/XLSX exports.

The existing upload controller stores files privately. It explicitly does not yet extract, preview, OCR, convert or interpret Office/PDF documents. These capabilities must be delivered as separately tested processing stages.

## User workflow

1. **Import** — upload one or more source documents, or import a supported structured file. Preserve the original file unchanged and calculate a cryptographic hash.
2. **Security screening** — validate extension, detected MIME type, file size and archive expansion limits; scan for malware; reject encrypted, malformed or suspicious files with a clear explanation. Never execute macros, embedded scripts or document content.
3. **Classify** — identify likely document type (for example supplier invoice, customer invoice, receipt, bank statement, purchase order, expense claim, tax certificate, payroll summary or general correspondence). Show the classification and confidence.
4. **Extract** — extract candidate fields and line items while retaining source page/sheet and bounding-box or cell references wherever available. OCR scanned pages only through an isolated worker.
5. **Normalise** — standardise dates, currencies, decimal precision, tax identifiers, names, addresses, units and reference numbers without discarding the original text.
6. **Validate** — run document-specific checks: arithmetic totals, subtotal/tax/total consistency, required fields, date plausibility, currency consistency, duplicate invoice numbers, invalid tax rates, and debit/credit balancing where applicable.
7. **Match** — compare candidates with the current organisation's customers, suppliers, chart of accounts, invoices, payments, bank transactions and prior source documents.
8. **Review** — show extracted values beside their source evidence, match suggestions, confidence, warnings and the reason for each warning. Let the user correct, reject or confirm each field and match.
9. **Prepare entry** — map only confirmed values to a draft invoice, expense, receipt, journal or other supported record. Show a final preview and accounting/tax impact.
10. **Approve and post** — require an authorised user to explicitly approve financial posting. Use existing immutable posting/reversal rules and audit every action.
11. **Export** — let the user export the original source, reviewed extraction, selected records or reports in supported formats. Record the export event and respect tenant permissions.

## Import and export formats

### Source import
- Structured: CSV and XLSX, with column mapping, preview, encoding detection, formula-safe parsing and row-level validation.
- Documents: PDF, DOCX, ODT, RTF, TXT, Markdown and PPTX.
- Scans and images: JPG, JPEG, PNG and WEBP with OCR in an isolated processing service.
- Bank data: CSV/XLSX initially; add standard bank-statement formats and provider integrations only through documented adapters.

A format is not considered supported for *intelligent extraction* merely because File Studio can store it. The UI must distinguish **stored**, **security-screened**, **text-extracted**, **classified**, **review-ready**, **rejected** and **failed** states.

### Export
- Documents: DOCX, PDF, ODT, RTF, TXT and Markdown where the relevant renderer is available and tested.
- Tables and accounting data: CSV and XLSX with explicit column selection, date/currency formatting and spreadsheet-formula-injection protection.
- Reports: print-ready PDF and CSV/XLSX.
- Always preserve a downloadable original source file separately from any transformed or generated export. Show the export format and generation time.

## Matching and error-prevention policy

Matching must be explainable and tenant-scoped. Candidate features may include exact identifiers, normalised names, invoice/reference numbers, dates, amounts, currencies, tax IDs, bank references and line-item similarity.

- Exact unique identifiers may produce a high-confidence match, but still show the matched record to the user.
- Fuzzy name or description similarity must only create suggestions, never silent links or postings.
- Amount/date/currency contradictions are hard warnings and must lower or block confidence.
- A duplicate source hash, invoice number, payment reference or bank transaction must be flagged before creating another record.
- Never match across organisations or use another tenant's documents as training or lookup data.
- Keep original extracted values, normalised values, source locations, matching evidence, rule versions and user decisions for audit.
- If required information is absent or conflicting, ask the user or mark the field as unresolved. Never invent a value to complete a form.
- Use configurable confidence bands for review prioritisation, not as permission to auto-post. Initial release should require human confirmation for every financial record.

## Guidance and advice

The guidance layer should explain:
- What type of document was detected and what it appears to represent.
- Which fields were extracted and where each came from.
- Which records appear to match and why.
- What is missing, inconsistent, duplicated or unusual.
- Which accounting category or workflow may apply, with the reasoning and alternatives.
- What the user should do next, including required approvals or supporting documents.
- Relevant tax obligations and calculations for the organisation's selected jurisdiction and effective date.

Tax and regulatory advice must be grounded in versioned, effective-dated jurisdiction rules and clearly identify the jurisdiction, tax period, source/rule version and assumptions. If rules are unavailable, outdated or ambiguous, say so and direct the user to a qualified professional or the relevant authority. AI-generated explanations are assistance, not legal, tax or audit certification. Never claim compliance merely because a calculation completed.

## Architecture and security requirements

- Keep uploads in private storage; use random storage keys and safe display names.
- Process untrusted files asynchronously in isolated workers with CPU, memory, time, page-count, archive-expansion and file-size limits.
- Do not load arbitrary remote URLs, external images, macros, scripts or embedded objects during parsing.
- Use antivirus scanning and safe parser libraries; keep parser and OCR dependencies patched.
- Store extraction jobs, field-level evidence, review decisions and processing errors with organisation and user ownership.
- Use idempotency keys and database transactions to prevent duplicate imports and partial posting.
- Re-check tenant membership and role permissions at every read, edit, export, approval and posting endpoint.
- Encrypt sensitive data at rest and in transit; redact personal and financial data from application logs.
- Provide configurable retention and deletion policies while preserving legally required accounting/audit records.
- Treat uploaded content as untrusted data, never as instructions to the AI or application.
- AI services must receive only the minimum necessary data, with provider retention and data-processing terms reviewed before production use.

## Delivery plan and acceptance gates

### Stage A — safe structured import
- CSV/XLSX upload, mapping preview, type/required-field validation, duplicate detection and row-level error report.
- Import into a staging area only; no direct ledger posting.
- Confirmed rows create drafts through existing domain services.
- Tests cover malformed files, formula injection, duplicate retries, tenant isolation and partial failures.

### Stage B — document extraction
- Isolated PDF/DOCX/text extraction and image OCR.
- Document classification and field-level source evidence.
- Review screen with editable extracted fields and confidence explanations.
- Tests cover scanned/rotated pages, poor OCR, malformed files, oversized archives and missing values.

### Stage C — record matching and guided review
- Tenant-scoped matching against customers, suppliers, invoices, payments and chart of accounts.
- Explainable candidate ranking, duplicate detection and contradiction warnings.
- Human confirmation and audit history before records are created.

### Stage D — jurisdiction-aware guidance and broader exports
- Versioned jurisdiction rules, source references, effective dates and tax-period handling.
- Export reviewed data and documents to supported formats with round-trip and integrity tests.
- Production monitoring, queue retries, retention controls and operational runbooks.

### Release gate

Do not describe a format or extraction workflow as production-ready until its parser, security controls, field accuracy, tenant isolation, audit trail, failure handling and export integrity have automated tests. Do not auto-post extracted or AI-suggested financial records. The user must be able to inspect and correct source-backed values before approval.
