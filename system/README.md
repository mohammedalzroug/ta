# منظومة محل الهواتف — المنظومة المحاسبية

تطبيق Laravel 12 (PHP 8.2+) يعمل من متصفح الهاتف والكمبيوتر.

- التجربة: قاعدة بيانات SQLite وبيانات وهمية — طريقة التشغيل على ويندوز في `../docs/trial-setup-ar.md`.
- السيرفر: MySQL، وتشغيل `php artisan migrate --force` ثم `php artisan db:seed --class=BaseSeeder --force` (بدون البيانات الوهمية).
- الاختبارات: `php artisan test`

## البنية
- `app/Services/Accounting/JournalService.php` — محرك القيود (التوازن، السنة المالية، الإقفال، الدولار، القيد العكسي).
- `app/Services/Accounting/LedgerService.php` — دفتر الأستاذ وميزان المراجعة.
- `app/Services/Accounting/AccountService.php` — دليل الحسابات وحسابات الفروع التلقائية.
- `app/Support/Money.php` — الحساب بالأعداد الصحيحة (درهم = 1/1000 دينار) لتجنب أخطاء الكسور.
- `database/seeders/ChartOfAccountsSeeder.php` — دليل الحسابات المعتمد.
