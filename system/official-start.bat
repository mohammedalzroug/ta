@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo ============================================
echo   Raseen ERP - Start official work (EMPTY database)
echo ============================================
echo This DELETES all demo data and creates an empty system
echo with the chart of accounts, one branch and one admin user.
echo A backup of the old database is saved in storage\app\backups
echo.
set /p ok=Type YES to continue: 
if /i not "%ok%"=="YES" exit /b 0
set /p uname=Admin username (example: admin): 
set /p pass=Admin password (6+ characters): 
php artisan raseen:reset all --username=%uname% --password=%pass% --force || (echo [ERROR] reset failed & pause & exit /b 1)
echo.
echo Done. Run start.bat and log in with: %uname%
echo Then change the company name from: Settings
pause
