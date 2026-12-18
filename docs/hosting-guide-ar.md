# رفع منظومة رَصين ERP على استضافة لتعمل أونلاين — خطوة بخطوة

> **الطريقة الأسهل:** اتبع `docs/server-quick-start-ar.md`. فيه ملف تثبيت واحد يقوم بكل الخطوات التالية تلقائياً. هذا الملف للشرح التفصيلي أو للتثبيت اليدوي.

عند رفعها على خادم تعمل المنظومة من أي مكان: من الفرعين، ومن البيت، ومن الهاتف. وتعمل على نفس البيانات، ولا تحتاج كمبيوتر المحل مفتوحاً. وتصبح واجهة الموقع الإلكتروني متاحة للموقع مباشرة.

---

## أولاً: ماذا تحتاج؟

| الشيء | التفاصيل | التكلفة التقريبية |
|---|---|---|
| **خادم VPS** (الموصى به) | Ubuntu 24.04، معالج 1–2 نواة، ذاكرة 2 GB، مساحة 40 GB. من شركات مثل Hetzner أو Contabo أو DigitalOcean أو Vultr. | 5 – 8 دولار شهرياً |
| **أو استضافة مشتركة cPanel** | بشرط: PHP 8.2 أو أحدث، ووصول SSH أو Terminal، وComposer، وإمكانية تغيير «مجلد الموقع» (Document Root). | 3 – 6 دولار شهرياً |
| **نطاق (دومين)** | مثل `yourshop.ly` أو `yourshop.com`. للمنظومة نستعمل نطاقاً فرعياً مثل `erp.yourshop.ly`. | 10 – 40 دولار سنوياً |
| **شهادة https** | مجانية من Let's Encrypt. وهي ضرورية لأمان كلمات المرور ولعمل نقطة البيع دون إنترنت على الهاتف. | مجانية |

> **نصيحة:** الـ VPS أفضل وأسرع، والتحكم فيه كامل. الاستضافة المشتركة تعمل أيضاً، لكن بعضها لا يسمح بتغيير مجلد الموقع، ولا يعطي SSH.

### قاعدة البيانات: SQLite أم MySQL؟
- **SQLite (الأسهل):** نفس النوع الذي تعملون عليه الآن في التجربة. كل البيانات في ملف واحد `database/database.sqlite`. إذا أدخلتم بياناتكم الرسمية على كمبيوتر المحل، **يكفي نسخ هذا الملف للخادم** فتنتقل كل البيانات. وهي مناسبة تماماً لمحل بفرعين وعدة مستخدمين.
- **MySQL:** مناسبة إذا كبر العمل كثيراً (فروع كثيرة وعشرات المستخدمين في نفس اللحظة). البدء بها يكون بقاعدة فارغة، ونقل بيانات SQLite إليها يحتاج عملاً إضافياً.

**التوصية: ابدأوا بـ SQLite.**

---

## ثانياً: الطريقة (أ) — خادم VPS بنظام Ubuntu 24.04

### 1) الدخول للخادم
بعد شراء الخادم تصلك رسالة فيها **عنوان IP** وكلمة مرور `root`.
- **من ويندوز:** افتح **PowerShell** واكتب:
  ```
  ssh root@IP_الخادم
  ```
  ثم اكتب `yes`، ثم كلمة المرور. كلمة المرور لا تظهر أثناء الكتابة، وهذا طبيعي.

### 2) ربط النطاق بالخادم
في لوحة شركة النطاق ← إعدادات DNS ← أضف سجلاً:
- النوع `A`، والاسم `erp`، والقيمة **عنوان IP الخادم**.

قد ينتظر من دقائق إلى ساعات حتى يعمل.

### 3) تثبيت البرامج (انسخ الأوامر كما هي)
```bash
apt update && apt upgrade -y
apt install -y nginx git unzip sqlite3 \
  php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-mysql php8.3-mbstring php8.3-xml \
  php8.3-zip php8.3-gd php8.3-curl php8.3-intl php8.3-bcmath
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
```

### 4) تنزيل المنظومة
```bash
cd /var/www
git clone -b claude/sleepy-johnson-xbdtjs https://github.com/mohammedalzroug/ta.git raseen
cd /var/www/raseen/system
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate --force
```
> المستودع خاص (Private)، لذلك سيطلب `git clone` اسم المستخدم ورمز دخول GitHub. يُنشأ الرمز من GitHub ← Settings ← Developer settings ← Personal access tokens، بصلاحية قراءة المستودع. أو بدلاً من ذلك ارفع ملف ZIP بأداة مثل WinSCP وفكّه.

