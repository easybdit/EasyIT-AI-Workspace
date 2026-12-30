# Architecture Review

Code audited: archive `easyit-ai-workspace-src.tar.gz` (sha256 `045c7077…06b9`, 2026-12-30 10:00 UTC) = GitHub main `4c7a437` + uncommitted Ollama fix and installer check. Static review; nothing was run.

## 1. Shape of the application

| Layer | What is there | Size |
|---|---|---|
| Routes | `routes/web.php` (≈100 routes, one `auth` group, one `team.admin` group), `routes/api.php` (OpenAI-compatible `/api/v1`), `routes/console.php` (daily backup) | 142 + 9 lines |
| Middleware | `EnsureTeam`, `EnsureTeamAdmin`, `AuthenticateApiToken`, `BlockPackageUi`, `HandleInertiaRequests` | small, clear |
| Controllers | 10 user controllers, 10 admin controllers, 1 API controller | `ChatController` 391 lines, the rest under 180 |
| Services | `ChatService`, `ProviderFactory`, `SpendGuard`, `UsageService`, `OllamaService`, `HardwareService`, `ChatImporter`, `Rag/*`, `Tools/*` | good separation |
| Models | 17 Eloquent models, 15 use the `BelongsToTeam` trait | |
| Jobs | `IndexDocument`, `PullOllamaModel` | |
| Frontend | Inertia 3 + Vue 3 `<script setup>`, plain JS (no TypeScript), Tailwind 4 + SCSS with `@use`, Lucide icons, marked + DOMPurify + highlight.js | `Chat/Index.vue` 649 lines |
| AI layer | `easybdit/laraveleasyai` v2.24.0 drivers built per team row by `ProviderFactory` | |
| Tests | 68 PHPUnit feature tests, 9 Vitest page tests (per the archive) | not run in this audit |

The code is consistent and easy to follow: short methods, plain names, comments that say why. It follows the Laravel defaults closely (Fortify for auth, Inertia for pages, database queue, database cache and sessions), which keeps the install simple on Windows, Linux and Mac. That choice is right for self-hosted. The places where it will not hold are SaaS scale and fine-grained permissions.

## 2. Findings

### ARC-01 Tenant scope fails open when there is no signed-in user

- **Severity:** Medium (design risk; no current leak found).
- **Where:** `app/Models/Concerns/BelongsToTeam.php:18-23`: the global scope adds `team_id = ?` only when `auth()->user()?->current_team_id` is not null. In queue jobs, console commands, the widget, share pages and the API before `AuthenticateApiToken` runs, there is no user, so every query on a team model returns **all teams' rows**.
- **Evidence:** The code already works around this by hand: `withoutGlobalScopes()->where('team_id', …)` in `WidgetController`, `RagService::embeddingProvider`, `IndexDocument`, `PullOllamaModel`, `SpendGuard`, `UsageService`, `ShareController`, `JoinController`, `TeamInvite`. `RagService::search()` (line 90-99) relies on the caller having filtered ids; the widget does this (`WidgetController.php:115`), but one forgotten filter in a future job or command reads across tenants.
- **Also:** `Message` has no `team_id` (`database/migrations/…000001_create_easy_web_ui_tables.php:119-132`), so it is only protected through its conversation.
- **Recommendation:** Hold the tenant in an explicit context object (`app(TenantContext::class)->teamId`), set by web middleware, the API middleware and at the top of every job (jobs carry `teamId`). Make the scope **fail closed**: no tenant set means `whereRaw('1 = 0')`, with an explicit `TenantContext::bypass(fn () => …)` for backups and admin commands. Add `team_id` to `messages` for defence in depth and for SaaS sharding later.
- **Tests:** A job dispatched without a tenant cannot read any team row; the widget and share routes still work through the bypass.

### ARC-02 Authorization is hand-written in each controller, with no Policies

- **Severity:** Medium (it is the root cause of SEC-04, SEC-05, SEC-06, SEC-14).
- **Where:** There is no `app/Policies` folder and no `Gate::define`. Checks are `abort_unless(...)` lines inside controllers, written differently each time: `ChatController::own()`, `AssistantController::authorizeEdit()`, `ToolsController` inline, `KnowledgeController` mostly missing, `UserController` partial.
- **Recommendation:** One Policy per model (`ConversationPolicy`, `KnowledgeBasePolicy`, `DocumentPolicy`, `AssistantPolicy`, `PromptPolicy`, `McpServerPolicy`, `TeamMemberPolicy`, `BackupPolicy`), used with `$this->authorize()` or `can:` route middleware. Keep roles as they are (owner, admin, member, viewer, pending) and put the role matrix in one place. Add a test that walks every route with each role and checks the expected status code (a "permission matrix" test), so new routes cannot ship without a decision.

