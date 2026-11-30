$ErrorActionPreference = 'Continue'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repoRoot

$logDir = Join-Path $repoRoot 'storage\logs'
if (-not (Test-Path $logDir)) { New-Item -ItemType Directory -Path $logDir -Force | Out-Null }
$logFile = Join-Path $logDir 'autosync.log'

function Write-SyncLog($msg) {
    $ts = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Add-Content -Path $logFile -Value "[$ts] [PULL] $msg"
}

function Find-PhpExe {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    if (Test-Path 'C:\xampp\php\php.exe') { return 'C:\xampp\php\php.exe' }
    return $null
}

git fetch origin main 2>$null
if ($LASTEXITCODE -ne 0) {
    Write-SyncLog "Gagal fetch dari origin (cek koneksi internet)."
    exit 1
}

$localHead = (git rev-parse HEAD 2>$null).Trim()
$remoteHead = (git rev-parse origin/main 2>$null).Trim()

$snapRel = 'database/data/cameras_snapshot.json.gz'
$php = Find-PhpExe

if ($localHead -eq $remoteHead) {
    exit 0
}

$dirty = git status --porcelain
$stashed = $false
if (-not [string]::IsNullOrWhiteSpace($dirty)) {
    git stash push -u -m "auto-pull-temp" | Out-Null
    $stashed = $true
}

$pullOut = git pull --rebase origin main 2>&1
$pullOk = ($LASTEXITCODE -eq 0)

if ($stashed) {
    git stash pop | Out-Null
}

if ($pullOk) {
    Write-SyncLog "Berhasil pull update terbaru ($($remoteHead.Substring(0,7)))."
    if ($php) {
        $changedFiles = git diff --name-only $localHead $remoteHead 2>$null
        if ($changedFiles -match 'cameras_snapshot\.json\.gz') {
            & $php artisan cctv:import-snapshot | Out-Null
            Write-SyncLog "Data kamera disinkronkan dari snapshot."
        }
        if ($changedFiles -match 'database/migrations') {
            & $php artisan migrate --force | Out-Null
            Write-SyncLog "Migrasi database dijalankan."
        }
    }
} else {
    Write-SyncLog "Gagal pull: $pullOut"
}
