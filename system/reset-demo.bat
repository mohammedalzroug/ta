@echo off
chcp 65001 >nul
cd /d "%~dp0"
if exist storage\app\official.lock (
    echo [STOP] Official data is in use. This file would DELETE it.
    echo        To update the system use update.bat instead.
    echo        To wipe anyway, delete storage\app\official.lock first.
    pause
    exit /b 1
)
echo This will DELETE all data and reload the small demo data.
set /p ok=Type YES to continue: 
if /i not "%ok%"=="YES" exit /b 0
php artisan migrate:fresh --seed --force
echo Done.
pause