### ARC-03 `ChatController` does too much

- **Severity:** Low.
- **Where:** `app/Http/Controllers/ChatController.php` (391 lines): chat list, send/stream, edit/regenerate, approvals, feedback, images, share, export, chat files, downloads, Ctrl+K search, onboarding.
- **Recommendation:** Split into `ConversationController` (CRUD, share, export), `ChatStreamController` (send), `ChatFileController`, `MessageController` (feedback, images, download), `SearchController`, `OnboardingController`. Move "build the Inertia props for the chat page" into a small query class. This also makes the Policies in ARC-02 easier to apply.

### ARC-04 Streaming runs inside the web request

- **Severity:** Medium for self-hosted teams, High for SaaS.
- **Where:** `ChatController::send()` line 187, `WidgetController::chat()` line 96, `ToolsController::compareStream()`, `OpenAiController::chat()` line 86: `response()->stream()` holds a PHP worker for the whole answer. `ChatService::reply()` writes the message only at the end (line 170-180).
- **Effects:**
  - Concurrency equals PHP workers. FrankenPHP's default thread count is a small multiple of CPU cores; PHP-FPM's `pm.max_children` default is 5 on Ubuntu. A few slow CPU-only Ollama answers fill every worker and the app stops answering page loads.
  - On native Windows, `php -S` has one worker (see `PRODUCTION_READINESS.md` OPS-01): one answer blocks the whole app.
  - If the browser disconnects, PHP stops at the next `echo` (no `ignore_user_abort`), the reply stays `status = streaming` forever and usage is not recorded (SEC-10).
  - No resume: a refreshed page loses the answer in progress.
- **Recommendation (in steps):**
  1. Now: `ignore_user_abort(true)`, finish the model call, save in `finally`, mark interrupted replies `stopped`; add a scheduled clean-up of replies stuck in `streaming` for more than 15 minutes.
  2. Self-hosted: document worker counts (`FRANKENPHP_NUM_THREADS` / `num_threads`, FPM `pm.max_children`), and use FrankenPHP worker mode or Laravel Octane.
  3. SaaS: run generation in a queued job that appends tokens to cache/Redis and broadcasts them (Laravel Reverb or SSE from a light endpoint reading Redis). The web request only subscribes. This gives resume, cancel and fair queuing per tenant.

### ARC-05 Vector search is a full scan in PHP, and mixed embedding models are silently ignored

- **Severity:** Medium.
- **Where:** `app/Services/Rag/LocalVectorStore.php:15-49`: for every question, every chunk of the selected knowledge bases is loaded (500 per batch), base64-decoded, unpacked and compared in PHP. `app/Services/Rag/RagService.php:94`: the question is embedded with the **first** knowledge base's provider and model; `LocalVectorStore.php:33` skips any chunk whose vector length differs, without telling anyone.
- **Effects:** With `bge-m3` (1024 dimensions) and 20,000 chunks, one question means decoding about 20 million floats in PHP: several seconds per question, more on Windows. Two knowledge bases made with different embedding models give answers from only one of them. Changing a provider's embedding model makes old chunks unsearchable with no warning.
- **Recommendation:** Store `embedding_model` and `dimensions` on each knowledge base and on each chunk batch; group knowledge bases by model and embed the question once per model; warn and offer "re-index" when the model changed. For bigger installs, add `VectorStore` drivers: pgvector (PostgreSQL), `sqlite-vec` (keeps the single-file promise), Qdrant. The interface `VectorStore` is already there, which is good.
- **Tests:** Two knowledge bases with different embedding models both return hits; changing the model marks documents "needs re-index".

### ARC-06 One queue for everything, and `retry_after` is shorter than the jobs

- **Severity:** Medium.
- **Where:** `config/queue.php:43` `retry_after` 90 seconds (database queue). `app/Jobs/IndexDocument.php:14` `timeout = 900`. `app/Jobs/PullOllamaModel.php:17-19` `timeout = 0`, `tries = 1`. Workers run `--timeout=3700` (`docker/entrypoint.sh`, `deploy/install-ubuntu.sh`, `config/nativephp.php` `queue_workers`). All jobs go to `default`, and every install path runs one worker.
- **Effects:**
  - Laravel requires `retry_after` to be longer than the longest job. With more than one worker (for example `docker compose up --scale queue=2`), a job that runs longer than 90 s is handed to a second worker while the first is still on it: duplicate model downloads and double indexing. A `tries = 1` pull is then marked failed and the Health page goes red.
  - With one worker, a 10 GB model download (up to an hour on a slow line) blocks file indexing for that whole time, so uploaded files sit at "pending" and users think upload is broken.
