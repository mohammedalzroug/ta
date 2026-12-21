@echo off
chcp 65001 >nul
cd /d "%~dp0"
if exist storage\app\official.lock (
    echo [STOP] Official data is in use. The simulation would DELETE it.
    echo        Run the simulation only on a separate test copy.
    pause
    exit /b 1
)
echo ============================================
echo   Full-year shop simulation (fake data)
echo ============================================
echo This DELETES all data, then simulates a whole year of a phone shop:
echo  sales, purchases, imports, maintenance, shifts, payroll, year closing.
echo It takes about 5 to 10 minutes. Then run start.bat and log in to browse it.
echo.
set /p ok=Type YES to continue: 
if /i not "%ok%"=="YES" exit /b 0
php -d memory_limit=1G artisan shop:simulate --force
echo.
echo Done. Now run start.bat  (login: admin / admin123)
pause
