# EasyIT AI Workspace: Code Audit Report

> **Status, 30 Dec 2026:** roadmap items P0-1 to P0-7 (SEC-01, SEC-02, SEC-03, SEC-04, SEC-06, SEC-11, part of SEC-16 and PROD 6.2 #14) are fixed in the Unreleased changes, with tests in `tests/Feature/SafetyFixesTest.php`. Line numbers in these reports refer to the code before those fixes.

Read-only audit, 30 December 2026.

| | |
|---|---|
| Code audited | `easyit-ai-workspace-src.tar.gz` from the project files, dated 2026-12-30 10:00 UTC, sha256 `045c70771e1037f6b05c22e026cdd87af5466efecb03c165c123e2712ec206b9` |
| Relation to GitHub | Same as `easybdit/EasyIT-AI-Workspace` main at commit `4c7a437` ("Desktop app build"), plus the uncommitted Ollama connection fix and installer pre-install check (new `app/Support/OllamaErrors.php`, `tests/Feature/OllamaConnectTest.php`, changes in `OllamaService`, `OllamaController`, `SetupController`, `ChatService`, `PullOllamaModel`, `HealthController`, `install.ps1`, `install.sh`, `Dockerfile`, `config/workspace.php`, and the new `Invoke-Preflight` check in `install.ps1`). Verified with `diff -r` against a fresh clone of main. |
| Package checked | `easybdit/laraveleasyai` v2.24.0 (the version in `composer.lock`), read from its public repo to confirm pricing and timeout behaviour. |
| Method | Static reading of the controllers, middleware, models, services, jobs, commands and support classes under `app/`, plus `routes/`, `bootstrap/`, the app-specific `config/` files, `database/migrations/`, the main Vue pages and composables, `Dockerfile`, `docker/`, `docker-compose.yml`, `install.ps1`, `install.sh`, `deploy/install-ubuntu.sh`, `.github/workflows/*`, `scripts/`, `tests/`. |
| Not done | No dependencies were installed and no code was run, so the test suite was **not** executed here and no finding was proven with a live exploit. Every finding below cites the exact code it rests on. No application file was changed. |
| Areas in flux | Ollama detection, the Docker installer's Ollama option and Ollama error messages were being changed by another work stream while this audit ran. They are audited as they stand in the archive above. |

The five reports:

1. `AUDIT_REPORT.md` (this file): scope, executive summary, ratings, the most important findings.
2. `SECURITY_AUDIT.md`: every security finding with severity, file, line, evidence, risk, fix and test.
3. `ARCHITECTURE_REVIEW.md`: Laravel structure, multi-tenancy, data model, RAG, MCP, queues, frontend, performance.
4. `PRODUCTION_READINESS.md`: deployment paths (Docker, native Windows/Linux/Mac, Ubuntu, NativePHP desktop), operations, testing, the normal-user Windows install-to-first-chat audit, and checklists.
5. `IMPROVEMENT_ROADMAP.md`: the fixes in order, with effort and the tests each needs.

---

## Executive summary

EasyIT AI Workspace is a well-organised, readable Laravel 13 + Inertia + Vue 3 application with a surprising amount of working product for its age: multi-provider chat with streaming, RAG over uploaded files, assistants, MCP tools with an approval gate, an OpenAI-compatible API, a website widget, spend limits, groups, backups, a first-run wizard, an Ollama model manager and Bangla translations. Secrets handling is mostly right (API keys use Laravel's `encrypted` cast and never reach the browser, API tokens are stored as SHA-256 hashes, model output is sanitised with DOMPurify, the calculator tool does not use `eval`). There are tests for cross-team isolation.

The problems are concentrated in **authorization inside a team, install-time defaults and SaaS isolation**, not in the core chat code.

**The five issues to fix first:**

1. **A removed member becomes owner of the whole install (Critical, self-hosted).** `EnsureTeam` creates a fresh team, with the user as owner, for anyone who has no team left (`app/Http/Middleware/EnsureTeam.php:18`). Backups are allowed for any team owner in self-hosted mode (`app/Http/Controllers/Admin/BackupController.php:27`). So a member who is removed from the organisation can sign in again, download a backup of every team's chats, files and password hashes, or restore a crafted backup over the whole database.
2. **Sign-up is open by default on native, desktop and source installs (High, Critical when reachable from a network).** `config/workspace.php:18` defaults `allow_registration` to true, `.env.example` sets it true, the Windows and Mac/Linux native installers keep `.env.example`, and the desktop build sets it true (`scripts/desktop-env.php:17`). In self-hosted mode a new sign-up joins the organisation as a member straight away unless approval is turned on (`app/Actions/Fortify/CreateNewUser.php:53`), and approval is off by default. Docker and the Ubuntu script do set it to false.
3. **Knowledge files are not protected inside a team (High).** Any member, and even a viewer, can open, search, re-index or delete any document in the team, including files another person dropped into their own private chat (`app/Http/Controllers/KnowledgeController.php:44-110`). A member can also attach another person's private chat files to their own chat or assistant and read them through RAG (`ChatController.php:131`, `AssistantController.php:114`).
4. **Spend limits do nothing out of the box (High).** Cost is 0 unless a price table is filled in (`app/Services/UsageService.php:15-17`); neither the app nor the package ships one. So monthly limits never trigger, and the public website widget can spend a team's paid API credit without any cap (`routes/web.php:34-37`).
5. **An admin can demote the owner (High).** `UserController::update` stops an admin from *making* someone owner, but not from changing an existing owner to member or viewer (`app/Http/Controllers/Admin/UserController.php:99-103`).

For SaaS there is a further block of issues: server-side request forgery through admin-entered provider and MCP URLs, every tenant sharing the host's Ollama and host-wide cache keys, admins adding any existing account to their team by email, and no billing, quotas or email verification.

On the normal-user Windows path, the new pre-install check (`install.ps1:470-542`) already covers RAM, disk, GPU, Docker, WSL 2, virtualization, a busy port (it moves to the next free port) and Ollama. What is still left is below.

### What's left for a hassle-free Windows install (in order)

1. **Native Windows serves one request at a time.** `php -S` (`install.ps1:357`) is single-threaded, so while one answer streams the whole app waits. This is the one most likely to make people say "it hangs". (OPS-01)
2. **Long answers on a 4 GB / no-GPU PC stop at 120 seconds** (package default `AI_OLLAMA_TIMEOUT`), and there is no "loading the model" notice on the first message. (OPS-02)
3. **Forgotten owner password has no way out.** Mail goes to the log, there is no reset command or admin button. (PROD 6.2 #15)
4. **Docker exposes the app to the whole LAN by default, while the first visitor becomes owner.** And running Update on a native LAN install silently switches it back to "this PC only". (SEC-03, PROD 6.2 #14)
5. **When WSL 2 or BIOS virtualization is missing, offer the no-Docker way first** instead of sending a normal user to `wsl --install` and the BIOS. (PROD 6.2 #1, #9)
6. **A failed `docker run` is not detected**: the installer waits 2 minutes and then says "see docker logs". Also the port test checks loopback only. (PROD 6.2 #2, #18)
7. **Docker Desktop licence is not mentioned**: companies over 250 staff or USD 10 million revenue need a paid Docker subscription. Steer them to the no-Docker way. (PROD 6.2 #8)
8. **C: drive fills up** from Docker's WSL disk and Ollama models, with no hint on moving models to D: (`OLLAMA_MODELS`). (PROD 6.2 #11)
9. **Unsigned installer and hidden PowerShell windows** draw SmartScreen and antivirus warnings; code signing is prepared but not on. (PROD 6.2 #5, #6)
10. **Small polish:** firewall note for LAN mode, download size and progress for the PHP/app zip, Docker backup before update, `EASYIT_YES=1` in the Update shortcut, Bangla fallback fonts (`Nirmala UI`) in the Word download, installer pinned to the release instead of `main`.

Already fine: browser opens by itself, restart brings the app back (native Startup shortcut; Docker with Docker Desktop's own auto-start), update keeps data (native makes a backup first), Bangla font is bundled, voice button hides itself where the browser cannot do it, Ollama downloads resume with "Try again".

## Readiness ratings

Rated on what the code does today, before any fix.

| Use | Rating | Short reason |
|---|---|---|
| One person on their own PC (desktop app, native, or Docker bound to this computer) | **7 / 10** | Works well for a single trusted user. Main gaps: desktop APP_KEY, native Windows single-threaded server, untested installers. |
| Small trusted team on a LAN, self-hosted | **5 / 10** | Usable once registration is closed and the removed-member/backup hole is fixed. Knowledge file permissions and owner demotion must be fixed before real use. |
| Enterprise self-hosted | **3.5 / 10** | No SSO/OIDC/LDAP, no HTTPS out of the box, no SMTP setup, no security headers, unencrypted backups that contain password hashes and sessions, no data retention, no monitoring hooks, authorization is ad hoc rather than policy-based. |
| Public multi-tenant SaaS | **2 / 10** | Tenant isolation of rows is good, but SSRF, shared host Ollama and cache, cross-tenant user attach, no working spend control, no billing, no email verification and a single in-request streaming model make it unsafe and unscalable today. |

After the P0 and P1 items in `IMPROVEMENT_ROADMAP.md` (about 2 to 3 weeks of focused work), I would expect roughly 8/10 for a trusted team, 6/10 for enterprise self-hosted and 4/10 for SaaS. SaaS needs the P2 architecture work as well.

## Findings at a glance

| ID | Severity | Area | Finding | Where |
|---|---|---|---|---|
| SEC-01 | Critical (self-hosted) | Authz | Removed member gets a new team as owner, then full-install backup download and restore | `EnsureTeam.php:18`, `BackupController.php:27`, `HealthController.php:53` |
| SEC-02 | High | Install defaults | Open self-hosted registration by default; sign-ups join as members without approval | `config/workspace.php:18`, `.env.example`, `scripts/desktop-env.php:17`, `CreateNewUser.php:53` |
| SEC-03 | High | Install | First visitor becomes owner and super admin; Docker publishes on all interfaces | `CreateNewUser.php:22,58`, `install.ps1:154`, `docker/Caddyfile:6` |
| SEC-04 | High | Authz | Admin can demote or remove owner role | `UserController.php:99-103` |
| SEC-05 | High (SaaS) | Tenancy | Admin can attach any existing account by email; per-user limit is a global column | `UserController.php:77-83,105` |
| SEC-06 | High | Authz / RAG | No permissions on knowledge bases and documents inside a team; private chat files readable | `KnowledgeController.php:44-110`, `ChatController.php:131`, `AssistantController.php:114` |
| SEC-07 | High (SaaS) | SSRF | Admin-entered provider, Ollama and MCP URLs reach any internal address | `ProviderController.php:74`, `McpController.php:26`, `SetupController.php` |
| SEC-08 | High (SaaS) | Tenancy | All tenants share host Ollama and host-wide cache keys; app rewrites provider URLs | `OllamaService.php:30-36,65,70`, `HardwareService.php:21`, `ChatService.php:190` |
| SEC-09 | High (SaaS) | Abuse | Public widget chat endpoint has no origin check and no budget | `routes/web.php:34-37`, `WidgetController.php:83-136` |
| SEC-10 | High | Billing | Spend limits never trigger (cost 0); aborting the stream skips usage records | `UsageService.php:15-17`, `ChatService.php:126,154,158` |
| SEC-11 | Medium (High with SEC-01) | RCE path | Restore writes any file into the web-served `storage/app/public`; PHP there is executed | `BackupRestorer.php:66-73`, `docker/Caddyfile:12`, `install-ubuntu.sh:70` |
| SEC-12 | Medium | Prompt injection | Remote images in answers allow data exfiltration; no CSP | `Markdown.vue:13` |
| SEC-13 | Medium | Headers | No CSP, X-Frame-Options, Referrer-Policy or HSTS anywhere | `docker/Caddyfile`, `install-ubuntu.sh`, `bootstrap/app.php` |
| SEC-14 | Medium | MCP | Any member can use any MCP server and approves their own tool calls; auto-approve runs on injected text | `AssistantController.php:115-116`, `ToolRegistry.php:66,98` |
| SEC-15 | Medium | Desktop | One APP_KEY per build, shared by every install, new key every version | `.github/workflows/desktop.yml:94` |
| SEC-16 | Medium | API | Tokens never expire, have no scopes, survive removal from the team | `AuthenticateApiToken.php:15-22` |
| SEC-17 | Medium | Accounts | No email verification; password reset mail goes to the log by default | `config/fortify.php` features, `.env.example` |
| SEC-18..23 | Low | Various | Secrets flashed into unencrypted sessions, share links never expire, CSV injection, CSP injection in widget origins, invite race, `.dockerignore` gaps | see `SECURITY_AUDIT.md` |
| ARC-01..14 | Medium/Low | Architecture | Fail-open tenant scope, no Policies, fat controllers, in-request streaming, PHP vector scan, queue `retry_after` 90 s vs 900 s jobs, SQLite without WAL, missing indexes, N+1 | see `ARCHITECTURE_REVIEW.md` |
| OPS-01 | High (Windows native) | Deploy | `php -S` is single-threaded: one streaming answer blocks every other request | `install.ps1:357` |
| OPS-02..08 | Medium/Low | Deploy | Ollama 120 s timeout, HTTP only, queue and SQLite settings, desktop untested and unsigned, installer from `main` vs app from release, no monitoring | see `PRODUCTION_READINESS.md` |
| PROD 6.2 | Mixed | Windows normal user | 20 install-to-first-chat worries rated covered / partly / missing | see `PRODUCTION_READINESS.md` §6 |

## What is already good

- Row-level tenant separation through the `BelongsToTeam` global scope, with a test that one team cannot see another's chats, providers or conversations (`tests/Feature/LimitsAndIsolationTest.php`).
- Provider API keys and MCP headers use the `encrypted` cast and are hidden from JSON (`app/Models/Provider.php`, `app/Models/McpServer.php`).
- API tokens are random, shown once and stored as SHA-256 (`app/Models/ApiToken.php`).
- Model output is rendered through `marked` then `DOMPurify` (`resources/js/Components/Markdown.vue`).
- The RAG context tells the model not to follow instructions inside sources (`app/Services/Rag/RagService.php:128`).
- MCP tools that are not on the auto-approve list stop and wait for the user (`app/Services/Tools/ToolRegistry.php`), with a test that another user cannot approve.
- The widget runs in an iframe on the app's own origin with `frame-ancestors`, so the host site never sees keys.
- The Docker image runs as `www-data`, keeps its own APP_KEY in the volume, migrates and has a health check.
- Installers handle a lot of real Windows trouble already (Docker PATH after winget, Docker Desktop start-up wait, VC++ runtime, WSL hint).
- Bangla is first-class: translations, word-based chunking, a test for every Ollama message having a Bangla string.

## Test requirements in short

Every High and Critical fix needs a feature test that fails today. The list is in `IMPROVEMENT_ROADMAP.md`. The most important missing test groups are: intra-team permissions (member vs member, viewer vs member, admin vs owner), removed-member behaviour, registration defaults per install path, widget abuse limits, usage recorded when a stream is aborted, and SSRF rejection in SaaS mode.

## Approval

Nothing has been fixed. I am waiting for your approval on which items to fix, and in what order, before any code is changed.
