# EasyIT AI Workspace installer for Windows (PowerShell).
#   irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
# Run it again any time to update: your chats and files stay in the "easyit-ai" volume.
# Options (environment variables): EASYIT_PORT (default 8080), EASYIT_IMAGE, EASYIT_NAME,
#   EASYIT_WITH_OLLAMA=1 to also run Ollama in Docker (uses an NVIDIA GPU when one is found):
#   $env:EASYIT_WITH_OLLAMA=1; irm https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.ps1 | iex
$ErrorActionPreference = 'Stop'

$Port  = if ($env:EASYIT_PORT)  { $env:EASYIT_PORT }  else { '8080' }
$Image = if ($env:EASYIT_IMAGE) { $env:EASYIT_IMAGE } else { 'ghcr.io/easybdit/easyit-ai-workspace:latest' }
$Name  = if ($env:EASYIT_NAME)  { $env:EASYIT_NAME }  else { 'easyit-ai' }
$Url   = "http://localhost:$Port"

function Say($text) { Write-Host "==> $text" -ForegroundColor Magenta }

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Write-Host 'Docker Desktop is not installed.' -ForegroundColor Red
    Write-Host 'Install it with:  winget install -e --id Docker.DockerDesktop'
    Write-Host 'or from https://www.docker.com/products/docker-desktop/ , start it, then run this again.'
    return
}
docker info *> $null
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Docker Desktop is installed but not running. Start it, wait for it to say "running", then run this again.' -ForegroundColor Red
    return
}

Say "Downloading $Image"
docker pull $Image
if ($LASTEXITCODE -ne 0) {
    docker image inspect $Image *> $null
    if ($LASTEXITCODE -ne 0) { Write-Host "Could not download $Image. Check the internet connection (a private image needs: docker login ghcr.io)." -ForegroundColor Red; return }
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
Write-Host "It did not start in 2 minutes. See what happened with: docker logs $Name" -ForegroundColor Red
