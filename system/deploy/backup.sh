#!/usr/bin/env bash
# نسخة احتياطية ليلية لرَصين ERP (تُشغَّل من cron الساعة 3 فجراً، ويمكن تشغيلها يدوياً).
# - نسخة متسقة من قاعدة البيانات أثناء العمل (sqlite .backup) ثم فحص سلامتها قبل الاحتفاظ بها
# - مضغوطة، ومعها صور الأصناف (مرفقات المستندات تُنسخ وتُرفع منفصلة: الجديد منها فقط)
# - يُحتفظ بآخر 30 نسخة يومية، ونسخة أول كل شهر لمدة 12 شهراً، وآخر 10 نسخ «قبل التحديث»
# - تكتب حالة آخر نسخة ليعرضها المدير في المنظومة
# - رفع نسخة إلى Google Drive إن كان rclone مُعداً باسم «gdrive» (انظر docs/server-quick-start-ar.md)،
#   مشفّرة بكلمة مرور إن وُجد الملف /root/.raseen-backup-pass
set -uo pipefail
APP=${APP:-/var/www/raseen}
DIR=${BACKUP_DIR:-/root/backups}
DB="$APP/database/database.sqlite"
STATUS="$APP/storage/app/backup-status.json"
STAMP=$(date +%F)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$DIR/daily" "$DIR/monthly"

REMOTE=${RCLONE_REMOTE:-gdrive}
FOLDER=${RCLONE_DIR:-RaseenBackups}
PASSFILE=${BACKUP_PASSFILE:-/root/.raseen-backup-pass}
CLOUD=off
CLOUD_MSG=""

status() { # ok|failed message
    printf '{"status":"%s","at":"%s","file":"%s","size":"%s","message":"%s","cloud":"%s","cloud_message":"%s"}\n' "$1" "$(date '+%F %T')" "${3:-}" "${4:-}" "$2" "$CLOUD" "$CLOUD_MSG" > "$STATUS"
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

# الرفع إلى Google Drive (فشل الرفع لا يُلغي النسخة المحلية)
if command -v rclone >/dev/null 2>&1 && rclone listremotes 2>/dev/null | grep -qx "$REMOTE:"; then
    UP="$OUT"
    if [ -s "$PASSFILE" ]; then
        UP="$TMP/$(basename "$OUT").gpg"
        gpg --batch --yes --pinentry-mode loopback --passphrase-file "$PASSFILE" --symmetric --cipher-algo AES256 -o "$UP" "$OUT" 2>/dev/null || UP=""
    fi
    if [ -z "$UP" ]; then
        CLOUD=failed; CLOUD_MSG="تعذر تشفير النسخة قبل رفعها"
    elif rclone copy "$UP" "$REMOTE:$FOLDER/daily" --retries 3 --low-level-retries 5 >>/var/log/raseen-backup.log 2>&1; then
        CLOUD=ok; CLOUD_MSG="رُفعت إلى Google Drive ($FOLDER/daily)$([ -s "$PASSFILE" ] && echo ' مشفّرة')"
        # نسخة الشهر في Drive تبقى، واليومية يُحذف ما مضى عليه أكثر من 60 يوماً
        rclone lsf "$REMOTE:$FOLDER/monthly" 2>/dev/null | grep -q "raseen-$(date +%Y-%m)" \
            || rclone copyto "$UP" "$REMOTE:$FOLDER/monthly/$(basename "$UP" | sed "s/$STAMP/$(date +%Y-%m)/")" >/dev/null 2>&1
        rclone delete "$REMOTE:$FOLDER/daily" --min-age 60d >/dev/null 2>&1
    else
        CLOUD=failed; CLOUD_MSG="تعذر الرفع إلى Google Drive (تحقق من الإنترنت أو أعد ربط الحساب)"
    fi
fi

# المرفقات (صور الفواتير والإيصالات): لا تدخل النسخة اليومية حتى تبقى صغيرة.
# تُنسخ مرة واحدة إلى مرآة محلية، ويُرفع الجديد منها فقط إلى Google Drive (مشفّراً إن وُجد ملف كلمة المرور)
ATT="$APP/storage/app/private/attachments"
if [ -d "$ATT" ]; then
    mkdir -p "$DIR/attachments"
    if command -v rsync >/dev/null 2>&1; then rsync -a --ignore-existing "$ATT/" "$DIR/attachments/"; else cp -a -n "$ATT/." "$DIR/attachments/" 2>/dev/null; fi
    if [ "$CLOUD" = ok ]; then
        SRC="$DIR/attachments"
        if [ -s "$PASSFILE" ]; then
            mkdir -p "$DIR/attachments-enc"
            (cd "$DIR/attachments" && find . -type f) | while IFS= read -r f; do
                [ -f "$DIR/attachments-enc/$f.gpg" ] && continue
                mkdir -p "$(dirname "$DIR/attachments-enc/$f")"
                gpg --batch --yes --pinentry-mode loopback --passphrase-file "$PASSFILE" --symmetric --cipher-algo AES256 \
                    -o "$DIR/attachments-enc/$f.gpg" "$DIR/attachments/$f" 2>/dev/null || rm -f "$DIR/attachments-enc/$f.gpg"
            done
            SRC="$DIR/attachments-enc"
        fi
        if rclone copy "$SRC" "$REMOTE:$FOLDER/attachments" --retries 3 --low-level-retries 5 >>/var/log/raseen-backup.log 2>&1; then
            CLOUD_MSG="$CLOUD_MSG، والمرفقات ($(find "$DIR/attachments" -type f | wc -l) ملف) في $FOLDER/attachments"
        else
            CLOUD=failed; CLOUD_MSG="رُفعت النسخة، لكن تعذر رفع المرفقات إلى Google Drive"
        fi
    fi
fi

status ok "تمت النسخة وفُحصت سلامتها" "$(basename "$OUT")" "$(du -h "$OUT" | cut -f1)"
echo "Backup OK: $OUT"