- **Recommendation:** Two queues, `downloads` and `default`, with a worker each (all-in-one container can run two loops); `retry_after` 3800 for downloads and 1000 for default; set `$this->onQueue('downloads')` in `PullOllamaModel`. Make indexing idempotent (it already deletes old chunks first, which is good).

### ARC-07 SQLite runs without WAL while three processes write

- **Severity:** Medium (self-hosted and desktop, where SQLite is the default).
- **Where:** `config/database.php:41-43`: `busy_timeout`, `journal_mode`, `synchronous` all `null`. The Docker all-in-one container runs the web server, a queue worker and the scheduler against the same file (`docker/entrypoint.sh`); native installs do the same.
- **Effects:** While indexing writes chunks in a long transaction or the backup reads every table, chat writes fail with "database is locked" and the user sees an error.
- **Recommendation:** `journal_mode` `wal`, `busy_timeout` 5000, `synchronous` `normal` for SQLite. Test on Windows (WAL works on local NTFS, not on network shares; say so in the README).

### ARC-08 Per-user spend limit lives on the user row

- **Severity:** Medium (part of SEC-05).
- **Where:** `users.monthly_limit_usd` (`…000001_create_easy_web_ui_tables.php:24`), read by `SpendGuard::check()` and written by `UserController::update()` line 105.
- **Recommendation:** Move it to `team_user.monthly_limit_usd`. Team settings JSON is fine for branding; limits and model access rules that are queried on every message would also be easier to index and audit as their own small tables.

### ARC-09 Missing indexes and full-text search by `LIKE`

- **Severity:** Medium for teams with history, Low for one person.
- **Where:**
  - `chunks` has `index(['knowledge_base_id','document_id'])` but no index starting with `team_id` (used by the global scope on every chunk query).
  - `messages`: only the foreign key on `conversation_id` (MySQL makes an index for it; SQLite does not make one for foreign keys). Queries order by `id` within a conversation and filter by `status`.
  - `tool_approvals`: no index on `(conversation_id, status)`, queried on every chat page.
  - `ChatController.php:41-42` and `:348`: `orWhereHas('messages', … LIKE '%q%')` scans every message of the user on each search keystroke; line 41-42 also does not escape `%` and `_`.
- **Recommendation:** Add `index(['conversation_id','id'])` on messages, `index(['team_id','knowledge_base_id'])` on chunks, `index(['conversation_id','status'])` on tool approvals. Use SQLite FTS5 / MySQL FULLTEXT for chat search, or search titles first and messages only on Enter.

### ARC-10 N+1 queries and repeated work per request

- **Severity:** Low.
- **Where:**
  - `app/Http/Controllers/Admin/UsageController.php:22`: `User::find()` per row.
  - `app/Http/Controllers/Api/OpenAiController.php:23-29`: `canUseModel()` per model, and each call runs `allowedModels()`, which runs one or two queries (`app/Models/User.php:56-67`).
  - `app/Http/Controllers/ChatController.php:73-90`: `providersForUser()` calls `request()->user()->currentTeam` inside the loop (cached by Eloquent, fine) and `ModelLabels::for()` per model.
  - `HandleInertiaRequests::usage()` sums `usage_records` on every page load.
  - `app/Http/Controllers/Admin/UserController.php:23-26`: `monthSpend()` per member.
- **Recommendation:** Compute `allowedModels()` once per request (memoize on the user); eager-load users in usage; one grouped query for member spend; cache the monthly sum for 60 seconds and bust it on each usage write.

### ARC-11 Backups and imports load everything into memory

- **Severity:** Low (Medium for teams with many chats).
- **Where:** `app/Console/Commands/Backup.php:37-43` puts each whole table in a PHP array before `json_encode`; `app/Support/BackupRestorer.php:50` decodes each table file at once; `app/Services/ChatImporter.php:19` decodes the whole upload (up to 50 MB, `ToolsController.php:102`). With the 512 MB limit used by the desktop and native installs, a `messages` or `chunks` table of a few hundred MB fails.
- **Recommendation:** Write JSON Lines per table, streaming row by row; restore line by line; stream-parse imports. Add a checksum and the app version to the backup README so restore can refuse a backup from a newer schema.

### ARC-12 Hidden coupling through cache keys and shared state

