$ErrorActionPreference = 'Continue'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repoRoot

$logDir = Join-Path $repoRoot 'storage\logs'
if (-not (Test-Path $logDir)) { New-Item -ItemType Directory -Path $logDir -Force | Out-Null }
$logFile = Join-Path $logDir 'autosync.log'

function Write-SyncLog($msg) {
    $ts = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Add-Content -Path $logFile -Value "[$ts] [PUSH] $msg"
}

function Find-PhpExe {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    if (Test-Path 'C:\xampp\php\php.exe') { return 'C:\xampp\php\php.exe' }
    return $null
}

$php = Find-PhpExe
$sqliteFile = Join-Path $repoRoot 'database\database.sqlite'
$snapFile = Join-Path $repoRoot 'database\data\cameras_snapshot.json.gz'

# Export camera snapshot if SQLite is newer than snapshot or snapshot doesn't exist
if ($php -and (Test-Path $sqliteFile)) {
    $needExport = -not (Test-Path $snapFile)
    if (-not $needExport) {
        $needExport = (Get-Item $sqliteFile).LastWriteTime -gt (Get-Item $snapFile).LastWriteTime
    }
    if ($needExport) {
        & $php artisan cctv:export-snapshot | Out-Null
    }
}

$changes = git status --porcelain
if ([string]::IsNullOrWhiteSpace($changes)) {
    exit 0
}

$stamp = Get-Date -Format 'yyyy-MM-dd HH:mm'
$hostLabel = if ($env:COMPUTERNAME) { $env:COMPUTERNAME } else { 'lokal' }
$env:AUTOSYNC_RUNNING = '1'
git add -A
git commit -m "Auto-sync ($hostLabel - $stamp)" | Out-Null
Remove-Item Env:AUTOSYNC_RUNNING -ErrorAction SilentlyContinue

$remotes = git remote
foreach ($r in $remotes) {
    $rName = $r.Trim()
    if ($rName -eq 'origin' -or $rName -eq 'fork') {
        git pull --rebase $rName main 2>$null | Out-Null
        $out = git push $rName main 2>&1
        if ($LASTEXITCODE -eq 0) {
            Write-SyncLog "Push sukses ke remote '$rName'."
        } else {
            Write-SyncLog "Push gagal ke '$rName': $out"
        }
    }
}
