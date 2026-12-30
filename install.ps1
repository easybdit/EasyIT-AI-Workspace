# EasyIT AI Workspace installer for Windows (PowerShell).
#   irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
#
# Two ways, same app:
#   Docker Desktop (first choice when it is installed): your data stays in the "easyit-ai" volume.
#     If Docker Desktop is installed but not running, this starts it and waits.
#   Without Docker: downloads PHP for Windows and the ready-made app into
#     %LOCALAPPDATA%\EasyIT-AI-Workspace, and adds Start menu and desktop shortcuts
#     (EasyIT AI Workspace, Stop, Update, Uninstall). It starts by itself when you sign in.
# Run it again any time to update; your chats and files are kept.
#
# Options (set before running, for example:  $env:EASYIT_NATIVE=1; irm ... | iex):
#   EASYIT_NATIVE=1        install without Docker, even when Docker is there
#   EASYIT_DOCKER=1        use Docker only, never the no-Docker way
#   EASYIT_PORT=8080       port to open in the browser
#   EASYIT_IMAGE, EASYIT_NAME   Docker image and container name
#   EASYIT_WITH_OLLAMA=1   run Ollama in Docker next to the app (uses an NVIDIA GPU when one is found)
#   EASYIT_WITH_OLLAMA=0   do not install or start Ollama (cloud models only, or Ollama elsewhere)
#   (not set)              use Ollama if it already runs on this PC; otherwise offer to install the
#                          Ollama app (recommended on Windows) or run it in Docker
#   EASYIT_YES=1           skip the "Continue?" question after the check of this PC
#   EASYIT_LISTEN=0.0.0.0  let other computers on your network open it (default: this computer only)

