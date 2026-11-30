@echo off
cd /d "%~dp0"
echo Mengirim pembaruan kode & data kamera ke GitHub...
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\auto-push.ps1"
echo Selesai! Cek storage\logs\autosync.log jika ingin melihat log.
pause
