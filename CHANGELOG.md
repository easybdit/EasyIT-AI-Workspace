# Changelog

All notable changes to EasyIT AI Workspace are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- A website in English and Bangla, in the `site` folder, published with GitHub Pages: overview, a
  comparison with Open WebUI, and guides for Laravel developers and for Ollama without Docker.
- README: screenshots, common questions and a Bangla introduction. The developer steps now include
  `composer install`.

### Security
- **Desktop app: each computer has its own encryption key.** Saved API keys, MCP headers and two-step
  sign-in secrets were encrypted with a key inside the installer, the same for everyone and new in
  each version, so an update could make them unreadable. Now each install makes its own key on first
  run and keeps it in the app's data folder. Secrets saved by v0.1.4 are moved to the new key by
  themselves. Docker and no-Docker installs do not change.

## [0.1.4] - 2027-01-02

### Security
These come from the code audit in `docs/audit/` (roadmap items P0-1 to P0-7).
- **Removed members lose access.** Someone removed from a self-hosted workspace no longer gets a new
  team of their own (as its owner they could reach install-wide pages); they are signed out with a
  plain message, and an invite link still lets them back in. Their API keys for that team are
  deleted, and API keys stop working for anyone who is no longer an active member.
- **Backups are for the install owner only:** the first account, or an owner of the organisation
  team. Owning some other team is no longer enough.
- **Sign-up is closed by default** everywhere (config, `.env.example`, the no-Docker installers,
  the desktop app). People join with an invite link or are added by an admin. If you turn open
  sign-up on (`EASYIT_ALLOW_REGISTRATION=true`), new sign-ups wait for an admin's approval by
  default. The no-Docker installers set `EASYIT_ALLOW_REGISTRATION=false` on install and update
  unless you pass `EASYIT_ALLOW_REGISTRATION=true`.
- **Setup code for the first account.** A fresh install needs a one-time code to create the owner
  account, so nobody else on the network can claim it first. The installers open the sign-up page
  with the code filled in; `php artisan easyit:setup-code` shows it again (Docker:
  `docker exec easyit-ai php artisan easyit:setup-code`, also printed in `docker logs`). The desktop
  app needs no code (`EASYIT_SETUP_CODE=false`).
- **Owners are protected:** only an owner can change or remove another owner, and a team always
  keeps at least one owner.
- **Knowledge files have permissions.** Files dropped into a chat can be seen and searched only by
  that chat's owner, and cannot be attached to other people's chats or assistants (lists saved
  earlier are filtered too). In a team knowledge base, only its maker or an admin can add, remove or
  re-index files or delete it; everyone in the team can still read and search it.
- **Restore is safer:** a backup can no longer put scripts (`.php` and similar) or hidden server
  files (`.htaccess`) on disk, and only pictures go into the public folder. The Docker web server and
  the Ubuntu nginx setup never run PHP files under `/storage`.
- **Docker is local-only by default:** the installers publish the app on `127.0.0.1` (this computer).
  `EASYIT_LISTEN=0.0.0.0` opens it to the office network and prints the address other computers
  use. Updates keep that choice (they used to switch a no-Docker LAN install back to local only).
- **Package updates:** `spomky-labs/cbor-php` 3.5.2 (used for passkeys), and `minimatch` and
  `editorconfig` (used only for tests), fix published security warnings.

### Added
- The Docker installers make a backup inside the data volume before they replace the container, and
  report clearly when `docker run` fails instead of waiting two minutes.
- The sign-in page shows messages such as "You no longer have access" and "Restored, please sign in
  again".
- **Check before install:** the installers first show a checklist of the computer (memory, disk,
  graphics card, Docker, WSL 2 and virtualization on Windows, port, Ollama, needed tools), say what
  will be installed, and ask before changing anything. A busy port 8080 moves to the next free one.
  `EASYIT_YES=1` skips the question. The setup page shows the same checklist for local AI.
- **Ollama is found by itself.** Inside Docker the app looks at the Ollama container and then the
  computer running Docker (inside a container, 127.0.0.1 is the container itself); elsewhere at
  this computer. The address that works is saved, also when a chat or a download finds it. An
  address typed by an admin is kept.
- **Installers set up Ollama:** Ollama runs in Docker next to the app by default; on Windows the
  installer offers the Ollama app with winget; on Linux it can let Docker reach an installed Ollama.
  `EASYIT_WITH_OLLAMA=0` skips this.
- The Ollama page explains a stopped Ollama in plain English and Bangla, lists the addresses it
  tried, and offers Try again, How to start Ollama, and Use the Ollama that comes with the app.
- A tip on computers without a graphics card: small models answer much faster.
- **Desktop app for Windows, macOS and Linux** (NativePHP): the Desktop builds workflow now runs on
  version tags as well as by hand, builds `EasyIT AI Workspace-<version>-setup.exe`, a macOS `.dmg`
  and Linux `.AppImage` and `.deb`, and attaches them to the GitHub release.
- App icon (also the browser tab icon, which was empty), an app menu (with links to the guide, problem reports and Ollama), and developer
  tools turned off in the desktop app.

