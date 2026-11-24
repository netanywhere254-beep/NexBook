# NexBook frontend deployment on Vercel

## Deployment boundary

Vercel hosts only the browser frontend in `web/`. The Laravel application in
`backend/laravel/` remains a separate backend deployment with its own database,
private file storage, queue worker, scheduler, backups and monitoring.

Do not deploy the Laravel source tree as a static Vercel site. Do not put database
credentials, Laravel `APP_KEY`, payment secrets, tax-provider credentials or
private storage keys in browser-exposed variables.

## Connect the GitHub repository

1. Sign in to Vercel and choose **Add New → Project**.
2. Connect the GitHub account that can access
   `netanywhere254-beep/NexBook`. The repository is private, so Vercel must be
   granted access to it.
3. Import **NexBook**.
4. Set **Root Directory** to `web` (not the repository root).
5. Set Framework Preset to **Other**.
6. Leave Build Command and Install Command empty. Set Output Directory to `.`
   if Vercel asks for one; this frontend is currently plain HTML, CSS and
   browser JavaScript and has no compilation step.
7. Deploy. Vercel will provide a preview/production URL.

The repository's `web/vercel.json` supplies clean URL behavior and baseline
security response headers. Keep this file inside the configured `web` root.

## Git deployment behavior

Use `main` as the production branch. Pushes to other branches should be used
for preview deployments; merge to `main` only after backend CI and frontend
checks pass. Vercel's Git integration creates deployments from connected Git
pushes and pull requests.

## Backend connection — not enabled yet

The current `web/app.js` is explicitly a demo interface: it displays
illustrative figures and its buttons do not persist financial records. Do not
present this preview as a live accounting system.

When the Laravel API is deployed over HTTPS:

- Add a public frontend setting such as `NEXBOOK_API_BASE_URL` only if the
  frontend build is changed to consume it safely. Never expose secrets in
  `NEXT_PUBLIC_*`, `VITE_*`, or other browser variables.
- Configure Laravel CORS for the exact Vercel production domain and approved
  preview domains; do not use wildcard origins with credentialed requests.
- Use secure, HttpOnly, SameSite cookies or a carefully scoped token strategy.
  Protect state-changing requests against CSRF and enforce server-side tenant
  membership and authorization on every endpoint.
- Keep uploads private and serve downloads through authenticated,
  tenant-scoped endpoints or short-lived signed URLs.
- Use a separate production API hostname and configure HTTPS, rate limits,
  request logging, backups, queue processing and health monitoring.

## Release gate

The current frontend is a prototype, not a production financial interface.
Production release requires the API integration, real authentication and
authorization, tenant isolation tests, accounting/tax regression tests,
accessibility and browser testing, error handling, and operational backups.

Before the first Vercel production deployment, confirm the latest GitHub Actions
run is green. A recent backend test run failed in
`NexbookTaxTest::test_tax_calculator_rounds_half_minor_units_up_consistently`;
that failure must be diagnosed and fixed rather than bypassed.
