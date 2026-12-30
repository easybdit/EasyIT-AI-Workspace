# EasyIT AI Workspace

A self-hosted AI chat app for teams, schools and businesses. Use Ollama on your own
computer or cloud models with your own keys, put your own name and logo on it, and
run it the same way on Windows, Linux and macOS.

Built with Laravel 13, Inertia and Vue 3 on top of
[easybdit/laraveleasyai](https://packagist.org/packages/easybdit/laraveleasyai).
MIT licensed: white-label it for any number of users.

## Features

- **Chat** with streaming replies, Markdown and code, history, search, folders, pins, share links, export.
- **Any model:** Ollama, OpenAI, Anthropic, Google Gemini, DeepSeek, Groq, Together, and any OpenAI-compatible server (OpenRouter, LM Studio, vLLM, LocalAI).
- **Files and knowledge bases:** PDF, Word, Excel, PowerPoint, text, CSV and HTML. Answers cite the file and page.
- **Assistants:** instructions, model, knowledge and tools, shared with the team or private, limited to groups if you want.
- **Tools:** web search, calculator, time, file search, and MCP servers. Tools that change things ask the user first.
- **Teams:** owner, admin, member and viewer roles, groups, model access per role or group.
- **Spend limits:** monthly limits per team and per person, with an automatic switch to a cheaper or local model.
- **White-label:** name, logo, colour, sign-in text and footer from a settings page. No code changes.
- **Bangla and English** interface.
- **Setup wizard** that finds Ollama on the machine and downloads starter models.
- **Ollama model manager:** download and remove models from the admin page.
- **Import** chats from ChatGPT (`conversations.json`) or Open WebUI exports.
- **Compare models** side by side with time and cost.
- **Prompt library:** type `/` in a chat; `{{blanks}}` are filled in when used.
- **Pictures in chat** for vision models (OpenAI, Anthropic, Gemini, compatible servers).
- **Install as an app** on phones and desktops (PWA), plus a native desktop app.
- **Website chat widget:** one script tag puts an assistant on any site you allow.
- **OpenAI-compatible API** (`/api/v1/models`, `/api/v1/chat/completions`) with per-user keys.
- **Admin pages:** usage by person and model, audit log with CSV export, health checks, answer feedback.
- **Backups:** `php artisan easyit:backup`, daily at 2 AM with the scheduler.
- **Two-factor sign-in**, encrypted provider keys, tenant isolation tests. See [SECURITY.md](SECURITY.md).

## Quick start (one command)

**Windows** (PowerShell):

```powershell
irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
```

**macOS and Linux:**

```bash
curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | bash
```

The installer picks the way for you:

- **With Docker** (first choice when Docker is installed). If Docker Desktop is installed but
  not running, the installer starts it and waits. Data stays in the `easyit-ai` volume.
- **Without Docker.** When there is no Docker, it asks, then downloads PHP (Windows: PHP from
  windows.php.net; macOS and Linux: one FrankenPHP file) and the ready-made app. No Composer,
  Node or Git needed. Windows gets Start menu and desktop shortcuts (open, Stop, Update,
  Uninstall) and starts it when you sign in. macOS and Linux get the `easyit-ai` command:
  `easyit-ai start | stop | status | logs | update | uninstall`.

To always use the no-Docker way: `$env:EASYIT_NATIVE=1` before the Windows command, or
`EASYIT_NATIVE=1 bash` in place of `bash` on macOS and Linux. The no-Docker way needs a
GitHub release (see "Making a release" below). On Windows it suits one person or a small
team; for many people at once use Docker.

**Or the plain Docker command, on any system:**

```bash
docker run -d -p 8080:8080 -v easyit-ai:/app/storage --add-host=host.docker.internal:host-gateway --name easyit-ai --restart unless-stopped ghcr.io/easybdit/easyit-ai-workspace:latest
```

Open http://localhost:8080 and create your account: the first one owns the workspace.
To update, run the installer again; your data stays (the no-Docker way also makes a backup first).
For free local AI, install [Ollama](https://ollama.com) on the same computer; the setup page finds it.

### Making a release

The Docker image and the no-Docker app bundle are built by GitHub Actions from a version tag:

```bash
git tag v0.1.0
git push origin v0.1.0
```

This makes `ghcr.io/easybdit/easyit-ai-workspace:latest` and a GitHub release with
`easyit-ai-workspace-app.zip` and `easyit-ai-workspace-app.tar.gz`. Make the image public once
in GitHub (Packages > easyit-ai-workspace > Package settings > Change visibility).

## Install

Pick one. All three run the same app.

### 1. Desktop app (one person, Windows, macOS, Linux)

Download the installer for your system from the Releases page, open it, and create your
account. It keeps its data in your user folder. For free local AI, install
[Ollama](https://ollama.com) too; the setup wizard finds it.

### 2. Docker Compose with MySQL (teams, any system)

```bash
cp .env.docker .env
# set DB_PASSWORD in .env, then:
docker compose up -d     # APP_KEY is made on first start and kept in the storage volume
```

Open http://localhost:8080 and sign up: the first account owns the workspace.
To run Ollama in Docker too: `docker compose --profile ollama up -d`.
On a Mac, install Ollama directly instead, because Docker on macOS cannot use the Apple GPU.

### 3. Ubuntu server (VPS, school server, Nokshi Server)

```bash
sudo bash deploy/install-ubuntu.sh ai.example.com
sudo certbot --nginx -d ai.example.com    # HTTPS
```

The script installs Nginx, PHP, MySQL and Node, builds the app, and starts the queue
worker and scheduler as services.

### For developers (Windows, macOS, Linux)

Needs PHP 8.3+, Composer and Node 22. [Laravel Herd](https://herd.laravel.com) gives you
PHP on Windows and macOS.

```bash
composer run setup   # .env, SQLite database, migrations, frontend build
composer run start   # http://127.0.0.1:8000 plus a queue worker
php artisan test && npm test
```

## Hardware for local AI

With cloud providers any computer that runs a browser is enough, and a small VPS
(2 vCPU, 4 GB RAM) runs the app for a team. For Ollama: 8 GB RAM is the minimum for
small models; a GPU with 8 GB runs 7B to 8B models and 12 GB runs 14B.

## Website widget

Assistants > Website widget: list the sites that may show it, then add the line it gives
you before `</body>` on your site. Visitors' usage counts toward the team limit.

## API

Account > API keys creates a key. Then use any OpenAI client:

```bash
curl https://your-server/api/v1/chat/completions \
  -H "Authorization: Bearer easyit_..." -H "Content-Type: application/json" \
  -d '{"model":"1:llama3.2","messages":[{"role":"user","content":"Hello"}]}'
```

Model ids are `<provider id>:<model>`; `GET /api/v1/models` lists the ones you may use.

## Support the project

EasyIT AI Workspace is built by Md Murad Hosen at EasyIT, Chattogram, Bangladesh.
Sponsorship and paid setup or white-label services: info@easyiterp.com.

## Licence

MIT. See [LICENSE](LICENSE). "EasyIT" and the EasyIT AI Workspace name and logo are
not covered by the code licence.
