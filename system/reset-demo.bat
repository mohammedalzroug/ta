@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo This will DELETE all data and reload the small demo data.
set /p ok=Type YES to continue: 
if /i not "%ok%"=="YES" exit /b 0
php artisan migrate:fresh --seed --force
echo Done.
pause
