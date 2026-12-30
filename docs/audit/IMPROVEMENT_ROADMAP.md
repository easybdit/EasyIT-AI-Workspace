# Improvement Roadmap

> **Status, 30 Dec 2026:** roadmap items P0-1 to P0-7 (SEC-01, SEC-02, SEC-03, SEC-04, SEC-06, SEC-11, part of SEC-16 and PROD 6.2 #14) are fixed in the Unreleased changes, with tests in `tests/Feature/SafetyFixesTest.php`. Line numbers in these reports refer to the code before those fixes.

Based on the audit of archive `easyit-ai-workspace-src.tar.gz` (sha256 `045c7077…06b9`, 2026-12-30 10:00 UTC). Nothing here has been done yet; each item waits for your approval.

Effort: **S** = under half a day, **M** = 1 to 2 days, **L** = 3 to 5 days, **XL** = more than a week (solo developer, with tests).

Every item lists the test that must fail before the fix and pass after it.

---

## Phase 0: Before anyone else uses it (about 3 to 4 days)

| # | Item | Findings | Effort | Tests required |
|---|---|---|---|---|
| P0-1 | Stop auto-creating a team for users with no membership in self-hosted mode; show "no access" and sign out. Gate backups on `is_super_admin` (or organisation owner) only. Delete sessions and API tokens on removal. | SEC-01, SEC-16 | S | Removed member: `/chat` does not create a team; `/admin/backups*` 403; old API token 401. Second-team owner cannot list or download backups. |
| P0-2 | Close registration by default: config default `false`, `.env.example`, `install.ps1`, `install.sh`, `scripts/desktop-env.php`; self-hosted `require_approval` default `true`. | SEC-02 | S | Fresh config: second sign-up refused without invite; with registration on, sign-up lands as `pending`. |
| P0-3 | Owner protection: only owners change an owner's role; last owner cannot be demoted or removed. | SEC-04 | S | Admin → owner role change 403; last owner demotion 422; owner hand-over works. |
| P0-4 | Knowledge permissions: `KnowledgeBasePolicy` + `DocumentPolicy`; hide chat-file knowledge bases from everyone but the chat owner; filter `knowledge_base_ids` in chat and assistant saves. | SEC-06 | M | Member B cannot view/search/attach A's chat files; viewer cannot delete or re-index; member cannot delete another member's document in a team knowledge base unless admin. |
| P0-5 | Restore safety: refuse executable extensions; block PHP execution under `/storage` in Caddy and nginx. | SEC-11 | S | Restore zip with `files/app/public/a.php` skips the file; `GET /storage/a.php` (if placed by hand) is not executed. |
| P0-6 | Setup code for the first account (printed by the installer and in container logs); lock around first-user creation. | SEC-03, SEC-22 | M | First sign-up without code refused; with code works; two concurrent first sign-ups give one owner. |
| P0-7 | Docker binds `127.0.0.1` by default in `install.ps1`/`install.sh`/README; LAN is an explicit choice that prints the LAN URL. Carry `EASYIT_LISTEN` through `update.ps1`. | SEC-03, PROD 6.2 #14 | S | Manual on Windows: default install not reachable from a second PC; LAN choice reachable; Update keeps the choice. |

## Phase 1: Before a team relies on it (about 1.5 to 2 weeks)

| # | Item | Findings | Effort | Tests required |
|---|---|---|---|---|
| P1-1 | Spend control that works: token-based monthly limits; price table editable in Settings with a "no price set" warning; one unit (per 1M tokens); `ignore_user_abort(true)` and usage written in `finally`; interrupted replies marked `stopped`; scheduled clean-up of stuck `streaming` replies. | SEC-10, ARC-04 step 1 | M | With token limit, user blocked at limit; with price, dollar limit blocks; aborted stream still writes a usage row; stuck reply cleaned after 15 min. |
| P1-2 | Native Windows web server that handles more than one request (FrankenPHP for Windows, or Caddy + `php-cgi` pool). | OPS-01 | L | Two concurrent requests while one stream runs: second answers in under 2 s (manual on Windows + a script). |
| P1-3 | Ollama timeout: per-provider timeout in admin (default 600 s for Ollama), set in installers; "loading the model" notice on first message after idle. | OPS-02 | S | Fake slow driver: no error before the configured timeout. |
| P1-4 | Queue split: `downloads` queue for `PullOllamaModel`, `retry_after` above job timeouts, two worker loops in all-in-one, native and desktop. | ARC-06 | S | Indexing job runs while a pull job is running (integration test with two workers or a manual check). |
| P1-5 | SQLite: WAL, `busy_timeout` 5000, `synchronous` normal. | ARC-07 | S | Concurrent write test (worker + web) shows no "database is locked". |
| P1-6 | Security headers middleware (CSP, frame-ancestors 'self', nosniff, Referrer-Policy, HSTS on https); block remote images in model output (click to load). | SEC-12, SEC-13 | M | Headers present on `/chat`; Markdown renders no external `<img>`. |
| P1-7 | Widget hardening: Origin check against `widget_origins`, per-widget daily message/token budget, server-side visitor history, `max_tokens` cap, optional captcha. Store origins as `scheme://host[:port]` only. | SEC-09, SEC-21 | M | Foreign/missing Origin 403; budget exceeded 429; bad origin string rejected. |
| P1-8 | MCP governance: per-server allowed roles/groups, "admin must approve" option, auto-approve only for read-only tools, tool result size cap. | SEC-14 | M | Member cannot attach a restricted server; admin-approval tool waits for an admin. |
| P1-9 | Password recovery without mail: `php artisan easyit:reset-password {email}`, admin "reset password" button, Start menu shortcut on native Windows; mail settings page; email verification when mail is set. | SEC-17, PROD 6.2 #15 | M | Command resets and prints a one-time password; admin button works only for members of own team; verified-email required in SaaS mode. |
| P1-10 | Desktop APP_KEY per install, created on first run in app-data; remove `key:generate` from CI. | SEC-15 | S | Manual: update desktop build, saved API key still works. |
| P1-11 | API tokens: membership check in middleware, `expires_at`, simple abilities. | SEC-16 | S | Expired token 401; removed user's token 401. |
| P1-12 | Encrypt sessions by default; stop flashing secrets through the session. | SEC-18 | S | Session payload does not contain the API token or temp password. |
| P1-13 | Installer polish from the Windows audit: check `docker run` exit code; port test on both loopback and any; show download size/progress; Docker licence line; prefer no-Docker when WSL or virtualization is missing; firewall note when listening on the LAN; Docker backup before update; `EASYIT_YES=1` in `update.ps1`; Bangla fallback fonts in Word export; pin the installer to the release. | PROD 6.2, OPS-07 | M | Checklist in `PRODUCTION_READINESS.md` §6.4 on clean Windows 10 and 11. |
| P1-14 | Permission matrix test: every route × every role (owner, admin, member, viewer, pending, removed, guest) with the expected status. | ARC-02 | M | The test itself; it should fail on today's code for the items above. |

## Phase 2: Enterprise self-hosted (about 3 to 4 weeks)

| # | Item | Findings | Effort |
|---|---|---|---|
| P2-1 | Policies for every model, replacing inline checks; small `TenantContext` that fails closed in jobs and commands. | ARC-01, ARC-02 | L |
| P2-2 | SSO: OIDC first (Microsoft Entra, Google Workspace, Keycloak), then LDAP/AD; map groups to roles and EasyIT groups. | Enterprise | L |
| P2-3 | HTTPS: certbot option in the Ubuntu script; Caddy automatic HTTPS docs for Docker; trusted proxies; secure cookies. | OPS-03 | M |
| P2-4 | Backups: streaming JSON Lines, encryption with a passphrase, HMAC so only own backups restore, off-site target (S3-compatible, network share), restore dry-run, schema version check. | ARC-11, SEC-11 | L |
| P2-5 | Vector store drivers: `sqlite-vec` and pgvector; store embedding model and dimensions per knowledge base; re-index prompt when the model changes; group search by model. | ARC-05 | L |
| P2-6 | Retention settings (delete chats older than N days, per team), team data export and deletion. | Enterprise | M |
| P2-7 | Audit log: append-only (hash chain), retention, admin actions on users and settings with before/after values; CSV export with formula escaping. | SEC-20 | M |
| P2-8 | Observability: error tracking DSN, `/metrics`, alert on failed jobs and failed backup. | OPS-08 | M |
| P2-9 | Indexes and search: composite indexes, FTS5/FULLTEXT chat search, N+1 fixes, memoized `allowedModels()`. | ARC-09, ARC-10 | M |
| P2-10 | Split `ChatController` and `Chat/Index.vue`; stream-parser unit tests. | ARC-03, ARC-13 | M |
| P2-11 | Privacy setting that covers user messages and titles; share-link expiry and "revoke all". | SEC-19 | S |
| P2-12 | Code signing for Windows and macOS builds; SHA-256 checksums on every release asset. | PROD 6.2 #5-6 | M (plus certificate cost) |

## Phase 3: Public SaaS (about 6 to 10 weeks)

| # | Item | Findings | Effort |
|---|---|---|---|
| P3-1 | Outbound request guard: block private/link-local/metadata ranges after DNS resolution, no redirects, egress proxy; tenants see only reachable/not reachable. | SEC-07 | M |
| P3-2 | No host Ollama for tenants: disable discovery and URL rewrite in SaaS; optional shared Ollama pool as a metered feature behind its own API, never pull/delete by tenants. Per-team cache keys; hide host hardware. | SEC-08, ARC-12 | M |
| P3-3 | Membership by invite acceptance only; limits on the pivot; same response for known and unknown emails. | SEC-05, ARC-08 | M |
| P3-4 | Queued generation with Redis + Reverb (or SSE from Redis), resume and cancel, per-tenant concurrency limits. | ARC-04 | XL |
| P3-5 | Billing: plans, trials, usage-based add-ons, invoices (Paddle or Stripe; for Bangladesh customers SSLCommerz via your own EasySSLCommerz), enforced plan limits (users, storage, documents, messages, models). | SaaS | XL |
| P3-6 | Quotas and abuse: per-tenant storage and document caps, per-tenant request rate, widget quotas, sign-up throttling and captcha, disposable email filter. | SaaS, SEC-09 | L |
| P3-7 | Email verification required, transactional mail, account deletion flow. | SEC-17 | M |
| P3-8 | Tenant-scoped backups and restore; tenant export. | SaaS | L |
| P3-9 | Separate file storage per tenant (S3 prefixes or buckets), signed URLs for images and downloads. | SaaS | M |
| P3-10 | Load test: 100 concurrent streams, 1 million chunks, 10,000 tenants on MySQL/PostgreSQL. | SaaS | M |

## Suggested order for you as a solo developer

1. **This week:** P0-1 to P0-7. Small, high value, mostly one file each. After this the self-hosted app is safe to give to a trusted team.
2. **Next two weeks:** P1-1, P1-2, P1-3, P1-4, P1-5, P1-13 first (they decide whether normal users say "it works"), then P1-6 to P1-12, with P1-14 written early so it guards the rest.
3. **Then** decide between enterprise self-hosted (Phase 2) and SaaS (Phase 3). My suggestion: sell **managed single-tenant installs** first (one install per customer on your VPS), which needs Phase 2 but not Phase 3, and gives revenue while the SaaS work happens.

## Test plan summary

- New feature test files: `PermissionsMatrixTest`, `RemovedMemberTest`, `RegistrationDefaultsTest`, `KnowledgePermissionsTest`, `WidgetAbuseTest`, `UsageOnAbortTest`, `BackupRestoreSafetyTest`, `SaasOutboundGuardTest`, `ApiTokenLifecycleTest`, `SecurityHeadersTest`.
- New JS tests: Markdown blocks remote images; stream parser handles split lines and error events.
- Manual matrix: `PRODUCTION_READINESS.md` §6.4 on clean Windows 10 and 11 (4 GB/no GPU and 16 GB/NVIDIA), plus Ubuntu 24.04 and an Apple Silicon Mac.
- CI additions: Pint (style), a static analysis pass (Larastan level 5), `composer audit` and `npm audit --omit=dev` as warnings, Docker image smoke test (`/up` returns 200 after start).
