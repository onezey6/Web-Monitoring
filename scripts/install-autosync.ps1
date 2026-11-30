param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('kantor', 'rumah', 'off')]
    [string]$Mode
)

$repoRoot = Split-Path -Parent $PSScriptRoot
$pushTask = 'WebMonitoring-AutoPush'
$pullTask = 'WebMonitoring-AutoPull'

# Remove existing tasks first
Unregister-ScheduledTask -TaskName $pushTask -Confirm:$false -ErrorAction SilentlyContinue
Unregister-ScheduledTask -TaskName $pullTask -Confirm:$false -ErrorAction SilentlyContinue

if ($Mode -eq 'off') {
    Write-Host "Auto-Sync dimatikan (jadwal dihapus)." -ForegroundColor Yellow
    exit 0
}

$scriptPath = if ($Mode -eq 'kantor') {
    Join-Path $PSScriptRoot 'auto-push.ps1'
} else {
    Join-Path $PSScriptRoot 'auto-pull.ps1'
}
$taskName = if ($Mode -eq 'kantor') { $pushTask } else { $pullTask }

$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$scriptPath`""
$triggerRepeat = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5) -RepetitionDuration (New-TimeSpan -Days 3650)
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable

Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $triggerRepeat -Settings $settings -Description "Auto-Sync GitHub ($Mode) untuk Web Monitoring CCTV" -Force | Out-Null

# Also install Git post-commit hook in kantor mode for instant push on manual commit
if ($Mode -eq 'kantor') {
    $hookPath = Join-Path $repoRoot '.git\hooks\post-commit'
    $hookContent = "#!/bin/sh`n[ -n `"`$AUTOSYNC_RUNNING`" ] && exit 0`ngit push origin main >/dev/null 2>&1 &`n"
    Set-Content -Path $hookPath -Value $hookContent -NoNewline -Encoding ASCII
}

Write-Host "Berhasil mengaktifkan mode '$Mode' ($taskName berjalan otomatis tiap 5 menit)." -ForegroundColor Green