function Install-EasyITWorkspace {
    $ErrorActionPreference = 'Stop'
    $ProgressPreference = 'SilentlyContinue'
    try { [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12 } catch {}

    $Port   = if ($env:EASYIT_PORT)  { $env:EASYIT_PORT }  else { '8080' }
    $Image  = if ($env:EASYIT_IMAGE) { $env:EASYIT_IMAGE } else { 'ghcr.io/easybdit/easyit-ai-workspace:latest' }
    $Name   = if ($env:EASYIT_NAME)  { $env:EASYIT_NAME }  else { 'easyit-ai' }
    $Url    = "http://localhost:$Port"
    $Repo   = 'easybdit/EasyIT-AI-Workspace'
    $Home_  = Join-Path $env:LOCALAPPDATA 'EasyIT-AI-Workspace'
    $AppZip = if ($env:EASYIT_APP_URL) { $env:EASYIT_APP_URL } else { "https://github.com/$Repo/releases/latest/download/easyit-ai-workspace-app.zip" }

    function Say($text) { Write-Host "==> $text" -ForegroundColor Magenta }
    function Warn($text) { Write-Host $text -ForegroundColor Red }
    function Ask($question, $default) {
        $answer = Read-Host $question
        if (-not $answer) { $answer = $default }
        return ($answer -match '^[Yy]')
    }

    # ------------------------------------------------------------ Ollama (free local AI)

    function Test-HostOllama {
        try { Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 3 | Out-Null; return $true } catch { return $false }
    }

    # Installs the Ollama app for Windows with winget and waits until it answers.
    function Install-OllamaApp {
        if (-not (Get-Command winget -ErrorAction SilentlyContinue)) { return $false }
        Say 'Installing Ollama for Windows (free local AI, about 1 GB)'
        $ErrorActionPreference = 'Continue'
        winget install -e --id Ollama.Ollama --accept-package-agreements --accept-source-agreements | Out-Host
        for ($i = 0; $i -lt 30; $i++) { if (Test-HostOllama) { return $true }; Start-Sleep -Seconds 2 }
        $app = Join-Path $env:LOCALAPPDATA 'Programs\Ollama\ollama app.exe'
        if (Test-Path $app) { Start-Process $app }
        for ($i = 0; $i -lt 30; $i++) { if (Test-HostOllama) { return $true }; Start-Sleep -Seconds 2 }
        return $false
    }

    # Returns 'host' (Ollama app on this PC), 'bundled' (Ollama in Docker) or 'none'.
    function Get-OllamaPlan([bool]$dockerWay) {
        if ($env:EASYIT_WITH_OLLAMA -eq '1' -and $dockerWay) { return 'bundled' }
        if (Test-HostOllama) { Say 'Ollama is already running on this PC: the app will use it'; return 'host' }
        if ($env:EASYIT_WITH_OLLAMA -eq '0') { return 'none' }
        if ($env:EASYIT_WITH_OLLAMA -eq '1') { return $(if (Install-OllamaApp) { 'host' } else { 'none' }) }
        Write-Host ''
        Write-Host 'Ollama (free AI that runs on this PC) is not installed.'
        Write-Host '  1 = Install the Ollama app for Windows (recommended: faster, uses less memory)'
        if ($dockerWay) { Write-Host '  2 = Run Ollama inside Docker, next to the app' }
        Write-Host '  3 = Skip (use cloud models with an API key, or add Ollama later)'
        $answer = Read-Host 'Your choice [1]'
        if (-not $answer) { $answer = '1' }
        if ($answer -eq '3') { return 'none' }
        if ($answer -eq '2' -and $dockerWay) { return 'bundled' }
        if (Install-OllamaApp) { Say 'Ollama is running'; return 'host' }
        Warn 'Ollama could not be installed with winget. You can install it later from https://ollama.com'
        return $(if ($dockerWay) { 'bundled' } else { 'none' })
    }

    # ------------------------------------------------------------ Docker way

    # Finds docker.exe even right after "winget install", when this window's PATH is still old.
    function Find-Docker {
        $machine = [Environment]::GetEnvironmentVariable('Path', 'Machine')
        $user = [Environment]::GetEnvironmentVariable('Path', 'User')
        $env:Path = "$env:Path;$machine;$user"
        if (Get-Command docker -ErrorAction SilentlyContinue) { return $true }
        $bin = Join-Path $env:ProgramFiles 'Docker\Docker\resources\bin'
        if (Test-Path (Join-Path $bin 'docker.exe')) { $env:Path = "$bin;$env:Path"; return $true }
        return $false
    }

    function Test-DockerRunning {
        $ErrorActionPreference = 'Continue'
        docker info *> $null
        return ($LASTEXITCODE -eq 0)
    }

    function Start-DockerDesktop {
        $exe = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
        if (-not (Test-Path $exe)) { return $false }
        Say 'Starting Docker Desktop (the first start can take a few minutes)'
        Start-Process $exe
        for ($i = 0; $i -lt 90; $i++) {
            if (Test-DockerRunning) { return $true }
            Start-Sleep -Seconds 2
        }
        return $false
    }

    function Install-WithDocker {
        $ErrorActionPreference = 'Continue'
        Say "Downloading $Image"
        docker pull $Image
        if ($LASTEXITCODE -ne 0) {
            docker image inspect $Image *> $null
            if ($LASTEXITCODE -ne 0) { Warn "Could not download $Image. Check the internet connection (a private image needs: docker login ghcr.io)."; return }
            Say 'Using the copy of the image already on this computer'
        }

        $Plan = Get-OllamaPlan $true
        $NetArgs = @()
        if ($Plan -eq 'bundled') {
            $ErrorActionPreference = 'Continue'
            docker network inspect easyit-net *> $null
            if ($LASTEXITCODE -ne 0) { docker network create easyit-net | Out-Null }
            $Gpu = @()
            if (Get-Command nvidia-smi -ErrorAction SilentlyContinue) {
                $Gpu = @('--gpus', 'all')
                Say 'NVIDIA GPU found: Ollama will use it'
            }
            Say 'Starting Ollama in Docker'
            docker pull ollama/ollama:latest
            docker rm -f easyit-ollama *> $null
            docker run -d --name easyit-ollama --restart unless-stopped --network easyit-net --network-alias ollama `
                -v easyit-ollama:/root/.ollama @Gpu ollama/ollama:latest | Out-Null
            $NetArgs = @('--network', 'easyit-net', '-e', 'OLLAMA_URL=http://ollama:11434')
        } elseif ($Plan -eq 'host') {
            $NetArgs = @('-e', 'OLLAMA_URL=http://host.docker.internal:11434')
        }

        $existing = docker ps -a --format '{{.Names}}' | Where-Object { $_ -eq $Name }
        $wasLan = $false
        if ($existing) {
            $wasLan = (docker port $Name 8080 2>$null | Out-String) -match '0\.0\.0\.0'
            # Keep a backup inside the data volume before swapping the container (Health page > Backups).
            docker exec $Name php artisan easyit:backup *> $null
            if ($LASTEXITCODE -eq 0) { Say 'Made a backup first (Health page > Backups)' }
            Say 'Replacing the old container (your data is kept)'
            docker rm -f $Name *> $null
        }

        # This computer only, unless EASYIT_LISTEN=0.0.0.0 asks for the office network too.
        $Lan = $env:EASYIT_LISTEN -eq '0.0.0.0'
        $Publish = if ($Lan) { "${Port}:8080" } else { "127.0.0.1:${Port}:8080" }
        Say "Starting EasyIT AI Workspace on port $Port"
        docker run -d --name $Name --restart unless-stopped `
            -p $Publish `
            -v easyit-ai:/app/storage `
            -e "APP_URL=$Url" `
            --add-host=host.docker.internal:host-gateway `
            @NetArgs $Image | Out-Null
        if ($LASTEXITCODE -ne 0) {
            Warn "Docker could not start EasyIT AI Workspace. Most often Docker Desktop is still starting, or port $Port is in use."
            Write-Host '  Wait one minute and run the install command again.'
            return
        }

        Say 'Waiting for it to be ready'
        for ($i = 0; $i -lt 60; $i++) {
            try {
                Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 3 | Out-Null
                Say "Ready: $Url"
                if ($Plan -ne 'none') {
                    Write-Host '    Ollama is ready. The setup page suggests models that fit this PC.'
                } else {
                    Write-Host '    For free local AI later, run this installer again and pick the Ollama app.'
                }
                if ($Lan) { Show-LanAddress }
                elseif ($wasLan) {
                    Write-Host '    Now open on this computer only. To let other office computers in again, run the install'
                    Write-Host '    command with:  $env:EASYIT_LISTEN="0.0.0.0"; irm ... | iex'
                }
                $code = (docker exec $Name php artisan easyit:setup-code --plain 2>$null | Out-String).Trim()
                Open-App $code
                return
            } catch { Start-Sleep -Seconds 2 }
        }
        Warn "It did not start in 2 minutes. See what happened with: docker logs $Name"
    }

    # Opens the app. On a fresh install it opens the sign-up page with the one-time
    # setup code filled in, so only the person who ran the installer can become the owner.
    function Open-App([string]$code) {
        if ($code -match '^[A-Za-z0-9]{4}-[A-Za-z0-9]{4}$') {
            Write-Host "    Create your owner account now. Setup code: $code"
            Write-Host '    (To see the code again: php artisan easyit:setup-code)'
            Start-Process "$Url/register?setup=$code"
        } else {
            Start-Process $Url
        }
    }

    # Prints the address other computers in the office can open.
    function Show-LanAddress {
        $ips = @(Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
            Where-Object { $_.IPAddress -notmatch '^(127\.|169\.254\.)' -and $_.PrefixOrigin -ne 'WellKnown' } |
            Select-Object -ExpandProperty IPAddress)
        foreach ($ip in $ips) { Write-Host "    Other computers in the office can open: http://${ip}:$Port" }
        Write-Host '    If Windows asks whether this app may use the network, choose Private networks only.'
    }

    # ------------------------------------------------------------ No-Docker way

    function Write-Text($path, $text) {
        # UTF-8 without a byte order mark, so PHP reads .env and php.ini correctly.
        [IO.File]::WriteAllText($path, $text, (New-Object System.Text.UTF8Encoding($false)))
    }

    function Set-EnvValue($file, $key, $value) {
        $lines = @(Get-Content -LiteralPath $file | Where-Object { $_ -notmatch "^$key=" })
        $lines += "$key=$value"
        Write-Text $file (($lines -join "`n") + "`n")
    }

    function Remove-StorageLink($appDir) {
        # public\storage is a folder link; remove only the link, never the files it points to.
        $link = Join-Path $appDir 'public\storage'
        if (Test-Path -LiteralPath $link) {
            $item = Get-Item -LiteralPath $link -Force
            if ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) { cmd /c rmdir "$link" | Out-Null }
        }
    }

    function Get-PhpZipUrl {
        if ($env:EASYIT_PHP_ZIP_URL) { return $env:EASYIT_PHP_ZIP_URL }
        $json = Invoke-RestMethod -UseBasicParsing -Uri 'https://windows.php.net/downloads/releases/releases.json'
        $branch = $json.'8.4'
        if (-not $branch) { throw 'PHP 8.4 for Windows was not found on windows.php.net.' }
        $build = $branch.PSObject.Properties | Where-Object { $_.Name -match '^nts-vs\d+-x64$' } | Select-Object -First 1
        if (-not $build) { throw 'The PHP 8.4 x64 download was not found on windows.php.net.' }
        return "https://windows.php.net/downloads/releases/$($build.Value.zip.path)"
    }

    function Install-WithoutDocker {
        $Listen = if ($env:EASYIT_LISTEN) { $env:EASYIT_LISTEN } else { '127.0.0.1' }
        $PhpDir = Join-Path $Home_ 'php'
        $Php    = Join-Path $PhpDir 'php.exe'
        $App    = Join-Path $Home_ 'app'
        $Tmp    = Join-Path $Home_ ('download-' + [Guid]::NewGuid().ToString('N').Substring(0, 8))
        New-Item -ItemType Directory -Force -Path $Home_, $Tmp, (Join-Path $Home_ 'run') | Out-Null
        Add-Type -AssemblyName System.IO.Compression.FileSystem

        try {
            # Stop a running copy before changing files.
            $stop = Join-Path $Home_ 'stop.ps1'
            if (Test-Path $stop) { & powershell -NoProfile -ExecutionPolicy Bypass -File $stop | Out-Null }

            Say 'Downloading PHP for Windows (from windows.php.net)'
            $phpUrl = Get-PhpZipUrl
            Invoke-WebRequest -UseBasicParsing -Uri $phpUrl -OutFile (Join-Path $Tmp 'php.zip')
            if (Test-Path $PhpDir) { Remove-Item -LiteralPath $PhpDir -Recurse -Force }
            [IO.Compression.ZipFile]::ExtractToDirectory((Join-Path $Tmp 'php.zip'), $PhpDir)
            $ext = (Join-Path $PhpDir 'ext').Replace('\', '/')
            Write-Text (Join-Path $PhpDir 'php.ini') @"
extension_dir="$ext"
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_sqlite
extension=sqlite3
extension=sodium
extension=zip
memory_limit=512M
upload_max_filesize=25M
post_max_size=30M
max_execution_time=0
"@

            $ErrorActionPreference = 'Continue'
            & $Php -v *> $null
            if ($LASTEXITCODE -ne 0) {
                Say 'PHP needs the Microsoft Visual C++ runtime: installing it'
                if (Get-Command winget -ErrorAction SilentlyContinue) {
                    winget install -e --id Microsoft.VCRedist.2015+.x64 --accept-package-agreements --accept-source-agreements | Out-Null
                }
                & $Php -v *> $null
                if ($LASTEXITCODE -ne 0) {
                    Warn 'PHP does not run yet. Install the Visual C++ runtime from https://aka.ms/vs/17/release/vc_redist.x64.exe , then run this again.'
                    return
                }
            }
            $ErrorActionPreference = 'Stop'

            Say 'Downloading EasyIT AI Workspace'
            try { Invoke-WebRequest -UseBasicParsing -Uri $AppZip -OutFile (Join-Path $Tmp 'app.zip') }
            catch { Warn "Could not download the app from $AppZip. A release (for example v0.1.0) must exist on GitHub."; return }
            $NewRoot = Join-Path $Tmp 'new'
            [IO.Compression.ZipFile]::ExtractToDirectory((Join-Path $Tmp 'app.zip'), $NewRoot)
            $New = Join-Path $NewRoot 'easyit-ai-workspace'
            if (-not (Test-Path (Join-Path $New 'artisan'))) { Warn 'The downloaded app looks broken. Try again later.'; return }

            $Saved = Join-Path $Home_ 'saved-data'
            if (Test-Path (Join-Path $App 'storage')) {
                Say 'Updating: your chats, files and settings are kept'
                Push-Location $App
                $ErrorActionPreference = 'Continue'
                & $Php artisan easyit:backup *> $null
                if ($LASTEXITCODE -eq 0) { Write-Host '    Made a backup first (Health page > Backups).' }
                $ErrorActionPreference = 'Stop'
                Pop-Location
                Remove-Item -LiteralPath (Join-Path $New 'storage') -Recurse -Force
                Move-Item -LiteralPath (Join-Path $App 'storage') -Destination (Join-Path $New 'storage')
                if (Test-Path (Join-Path $App '.env')) { Copy-Item -LiteralPath (Join-Path $App '.env') -Destination (Join-Path $New '.env') }
            } elseif (Test-Path (Join-Path $Saved 'storage')) {
                Say 'Bringing back your saved data'
                Remove-Item -LiteralPath (Join-Path $New 'storage') -Recurse -Force
                Move-Item -LiteralPath (Join-Path $Saved 'storage') -Destination (Join-Path $New 'storage')
                if (Test-Path (Join-Path $Saved '.env')) { Move-Item -LiteralPath (Join-Path $Saved '.env') -Destination (Join-Path $New '.env') }
                Remove-Item -LiteralPath $Saved -Recurse -Force
            }
            foreach ($d in 'storage\app\public', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache') {
                New-Item -ItemType Directory -Force -Path (Join-Path $New $d) | Out-Null
            }
            Get-ChildItem -LiteralPath (Join-Path $New 'bootstrap\cache') -Filter *.php | Remove-Item -Force

            $first = $false
            if (-not (Test-Path (Join-Path $New '.env'))) {
                Copy-Item -LiteralPath (Join-Path $New '.env.example') -Destination (Join-Path $New '.env')
                $first = $true
            }
            $db = Join-Path $New 'storage\app\database.sqlite'
            if (-not (Test-Path $db)) { New-Item -ItemType File -Path $db | Out-Null }

            if (Test-Path $App) {
                Remove-StorageLink $App
                $Old = "$App.old"
                if (Test-Path $Old) { Remove-StorageLink $Old; Remove-Item -LiteralPath $Old -Recurse -Force }
                Rename-Item -LiteralPath $App -NewName 'app.old'
            }
            Move-Item -LiteralPath $New -Destination $App
            if (Test-Path "$App.old") { Remove-Item -LiteralPath "$App.old" -Recurse -Force }

            $envFile = Join-Path $App '.env'
            Set-EnvValue $envFile 'APP_ENV' 'production'
            Set-EnvValue $envFile 'APP_DEBUG' 'false'
            Set-EnvValue $envFile 'APP_URL' "http://localhost:$Port"
            Set-EnvValue $envFile 'LOG_LEVEL' 'warning'
            Set-EnvValue $envFile 'DB_CONNECTION' 'sqlite'
            Set-EnvValue $envFile 'DB_DATABASE' ('"' + (Join-Path $App 'storage\app\database.sqlite').Replace('\', '/') + '"')
            # Sign-up stays closed: people join with an invite link (set EASYIT_ALLOW_REGISTRATION=true to open it).
            Set-EnvValue $envFile 'EASYIT_ALLOW_REGISTRATION' $(if ($env:EASYIT_ALLOW_REGISTRATION -eq 'true') { 'true' } else { 'false' })
            if ($first -or -not (Select-String -LiteralPath $envFile -Pattern '^APP_KEY=base64:' -Quiet)) {
                Push-Location $App
                & $Php artisan key:generate --force --no-interaction | Out-Null
                Pop-Location
            }

            # The small scripts that start, stop, update and remove it.
            Write-Text (Join-Path $Home_ 'settings.ps1') "`$Port = '$Port'`r`n`$Listen = '$Listen'`r`n"
            Write-Text (Join-Path $Home_ 'worker.ps1') @'
param([string]$Kind)
$Php = Join-Path $PSScriptRoot 'php\php.exe'
Set-Location (Join-Path $PSScriptRoot 'app')
$log = Join-Path $PSScriptRoot "app\storage\logs\$Kind.log"
while ($true) {
    if ($Kind -eq 'worker') { & $Php artisan queue:work --sleep=2 --tries=3 --timeout=3700 *>> $log }
    else { & $Php artisan schedule:work *>> $log }
    Start-Sleep -Seconds 3
}
'@
            Write-Text (Join-Path $Home_ 'start.ps1') @'
param([switch]$NoBrowser)
$ErrorActionPreference = 'Continue'
. (Join-Path $PSScriptRoot 'settings.ps1')
$Php = Join-Path $PSScriptRoot 'php\php.exe'
$App = Join-Path $PSScriptRoot 'app'
$Run = Join-Path $PSScriptRoot 'run'
$Url = "http://localhost:$Port"
function Test-Up { try { Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 2 | Out-Null; return $true } catch { return $false } }
if (-not (Test-Up)) {
    New-Item -ItemType Directory -Force -Path $Run | Out-Null
    Set-Location $App
    & $Php artisan migrate --force *> $null
    & $Php artisan storage:link *> $null
    & $Php artisan config:cache *> $null
    & $Php artisan route:cache *> $null
    & $Php artisan view:cache *> $null
    $logs = Join-Path $App 'storage\logs'
    $server = Join-Path $App 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
    $web = Start-Process -FilePath $Php -ArgumentList @('-S', "${Listen}:$Port", '-t', '.', "`"$server`"") `
        -WorkingDirectory (Join-Path $App 'public') -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $logs 'web-out.log') -RedirectStandardError (Join-Path $logs 'web.log')
    $web.Id | Set-Content (Join-Path $Run 'web.pid')
    foreach ($kind in 'worker', 'scheduler') {
        $p = Start-Process -FilePath 'powershell.exe' -WindowStyle Hidden -PassThru `
            -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$(Join-Path $PSScriptRoot 'worker.ps1')`"", $kind)
        $p.Id | Set-Content (Join-Path $Run "$kind.pid")
    }
    for ($i = 0; $i -lt 60 -and -not (Test-Up); $i++) { Start-Sleep -Seconds 1 }
}
if (-not $NoBrowser) { Start-Process $Url }
'@
            Write-Text (Join-Path $Home_ 'stop.ps1') @'
$Run = Join-Path $PSScriptRoot 'run'
$Php = Join-Path $PSScriptRoot 'php\php.exe'
Get-ChildItem -Path $Run -Filter *.pid -ErrorAction SilentlyContinue | ForEach-Object {
    $id = Get-Content $_.FullName
    cmd /c "taskkill /PID $id /T /F >nul 2>&1"
    Remove-Item $_.FullName -Force
}
# Anything left that runs this install's php.exe.
Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.ExecutablePath -eq $Php } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
Write-Host 'EasyIT AI Workspace is stopped.'
'@
            Write-Text (Join-Path $Home_ 'update.ps1') @'
$env:EASYIT_NATIVE = '1'
. (Join-Path $PSScriptRoot 'settings.ps1')
$env:EASYIT_PORT = $Port
# Keep the "this computer only / office network" choice, and skip the questions.
$env:EASYIT_LISTEN = $Listen
$env:EASYIT_YES = '1'
irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
Read-Host 'Press Enter to close'
'@
            Write-Text (Join-Path $Home_ 'uninstall.ps1') @'
& (Join-Path $PSScriptRoot 'stop.ps1') | Out-Null
$menu = Join-Path ([Environment]::GetFolderPath('Programs')) 'EasyIT AI Workspace'
$desktop = Join-Path ([Environment]::GetFolderPath('Desktop')) 'EasyIT AI Workspace.lnk'
$startup = Join-Path ([Environment]::GetFolderPath('Startup')) 'EasyIT AI Workspace.lnk'
foreach ($p in $menu, $desktop, $startup) { if (Test-Path $p) { Remove-Item -LiteralPath $p -Recurse -Force } }
$App = Join-Path $PSScriptRoot 'app'
$link = Join-Path $App 'public\storage'
if ((Test-Path -LiteralPath $link) -and ((Get-Item -LiteralPath $link -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)) { cmd /c rmdir "$link" | Out-Null }
$answer = Read-Host 'Also delete your chats, files and settings? Type DELETE to delete them, or press Enter to keep them'
Set-Location $env:TEMP
if ($answer -ceq 'DELETE') {
    Remove-Item -LiteralPath $PSScriptRoot -Recurse -Force -ErrorAction SilentlyContinue
    Write-Host 'EasyIT AI Workspace and all its data are removed.'
} else {
    $saved = Join-Path $PSScriptRoot 'saved-data'
    New-Item -ItemType Directory -Force -Path $saved | Out-Null
    Move-Item -LiteralPath (Join-Path $App 'storage') -Destination (Join-Path $saved 'storage')
    Move-Item -LiteralPath (Join-Path $App '.env') -Destination (Join-Path $saved '.env')
    foreach ($d in 'app', 'php', 'run') { $p = Join-Path $PSScriptRoot $d; if (Test-Path $p) { Remove-Item -LiteralPath $p -Recurse -Force } }
    Write-Host "EasyIT AI Workspace is removed. Your data is kept in $saved and comes back if you install again."
}
Read-Host 'Press Enter to close'
'@

            # Shortcuts: Start menu, desktop, and start on sign-in (without opening the browser).
            $shell = New-Object -ComObject WScript.Shell
            $icon = Join-Path $App 'public\favicon.ico'
            function New-Shortcut($path, $script, $extra, $hidden) {
                $s = $shell.CreateShortcut($path)
                $s.TargetPath = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
                $style = if ($hidden) { '-WindowStyle Hidden ' } else { '' }
                $s.Arguments = "-NoProfile -ExecutionPolicy Bypass $style-File `"$(Join-Path $Home_ $script)`" $extra".Trim()
                $s.WorkingDirectory = $Home_
                if (Test-Path $icon) { $s.IconLocation = $icon }
                $s.Save()
            }
            $menu = Join-Path ([Environment]::GetFolderPath('Programs')) 'EasyIT AI Workspace'
            New-Item -ItemType Directory -Force -Path $menu | Out-Null
            New-Shortcut (Join-Path $menu 'EasyIT AI Workspace.lnk') 'start.ps1' '' $true
            New-Shortcut (Join-Path $menu 'Stop EasyIT AI Workspace.lnk') 'stop.ps1' '' $true
            New-Shortcut (Join-Path $menu 'Update EasyIT AI Workspace.lnk') 'update.ps1' '' $false
            New-Shortcut (Join-Path $menu 'Uninstall EasyIT AI Workspace.lnk') 'uninstall.ps1' '' $false
            New-Shortcut (Join-Path ([Environment]::GetFolderPath('Desktop')) 'EasyIT AI Workspace.lnk') 'start.ps1' '' $true
            New-Shortcut (Join-Path ([Environment]::GetFolderPath('Startup')) 'EasyIT AI Workspace.lnk') 'start.ps1' '-NoBrowser' $true

            $Plan = Get-OllamaPlan $false

            Say 'Starting EasyIT AI Workspace'
            & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Home_ 'start.ps1') -NoBrowser
            try { Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 5 | Out-Null }
            catch { Warn "It did not start. See the logs in $App\storage\logs"; return }
            Say "Ready: $Url"
            Write-Host '    Start menu and desktop: "EasyIT AI Workspace". The Start menu folder also has Stop, Update and Uninstall.'
            Write-Host '    It starts by itself when you sign in to Windows.'
            if ($Plan -eq 'none') { Write-Host '    For free local AI later, install Ollama from https://ollama.com (the setup page finds it).' }
            if ($Listen -eq '0.0.0.0') { Show-LanAddress }
            Push-Location $App
            $code = (& $Php artisan easyit:setup-code --plain 2>$null | Out-String).Trim()
            Pop-Location
            Open-App $code
        } finally {
            if (Test-Path $Tmp) { Remove-Item -LiteralPath $Tmp -Recurse -Force -ErrorAction SilentlyContinue }
        }
    }

    # ------------------------------------------------------------ Check this PC first

    function Test-PortFree([int]$p) {
        try {
            $l = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Loopback, $p)
            $l.Start(); $l.Stop(); return $true
        } catch { return $false }
    }

    function Show-Check($state, $name, $detail) {
        $mark = switch ($state) { 'ok' { '[ OK ]' } 'warn' { '[ !! ]' } 'miss' { '[ -- ]' } default { '[ .. ]' } }
        $color = switch ($state) { 'ok' { 'Green' } 'warn' { 'Yellow' } 'miss' { 'Red' } default { 'Gray' } }
        Write-Host ("  {0} {1,-16} {2}" -f $mark, $name, $detail) -ForegroundColor $color
    }

    # Looks at the PC and says what is there, what is missing and what will be installed,
    # before anything changes. Returns $false if the person chooses to stop.
    function Invoke-Preflight {
        $ErrorActionPreference = 'Continue'
        Write-Host ''
        Write-Host 'Checking this PC before installing (nothing is changed yet):' -ForegroundColor Magenta

        $os = Get-CimInstance Win32_OperatingSystem -ErrorAction SilentlyContinue
        if ($os) { Show-Check 'ok' 'Windows' "$($os.Caption) (build $($os.BuildNumber))" }

        $cs = Get-CimInstance Win32_ComputerSystem -ErrorAction SilentlyContinue
        $ram = if ($cs) { [math]::Round($cs.TotalPhysicalMemory / 1GB, 1) } else { 0 }
        if ($ram -ge 8) { Show-Check 'ok' 'Memory (RAM)' "$ram GB" }
        elseif ($ram -ge 4) { Show-Check 'warn' 'Memory (RAM)' "$ram GB: small AI models only (for example gemma3:1b)" }
        elseif ($ram -gt 0) { Show-Check 'warn' 'Memory (RAM)' "$ram GB: local AI will be very slow; cloud models work fine" }

        $drive = (Split-Path -Qualifier $env:LOCALAPPDATA).TrimEnd(':')
        $free = [math]::Round((Get-PSDrive $drive -ErrorAction SilentlyContinue).Free / 1GB, 1)
        if ($free -ge 10) { Show-Check 'ok' 'Free disk space' "$free GB on ${drive}:" }
        else { Show-Check 'warn' 'Free disk space' "$free GB on ${drive}: the app needs about 2 GB, each AI model 1 to 5 GB more" }

        $gpus = @(Get-CimInstance Win32_VideoController -ErrorAction SilentlyContinue | ForEach-Object { $_.Name })
        if (Get-Command nvidia-smi -ErrorAction SilentlyContinue) { Show-Check 'ok' 'Graphics card' "$($gpus -join ', ') (NVIDIA: AI runs faster)" }
        else { Show-Check 'info' 'Graphics card' "$(if ($gpus) { $gpus -join ', ' } else { 'none found' }): AI runs on the processor, small models are best" }

        $docker = Find-Docker
        $dockerUp = $docker -and (Test-DockerRunning)
        $virt = $cs -and $cs.HypervisorPresent
        if (-not $virt) { $virt = @(Get-CimInstance Win32_Processor -ErrorAction SilentlyContinue | Where-Object { $_.VirtualizationFirmwareEnabled }).Count -gt 0 }
        $wsl = $false
        if (Get-Command wsl -ErrorAction SilentlyContinue) { wsl --status *> $null; $wsl = ($LASTEXITCODE -eq 0) }

        if ($dockerUp) { Show-Check 'ok' 'Docker Desktop' 'installed and running' }
        elseif ($docker) { Show-Check 'warn' 'Docker Desktop' 'installed, not running: the installer will start it' }
        else { Show-Check 'miss' 'Docker Desktop' 'not installed: the app can be installed without Docker' }
        if ($docker -or $env:EASYIT_DOCKER -eq '1') {
            if ($wsl) { Show-Check 'ok' 'WSL 2' 'ready' } else { Show-Check 'warn' 'WSL 2' 'not ready: Docker needs it (admin PowerShell: wsl --install, then restart)' }
            if ($virt) { Show-Check 'ok' 'Virtualization' 'on' } else { Show-Check 'warn' 'Virtualization' 'off or unknown: Docker may need it turned on in the BIOS' }
        }

        $ours = $false
        if ($dockerUp) { $ours = [bool](docker ps --format '{{.Names}} {{.Ports}}' | Where-Object { $_ -match "^$Name .*:$Port->" }) }
        if (-not $ours) { try { Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 2 | Out-Null; $ours = $true } catch {} }
        if ($ours) { Show-Check 'ok' "Port $Port" 'used by EasyIT AI Workspace: it will be updated' }
        elseif (Test-PortFree ([int]$Port)) { Show-Check 'ok' "Port $Port" 'free' }
        else {
            $next = ([int]$Port + 1)..([int]$Port + 20) | Where-Object { Test-PortFree $_ } | Select-Object -First 1
            if ($next) {
                Show-Check 'warn' "Port $Port" "used by another program: using port $next instead"
                Set-Variable -Name Port -Value "$next" -Scope 1
                Set-Variable -Name Url -Value "http://localhost:$next" -Scope 1
            } else { Show-Check 'miss' "Port $Port" 'used by another program: set $env:EASYIT_PORT to a free port' }
        }

        if (Test-HostOllama) { Show-Check 'ok' 'Ollama' 'running: the app will use it' }
        elseif (Get-Command ollama -ErrorAction SilentlyContinue) { Show-Check 'warn' 'Ollama' 'installed, not running: open the Ollama app' }
        elseif ($env:EASYIT_WITH_OLLAMA -eq '0') { Show-Check 'info' 'Ollama' 'not installed (skipped: cloud models only)' }
        else { Show-Check 'miss' 'Ollama' 'not installed: the installer will offer to install it' }

        if (Get-Command winget -ErrorAction SilentlyContinue) { Show-Check 'ok' 'winget' 'available (used to install Ollama)' }
        else { Show-Check 'info' 'winget' 'not found: install Ollama from ollama.com yourself if needed' }

        Write-Host ''
        Write-Host 'What will be installed:' -ForegroundColor Magenta
        if ($env:EASYIT_NATIVE -eq '1' -or -not $docker) {
            Write-Host "  - PHP for Windows and the app, in $Home_ (no Docker needed), with Start menu shortcuts"
        } else {
            Write-Host "  - The app in Docker (image $Image), data kept in the Docker volume easyit-ai"
        }
        if (-not (Test-HostOllama) -and $env:EASYIT_WITH_OLLAMA -ne '0') { Write-Host '  - Ollama (free local AI), after you pick how' }
        Write-Host "  - Then it opens http://localhost:$((Get-Variable -Name Port -Scope 1).Value) in your browser"
        Write-Host ''
        if ($env:EASYIT_YES -eq '1') { return $true }
        return (Ask 'Continue? [Y/n]' 'y')
    }

    # ------------------------------------------------------------ Which way

    if (-not (Invoke-Preflight)) { Write-Host 'Nothing was changed.'; return }

    if ($env:EASYIT_NATIVE -eq '1') { Install-WithoutDocker; return }
    if ($env:EASYIT_DOCKER -ne '1' -and (Test-Path (Join-Path $Home_ 'app\storage'))) {
        Say "Found the no-Docker install in ${Home_}: updating it"
        Install-WithoutDocker
        return
    }

    $hasDocker = Find-Docker
    if ($hasDocker) {
        if ((Test-DockerRunning) -or (Start-DockerDesktop)) { Install-WithDocker; return }
        Warn 'Docker Desktop is installed but did not finish starting.'
        Write-Host '  If this is its first start: open Docker Desktop, accept its terms, and restart the computer if it asks.'
        Write-Host '  Docker needs WSL 2. If it says WSL is missing, run "wsl --install" in an admin PowerShell and restart.'
        if ($env:EASYIT_DOCKER -eq '1') { return }
        Write-Host '  Or install without Docker now: same app, it just runs as a normal Windows program.'
        if (Ask 'Install without Docker? [y/N]' 'n') { Install-WithoutDocker }
        return
    }

    if ($env:EASYIT_DOCKER -eq '1') {
        Warn 'Docker Desktop is not installed. Install it with:  winget install -e --id Docker.DockerDesktop'
        return
    }
    Write-Host 'Docker Desktop is not installed. That is fine: EasyIT AI Workspace can run without it.'
    Write-Host "It will download PHP for Windows and the app into $Home_ and add Start menu shortcuts."
    Write-Host 'Nothing else on this computer changes. (For Docker instead: winget install -e --id Docker.DockerDesktop)'
    if (Ask 'Install without Docker? [Y/n]' 'y') { Install-WithoutDocker }
}

Install-EasyITWorkspace