### 5) إعداد ملف `.env`
```bash
nano .env
```
عدّل هذه الأسطر، ثم احفظ بـ `Ctrl+O` ثم `Enter`، واخرج بـ `Ctrl+X`:
```
APP_NAME="Raseen ERP"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://erp.yourshop.ly
APP_TIMEZONE=Africa/Tripoli

DB_CONNECTION=sqlite
SESSION_SECURE_COOKIE=true
```
> **`APP_DEBUG=false` مهم جداً:** إذا بقيت `true` تظهر تفاصيل تقنية حساسة للزوار عند أي خطأ.

### 6) قاعدة البيانات — اختر واحداً من ثلاثة
- **(1) نقل بياناتكم من كمبيوتر المحل (SQLite):**
  1. أغلق `start.bat` في المحل.
  2. انسخ الملف `C:\laragon\www\ta\system\database\database.sqlite` إلى الخادم في `/var/www/raseen/system/database/`، بأداة **WinSCP** مثلاً.
  3. نفّذ على الخادم:
     ```bash
     php artisan migrate --force
     php artisan db:seed --class=BaseSeeder --force
     ```
- **(2) بداية رسمية فارغة (SQLite):**
  ```bash
  touch database/database.sqlite
  php artisan migrate --force
  php artisan raseen:reset all --force --username=admin --password=كلمة_مرور_قوية --company="اسم الشركة"
  ```
- **(3) MySQL بدلاً من SQLite:**
  ```bash
  apt install -y mariadb-server
  mysql -e "CREATE DATABASE raseen CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER 'raseen'@'localhost' IDENTIFIED BY 'كلمة_مرور_قوية_للقاعدة';
            GRANT ALL ON raseen.* TO 'raseen'@'localhost'; FLUSH PRIVILEGES;"
  ```
  ثم في `.env`:
  ```
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=raseen
  DB_USERNAME=raseen
  DB_PASSWORD=كلمة_مرور_قوية_للقاعدة
  ```
  ثم:
  ```bash
  php artisan migrate --force
  php artisan raseen:reset all --force --username=admin --password=كلمة_مرور_قوية --company="اسم الشركة"
  ```

