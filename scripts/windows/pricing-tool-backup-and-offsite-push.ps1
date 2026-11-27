# Daily backup (Docker) + off-site push. Uses Windows docker.exe (not WSL) so 02:30 runs work when Docker Desktop is up.
# Register via Task Scheduler: Operation-V Pricing Tool Backup And Offsite Push
#
#   powershell -ExecutionPolicy Bypass -File .\scripts\windows\pricing-tool-backup-and-offsite-push.ps1

$ErrorActionPreference = 'Stop'

$Container = if ($env:DOCKER_CONTAINER) { $env:DOCKER_CONTAINER } else { 'pricing-tool-php' }
$LogDir = Join-Path $env:LOCALAPPDATA 'operation-v\logs'
$LogFile = Join-Path $LogDir 'pricing-tool-backup-offsite.log'
$PushScriptWin = 'C:\Users\plam\workspace\local-llm\scripts\pricing-tool-backup-push-to-droplet.sh'
$PushScriptWsl = '/mnt/c/Users/plam/workspace/local-llm/scripts/pricing-tool-backup-push-to-droplet.sh'
$SkipBackup = if ($env:SKIP_BACKUP -eq '1') { $true } else { $false }
$Description = if ($env:BACKUP_DESCRIPTION) { $env:BACKUP_DESCRIPTION } else { 'Scheduled daily backup (host orchestrator)' }

function Write-Log([string]$Message) {
    $line = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    New-Item -ItemType Directory -Force -Path $LogDir | Out-Null
    Add-Content -Path $LogFile -Value $line
    Write-Output $line
}

Write-Log "START orchestrator container=$Container skip_backup=$([int]$SkipBackup) (Windows docker.exe)"

$prevEap = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
& docker info 2>$null | Out-Null
$dockerInfoExit = $LASTEXITCODE
$ErrorActionPreference = $prevEap
if ($dockerInfoExit -ne 0) {
    Write-Log 'FAIL Docker daemon not reachable from Windows'
    exit 1
}

$names = & docker ps --format '{{.Names}}'
if ($names -notcontains $Container) {
    Write-Log "FAIL Docker container not running: $Container"
    exit 1
}

if (-not $SkipBackup) {
    Write-Log 'STEP backup via docker exec (blocks until complete)'
    & docker exec $Container php artisan db:backup --yes --description="$Description" --created-by=system 2>&1 | ForEach-Object { Write-Log $_ }
    if ($LASTEXITCODE -ne 0) {
        Write-Log 'FAIL db:backup'
        exit $LASTEXITCODE
    }
    Write-Log 'STEP backup finished'
} else {
    Write-Log 'STEP backup skipped (SKIP_BACKUP=1)'
}

if (-not (Test-Path $PushScriptWin)) {
    Write-Log "WARN off-site push script missing: $PushScriptWin"
    Write-Log 'DONE orchestrator (backup only)'
    exit 0
}

Write-Log 'STEP off-site push (latest ZIP only, then droplet purge)'
$env:PUSH_MODE = 'latest'
$env:RUN_REMOTE_PURGE = '1'
$prevEap = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
& wsl.exe -e bash --noprofile --norc -c "bash '$PushScriptWsl'" 2>&1 | ForEach-Object { Write-Log $_ }
$pushExit = $LASTEXITCODE
$ErrorActionPreference = $prevEap
if ($pushExit -ne 0) {
    Write-Log 'FAIL off-site push'
    exit $pushExit
}
Write-Log 'DONE orchestrator'
