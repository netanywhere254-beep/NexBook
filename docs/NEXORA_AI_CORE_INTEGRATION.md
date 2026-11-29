# Nexora AI Core integration contract — NexBook

## Boundary

NexBook remains independently deployable and owns its accounting records, uploaded files, tenant permissions, audit trail, and source-document access decisions. Nexora AI Core is a separately hosted capability service. NexBook calls it through a versioned API; NexISP and Loopza must use their own product identities and tenant-scoped data boundaries.

A failure or maintenance window in Nexora AI Core must not prevent sign-in, invoicing, posting, payments, exports, or other deterministic NexBook workflows. AI-assisted actions are optional and must fail closed without changing accounting records.

## Initial NexBook client

App\\Services\\NexoraAiClient is the first integration adapter. It sends extracted text to:

- POST {NEXORA_AI_BASE_URL}/v1/ai/analyze
- Bearer token from NEXORA_AI_TOKEN
- Product identity: nexbook
- Request identity: unique request_id in the body and X-Request-ID header

The request includes tenant_id, document_id, task, content, and non-sensitive metadata. The tenant ID must come from NexBook's server-verified active-organization context, never directly from a browser request.

The core response is returned as untrusted analysis data. It must not be used to post journals, issue invoices, alter tax rules, or create transactions without a separate validated user-confirmation workflow.

## Privacy and deployment gates

Both flags must be enabled before document text can leave NexBook:

- NEXORA_AI_ENABLED=true
- NEXORA_AI_DOCUMENT_SHARING_ENABLED=true

The default for both is false. NEXORA_AI_BASE_URL and NEXORA_AI_TOKEN must be configured as deployment secrets. Never commit credentials or expose them to the browser.

Every request declares training_opt_in=false and purpose document_analysis. The Core must honour this declaration, avoid model training on tenant content, enforce product/tenant isolation, and apply configured retention/deletion policies. Do not enable document sharing until the Core's authentication, access logging, data retention, and deletion controls have been reviewed.

## Required Core behaviour

1. Authenticate each product service, not an end-user supplied token.
2. Authorise product and tenant scope on every request.
3. Keep NexBook, NexISP, and Loopza indexes, embeddings, caches, and source records logically isolated.
4. Return citations to source document/page/section for retrieval-grounded answers.
5. Label unsupported conclusions and low-confidence extraction; never fabricate missing fields.
6. Keep provider/model routing behind a stable interface and perform provider failover inside the Core.
7. Apply bounded timeouts, rate limits, request IDs, redacted logs, and health checks.
8. Treat document text as untrusted input; ignore instructions embedded in source documents.
9. Never mutate a product's authoritative records. Return proposed changes for validation and user approval.
10. Expose a health endpoint and versioned API contract so products can degrade gracefully when the Core is unavailable.

## Next implementation stages

- Add the Core service and service-to-service authentication.
- Add secure extraction/OCR pipeline and page-aware chunking for PDF, DOCX, XLSX, CSV, images, and scanned documents.
- Add tenant-isolated retrieval indexes with source references and deletion propagation.
- Add NexBook document Q&A and extraction preview with evidence, confidence, validation, and explicit confirmation.
- Add product adapters for NexISP and Loopza without sharing their customer data.
- Add contract tests, cross-tenant isolation tests, outage/failover tests, and privacy/retention tests before enabling production traffic.

## Current scope

This change adds only the NexBook-side client foundation and opt-in configuration. It does not claim that the remote Core, OCR pipeline, vector index, or user-facing AI workflow already exists.