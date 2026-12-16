@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo ============================================
echo   Phone Store System - running
echo ============================================
echo On this computer open:   http://localhost:8000
echo On your phone (same Wi-Fi) open one of these:
for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do (
    for /f "tokens=* delims= " %%b in ("%%a") do echo     http://%%b:8000
)
echo.
echo If Windows Firewall asks, allow access on PRIVATE networks.
echo Keep this window open. Close it to stop the system.
echo.
php artisan serve --host=0.0.0.0 --port=8000
pause
