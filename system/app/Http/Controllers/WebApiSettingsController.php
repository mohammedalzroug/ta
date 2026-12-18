<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** إعدادات الربط مع الموقع الإلكتروني (واجهة قراءة فقط لأرصدة الأصناف وأسعارها) */
class WebApiSettingsController extends Controller
{
    public function edit()
    {
        return view('settings.web-api', [
            'branches' => Branch::orderBy('name')->get(),
            'selected' => array_filter(array_map('intval', explode(',', (string) setting('web_api_branches', '')))),
            'key' => (string) setting('web_api_key', ''),
            'api' => url('/api/v1'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'web_api_qty_mode' => 'required|in:status,qty',
            'web_api_low' => 'required|integer|min:0|max:1000',
            'branches' => 'nullable|array', 'branches.*' => 'integer|exists:branches,id',
            'web_api_origins' => 'nullable|string|max:1000',
        ]);
        $origins = collect(preg_split('/[\s,]+/', (string) ($data['web_api_origins'] ?? '')))->map(fn ($o) => rtrim(trim($o), '/'))->filter();
        foreach ($origins as $o) {
            if (! preg_match('#^https?://[^/\s]+$#i', $o)) {
                return back()->withInput()->withErrors(['web_api_origins' => "عنوان الموقع غير صحيح: {$o} — اكتبه مثل https://www.example.ly"]);
            }
        }
        $values = [
            'web_api_enabled' => $request->boolean('web_api_enabled') ? '1' : '0',
            'web_api_qty_mode' => $data['web_api_qty_mode'],
            'web_api_low' => (string) $data['web_api_low'],
            'web_api_by_branch' => $request->boolean('web_api_by_branch') ? '1' : '0',
            'web_api_usd' => $request->boolean('web_api_usd') ? '1' : '0',
            'web_api_branches' => implode(',', $data['branches'] ?? []),
            'web_api_origins' => $origins->implode(','),
        ];
        if ($values['web_api_enabled'] === '1' && setting('web_api_key', '') === '') {
            $values['web_api_key'] = self::newKey();
        }
        foreach ($values as $k => $v) {
            Setting::put($k, $v);
        }
        AuditLog::record('settings.web_api', 'تعديل إعدادات الربط مع الموقع الإلكتروني', null, array_diff_key($values, ['web_api_key' => 1]));

        return back()->with('success', 'تم حفظ إعدادات الربط مع الموقع.');
    }

    public function regenerate()
    {
        Setting::put('web_api_key', self::newKey());
        AuditLog::record('settings.web_api_key', 'إنشاء مفتاح ربط جديد للموقع الإلكتروني (المفتاح القديم أُلغي)');

        return back()->with('success', 'تم إنشاء مفتاح جديد. المفتاح القديم لم يعد يعمل — حدّثه في الموقع.');
    }

    private static function newKey(): string
    {
        return 'rsn_'.Str::random(40);
    }
}
