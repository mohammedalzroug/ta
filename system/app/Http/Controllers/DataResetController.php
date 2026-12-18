<?php

namespace App\Http\Controllers;

use App\Services\System\DataResetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/** تصفير البيانات لبدء العمل الرسمي (للمدير العام فقط). */
class DataResetController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'تصفير البيانات متاح للمدير العام فقط.');
    }

    public function edit(Request $request)
    {
        $this->authorizeAdmin($request);
        $counts = collect(['journal_entries' => 'قيود', 'sales_invoices' => 'فواتير مبيعات', 'purchase_invoices' => 'فواتير مشتريات',
            'stock_documents' => 'مستندات مخزون', 'vouchers' => 'سندات', 'shifts' => 'ورديات', 'payrolls' => 'مسيرات رواتب'])
            ->map(fn ($label, $t) => [$label, \DB::table($t)->count()]);
        $master = collect(['items' => 'أصناف', 'customers' => 'عملاء', 'suppliers' => 'موردون', 'employees' => 'موظفون', 'users' => 'مستخدمون', 'branches' => 'فروع'])
            ->map(fn ($label, $t) => [$label, \DB::table($t)->count()]);

        return view('settings.reset', [
            'counts' => $counts, 'master' => $master,
            'sqlite' => \DB::connection()->getDriverName() === 'sqlite',
            'backups' => collect(glob(storage_path('app/backups/*.sqlite')) ?: [])->map(fn ($f) => basename($f))->sort()->reverse()->values(),
        ]);
    }

    public function store(Request $request, DataResetService $service)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'mode' => 'required|in:transactions,all',
            'confirm' => 'required|in:تصفير',
            'current_password' => 'required|string',
            'company_name' => 'nullable|string|max:150',
            'branch_name' => 'required_if:mode,all|nullable|string|max:100',
            'admin_name' => 'nullable|string|max:100',
            'username' => 'required_if:mode,all|nullable|string|max:50|alpha_dash',
            'password' => 'required_if:mode,all|nullable|string|min:6|confirmed',
            'keep_settings' => 'nullable|boolean',
        ], [
            'confirm.in' => 'اكتب كلمة «تصفير» للتأكيد.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
        ], ['branch_name' => 'اسم الفرع', 'username' => 'اسم المستخدم', 'password' => 'كلمة المرور']);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.'])->withInput();
        }

        $backup = $service->backup();
        $note = $backup ? ' نسخة احتياطية من البيانات السابقة: storage/app/backups/'.basename($backup) : '';

        if ($data['mode'] === 'transactions') {
            $service->resetTransactions($request->user());
            if (! empty($data['company_name'])) {
                \App\Models\Setting::put('company_name', $data['company_name']);
            }

            return redirect()->route('dashboard')->with('success', 'تم حذف كل الحركات والأرصدة، وبقيت البيانات الأساسية. ابدأ بإدخال الأرصدة الافتتاحية.'.$note);
        }

        $service->resetAll($data, $request->boolean('keep_settings', true));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'تم تصفير المنظومة بالكامل. ادخل باسم المستخدم الجديد: '.$data['username'].$note);
    }
}
