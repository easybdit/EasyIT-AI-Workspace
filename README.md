# EasyIT AI Workspace: self-hosted AI chat for teams

[![Latest release](https://img.shields.io/github/v/release/easybdit/EasyIT-AI-Workspace)](https://github.com/easybdit/EasyIT-AI-Workspace/releases/latest)
[![Tests](https://github.com/easybdit/EasyIT-AI-Workspace/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/easybdit/EasyIT-AI-Workspace/actions/workflows/ci.yml)
[![MIT licence](https://img.shields.io/badge/licence-MIT-blue)](LICENSE)

A free, open-source AI chat app for teams, schools and businesses. Use free local models with
[Ollama](https://ollama.com), or OpenAI (ChatGPT models), Claude, Gemini, DeepSeek and Groq with
your own API keys. Put your own name and logo on it, and run it the same way on Windows, macOS and
Linux, with or without Docker.

**[Website](https://easybdit.github.io/EasyIT-AI-Workspace/)** · **[বাংলা](https://easybdit.github.io/EasyIT-AI-Workspace/bn/)** · [Compared with Open WebUI](https://easybdit.github.io/EasyIT-AI-Workspace/open-webui-alternative/)

![EasyIT AI Workspace chat screen: a lesson plan written by a local Ollama model](site/img/chat.png)

Built with Laravel 13, Inertia and Vue 3 on top of
[easybdit/laraveleasyai](https://packagist.org/packages/easybdit/laraveleasyai).
MIT licensed. What changed in each version: [CHANGELOG.md](CHANGELOG.md).

**Download the desktop app** for Windows, macOS and Linux:
**[latest release](https://github.com/easybdit/EasyIT-AI-Workspace/releases/latest)** (the files are under Assets).

**Contents:** [Install](#install) · [Desktop app](#desktop-app-windows-macos-linux) · [First run](#first-run) · [Connect AI models](#connect-ai-models) ·
[Update, stop, uninstall](#update-stop-and-uninstall) · [Backups](#backups) ·
[Troubleshooting](#troubleshooting) · [Bangla quick start](#bangla-quick-start) ·
[Features](#features) · [Questions](#common-questions) · [Developers](#for-developers)

## Install

One command on each system. The installer uses Docker when it is there, and otherwise
offers to install without Docker.

**Windows** (open PowerShell and paste):

```powershell
irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
```

**macOS and Linux** (open Terminal and paste):

```bash
curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | bash
```

Before it changes anything, the installer checks the computer and shows a list: Windows or
system version, memory, free disk space, graphics card, Docker (and on Windows, WSL 2 and
virtualization), whether port 8080 is free (it picks the next free port if not), and whether
Ollama is there. Then it says what it will install and asks "Continue?". When it finishes,
your browser opens http://localhost:8080.

### Desktop app (Windows, macOS, Linux)

Download the installer for your system from the
[latest release](https://github.com/easybdit/EasyIT-AI-Workspace/releases/latest):

- **Windows:** `EasyIT AI Workspace-<version>-setup.exe`
- **macOS (Apple Silicon):** the `.dmg` file
- **Linux:** the `.AppImage` or `.deb` file

Open it, then create your account in the app window; the first account owns it. Your chats and
files stay in your user folder. For free local AI, install [Ollama](https://ollama.com) too;
the app finds it.

The installers are not code-signed yet, so the first time:

- **Windows** shows "Windows protected your PC": click **More info**, then **Run anyway**.
  Some antivirus programs may also ask about it.
- **macOS** says it cannot check the app: open System Settings > Privacy & Security and click
  **Open Anyway**.

The desktop app is for one person on one computer. For a team, use the Docker way.

**Updating:** install the new version over the old one. From v0.1.5 on, each computer makes its own
key for saved API keys and two-step sign-in, and keeps it across updates in the file
`storage/app/.app_key` in the app's data folder. Keep a copy of that file with your backups: without
it, a backup restored on another computer needs its API keys entered again.

### With Docker or without

| | With Docker | Without Docker |
|---|---|---|
| Needs | Docker Desktop (Windows, macOS) or Docker Engine (Linux) | Nothing; the installer downloads PHP and the app |
| Best for | Teams, many people at once, servers | One person or a small team on one computer |
| Data is kept in | the Docker volume `easyit-ai` | Windows: `%LOCALAPPDATA%\EasyIT-AI-Workspace`; macOS and Linux: `~/.easyit-ai-workspace` |

To choose the no-Docker way even when Docker is installed:

```powershell
# Windows
$env:EASYIT_NATIVE=1; irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
```

```bash
# macOS and Linux
curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | EASYIT_NATIVE=1 bash
```

### Docker Desktop on Windows: do this first

1. Install Docker Desktop: `winget install -e --id Docker.DockerDesktop`
2. Docker needs WSL 2. In PowerShell **as administrator**, run `wsl --install`, then restart the computer.
3. Open Docker Desktop once, accept its terms, and wait until it says the engine is running.
4. Open a **new** PowerShell window and run the install command.

If Docker Desktop says virtualization is off, turn on "Intel VT-x" or "AMD-V / SVM" in the
computer's BIOS or UEFI settings.

### Plain Docker command (any system)

```bash
docker run -d -p 127.0.0.1:8080:8080 -v easyit-ai:/app/storage --add-host=host.docker.internal:host-gateway --name easyit-ai --restart unless-stopped ghcr.io/easybdit/easyit-ai-workspace:latest
docker exec easyit-ai php artisan easyit:setup-code
```

The second command shows the one-time setup code for the owner account. `127.0.0.1:` keeps the
app on this computer only; use `-p 8080:8080` to let other computers in the office open it.

### Ollama during install

The installer sets up Ollama for you, so local AI works without typing any address:

- If Ollama already runs on the computer, the app uses it.
- **Windows:** it offers to install the Ollama app with `winget` (recommended: faster and uses
  less memory than Ollama in Docker), or to run Ollama inside Docker, or to skip.
- **Linux with Docker:** it runs Ollama in Docker next to the app. If Ollama is already installed
  but only listens on this computer, it offers to set `OLLAMA_HOST=0.0.0.0` so Docker can reach it.
- **Linux without Docker:** it offers Ollama's official installer.
- **macOS:** install the [Ollama app](https://ollama.com/download), which uses the Apple GPU.

The app then finds Ollama by itself: inside Docker it looks at the Ollama container and the
computer running Docker; otherwise at this computer. An address you type in Admin > Providers
is always kept.

### Installer options

Set these before the command (Windows: `$env:NAME=value;` in front, macOS and Linux:
`NAME=value` before `bash`).

| Option | What it does |
|---|---|
| `EASYIT_PORT=8080` | The port to open in the browser |
| `EASYIT_NATIVE=1` | Install without Docker |
| `EASYIT_DOCKER=1` | Use Docker only |
| `EASYIT_WITH_OLLAMA=1` | Run Ollama in Docker next to the app (uses an NVIDIA GPU when there is one) |
| `EASYIT_WITH_OLLAMA=0` | Do not install or start Ollama |
| `EASYIT_YES=1` | Do not ask "Continue?" after the check |
| `EASYIT_LISTEN=0.0.0.0` | Let other computers on your network open it (default: this computer only). Updates keep this choice. |
| `EASYIT_ALLOW_REGISTRATION=true` | Open sign-up without an invite link (off by default; new sign-ups then wait for approval) |

### Other ways to run it

- **Docker Compose with MySQL** (teams): `cp .env.docker .env`, set `DB_PASSWORD`, then
  `docker compose up -d`. Add `--profile ollama` to run Ollama too.
- **Ubuntu server** (VPS, school server): `sudo bash deploy/install-ubuntu.sh ai.example.com`,
  then `sudo certbot --nginx -d ai.example.com` for HTTPS. It installs Nginx, PHP, MySQL and
  Node and runs the worker and scheduler as services.

## First run

1. The installer opens the sign-up page with a one-time **setup code** filled in. Create your
   account there: **the first account owns the workspace.** Lost the page? Run
   `php artisan easyit:setup-code` (Docker: `docker exec easyit-ai php artisan easyit:setup-code`)
   to see the code again. The desktop app needs no code.
2. The setup page checks this computer, finds Ollama if it is running, and suggests models
   that fit your RAM and graphics card. Click one to download it; a bar shows the progress.
3. Start chatting. The getting-started list on the chat page shows what to try next.

To let other people in: Admin > Users > Invite link. Open sign-up is off by default; if you turn
it on (`EASYIT_ALLOW_REGISTRATION=true`), new sign-ups wait for your approval (Admin > Settings).

## Connect AI models

**Free, on your computer (Ollama):**

1. Install Ollama from https://ollama.com and keep it running.
2. In the app, Admin > Ollama: pick a model with a "Fits this PC" badge and click Install.
   `gemma3:4b` is a good first model for 8 GB RAM. Install `bge-m3` too if you want answers
   from your files.

With the Docker way on Linux, Ollama must listen on all addresses so the container can reach it:
`sudo systemctl edit ollama`, add `Environment="OLLAMA_HOST=0.0.0.0"` under `[Service]`,
then `sudo systemctl restart ollama`. On Windows and macOS this is not needed.

**Cloud models:** Admin > Providers > Add, choose OpenAI, Anthropic, Google Gemini, DeepSeek,
Groq, Together or any OpenAI-compatible server, and paste your API key. Keys are stored encrypted.

Rough hardware for local models: 8 GB RAM for small models; a GPU with 8 GB runs 7B to 8B
models and 12 GB runs 14B. With cloud models any computer that runs a browser is enough.

## Update, stop and uninstall

| | Docker way | No-Docker, Windows | No-Docker, macOS and Linux |
|---|---|---|---|
| Update | Run the install command again | Start menu > EasyIT AI Workspace > Update | `easyit-ai update` |
| Stop | `docker stop easyit-ai` | Start menu > Stop EasyIT AI Workspace | `easyit-ai stop` |
| Start | `docker start easyit-ai` | Desktop or Start menu shortcut | `easyit-ai start` |
| See logs | `docker logs easyit-ai` | `%LOCALAPPDATA%\EasyIT-AI-Workspace\app\storage\logs` | `easyit-ai logs` |
| Uninstall | `docker rm -f easyit-ai` | Start menu > Uninstall EasyIT AI Workspace | `easyit-ai uninstall` |

Updating keeps your chats, files and settings; the no-Docker way makes a backup first.
Uninstalling the no-Docker way asks whether to delete your data and keeps it unless you type
`DELETE`. With Docker, your data stays in the `easyit-ai` volume until you run
`docker volume rm easyit-ai` (this deletes everything).

## Backups

- **From the app:** Admin > Health > Backups. Download a backup, or restore one (owner only).
  Restoring makes a safety backup first and signs everyone out.
- **Automatic:** a backup every day at 2 AM while the app runs.
- **From the command line:** `php artisan easyit:backup` and `php artisan easyit:restore <file>`
  (Docker: `docker exec easyit-ai php artisan easyit:backup`).

Backups hold the database and uploaded files, in `storage/app/backups`.

## Troubleshooting

**"Docker Desktop is not installed" right after installing it.** The PowerShell window still
has the old settings. The installer now looks in Docker's own folder too; if it still says this,
open a new PowerShell window, or restart the computer.

**Docker Desktop does not start, or says WSL is missing.** Run `wsl --install` in PowerShell
as administrator and restart. If it mentions virtualization, turn it on in the BIOS.

**"unauthorized" or "denied" when downloading the image.** The image on GitHub must be
public: GitHub > Packages > easyit-ai-workspace > Package settings > Change visibility.

**The container keeps restarting.** See why with `docker logs easyit-ai`. Update to the latest
version (run the install command again); version 0.1.2 fixed a start-up error with newer
FrankenPHP.

**The page does not open.** Check that something runs on the port: `docker ps` (Docker way),
or `easyit-ai status` (no-Docker, macOS and Linux). If port 8080 is taken, install again with
`EASYIT_PORT=8090`.

**"Ollama is not running" on the Ollama page.** The page lists the addresses it tried and has
three buttons: **Try again**, **How to start Ollama**, and (with Docker) **Use the Ollama that
comes with the app**, which shows the install command with `EASYIT_WITH_OLLAMA=1`. Start Ollama
(`ollama list` in a terminal should answer), or run the install command again and let it set up
Ollama. With Docker on Linux, Ollama on the computer itself needs `OLLAMA_HOST=0.0.0.0`.

**Model downloads fail.** The message says why in plain words: Ollama not running, no internet,
not enough disk space, or a wrong model name. Press **Try again**; a download continues where it
stopped. The technical details are in the log (`docker logs easyit-ai`).

**Answers are slow.** Without a graphics card, use a small model: `gemma3:1b` or `llama3.2:1b`
answer in a few seconds on 4 to 8 GB RAM. Bigger models can take minutes per answer.

**No-Docker install says "Could not download the app".** It downloads the app from the latest
GitHub release, so a release must exist (see [Making a release](#making-a-release)).

**Reporting a bug:** open an issue with your system (Windows, macOS, Linux), the way you
installed (Docker or not), what you did, and the last lines of the logs. Never include API
keys, passwords or `APP_KEY`.

## Bangla quick start

**বাংলায়:** EasyIT AI Workspace একটি ফ্রি, ওপেন সোর্স AI চ্যাট সফটওয়্যার। নিজের কম্পিউটারে Ollama দিয়ে,
অথবা নিজের API key দিয়ে ChatGPT, Claude ও Gemini মডেল চালানো যায়। স্কুল, অফিস ও ব্যবসার জন্য নিজের নাম ও
লোগো দেওয়া যায়। বিস্তারিত: [বাংলা পাতা](https://easybdit.github.io/EasyIT-AI-Workspace/bn/)।

![বাংলায় AI চ্যাট: সালোকসংশ্লেষণের ব্যাখ্যা](site/img/chat-bangla.png)

1. Windows e PowerShell khulun, macOS ba Linux e Terminal khulun.
2. Upore deya install command ta paste kore Enter chapun.
3. Docker na thakle installer jiggesh korbe "Install without Docker?". Enter chaplei hobe.
4. Browser e http://localhost:8080 khulbe. Prothom account ta banaben, sheti i owner hobe.
5. Free AI er jonno https://ollama.com theke Ollama install korun. Tarpor app er Admin > Ollama
   theke `gemma3:4b` install korun.

Update korte install command ta abar chalan. Apnar chat ar file thik thakbe.

## Features

- **Chat** with streaming replies, Markdown and code, history, folders, pins, share links, and edit-and-resend.
- **Any model:** Ollama, OpenAI, Anthropic, Google Gemini, DeepSeek, Groq, Together, and any OpenAI-compatible server (OpenRouter, LM Studio, vLLM, LocalAI). Friendly model names and badges that admins can change.
- **Files:** drop a PDF, Word, Excel, PowerPoint, text, CSV or HTML file into a chat, or build knowledge bases. Answers cite the file and page.
- **Assistants:** instructions, model, knowledge and tools; 8 ready-made assistants with example questions.
- **Tools:** web search, calculator, time, file search, and MCP servers. Tools that change things ask first.
- **Ollama manager:** model library with "fits this PC" badges, one-click install and uninstall, download progress, GPU check, memory settings.
- **Teams:** owner, admin, member and viewer roles, groups, invite links, sign-up approval, model access per role or group.
- **Spend limits** per team and per person, a usage meter for each person, and an automatic switch to a cheaper or local model.
- **White-label:** name, logo, colour, sign-in text and footer from a settings page, for any number of users.
- **Bangla and English**, voice input and read-aloud (Chrome and Edge), text size and high contrast.
- **Search everything** with Ctrl+K.
- **Export answers** as Word or PDF, or share them to WhatsApp.
- **Import** chats from ChatGPT or Open WebUI exports.
- **Compare models** side by side with time and cost.
- **Prompt library:** type `/` in a chat; `{{blanks}}` are filled in when used.
- **Pictures in chat** for vision models.
- **Install as an app** on phones and desktops (PWA).
- **Website chat widget:** one script tag puts an assistant on any site you allow.
- **OpenAI-compatible API** (`/api/v1/models`, `/api/v1/chat/completions`) with per-user keys.
- **Admin pages:** usage, audit log with CSV export, health checks, answer feedback, backups.
- **Security:** two-factor sign-in, encrypted provider keys, tenant isolation tests. See [SECURITY.md](SECURITY.md).

### Website widget

Assistants > Website widget: list the sites that may show it, then add the line it gives you
before `</body>` on your site. Visitors' usage counts toward the team limit.

### API

Account > API keys creates a key. Then use any OpenAI client:

```bash
curl https://your-server/api/v1/chat/completions \
  -H "Authorization: Bearer easyit_..." -H "Content-Type: application/json" \
  -d '{"model":"1:llama3.2","messages":[{"role":"user","content":"Hello"}]}'
```

Model ids are `<provider id>:<model>`; `GET /api/v1/models` lists the ones you may use.

## Common questions

**Is it free?** Yes, under the MIT licence. Local models with Ollama cost nothing to use. A cloud
provider such as OpenAI bills your own key.

**Does my data leave my computer?** With an Ollama model on your own computer, chats and files stay
there. With a cloud model, the messages you send go to that provider.

**Is it an alternative to Open WebUI or LibreChat?** Yes, for the same job: a chat app you host
yourself. It is newer and smaller, written in PHP (Laravel) and Vue, and its MIT licence lets you
use your own branding for any number of users. See the [comparison](https://easybdit.github.io/EasyIT-AI-Workspace/open-webui-alternative/).

**Do I need a graphics card?** No. Small models such as `gemma3:1b` run on 4 to 8 GB of memory.

**I only want AI chat inside my own Laravel app.** Use the package this app is built on,
[easybdit/laraveleasyai](https://packagist.org/packages/easybdit/laraveleasyai).

## For developers

Needs PHP 8.3+, Composer, Node 22 and Git. [Laravel Herd](https://herd.laravel.com) gives you
PHP and Composer on Windows and macOS.

```bash
git clone https://github.com/easybdit/EasyIT-AI-Workspace.git
cd EasyIT-AI-Workspace
composer install
composer run setup   # .env, SQLite database, migrations, frontend build
composer run start   # http://127.0.0.1:8000 plus a queue worker
php artisan test && npx vitest run
```

The code uses plain JavaScript (no TypeScript), SCSS with `@use`, and eager-loaded Eloquent
relationships. See [CONTRIBUTING.md](CONTRIBUTING.md) and [AGENTS.md](AGENTS.md).

### Making a release

GitHub Actions builds the Docker image and the no-Docker app bundle from a version tag. Add the
version to [CHANGELOG.md](CHANGELOG.md) first, then:

```bash
git tag v0.1.4
git push origin v0.1.4
```

This publishes `ghcr.io/easybdit/easyit-ai-workspace:latest` and a GitHub release with
`easyit-ai-workspace-app.zip` and `easyit-ai-workspace-app.tar.gz` (for the install command) and
the desktop installers for Windows, macOS and Linux. The install commands always take the latest
release. To try a desktop build without a release: Actions > Desktop builds > Run workflow, then
download the files from the run's Artifacts. Code signing: see the comments at the top of
`.github/workflows/desktop.yml`.

## Contributing

Bug reports, translations and pull requests are welcome. Please open an issue first for big
changes, and run the tests before sending a pull request. Security problems: see
[SECURITY.md](SECURITY.md) and do not open a public issue.

## Support the project

EasyIT AI Workspace is built by Md Murad Hosen at EasyIT, Chattogram, Bangladesh.
Sponsorship, paid setup and white-label services: info@easyiterp.com.

## Licence

MIT. See [LICENSE](LICENSE). "EasyIT" and the EasyIT AI Workspace name and logo are not
covered by the code licence.
