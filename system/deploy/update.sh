#!/usr/bin/env bash
# تحديث المنظومة على الخادم دون فقدان البيانات.
# ارفع ملف ZIP الجديد وفكّه في /root ثم:  bash /root/<المجلد الجديد>/system/deploy/update.sh
set -euo pipefail
APP=/var/www/raseen
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[ "$(id -u)" -eq 0 ] || { echo "Run as root"; exit 1; }
[ -f "$APP/.env" ] || { echo "The system is not installed yet. Use install.sh"; exit 1; }
mkdir -p /root/backups
sqlite3 "$APP/database/database.sqlite" ".backup /root/backups/before-update-$(date +%F-%H%M).sqlite"
echo "Backup saved in /root/backups"
cd "$APP" && php artisan down || true
rsync -a \
    --exclude '/.env' --exclude '/vendor/' --exclude '/database/database.sqlite' \
    --exclude '/storage/app/' --exclude '/storage/logs/' --exclude '/storage/framework/' \
    "$SRC/" "$APP/"
cd "$APP"
# إعدادات الأداء (للخوادم المثبتة قبل إضافتها)
grep -q '^DB_JOURNAL_MODE=' .env || printf 'DB_JOURNAL_MODE=wal\nDB_SYNCHRONOUS=normal\nDB_BUSY_TIMEOUT=10000\n' >> .env
# سجل أخطاء يومي يُحتفظ بآخر 14 يوماً (بدل ملف واحد يكبر بلا حد)
if grep -q '^LOG_STACK=' .env; then sed -i 's/^LOG_STACK=.*/LOG_STACK=daily/' .env; else echo 'LOG_STACK=daily' >> .env; fi
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction -q
php artisan migrate --force
php artisan db:seed --class=Database\\Seeders\\BaseSeeder --force
php artisan optimize:clear -q
php artisan config:cache -q && php artisan route:cache -q && php artisan view:cache -q
chown -R www-data:www-data storage bootstrap/cache database
# الخادم منظومة رسمية دائماً: يمنع أدوات المسح التجريبية (المحاكاة)
touch storage/app/official.lock
# النسخ الاحتياطي الليلي (مع فحص السلامة والضغط والتنظيف)
chmod +x "$APP/deploy/backup.sh"
# أداة الرفع إلى Google Drive والتشفير (تعمل فقط بعد ربط الحساب بـ rclone config)
command -v rclone >/dev/null && command -v gpg >/dev/null || DEBIAN_FRONTEND=noninteractive apt-get install -y -q rclone gnupg >/dev/null 2>&1 || true
printf '0 3 * * * root APP=%s bash %s/deploy/backup.sh >/dev/null 2>&1\n' "$APP" "$APP" > /etc/cron.d/raseen-backup
php artisan up
echo "Updated successfully."