### 7) الصلاحيات والتسريع
```bash
chown -R www-data:www-data /var/www/raseen/system/storage /var/www/raseen/system/bootstrap/cache /var/www/raseen/system/database
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

### 8) إعداد Nginx
```bash
nano /etc/nginx/sites-available/raseen
```
الصق هذا وغيّر اسم النطاق:
```nginx
server {
    listen 80;
    server_name erp.yourshop.ly;
    root /var/www/raseen/system/public;
    index index.php;
    client_max_body_size 20M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```
ثم:
```bash
ln -s /etc/nginx/sites-available/raseen /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

### 9) شهادة https المجانية
```bash
apt install -y certbot python3-certbot-nginx
certbot --nginx -d erp.yourshop.ly
```
اكتب بريدك ووافق على الشروط. تتجدد الشهادة تلقائياً.

### 10) جدار الحماية
```bash
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
```

افتح الآن `https://erp.yourshop.ly` ✅

---

## ثالثاً: الطريقة (ب) — استضافة مشتركة cPanel
1. **PHP:** من cPanel ← **Select PHP Version** (أو MultiPHP Manager) اختر **8.3**، وفعّل الإضافات: `pdo_sqlite`، `sqlite3`، `mbstring`، `gd`، `zip`، `fileinfo`، `intl`، `xml`.
2. **النطاق الفرعي:** cPanel ← **Domains** (أو Subdomains) ← أنشئ `erp.yourshop.ly`، واجعل **Document Root** هو: `raseen/system/public`.
3. **رفع الملفات:** File Manager ← ارفع ملف ZIP المنظومة إلى المجلد الرئيسي للحساب (وليس داخل `public_html`)، وفكّه باسم `raseen`.
4. **Terminal** (من cPanel) أو SSH:
   ```bash
   cd ~/raseen/system
   composer install --no-dev --optimize-autoloader
   cp .env.example .env && php artisan key:generate --force
   ```
   إذا لم يوجد `composer`: نفّذ الأمر `composer install` على كمبيوتر المحل (Laragon)، ثم ارفع المجلد كاملاً مع `vendor`.
5. عدّل `.env` من File Manager كما في الخطوة 5 أعلاه.
6. قاعدة البيانات كما في الخطوة 6: انقل ملف SQLite من المحل، أو أنشئ قاعدة فارغة. إذا اخترت MySQL: من cPanel ← **MySQL Databases** أنشئ قاعدة ومستخدماً وأعطه كل الصلاحيات.
7. فعّل **SSL** من cPanel ← **SSL/TLS Status** ← Run AutoSSL.

> إذا لم تسمح الاستضافة بتغيير Document Root إلى `system/public`، فهي غير مناسبة. لا تضع ملفات المنظومة كاملة داخل `public_html`، لأن ذلك يكشف ملف `.env` وقاعدة البيانات للعامة.

---

## رابعاً: بعد التشغيل
1. **ادخل وغيّر كلمة مرور المدير** (أعلى الشاشة ← اسمك ← تغيير كلمة المرور). استعمل كلمات مرور قوية لكل المستخدمين، لأن المنظومة أصبحت على الإنترنت.
2. **الإعدادات ← اسم الشركة**، ثم الفروع والمستخدمون (راجع `docs/official-start-ar.md`).
3. **الهاتف:** افتح `https://erp.yourshop.ly` ثم «إضافة إلى الشاشة الرئيسية». مع https تعمل نقطة البيع دون إنترنت عند انقطاعه لحظياً.
4. **الموقع الإلكتروني:** عنوان الربط يصبح `https://erp.yourshop.ly/api/v1`. حدّثه في كود الموقع (راجع `docs/website-api-ar.md`).
5. **الطابعات:** الطباعة تتم من متصفح كل جهاز على طابعته الموصولة به، فلا يتغير شيء.

## خامساً: النسخ الاحتياطي اليومي (مهم جداً)
على VPS أضف نسخة يومية تلقائية:
```bash
mkdir -p /root/backups
crontab -e
```
أضف في آخر الملف سطراً واحداً، حسب نوع قاعدة البيانات:
```
# SQLite — كل يوم الساعة 3 فجراً، ويحتفظ بآخر 30 يوماً
0 3 * * * sqlite3 /var/www/raseen/system/database/database.sqlite ".backup /root/backups/raseen-$(date +\%F).sqlite" && find /root/backups -mtime +30 -delete
# MySQL
# 0 3 * * * mysqldump raseen | gzip > /root/backups/raseen-$(date +\%F).sql.gz && find /root/backups -mtime +30 -delete
```
وانسخ النسخ أسبوعياً إلى مكان آخر: كمبيوتر المحل بـ WinSCP أو Google Drive. وفعّل أيضاً «النسخ الاحتياطي التلقائي» (Snapshots/Backups) من لوحة شركة الخادم.

## سادساً: تحديث المنظومة لاحقاً (دون فقدان البيانات)
```bash
cd /var/www/raseen/system
cp database/database.sqlite /root/backups/before-update-$(date +%F).sqlite   # لـ SQLite
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=BaseSeeder --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache database
```
> **لا تنفّذ أبداً** `migrate:fresh` أو `setup.bat` على الخادم، لأنهما يمسحان كل البيانات.

## حل المشاكل الشائعة

| المشكلة | الحل |
|---|---|
| صفحة بيضاء أو «500 Server Error» | راجع آخر سطور `storage/logs/laravel.log`. السبب غالباً الصلاحيات: أعد أمر `chown` في الخطوة 7. |
| «attempt to write a readonly database» | مستخدم الخادم يحتاج صلاحية الكتابة على مجلد `database` نفسه، وليس على الملف فقط: نفّذ `chown -R www-data:www-data database`. |
| «419 Page Expired» عند الدخول | تأكد أن `APP_URL` يبدأ بـ `https://`، وأن `SESSION_SECURE_COOKIE=true` يعمل فقط مع https. |
| تعديل `.env` لا يظهر | نفّذ `php artisan config:cache` من جديد. |
| PDF لا يعمل | فعّل إضافة PHP ‏`gd`، وتأكد أن مجلد `storage` قابل للكتابة. |
