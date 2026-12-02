$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot

$phpExe = 'C:\xampp\php\php.exe'
if (-not (Test-Path $phpExe)) {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) {
        $phpExe = $cmd.Source
    } else {
        Write-Host 'ERROR: php.exe tidak ditemukan. Pastikan XAMPP terpasang di C:\xampp.' -ForegroundColor Red
        exit 1
    }
}

$taskName = 'CCTVCommandCenter_DailyRefresh_0600'
$artisanPath = Join-Path $repoRoot 'artisan'
$arguments = "`"$artisanPath`" cctv:repair-offline --sync --limit=200"

$action = New-ScheduledTaskAction -Execute $phpExe -Argument $arguments -WorkingDirectory $repoRoot
$trigger = New-ScheduledTaskTrigger -Daily -At 6:00AM
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable

Register-ScheduledTask `
    -TaskName $taskName `
    -Action $action `
    -Trigger $trigger `
    -Settings $settings `
    -Description 'Refresh portal CCTV & perbaiki kamera offline otomatis setiap jam 06:00 pagi WIB.' `
    -Force | Out-Null

Write-Host "BERHASIL! Tugas terjadwal '$taskName' aktif setiap hari pukul 06:00 pagi." -ForegroundColor Green
Write-Host "Perintah: $phpExe $arguments" -ForegroundColor Cyan
