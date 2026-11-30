@echo off
cd /d "%~dp0"
echo Mengambil pembaruan kode & data kamera dari GitHub...
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\auto-pull.ps1"
echo Selesai! Cek storage\logs\autosync.log jika ingin melihat log.
pause
