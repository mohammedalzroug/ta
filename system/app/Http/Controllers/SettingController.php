<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function edit()
    {
        return view('settings.edit', [
            'years' => FiscalYear::withCount('entries')->orderBy('start_date')->get(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:150',
            'company_phone' => 'nullable|string|max:50',
            'default_valuation_method' => ['required', Rule::in(array_keys(FiscalYear::METHODS))],
            'locked_until' => 'nullable|date',
            'card_fee_rate' => 'nullable|numeric|min:0|max:20',
            'price_round' => 'nullable|numeric|min:0|max:100',
            'work_start' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'work_end' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'salary_days' => 'nullable|integer|min:20|max:31',
            'overtime_rate' => 'nullable|numeric|min:0|max:5',
            'shift_idle_hours' => 'nullable|integer|min:1|max:24',
            'opening_counter' => ['nullable', Rule::in(array_keys(\App\Support\OpeningCounter::OPTIONS))],
        ], ['work_start.regex' => 'اكتب الوقت مثل 09:00', 'work_end.regex' => 'اكتب الوقت مثل 17:00']);
        foreach (['work_start', 'work_end', 'salary_days', 'overtime_rate', 'shift_idle_hours', 'opening_counter'] as $k) {
            if (blank($data[$k] ?? null)) {
                unset($data[$k]); // يبقى الإعداد الحالي
            }
        }
        $data['attendance_enabled'] = $request->boolean('attendance_enabled') ? '1' : '0';
        $data['overtime_enabled'] = $request->boolean('overtime_enabled') ? '1' : '0';
        $data['multi_warehouse'] = $request->boolean('multi_warehouse') ? '1' : '0';
        $data['cashier_returns'] = $request->boolean('cashier_returns') ? '1' : '0';
        foreach (['cash', 'items', 'services', 'tech'] as $k) {
            $data["handover_show_{$k}"] = $request->boolean("handover_show_{$k}") ? '1' : '0';
        }
        if ($data['multi_warehouse'] === '0') {
            // لا يُلغى التعدد ومستودع إضافي فيه بضاعة — تُنقل أولاً للمستودع الافتراضي
            $busy = \App\Models\Warehouse::where('is_default', false)->where('is_active', true)
                ->whereIn('id', \App\Models\StockBalance::where('qty', '!=', 0)->select('warehouse_id'))->pluck('name');
            if ($busy->isNotEmpty()) {
                return back()->withErrors(['multi_warehouse' => 'لا يمكن إلغاء تعدد المستودعات: توجد بضاعة في '.$busy->join('، ').'. انقلها إلى مستودع الفرع الافتراضي أولاً.'])->withInput();
            }
        }
        foreach ($data as $key => $value) {
            Setting::put($key, $value ?? '');
        }
        AuditLog::record('settings.update', 'تعديل الإعدادات العامة', null, $data);

        return back()->with('success', 'تم حفظ الإعدادات.');
    }

    public function storeYear(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'valuation_method' => ['required', Rule::in(array_keys(FiscalYear::METHODS))],
        ]);
        $overlap = FiscalYear::whereDate('start_date', '<=', $data['end_date'])->whereDate('end_date', '>=', $data['start_date'])->exists();
        if ($overlap) {
            return back()->withErrors(['start_date' => 'الفترة تتداخل مع سنة مالية موجودة.'])->withInput();
        }
        $year = FiscalYear::create($data + ['status' => 'open']);
        AuditLog::record('fiscal_year.create', "إضافة السنة المالية {$year->name}", $year);

        return back()->with('success', "تمت إضافة السنة المالية {$year->name}.");
    }

    public function updateYear(Request $request, FiscalYear $year)
    {
        $data = $request->validate(['valuation_method' => ['required', Rule::in(array_keys(FiscalYear::METHODS))]]);
        if ($data['valuation_method'] !== $year->valuation_method && $year->valuationLocked()) {
            return back()->withErrors(['valuation_method' => "سياسة التقييم في السنة {$year->name} مقفلة لوجود حركات فيها (مبدأ الثبات). يمكن تغييرها مع بداية سنة جديدة."]);
        }
        $year->update($data);
        AuditLog::record('fiscal_year.valuation', "سياسة تقييم المخزون للسنة {$year->name}: {$year->valuationLabel()}", $year);

        return back()->with('success', 'تم حفظ سياسة التقييم.');
    }
}
