@echo off
cd /d "%~dp0"
echo Mendaftarkan jadwal otomatis Refresh & Perbaiki CCTV Offline setiap jam 06:00 pagi...
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\setup-daily-refresh-0600.ps1"
echo.
pause
