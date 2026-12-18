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
echo ============================================
echo   Raseen ERP - First time setup
echo ============================================
where php >nul 2>nul || (echo [ERROR] PHP not found. Open this from Laragon Terminal, or in Laragon: Menu - Tools - Path - Add Laragon to Path. See docs\trial-setup-ar.md & pause & exit /b 1)
where composer >nul 2>nul || (echo [ERROR] Composer not found. Open this from Laragon Terminal. See docs\trial-setup-ar.md & pause & exit /b 1)
php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);" || (echo [ERROR] PHP 8.2 or newer is required. In Laragon: Menu - PHP - Version - choose 8.3 & pause & exit /b 1)

set MISSING=
for %%e in (pdo_sqlite mbstring openssl fileinfo zip dom xmlreader tokenizer ctype gd) do (
    php -r "exit(extension_loaded($argv[1]) ? 0 : 1);" %%e || call set MISSING=%%MISSING%% %%e
)
if defined MISSING (
    echo [ERROR] These PHP extensions are off:%MISSING%
    echo         In Laragon: Menu - PHP - Extensions - click each one to turn it on, then Stop and Start All.
    pause
    exit /b 1
)
echo PHP and extensions OK.

echo [1/4] Installing libraries (needs internet, first time only)...
call composer install --no-interaction --no-dev --optimize-autoloader || (echo [ERROR] composer install failed - check the internet connection and try again & pause & exit /b 1)

echo [2/4] Preparing settings file...
if not exist .env copy .env.example .env >nul
findstr /b /c:"APP_KEY=base64" .env >nul || php artisan key:generate --force

echo [3/4] Creating database...
if not exist database\database.sqlite type nul > database\database.sqlite

echo [4/4] Building tables and demo data...
php artisan migrate:fresh --seed --force || (echo [ERROR] database setup failed & pause & exit /b 1)

echo.
echo ============================================
echo   Done. Now run start.bat
echo   Login: admin / admin123
echo ============================================
pause
