# Changelog

All notable changes to EasyIT AI Workspace are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- **Desktop app for Windows, macOS and Linux** (NativePHP): the Desktop builds workflow now runs on
  version tags as well as by hand, builds `EasyIT AI Workspace-<version>-setup.exe`, a macOS `.dmg`
  and Linux `.AppImage` and `.deb`, and attaches them to the GitHub release.
- App icon (also the browser tab icon, which was empty), an app menu (with links to the guide, problem reports and Ollama), and developer
  tools turned off in the desktop app.

### Changed
- Desktop app: the background worker may now run for up to an hour, so model downloads and file
  indexing finish; the auto-updater is off until updates are published; test and server files are
  left out of the installer.
- README rewritten as a step-by-step guide: install with or without Docker, Docker Desktop and
  WSL on Windows, first run, connecting models, update, stop and uninstall, backups,
  troubleshooting, and a Bangla quick start.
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

[Unreleased]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.3...HEAD
[0.1.3]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/easybdit/EasyIT-AI-Workspace/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/easybdit/EasyIT-AI-Workspace/releases/tag/v0.1.0
