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
#   EASYIT_WITH_OLLAMA=1   (Docker way) also run Ollama in Docker, using an NVIDIA GPU when one is found
#   EASYIT_LISTEN=0.0.0.0  (no-Docker way) let other computers on your network open it (default: this computer only)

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

        $NetArgs = @()
        if ($env:EASYIT_WITH_OLLAMA -eq '1') {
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
        }

        $existing = docker ps -a --format '{{.Names}}' | Where-Object { $_ -eq $Name }
        if ($existing) {
            Say 'Replacing the old container (your data is kept)'
            docker rm -f $Name *> $null
        }

        Say "Starting EasyIT AI Workspace on port $Port"
        docker run -d --name $Name --restart unless-stopped `
            -p "${Port}:8080" `
            -v easyit-ai:/app/storage `
            -e "APP_URL=$Url" `
            --add-host=host.docker.internal:host-gateway `
            @NetArgs $Image | Out-Null

        Say 'Waiting for it to be ready'
        for ($i = 0; $i -lt 60; $i++) {
            try {
                Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 3 | Out-Null
                Say "Ready: $Url"
                Write-Host '    The first account you create becomes the owner.'
                if ($env:EASYIT_WITH_OLLAMA -eq '1') {
                    Write-Host '    Ollama runs in Docker too. The setup page will suggest models for this computer.'
                } else {
                    try { Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 2 | Out-Null }
                    catch {
                        Write-Host '    For free local AI, install Ollama from https://ollama.com (the setup page finds it),'
                        Write-Host '    or run the installer again after: $env:EASYIT_WITH_OLLAMA=1'
                    }
                }
                Start-Process $Url
                return
            } catch { Start-Sleep -Seconds 2 }
        }
        Warn "It did not start in 2 minutes. See what happened with: docker logs $Name"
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

            Say 'Starting EasyIT AI Workspace'
            & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Home_ 'start.ps1') -NoBrowser
            try { Invoke-WebRequest -UseBasicParsing -Uri "$Url/up" -TimeoutSec 5 | Out-Null }
            catch { Warn "It did not start. See the logs in $App\storage\logs"; return }
            Say "Ready: $Url"
            Write-Host '    The first account you create becomes the owner.'
            Write-Host '    Start menu and desktop: "EasyIT AI Workspace". The Start menu folder also has Stop, Update and Uninstall.'
            Write-Host '    It starts by itself when you sign in to Windows.'
            try { Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 2 | Out-Null }
            catch { Write-Host '    For free local AI, install Ollama from https://ollama.com (the setup page finds it).' }
            Start-Process $Url
        } finally {
            if (Test-Path $Tmp) { Remove-Item -LiteralPath $Tmp -Recurse -Force -ErrorAction SilentlyContinue }
        }
    }

    # ------------------------------------------------------------ Which way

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
