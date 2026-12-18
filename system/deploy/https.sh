#!/usr/bin/env bash
# تفعيل https لاحقاً بعد أن يعمل النطاق:  bash https.sh erp.yourshop.ly
set -euo pipefail
DOMAIN="${1:?Usage: bash https.sh your-domain}"
APP=/var/www/raseen
# اسم النطاق في إعداد nginx (إذا ثُبّتت المنظومة أولاً على عنوان IP)
sed -i "s|^\(\s*server_name\s\+\).*;|\1$DOMAIN;|" /etc/nginx/sites-available/raseen
nginx -t && systemctl reload nginx
certbot --nginx -d "$DOMAIN" --agree-tos -n --redirect --register-unsafely-without-email
cd "$APP"
sed -i "s|^APP_URL=.*|APP_URL=https://$DOMAIN|" .env
grep -q '^SESSION_SECURE_COOKIE=' .env && sed -i 's|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=true|' .env || echo 'SESSION_SECURE_COOKIE=true' >> .env
php artisan config:cache -q
echo "https is on: https://$DOMAIN"