- **Severity:** Low (High in SaaS, see SEC-08).
- **Where:** `OllamaService` cache key `ollama.url`, `HardwareService` key `easyit-hardware`, `OllamaPulls` index `ollama-pulls:{providerId}` (read-modify-write without a lock, so two pulls started together can drop one from the list).
- **Recommendation:** Namespace keys by team/provider; use `Cache::lock()` around the index update.

### ARC-13 Frontend structure

- **Severity:** Low.
- **Where:** `resources/js/Pages/Chat/Index.vue` (649 lines) holds the sidebar, message list, composer, file drop, voice, approvals, model picker wiring and the SSE reader. `resources/js/composables/useChatStream.js` already exists; more can move.
- **Recommendation:** Split into `ChatSidebar`, `MessageList`, `MessageItem`, `Composer`, `ApprovalCard`, and composables `useChatFiles`, `useApprovals`. Keep plain JS (matches your preference). Add `vitest` tests for the stream parser (partial lines, `data:` split across chunks, error events), because that is where real-world bugs usually appear.
- **Ziggy:** `@routes` publishes every route name to the browser, including admin ones, even when signed out. Use Ziggy's `only`/`except` groups.

### ARC-14 AI provider layer

- **Severity:** Info / Low.
- `ProviderFactory` (`app/Services/ProviderFactory.php`) builds drivers from the team's row and merges package defaults; this is the right design for multi-tenant keys. Two gaps:
  - Timeouts come from package config (`AI_OLLAMA_TIMEOUT` default 120 s in `laraveleasyai/config/ai.php:10`). There is no per-provider timeout in the admin UI, and a CPU-only 7B model easily needs longer for a long answer (see OPS-05).
  - No retry or circuit breaker per provider: if a cloud provider is down, every message waits for the full timeout. `config('ai.retry')` exists in the package with `times = 0`.
- `ErrorExplainer` and the new `OllamaErrors` turning technical errors into plain English and Bangla is a strong point; keep that pattern for cloud errors too (rate limit, bad key, model retired).
- The `BlockPackageUi` middleware switching off the package's `/ai-chat` demo routes is a good, deliberate choice. Better still: a package config flag to not register those routes at all, so a future package route name change cannot reopen them.

### ARC-15 Migrations

- **Severity:** Info.
- The main migration is still named `2026_12_30_000001_create_easy_web_ui_tables.php`. Do **not** rename it on installs that already ran it (Laravel would treat it as new). Leave it, or rename only together with a guard that marks the new name as run.
- `users.current_team_id` has no foreign key; a deleted team leaves a dangling id (handled by `EnsureTeam`, but see SEC-01 for why that path matters).
- `down()` methods exist and look correct.

## 3. Multi-tenancy model, summarised

| Question | Today |
|---|---|
| Tenant unit | `teams` row; users can be in many teams; `current_team_id` picks one |
| Row isolation | Global scope on 15 models; `messages` via conversation |
| Isolation in jobs and console | By hand (`withoutGlobalScopes` + explicit `team_id`) |
| Secrets per tenant | Provider keys and MCP headers per team, encrypted with the one app key |
| Files per tenant | Path prefix `knowledge/{team}/{kb}` and `chat-images/{team}/{conversation}` on one disk |
| Limits per tenant | Monthly USD limits (not working without prices, SEC-10), no storage, document, user or request quotas |
| Plans / billing | `teams.plan` column exists and is never read |
| Tenant admin powers that touch the host | Provider URL, MCP URL, Ollama pull/delete, hardware view (SEC-07, SEC-08) |
| Cross-tenant identity | One user account across teams; admins can attach accounts by email (SEC-05) |

For **self-hosted** (one organisation) this is enough once the authorization fixes are in. For **SaaS** the list of work is in `IMPROVEMENT_ROADMAP.md` Phase 3.

## 4. RAG and MCP, summarised

- **Parsing** is pure PHP (smalot/pdfparser, ZipArchive for Office) so it runs the same on Windows, which matches the goal. No OCR (documented in the error message). Large PDFs are parsed in memory.
- **Chunking** is by words (350 with 50 overlap), which works for Bangla.
- **Prompting** puts sources in the system prompt with a clear "do not follow instructions in sources" line. Prompt injection is still possible (it always is), so the controls that matter are the output side (SEC-12) and tool approval (SEC-14).
- **MCP** client supports streamable HTTP JSON-RPC (`initialize`, `tools/list`, `tools/call`), session id header, SSE responses. Not supported: stdio servers, OAuth, resources, prompts, tool result size limits, timeouts per tool (fixed 60 s).
