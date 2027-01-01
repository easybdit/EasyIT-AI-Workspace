# Production Readiness

Code audited: archive `easyit-ai-workspace-src.tar.gz` (sha256 `045c7077…06b9`, 2026-12-30 10:00 UTC) = GitHub main `4c7a437` + uncommitted Ollama fix and the new installer pre-install check. Static review; no installer, container or desktop build was run in this audit.

## 1. Ratings

| Target | Rating now | After P0 + P1 fixes | What decides it |
|---|---|---|---|
| One person, own PC | 7 / 10 | 8.5 / 10 | Desktop APP_KEY (SEC-15), single-threaded native Windows server (OPS-01), installers not yet tested end to end |
| Small trusted team, self-hosted on LAN | 5 / 10 | 8 / 10 | SEC-01, SEC-02, SEC-04, SEC-06, SQLite WAL, HTTPS |
| Enterprise self-hosted | 3.5 / 10 | 6 / 10 | SSO, HTTPS, SMTP, security headers, encrypted backups, monitoring, retention, policy-based authz |
| Public SaaS | 2 / 10 | 4 / 10 | Needs the Phase 3 work in the roadmap: SSRF guard, tenant-isolated Ollama, billing and quotas, queued streaming, email verification, abuse controls |

## 2. SaaS readiness (separate assessment)

| Area | State | Blocking? |
|---|---|---|
| Row isolation between tenants | Good (global scope + test) but fails open without a user (ARC-01) | No, but harden |
| Tenant admin can reach internal network | Yes (SEC-07) | **Yes** |
| Tenants share host Ollama, GPU, disk, caches | Yes (SEC-08) | **Yes** |
| Admin can attach other tenants' users | Yes (SEC-05) | **Yes** |
| Spend control | Not working without prices (SEC-10) | **Yes** |
| Billing, plans, trials, invoices | None (`teams.plan` unused) | **Yes** |
| Quotas (storage, documents, users, requests) | None | **Yes** |
| Email verification, password reset mail | Off / log only (SEC-17) | **Yes** |
| Public widget abuse controls | Weak (SEC-09) | **Yes** |
| Streaming at scale | In-request, worker-bound (ARC-04) | **Yes** |
| Vector search at scale | PHP full scan (ARC-05) | Yes for big tenants |
| Backups per tenant, data export, deletion | Install-wide only; user chat export exists; no team deletion or export | Yes (GDPR-style requests) |
| Observability (metrics, tracing, error tracking) | Logs only | Yes |
| Terms, privacy policy, DPA | Not in scope of code | Yes |

**Verdict:** not ready for public SaaS. It can run as a **managed single-tenant** service today (one install per customer, which you host), after the self-hosted fixes. That is the realistic first commercial step.

## 3. Enterprise self-hosted readiness (separate assessment)

| Requirement | State |
|---|---|
| Install on Windows, Linux, Mac | Yes: Docker, native, desktop, Ubuntu script (untested end to end, see §5) |
| HTTPS | Not set up by any installer. Docker/Caddy listens on HTTP `:8080`; Ubuntu nginx on port 80. `SESSION_SECURE_COOKIE` unset. |
| SSO (OIDC/SAML), LDAP/AD | None. Fortify password + 2FA only. Most enterprises will ask for this first. |
| Roles and permissions | Owner/admin/member/viewer/pending + groups for model access; gaps in SEC-04, SEC-06, SEC-14 |
| Audit log | Yes, with CSV export; not tamper-evident; tool arguments logged; no retention setting |
| Backups | Daily zip of all tables and files; not encrypted, contains password hashes and sessions; no off-site target; restore has the RCE path in SEC-11 |
| Secrets | Encrypted with APP_KEY; key rotation not supported (`APP_PREVIOUS_KEYS` would work but is not documented) |
| Data retention / deletion | User can delete own chats; no automatic retention, no team deletion |
| Air-gapped / offline | Good: Ollama local, fonts bundled locally (`@fontsource-variable/*` in `resources/js/app.js:4-5`), no CDN |
| Monitoring | `/up` health route and an admin Health page; no metrics endpoint, no alerting |
| Mail | Not configured by installers; password reset goes to the log (SEC-17) |
| Upgrades | Docker: pull and recreate, data in volume; native: backup first then update (`install.ps1:276`); migrations run on start |
| Licence | MIT, own code |

