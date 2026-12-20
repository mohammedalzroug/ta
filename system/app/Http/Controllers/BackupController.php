<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** النسخ الاحتياطي: حالة النسخة الليلية على الخادم، وتنزيل نسخة الآن (للمدير العام فقط وبكلمة مروره) */
class BackupController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403, 'النسخ الاحتياطي متاح للمدير العام فقط.');
        $file = storage_path('app/backup-status.json');
        $status = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        // نسخة قديمة جداً (أكثر من يومين) تعني أن الجدولة لا تعمل
        $stale = $status && isset($status['at']) && \Illuminate\Support\Carbon::parse($status['at'])->diffInHours(now()) > 48;

        return view('settings.backup', ['status' => $status, 'stale' => $stale, 'sqlite' => DB::connection()->getDriverName() === 'sqlite']);
    }

    public function download(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403, 'النسخ الاحتياطي متاح للمدير العام فقط.');
        $request->validate(['current_password' => 'required|string']);
        if (! Hash::check($request->input('current_password'), $request->user()->password)) {
            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }
        abort_unless(DB::connection()->getDriverName() === 'sqlite', 400, 'التنزيل متاح لقاعدة SQLite فقط.');
        $dir = storage_path('app/tmp');
        is_dir($dir) || mkdir($dir, 0700, true);
        // نسخ سابقة لم تكتمل تنزيلاتها
        foreach (glob($dir.'/raseen-*.sqlite') ?: [] as $old) {
            filemtime($old) < time() - 3600 && @unlink($old);
        }
        $path = $dir.'/raseen-'.now()->format('Y-m-d-His').'.sqlite';
        // نسخة متسقة أثناء العمل، باتصال مستقل عن أي معاملة مفتوحة
        $pdo = new \PDO('sqlite:'.DB::connection()->getDatabaseName());
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->prepare('VACUUM INTO ?')->execute([$path]);
        $pdo = null;
        $check = (new \PDO('sqlite:'.$path))->query('PRAGMA integrity_check')->fetchColumn();
        if ($check !== 'ok') {
            @unlink($path);

            return back()->withErrors(['backup' => 'فحص سلامة النسخة فشل: '.$check]);
        }
        AuditLog::record('backup.download', 'تنزيل نسخة احتياطية من قاعدة البيانات');

        return response()->download($path, basename($path))->deleteFileAfterSend();
    }
}