### Fixed
- Tests on Windows: `.env.example` and `.env.docker` keep Unix line endings on every computer, and the
  sign-up default test accepts Windows line endings in copies cloned earlier.
- Model downloads no longer show raw technical errors (for example "fopen ... Connection
  refused"); they show what went wrong and what to do, and the detail goes to the log.

### Changed
- Desktop app: the background worker may now run for up to an hour, so model downloads and file
  indexing finish; the auto-updater is off until updates are published; test and server files are
  left out of the installer.
- README rewritten as a step-by-step guide: install with or without Docker, Docker Desktop and
  WSL on Windows, first run, connecting models, update, stop and uninstall, backups,
  troubleshooting, and a Bangla quick start.
- README: a download link for the desktop app at the top.
- Added this changelog.

## [0.1.3] - 2026-12-30

### Added
- First release with the no-Docker app bundle attached (`easyit-ai-workspace-app.zip` and
  `easyit-ai-workspace-app.tar.gz`), built from the 0.1.2 fixes with all checks passing.

## [0.1.2] - 2026-12-30

### Fixed
- The Docker container no longer restarts in a loop with current FrankenPHP: removed the
  `flush_interval` setting from the Caddyfile, which FrankenPHP no longer accepts.
- Tests on GitHub: removed the empty `tests/Unit` suite from `phpunit.xml` and made the
  ChatGPT import test independent of the time zone.
- The release bundle script runs with `bash`, so it works after the files are copied on Windows.

### Added
- `.gitattributes` keeps Unix line endings in shell scripts and Docker files.

## [0.1.1] - 2026-12-30

### Changed
- Renamed from "Easy Web UI" to **EasyIT AI Workspace** everywhere: folder, config file
  (`config/workspace.php`), settings (`EASYIT_*` in place of `EWU_*`), commands
  (`easyit:backup`, `easyit:restore`) and API key prefix (`easyit_`).
  If your `.env` has lines starting with `EWU_`, rename them to `EASYIT_`.

### Added
- **Install with or without Docker.** The Windows, macOS and Linux installers use Docker when it
  is there and otherwise offer a no-Docker install (PHP for Windows, or FrankenPHP on macOS and
  Linux) with Start menu shortcuts on Windows and the `easyit-ai` command on macOS and Linux.
- The Windows installer finds Docker right after `winget install`, starts Docker Desktop when it
  is not running, and explains WSL 2.
- GitHub release workflow that builds the ready-to-run app bundle from version tags.
- **Ollama manager:** download progress with speed and time left, cancel and retry; model
  suggestions for this computer's RAM and graphics card; a 22-model library with Install and
  Uninstall and "fits this PC" badges; GPU check; keep-alive and context settings; unload a model;
  option to run Ollama in Docker with an NVIDIA GPU.
- **12 user-friendly features:**
  - drop a file into a chat and ask about it;
  - friendly model names and badges that admins can rename;
  - voice input and read-aloud;
  - invite links and sign-up approval;
  - a getting-started checklist, and plain error messages with a fix button;
  - 8 ready-made assistants with example questions;
  - edit a question, or retry with another model;
  - Ctrl+K search;
  - a usage meter for each person;
  - download answers as Word or PDF, or share them to WhatsApp;
  - text size and high contrast;
  - backup download and restore from the admin page.
- New design: Inter and Noto Sans Bengali fonts, icons, sidebar layout, split-screen sign-in, dark mode.
- Test checklist for trying every feature on your own computer.

## [0.1.0] - 2026-12-30

First public code.

### Added
- Chat with streaming replies, Markdown and code, history, folders, pins, share links and export.
- Providers: Ollama, OpenAI, Anthropic, Google Gemini, DeepSeek, Groq, Together and any
  OpenAI-compatible server.
- Files and knowledge bases (PDF, Word, Excel, PowerPoint, text, CSV, HTML) with cited answers.
- Assistants with instructions, model, knowledge and tools, private or shared with groups.
- Tools: web search, calculator, time, file search and MCP servers, with a confirm step for tools
  that change things.
- Teams with owner, admin, member and viewer roles, groups and model access rules.
- Monthly spend limits per team and per person, with an automatic switch to a cheaper or local model.
- White-label settings: name, logo, colour, sign-in text and footer.
- Bangla and English interface.
- Setup wizard that finds Ollama and downloads starter models.
- Import from ChatGPT and Open WebUI, side-by-side model comparison, prompt library, pictures in
  chat, installable app (PWA), website chat widget.
- OpenAI-compatible API with per-user keys.
- Admin pages: usage, audit log with CSV export, health checks, answer feedback.
- Daily backups (`php artisan easyit:backup`).
- Two-factor sign-in and encrypted provider keys.
- One-command Docker install for Windows, macOS and Linux, Docker Compose with MySQL, and an
  Ubuntu server script.

[Unreleased]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.4...HEAD
[0.1.4]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/easybdit/EasyIT-AI-Workspace/releases/tag/v0.1.0
