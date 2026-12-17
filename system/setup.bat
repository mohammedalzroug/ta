@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo ============================================
echo   Phone Store System - First time setup
echo ============================================
where php >nul 2>nul || (echo [ERROR] PHP not found. Install Laragon first - see docs\trial-setup-ar.md & pause & exit /b 1)
where composer >nul 2>nul || (echo [ERROR] Composer not found. Install Laragon first - see docs\trial-setup-ar.md & pause & exit /b 1)
php -m | findstr /i "pdo_sqlite" >nul || (echo [ERROR] PHP extension pdo_sqlite is off. In Laragon: Menu - PHP - Extensions - pdo_sqlite & pause & exit /b 1)
php -m | findstr /i "zip" >nul || (echo [WARNING] PHP extension zip is off - Excel import needs it. In Laragon: Menu - PHP - Extensions - zip)

echo [1/4] Installing libraries (needs internet, first time only)...
call composer install --no-interaction --no-dev --optimize-autoloader || (echo [ERROR] composer install failed & pause & exit /b 1)

echo [2/4] Preparing settings file...
if not exist .env copy .env.example .env >nul
findstr /b /c:"APP_KEY=base64" .env >nul || php artisan key:generate --force

echo [3/4] Creating database...
if not exist database\database.sqlite type nul > database\database.sqlite

echo [4/4] Building tables and demo data...
php artisan migrate:fresh --seed --force || (echo [ERROR] database setup failed & pause & exit /b 1)

echo.
echo Done. Now run start.bat
echo Login: admin / admin123
pause
