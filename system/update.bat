@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo ============================================
echo   Raseen ERP - Update (KEEPS your data)
echo ============================================
echo Use this after copying a new version over the old folder.
echo Your database is NOT deleted. A backup copy is made first.
echo.
if exist database\database.sqlite (
    if not exist storage\app\backups mkdir storage\app\backups
    copy /y database\database.sqlite "storage\app\backups\before-update-%date:~-4%%date:~3,2%%date:~0,2%-%random%.sqlite" >nul
    echo Backup saved in storage\app\backups
)
php -r "exit(extension_loaded('gd') ? 0 : 1);" || (echo [ERROR] PHP extension gd is off. In Laragon: Menu - PHP - Extensions - gd & pause & exit /b 1)
call composer install --no-interaction --no-dev --optimize-autoloader || (echo [ERROR] composer install failed & pause & exit /b 1)
php artisan migrate --force || (echo [ERROR] database update failed & pause & exit /b 1)
php artisan db:seed --class=BaseSeeder --force
php artisan optimize:clear >nul
echo.
echo Done. Run start.bat
pause