**Verdict:** good for an SME office server after the P0/P1 fixes. For companies with an IT department, SSO + HTTPS + SMTP setup + encrypted backups are the minimum.

## 4. Operations findings

### OPS-01 Native Windows uses PHP's single-threaded built-in server

- **Severity:** High for the no-Docker Windows path.
- **Where:** `install.ps1:357` starts `php -S ${Listen}:$Port` with Laravel's `server.php`. PHP's built-in server handles one request at a time; `PHP_CLI_SERVER_WORKERS` is not supported on Windows.
- **Effect:** While one answer streams (seconds to minutes on a CPU), every other request waits: page clicks, the second browser tab, the Ollama download progress poll, a second user. People will say "the app hangs". Linux/Mac native installs use FrankenPHP (`install.sh`), which does not have this problem.
- **Fix:** Use the FrankenPHP Windows build if it fits your support needs, or Caddy + `php-cgi` with several processes, or nginx-for-Windows + `php-cgi` pool. As a stop-gap, run 2-4 `php -S` instances on consecutive ports behind a tiny proxy. Test: two browser tabs, one long answer, the other tab loads in under 2 seconds.

### OPS-02 Ollama timeout cuts long CPU answers

- **Severity:** Medium (4-8 GB PCs without a GPU).
- **Where:** `easybdit/laraveleasyai` `config/ai.php:10` `AI_OLLAMA_TIMEOUT` default 120 seconds; the app does not override it and has no per-provider timeout.
- **Effect:** The first message loads the model into RAM (can take 30-60 s on a hard disk), then a long answer at 3-5 tokens per second passes 120 s and stops with an error. Users think it broke.
- **Fix:** Per-provider timeout (default 600 s for Ollama), set `AI_OLLAMA_TIMEOUT` in installers, and a "loading the model into memory…" notice on the first message after idle.

### OPS-03 HTTP only on every path

