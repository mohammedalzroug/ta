#!/usr/bin/env bash
# نسخة احتياطية ليلية لرَصين ERP (تُشغَّل من cron الساعة 3 فجراً، ويمكن تشغيلها يدوياً).
# - نسخة متسقة من قاعدة البيانات أثناء العمل (sqlite .backup) ثم فحص سلامتها قبل الاحتفاظ بها
# - مضغوطة، ومعها صور الأصناف
# - يُحتفظ بآخر 30 نسخة يومية، ونسخة أول كل شهر لمدة 12 شهراً، وآخر 10 نسخ «قبل التحديث»
# - تكتب حالة آخر نسخة ليعرضها المدير في المنظومة
set -uo pipefail
APP=${APP:-/var/www/raseen}
DIR=${BACKUP_DIR:-/root/backups}
DB="$APP/database/database.sqlite"
STATUS="$APP/storage/app/backup-status.json"
STAMP=$(date +%F)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$DIR/daily" "$DIR/monthly"

status() { # ok|failed message
    printf '{"status":"%s","at":"%s","file":"%s","size":"%s","message":"%s"}\n' "$1" "$(date '+%F %T')" "${3:-}" "${4:-}" "$2" > "$STATUS"
    chown www-data:www-data "$STATUS" 2>/dev/null || true
    echo "[$(date '+%F %T')] $1: $2" >> /var/log/raseen-backup.log
}

if ! sqlite3 "$DB" ".backup '$TMP/database.sqlite'"; then
    status failed "تعذر نسخ قاعدة البيانات"; exit 1
fi
CHECK=$(sqlite3 "$TMP/database.sqlite" "PRAGMA integrity_check;" 2>&1 | head -1)
if [ "$CHECK" != "ok" ]; then
    status failed "فحص سلامة النسخة فشل: $CHECK"; exit 1
fi
OUT="$DIR/daily/raseen-$STAMP.tar.gz"
tar -czf "$OUT" -C "$TMP" database.sqlite -C "$APP/storage/app" public 2>/dev/null \
    || tar -czf "$OUT" -C "$TMP" database.sqlite || { status failed "تعذر ضغط النسخة"; exit 1; }
chmod 600 "$OUT"
# نسخة الشهر: أول نسخة في كل شهر
MONTH="$DIR/monthly/raseen-$(date +%Y-%m).tar.gz"
[ -f "$MONTH" ] || cp "$OUT" "$MONTH"

# التنظيف
ls -1t "$DIR"/daily/raseen-*.tar.gz 2>/dev/null | tail -n +31 | xargs -r rm -f
ls -1t "$DIR"/monthly/raseen-*.tar.gz 2>/dev/null | tail -n +13 | xargs -r rm -f
ls -1t "$DIR"/before-update-*.sqlite 2>/dev/null | tail -n +11 | xargs -r rm -f
# النسخ اليومية القديمة غير المضغوطة (من الإصدار السابق) بعد 30 يوماً
find "$DIR" -maxdepth 1 -name 'raseen-*.sqlite' -mtime +30 -delete 2>/dev/null

status ok "تمت النسخة وفُحصت سلامتها" "$(basename "$OUT")" "$(du -h "$OUT" | cut -f1)"
echo "Backup OK: $OUT"
