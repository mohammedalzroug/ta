#!/usr/bin/env bash
# =====================================================================
#  رَصين ERP — تثبيت تلقائي على خادم Ubuntu 24.04 جديد
#  التشغيل (كمستخدم root):  bash install.sh
#  - إذا وضعت ملف قاعدة بياناتك في /root/database.sqlite تُنقل بياناتك كما هي.
#  - وإلا تبدأ المنظومة فارغة (دليل الحسابات + مدير + فرع أول) للعمل الرسمي.
# =====================================================================
set -euo pipefail

APP=/var/www/raseen
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"   # مجلد system داخل الملف المضغوط
SKIP_SYSTEM="${RASEEN_SKIP_SYSTEM:-0}"                      # للاختبار فقط

say()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m[!] %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31m[ERROR] %s\033[0m\n' "$*"; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Run as root:  sudo bash install.sh"
[ -f "$SRC/artisan" ] || die "Cannot find the system files next to this script ($SRC)."

echo "=============================================="
echo "   Raseen ERP - server installation"
echo "=============================================="
read -rp "Domain for the system (example: erp.yourshop.ly): " DOMAIN
[ -n "$DOMAIN" ] || die "Domain is required."
read -rp "Your email (for the free https certificate): " EMAIL
OLD_DB=/root/database.sqlite
if [ -f "$OLD_DB" ]; then
    echo "Found $OLD_DB -> your existing data will be moved to the server."
    MODE=transfer
else
    echo "No /root/database.sqlite found -> a NEW EMPTY system will be created for official work."
    MODE=fresh
    read -rp "Admin username [admin]: " ADMIN_USER; ADMIN_USER="${ADMIN_USER:-admin}"
    while true; do
        read -rsp "Admin password (8+ characters): " ADMIN_PASS; echo
        read -rsp "Repeat the password: " ADMIN_PASS2; echo
        [ "${#ADMIN_PASS}" -ge 8 ] && [ "$ADMIN_PASS" = "$ADMIN_PASS2" ] && break
        warn "Passwords are shorter than 8 or do not match. Try again."
    done
fi

if [ "$SKIP_SYSTEM" != "1" ]; then
    say "1/7 Installing server programs (takes a few minutes)..."
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q
    apt-get install -y -q nginx unzip curl sqlite3 rsync ufw certbot python3-certbot-nginx \
        php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-mysql php8.3-mbstring php8.3-xml \
        php8.3-zip php8.3-gd php8.3-curl php8.3-intl php8.3-bcmath
    if ! command -v composer >/dev/null; then
        curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
    fi
fi

# ذاكرة احتياطية (swap) للخوادم الصغيرة حتى لا يتوقف التثبيت أو التحديث لنقص الذاكرة
if [ "$SKIP_SYSTEM" != "1" ] && ! swapon --show | grep -q .; then
    if fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile; then
        grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    fi
fi

say "2/7 Copying the system to $APP ..."
mkdir -p "$APP"
rsync -a --delete \
    --exclude '/.env' --exclude '/vendor/' --exclude '/database/database.sqlite' \
    --exclude '/storage/app/' --exclude '/storage/logs/' --exclude '/storage/framework/' \
    "$SRC/" "$APP/"
mkdir -p "$APP"/storage/{app/backups,logs,framework/{cache/data,sessions,views}} "$APP/bootstrap/cache"
cd "$APP"

say "3/7 Installing libraries..."
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction -q

say "4/7 Settings file (.env)..."
[ -f .env ] || cp .env.example .env
setenv() { # setenv KEY VALUE
    if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}
setenv APP_ENV production
setenv APP_DEBUG false
setenv APP_URL "http://$DOMAIN"
setenv LOG_LEVEL warning
setenv LOG_STACK daily
setenv DB_CONNECTION sqlite
# أداء أفضل عند عمل عدة كاشيرات في نفس اللحظة
setenv DB_JOURNAL_MODE wal
setenv DB_SYNCHRONOUS normal
setenv DB_BUSY_TIMEOUT 10000
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force -q

say "5/7 Database..."
if [ "$MODE" = transfer ]; then
    cp "$OLD_DB" database/database.sqlite
    php artisan migrate --force
    php artisan db:seed --class=Database\\Seeders\\BaseSeeder --force
    mv "$OLD_DB" "/root/database.sqlite.moved-$(date +%F)"
else
    [ -f database/database.sqlite ] || touch database/database.sqlite
    php artisan migrate --force
    php artisan raseen:reset all --force --username="$ADMIN_USER" --password="$ADMIN_PASS"
fi
touch storage/app/official.lock
chown -R www-data:www-data storage bootstrap/cache database

if [ "$SKIP_SYSTEM" = "1" ]; then
    php artisan config:cache -q && php artisan route:cache -q && php artisan view:cache -q
    chown -R www-data:www-data storage bootstrap/cache database
    say "Done (test mode, no web server)."; exit 0
fi

say "6/7 Web server (nginx)..."
cat > /etc/nginx/sites-available/raseen <<NGINX
server {
    listen 80;
    server_name $DOMAIN;
    root $APP/public;
    index index.php;
    client_max_body_size 20M;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
NGINX
ln -sf /etc/nginx/sites-available/raseen /etc/nginx/sites-enabled/raseen
rm -f /etc/nginx/sites-enabled/default
nginx -t
# حد رفع الملفات (مرفقات الفواتير PDF والصور)
if [ -d /etc/php/8.3/fpm/conf.d ] && [ ! -f /etc/php/8.3/fpm/conf.d/99-raseen.ini ]; then
    printf 'upload_max_filesize = 10M\npost_max_size = 25M\nmax_file_uploads = 20\n' > /etc/php/8.3/fpm/conf.d/99-raseen.ini
    systemctl reload php8.3-fpm 2>/dev/null || true
fi
systemctl enable --now php8.3-fpm nginx
systemctl reload nginx
ufw allow OpenSSH >/dev/null; ufw allow 'Nginx Full' >/dev/null; ufw --force enable >/dev/null

say "7/7 https certificate..."
HTTPS=0
if certbot --nginx -d "$DOMAIN" ${EMAIL:+-m "$EMAIL"} ${EMAIL:--register-unsafely-without-email} --agree-tos -n --redirect; then
    HTTPS=1
    setenv APP_URL "https://$DOMAIN"
    setenv SESSION_SECURE_COOKIE true
else
    warn "Could not get the https certificate (the domain may not point to this server yet)."
    warn "When the domain works, run:  bash $APP/deploy/https.sh $DOMAIN"
fi

# نسخة احتياطية يومية الساعة 3 فجراً مع فحص السلامة: آخر 30 يوماً + نسخة شهرية لسنة
mkdir -p /root/backups
chmod +x "$APP/deploy/backup.sh"
printf '0 3 * * * root APP=%s bash %s/deploy/backup.sh >/dev/null 2>&1\n' "$APP" "$APP" > /etc/cron.d/raseen-backup
# أداة الرفع إلى Google Drive والتشفير (تعمل فقط بعد ربط الحساب بـ rclone config)
command -v rclone >/dev/null && command -v gpg >/dev/null || DEBIAN_FRONTEND=noninteractive apt-get install -y -q rclone gnupg >/dev/null 2>&1 || true


php artisan config:cache -q && php artisan route:cache -q && php artisan view:cache -q
chown -R www-data:www-data storage bootstrap/cache database

echo
echo "=============================================="
if [ "$HTTPS" = 1 ]; then echo "  Open: https://$DOMAIN"; else echo "  Open: http://$DOMAIN"; fi
[ "$MODE" = fresh ] && echo "  Login: $ADMIN_USER  (the password you typed)"
[ "$MODE" = transfer ] && echo "  Login with the same users and passwords as in the shop."
echo "  Daily backups: /root/backups"
echo "=============================================="