- **Severity:** Medium (High once used over a LAN or VPS).
- **Where:** `docker/Caddyfile:6` (`:8080`), `deploy/install-ubuntu.sh:62` (`listen 80`).
- **Fix:** Ubuntu script: offer certbot when a domain is given. Docker: document Caddy automatic HTTPS (`SERVER_NAME=ai.example.com`), set `SESSION_SECURE_COOKIE=true` when the app URL is https, trust proxies when behind one (no `trustProxies` configuration in `bootstrap/app.php`, so `$request->ip()` and throttles see the proxy's address behind nginx/Cloudflare).

### OPS-04 Queue and SQLite settings

See ARC-06 (`retry_after` 90 s, one queue: a model download blocks file indexing) and ARC-07 (SQLite without WAL while web, worker and scheduler write).

### OPS-05 Desktop app

- Builds are unsigned (`.github/workflows/desktop.yml:7-13`), so SmartScreen and macOS Gatekeeper warn; documented in README.
- Fixed after v0.1.4 (SEC-15): each install has its own key for saved secrets (`app/Support/DesktopKey.php`). Still to do by hand before v0.1.5: save an API key in v0.1.4, install the new build over it, check chat still works.
- Registration open in the desktop `.env` (`scripts/desktop-env.php:17`); fine for one person on one PC if the app listens on localhost only, which NativePHP does.
- `local native:build` could not run in the earlier build sandbox, so no installer has been built and opened yet.

### OPS-06 Docker image

- Good: non-root (`Dockerfile:39`), health check, migrations on start, key kept in the volume, assets built in a separate stage, multi-arch (amd64, arm64).
- `:latest` is only published from `v*` tags (`.github/workflows/docker.yml:38`), and `install.ps1:30` pulls `:latest`. A fix pushed to `main` reaches nobody until a tag is made. Fine, but say so in CONTRIBUTING.
- Base images and Actions are pinned by tag, not digest. Low.
- `.dockerignore` does not exclude `storage/app` (SEC-23).

### OPS-07 Installer runs `main`, app download is the latest release

- **Severity:** Low/Medium.
- **Where:** README and `install.ps1:2,387` use `raw.githubusercontent.com/.../main/install.ps1`; the app zip is `releases/latest/download/easyit-ai-workspace-app.zip` (`install.ps1:35`).
- **Effect:** An installer change on `main` that expects a new app bundle runs against the older release until you tag. Pin the installer to the release (`releases/latest/download/install.ps1` uploaded as a release asset) so both always match.

### OPS-08 Observability

Logs only (`LOG_CHANNEL=stderr` in Docker, files natively). Suggest: Sentry/GlitchTip DSN option, a `/metrics` endpoint (requests, stream durations, queue depth, provider errors), and email/Telegram alert on failed jobs or failed backup.

## 5. Testing status

- The archive contains 68 PHPUnit feature tests and 9 Vitest tests. CI runs them on Ubuntu, Windows and macOS with PHP 8.3 and 8.4 (`.github/workflows/ci.yml:14-15`), and builds the Docker image. That is a strong base for a project this young.
- This audit did **not** run them (no dependency install was allowed). The build thread reported them passing.
- All AI calls in tests are faked (`AI::fake()`); no test talks to a real Ollama or cloud API.
- **Not tested anywhere yet:** real Ollama models, the Windows native installer end to end, the desktop installers, Docker image on a clean Windows PC, the Ubuntu script, restore of a real backup on another machine, updates that keep data.
- **Test gaps that matter most:** intra-team permissions (who can delete/read whose files), removed-member behaviour, registration defaults per install path, SaaS-mode SSRF rejection, widget origin and quota, usage recorded on abort, two concurrent streams on native Windows, SQLite under concurrent writes.

## 6. Normal-user audit: Windows, from install to first chat

This walks the path a non-technical Windows user takes, using the Windows installer as it is in the audited archive. The installer now has a pre-install check (`Invoke-Preflight`, `install.ps1:470-542`) that lists Windows version, RAM, free disk, graphics card, Docker, WSL 2, virtualization, port, Ollama and winget, says what will be installed, and asks "Continue?". That closes several of the gaps that were open earlier today.

### 6.1 The steps and where they can go wrong

| Step | What the user does | What can go wrong | What the code does now |
|---|---|---|---|
| 1. Start | Opens PowerShell, pastes `irm …/install.ps1 \| iex` | Does not know what PowerShell is; corporate PC blocks scripts (AppLocker / Constrained Language Mode); antivirus flags "download and run" | `irm \| iex` is not blocked by the normal execution policy (it runs a string, not a file). No check for Constrained Language Mode. README has no "how to open PowerShell" line. |
| 2. Check | Reads the check list, presses Enter | Text scrolls past, colours unreadable on some themes | Clear `[ OK ]` / `[ !! ]` / `[ -- ]` marks and a summary of what will be installed (`install.ps1:470-542`). Good. |
| 3a. Docker way | Docker Desktop already installed | Docker not started; first-run terms and sign-in screen; WSL 2 missing; virtualization off in BIOS; needs a restart | Finds Docker after winget, starts it and waits 3 minutes, WSL and virtualization shown in the check, hint to run `wsl --install`. Does not detect "Docker is waiting for you to accept its terms". |
| 3b. No-Docker way | No Docker | windows.php.net down or blocked; VC++ runtime missing; download cut by slow internet | Downloads PHP, installs VC++ with winget if needed, clear message if PHP still does not run. No retry on a cut download. |
| 4. Port | — | Port 8080 used by another program | New: finds the next free port and uses it (`install.ps1:455-460`, check at 508-519). The test binds `127.0.0.1` only, so a program listening on all interfaces may not be seen (see 6.2, item 2). |
| 5. Ollama | Picks 1 (app), 2 (Docker) or 3 (skip) | winget missing; Ollama download slow; user picks Docker on a PC without NVIDIA | Choice menu with a recommendation, waits for Ollama to answer, plain message if winget fails. |
| 6. App starts | Browser opens by itself | Container never started (port, image pull), app took longer than 2 minutes | Browser opens at the URL (`install.ps1:171`, `:447`). On failure: "See what happened with: docker logs …" (`:175`), which a normal user cannot read. `docker run` exit code is not checked (`:152-158` pipes to `Out-Null`). |
| 7. First account | Creates the owner account | Someone else on the network gets there first (Docker publishes on all interfaces) | First account becomes owner (SEC-03). No setup code. |
| 8. Setup wizard | Picks Ollama or a cloud key, downloads a model | 4 GB RAM PC picks a model too big; download fails half way | Wizard shows a check list (RAM, disk, GPU, Ollama) and recommends `gemma3:1b` under 7 GB RAM (`app/Support/OllamaLibrary.php:56`), progress bar, plain errors, "Try again" resumes. Good. |
| 9. First chat | Types a question | Very slow first answer (model loading); answer cut at 120 s (OPS-02); app frozen in other tabs on native Windows (OPS-01) | No "loading model" notice; 120 s timeout; single-threaded native server. |
| 10. Voice | Presses the microphone | Firefox has no speech recognition | Microphone hidden when not supported (`resources/js/composables/useSpeech.js:6-7,16`); README says Chrome and Edge. Fine. |
| 11. Next day | Restarts the PC | App does not come back | Native: Startup-folder shortcut starts it at sign-in (`install.ps1:434`). Docker: `--restart unless-stopped`, but only once Docker Desktop itself starts at sign-in (a Docker Desktop setting the installer does not check). |

### 6.2 The specific worries, checked against the code

Rating: **covered** (the code handles it), **partly** (some handling or only a README line), **missing**.

| # | Worry | Rating | Evidence and what is left |
|---|---|---|---|
| 1 | Docker Desktop needs WSL 2 and BIOS virtualization | **Partly** | Pre-install check shows WSL 2 and virtualization (`install.ps1:495-505`) and hints `wsl --install`. It does not run `wsl --install` for the user (needs admin and a restart) and cannot turn on BIOS virtualization; that needs a short picture guide per PC brand. Recommend: when either is missing, offer the no-Docker way first instead of Docker. |
| 2 | Port 8080 already in use | **Covered / partly** | Next free port chosen automatically (`install.ps1:508-519`). Gap: `Test-PortFree` binds loopback only (`:457`), so a program bound to `0.0.0.0:8080` can be missed on some Windows setups; test both `Loopback` and `Any`. The `docker run` exit code is still not checked (`:152-158`), so a failed start still ends in a 2-minute wait. |
| 3 | 4 GB RAM makes models slow, users think it broke | **Partly** | Warned in the installer check and the setup page; small model recommended. Missing: the 120 s timeout (OPS-02) and a "first answer loads the model, this can take a minute" notice in the chat. |
| 4 | Voice only in Chrome/Edge | **Covered** | Button hidden when the browser cannot do it; README says so. Optional: a tooltip "Voice works in Chrome and Edge". |
| 5 | PowerShell execution policy, SmartScreen/Defender on `irm \| iex` and the `.exe` | **Partly** | `irm \| iex` is not stopped by execution policy; shortcuts use `-ExecutionPolicy Bypass`. SmartScreen for the unsigned `.exe` is documented in README ("More info > Run anyway"). Not handled: company PCs in Constrained Language Mode or with AppLocker, where the script fails with a confusing error. Real fix: code signing (Azure Trusted Signing is prepared in `desktop.yml`). |
| 6 | Antivirus false positives | **Partly** | README mentions "some antivirus programs may also ask". Downloading `php.exe` and running hidden PowerShell windows (`install.ps1:357-363`, `-WindowStyle Hidden`) is a pattern some antivirus products flag. Signing and a published SHA-256 per release help; also submit the installer to Microsoft's false-positive portal once. |
| 7 | Windows Firewall prompt | **Partly** | Native default listens on `127.0.0.1` (`install.ps1:211`), so no prompt. With `EASYIT_LISTEN=0.0.0.0` Windows asks about `php.exe`; the installer does not say this will happen or add a rule. Docker Desktop handles its own rule. Add one line before starting: "Windows may ask whether php.exe can use the network: choose Private networks." |
| 8 | Docker Desktop needs a reboot, first-run sign-in screen, paid licence for companies over 250 staff | **Partly / missing** | Reboot and first-start terms are mentioned (`install.ps1:559`, "accept its terms, and restart the computer if it asks"). The **licence** is not mentioned anywhere: Docker Desktop needs a paid subscription for organisations with more than 250 employees or more than USD 10 million revenue. Say this in the check output and README, and point companies to the no-Docker way or Docker Engine inside WSL. |
| 9 | Hyper-V / WSL off on Windows Home | **Partly** | WSL 2 works on Home; Hyper-V is not needed. The check reports WSL, but not "Virtual Machine Platform" feature state. Same fix as #1: prefer no-Docker on Home. |
| 10 | Proxy or slow internet during image/model download | **Partly** | Ollama model downloads: progress, speed, time left, cancel and resume on "Try again" (covered). Docker image pull: plain `docker pull` output, no retry (`install.ps1:118-122`). PHP and app zip downloads: `Invoke-WebRequest` with no retry and no progress shown (the progress bar is already switched off for speed, `install.ps1:26`, so the window looks frozen during a slow download; print the size and a dot per MB). Corporate proxies: Windows PowerShell uses the system proxy by default, Docker and Ollama need their own proxy settings; not documented. |
| 11 | C: drive filling up from the WSL disk and models | **Partly** | Check shows free space on the `%LOCALAPPDATA%` drive (`install.ps1:484-487`) and the setup page shows free space. Not covered: Docker's WSL virtual disk grows on C: and does not shrink by itself; the Ollama app keeps models in `%USERPROFILE%\.ollama` on C:. Document `OLLAMA_MODELS` to move models to D:, and Docker Desktop's "disk image location" setting. Show model sizes before download (already done in the library). |
| 12 | App does not start again after a PC restart | **Covered / partly** | Native: Startup-folder shortcut (`install.ps1:434`). Docker: `--restart unless-stopped` plus Docker Desktop's own "start when you sign in" setting. Ollama app starts at sign-in by default. Not covered: if Docker Desktop's auto-start is off, nothing tells the user. A Start menu "Open EasyIT AI Workspace" shortcut for the Docker way that starts Docker Desktop and waits would close this. |
| 13 | Browser opening by itself after install | **Covered** | `Start-Process $Url` at the end of both ways (`install.ps1:171,447`); native start shortcut opens it unless `-NoBrowser`. |
| 14 | Reaching it from other PCs on the LAN | **Partly, with a safety issue** | Docker: reachable from the LAN **by default** (`-p ${Port}:8080`, `install.ps1:154`), which combined with first-user-is-owner (SEC-03) and open registration on native/desktop (SEC-02) is risky. Native: local only unless `EASYIT_LISTEN=0.0.0.0`. Neither path prints the LAN address (`http://192.168.x.x:8080`). Also, `update.ps1` does not pass `EASYIT_LISTEN` on (`install.ps1:383-389`; `settings.ps1` keeps `$Listen` but `Install-WithoutDocker` reads `$env:EASYIT_LISTEN`), so **running Update silently switches a LAN install back to local only**. Fix both: one question "Only this PC, or other PCs in the office too?", print the LAN URL, add a firewall rule for Private networks only, and carry the choice through updates. |
| 15 | Forgotten owner password with no mail set up | **Missing** | Password reset mails go to the log (`MAIL_MAILER=log`), there is no admin "reset password" button and no `artisan` command for it. Today the only way out is `php artisan tinker`. Add `php artisan easyit:reset-password {email}` (prints a one-time password), a Start menu "Reset owner password" for native installs, and `docker exec easyit-ai php artisan easyit:reset-password …` in the README. |
| 16 | Update path that keeps data | **Covered / partly** | Native: makes a backup, keeps data (`install.ps1:276-277`). Docker: keeps the volume, but makes no backup before replacing the container (`install.ps1:146-150`); add `docker exec … easyit:backup` first. Desktop: see SEC-15 (APP_KEY changes per build). Running Update re-asks "Continue?" from the pre-install check; pass `EASYIT_YES=1` in `update.ps1`. |
| 17 | Bangla font and text rendering | **Covered** | Noto Sans Bengali bundled with the app (`resources/js/app.js:5`), so it works offline and on PCs without Bangla fonts. The Word download names `'Noto Sans Bengali'` first (`resources/views/message-export.blade.php:8`), which most PCs do not have installed; add `'Nirmala UI'` (built into Windows 10/11) and `'Vrinda'` to that list so Word picks a real Bangla font. |
| 18 | Error messages a normal user understands | **Partly** | Ollama errors are now plain English and Bangla (`app/Support/OllamaErrors.php`), chat errors through `ErrorExplainer`. Installer failure messages still send people to `docker logs` (`install.ps1:175`) or the `storage\logs` folder (`:441`). Print the last 20 lines of the log and the three most likely causes instead. |
| 19 | Two people typing at once on the native install | **Missing** | OPS-01: single-threaded `php -S`. |
| 20 | Antivirus or Windows quarantines `php.exe` later | **Missing** | Start shortcut fails silently (hidden window). `start.ps1` should check that `php.exe` exists and runs, and say so. |

### 6.3 Plain failure messages to add

| Situation | Message to show (English; add Bangla) |
|---|---|
| Port busy and no free port nearby | "Port 8080 is used by another program. Close that program, or run the installer again with another port: `$env:EASYIT_PORT=8090; irm … \| iex`." |
| `docker run` failed | "Docker could not start EasyIT AI Workspace. Most common reasons: Docker Desktop is still starting, or the port is in use. Wait one minute and run the installer again." |
| Docker Desktop waiting for terms | "Docker Desktop is open but waiting for you. Look for its window, accept its terms, then run the installer again." |
| WSL 2 missing | "Docker needs a Windows feature called WSL 2. Easiest: install without Docker (press Y). Or open PowerShell as administrator, type `wsl --install`, restart, and run this again." |
| Virtualization off | "Docker needs virtualization, which is switched off in this PC's BIOS. Easiest: install without Docker (press Y)." |
| Slow first answer | "Loading the AI model into memory. The first answer after a while can take up to a minute on this PC." |
| Answer timed out | "The AI took too long on this computer. Try a smaller model (gemma3:1b), or ask an admin to raise the time limit." |
| Disk almost full | "Only 3 GB free on C:. This model needs 5 GB. Free some space or pick a smaller model." |
| Forgot password, no mail | "Ask the owner to reset it. Owner: Start menu > EasyIT AI Workspace > Reset password." |

### 6.4 Install-to-first-use checklist (for testing on a clean Windows PC)

Run each line on a clean Windows 10 22H2 and Windows 11 machine, one with 4 GB RAM and no GPU, one with 16 GB and NVIDIA.

- [ ] Paste the one-line command in Windows PowerShell 5.1 and in PowerShell 7: the check list appears and nothing changes before "Continue?".
- [ ] With another program on port 8080 (`python -m http.server 8080 --bind 0.0.0.0`): installer picks 8081 and says so.
- [ ] No Docker: installs without Docker, Start menu and desktop shortcuts appear, browser opens.
- [ ] Docker installed but not running: installer starts it and continues.
- [ ] Docker installed, WSL missing: installer explains and offers no-Docker.
- [ ] Virtualization off in BIOS: check shows it, installer offers no-Docker.
- [ ] Ollama not installed: option 1 installs it with winget and it answers.
- [ ] First account: owner; second browser on another PC cannot register (Docker way) unless invited.
- [ ] Setup wizard recommends `gemma3:1b` on the 4 GB PC and a larger model on the 16 GB PC.
- [ ] Model download: pull the network cable half way, reconnect, "Try again" continues.
- [ ] First chat in Bangla and English: answer appears, Bangla renders correctly.
- [ ] On the 4 GB PC: a long answer finishes without a timeout.
- [ ] While one answer streams, a second tab loads the chat list in under 2 seconds (native and Docker).
- [ ] Voice input in Chrome and Edge; microphone hidden in Firefox.
- [ ] Upload a PDF, ask about it, get a cited answer.
- [ ] Restart the PC: the app comes back by itself (native and Docker).
- [ ] Run Update: chats, files, settings, port and LAN choice are kept; a backup appears on the Health page.
- [ ] Forgotten password: owner can reset without mail.
- [ ] Uninstall: asks before deleting data; keeps it when told to.
- [ ] Desktop `.exe`: SmartScreen text matches README; update to the next version keeps saved API keys.

## 7. Go-live checklist (self-hosted team)

- [ ] `EASYIT_ALLOW_REGISTRATION=false`, invite-only, approval on (SEC-02)
- [ ] SEC-01, SEC-04, SEC-06 fixed and tested
- [ ] HTTPS with a real certificate; `SESSION_SECURE_COOKIE=true`; trusted proxies set if behind a proxy
- [ ] SMTP configured; password reset tested
- [ ] Prices entered for every paid model, or token limits set (SEC-10)
- [ ] SQLite WAL on, or MySQL/PostgreSQL for more than about 10 users
- [ ] Separate queue for model downloads (ARC-06)
- [ ] Backup copied off the machine daily; restore tested on a second machine
- [ ] `APP_KEY` stored in a password manager
- [ ] Security headers on (SEC-13)
- [ ] Ollama timeout raised for CPU-only servers (OPS-02)
