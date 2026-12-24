@extends('layouts.app')
@section('title', 'الإعدادات')
@section('content')
<x-page-header title="الإعدادات والسنوات المالية" />
<div class="row g-3">
<div class="col-12 col-xl-6">
    <div class="card p-3">
        <div class="fw-bold mb-2">الإعدادات العامة</div>
        <form method="POST" action="{{ route('settings.update') }}">
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-12 col-md-7"><label class="form-label">اسم الشركة / المحل <span class="text-muted small">(يظهر في أعلى الشاشة والفواتير والتقارير)</span></label><input class="form-control" name="company_name" value="{{ old('company_name', setting('company_name')) }}" required></div>
                <div class="col-12 col-md-5"><label class="form-label">هاتف المحل</label><input class="form-control" name="company_phone" value="{{ old('company_phone', setting('company_phone')) }}"></div>
                <div class="col-12"><label class="form-label">سياسة تقييم المخزون الافتراضية للسنوات الجديدة</label>
                    <select class="form-select" name="default_valuation_method">
                        @foreach (\App\Models\FiscalYear::METHODS as $k => $v)<option value="{{ $k }}" @selected(setting('default_valuation_method') === $k)>{{ $v }}</option>@endforeach
                    </select></div>
                <div class="col-12"><label class="form-label">إقفال الفترات حتى تاريخ</label><input type="date" class="form-control" name="locked_until" value="{{ old('locked_until', setting('locked_until')) }}">
                    <div class="form-text">لا يُسمح بأي قيد بتاريخ يساوي هذا التاريخ أو قبله (مثلاً بعد مراجعة شهر وإقفاله). اتركه فارغاً لعدم الإقفال.</div></div>
                <div class="col-6"><label class="form-label">عمولة البطاقات المصرفية %</label><input class="form-control num" name="card_fee_rate" value="{{ old('card_fee_rate', setting('card_fee_rate', '0')) }}" inputmode="decimal">
                    <div class="form-text">تُخصم في التسوية اليومية للبطاقات.</div></div>
                <div class="col-6"><label class="form-label">تقريب الأسعار عند تحديثها بسعر الصرف</label><input class="form-control num" name="price_round" value="{{ old('price_round', setting('price_round', '5')) }}" inputmode="decimal">
                    <div class="form-text">مثال 5: يُقرّب السعر لأقرب 5 دينار.</div></div>
                <div class="col-12">
                    <input type="hidden" name="multi_warehouse" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="multi_warehouse" value="1" id="multi_wh" @checked(old('multi_warehouse', setting('multi_warehouse', '0')) == '1')>
                        <label class="form-check-label" for="multi_wh">السماح بأكثر من مستودع في الفرع</label></div>
                    <div class="form-text">الافتراضي: مستودع واحد لكل فرع، ولا يظهر اختيار المستودع للموظف. فعّله فقط إذا كان لديك مخزن إضافي داخل نفس الفرع.</div>
                    @error('multi_warehouse')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <input type="hidden" name="cashier_returns" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="cashier_returns" value="1" id="cash_ret" @checked(old('cashier_returns', setting('cashier_returns', '0')) == '1')>
                        <label class="form-check-label" for="cash_ret">السماح لموظفي المبيعات بعمل مرتجع المبيعات</label></div>
                    <div class="form-text">الافتراضي (موصى به): المرتجع للمحاسب فقط، ويختار من أي خزينة يُرد المبلغ — وإن كانت خزينة كاشير لم تُقفل ورديته يُنسب المرتجع لورديته. عند التفعيل: موظف المبيعات يرد من خزينته هو فقط، ويراجعه المحاسب عند إقفال الوردية.</div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">مقابل الأرصدة الافتتاحية</label>
                    <select class="form-select" name="opening_counter">@foreach (\App\Support\OpeningCounter::OPTIONS as $k => $l)<option value="{{ $k }}" @selected(old('opening_counter', \App\Support\OpeningCounter::key()) === $k)>{{ $l }}</option>@endforeach</select>
                    <div class="form-text">المخزون الافتتاحي، الأصول، أرصدة العملاء والموردين، وفرق القيد الافتتاحي تُرحَّل مقابل هذا الحساب.</div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">تُعدّ الوردية منتهية بعد توقف (ساعات)</label>
                    <input type="number" min="1" max="24" class="form-control num" name="shift_idle_hours" value="{{ old('shift_idle_hours', setting('shift_idle_hours', '6')) }}">
                    <div class="form-text">إذا لم تُسجَّل أي عملية على وردية الموظف هذه المدة (أُغلق الجهاز دون تسليم)، يُطلب منه تسليمها قبل البيع التالي. البيع المتواصل بعد منتصف الليل لا يتأثر.</div>
                    @error('shift_idle_hours')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <div class="form-label mb-1">ما يظهر للموظف في ملخص ورديته عند التسليم</div>
                    @foreach (['cash' => 'رصيد الكاش المفروض تسليمه', 'items' => 'الأصناف المباعة', 'services' => 'عمليات الصيانة والسوفت وير', 'tech' => 'القيمة التي استلمها الفني'] as $k => $l)
                        <input type="hidden" name="handover_show_{{ $k }}" value="0">
                        <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="handover_show_{{ $k }}" value="1" id="hs_{{ $k }}" @checked(old("handover_show_{$k}", setting("handover_show_{$k}", '1')) == '1')>
                            <label class="form-check-label" for="hs_{{ $k }}">{{ $l }}</label></div>
                    @endforeach
                    <div class="form-text">المحاسب يرى كل شيء دائماً. إخفاء «رصيد الكاش» يجعل الموظف يعدّ الدرج ويسلّمه دون أن يعرف المبلغ المفروض (جرد أعمى).</div>
                </div>
                <div class="col-12"><hr class="my-1"><div class="fw-semibold">الموارد البشرية</div></div>
                <div class="col-12 col-md-6">
                    <input type="hidden" name="attendance_enabled" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="attendance_enabled" value="1" id="att_on" @checked(old('attendance_enabled', setting('attendance_enabled', '0')) == '1')>
                        <label class="form-check-label" for="att_on">تفعيل الحضور والانصراف</label></div>
                    <div class="form-text">كشف يومي للحضور، ويسجّل الموظف حضوره وانصرافه من قائمته. أيام الغياب تُخصم من المرتب بأجر اليوم، والإجازة لا تُخصم.</div></div>
                <div class="col-12 col-md-6">
                    <input type="hidden" name="overtime_enabled" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="overtime_enabled" value="1" id="ot_on" @checked(old('overtime_enabled', setting('overtime_enabled', '0')) == '1')>
                        <label class="form-check-label" for="ot_on">تفعيل الإضافي (ساعات خارج الدوام)</label></div>
                    <div class="form-text">مع الحضور: يُحسب تلقائياً من الحضور قبل بداية الدوام والانصراف بعد نهايته. بدونه: تُكتب الساعات في كشف المرتبات.</div></div>
                <div class="col-6 col-md-3"><label class="form-label">بداية الدوام</label><input type="time" class="form-control" name="work_start" value="{{ old('work_start', setting('work_start', '09:00')) }}" required></div>
                <div class="col-6 col-md-3"><label class="form-label">نهاية الدوام</label><input type="time" class="form-control" name="work_end" value="{{ old('work_end', setting('work_end', '17:00')) }}" required></div>
                <div class="col-6 col-md-3"><label class="form-label">أيام الشهر للمرتب</label><input class="form-control num" name="salary_days" value="{{ old('salary_days', setting('salary_days', '30')) }}" inputmode="numeric" required>
                    <div class="form-text">أجر اليوم = المرتب ÷ هذا العدد</div></div>
                <div class="col-6 col-md-3"><label class="form-label">معامل الإضافي</label><input class="form-control num" name="overtime_rate" value="{{ old('overtime_rate', setting('overtime_rate', '1.5')) }}" inputmode="decimal" required>
                    <div class="form-text">1.5 = ساعة ونصف من أجر الساعة</div></div>
                <div class="col-12 small text-muted">ساعات الدوام يمكن تغييرها لكل موظف من صفحة تعديله.</div>
                <div class="col-12 small"><a href="{{ route('printers.index') }}"><i class="bi bi-printer"></i> الطابعات</a> · @can('assets.manage')<a href="{{ route('asset-categories.index') }}"><i class="bi bi-sliders"></i> تصنيفات الأصول ونسب الإهلاك</a>@endcan</div>
            </div>
            <button class="btn btn-brand mt-3">حفظ</button>
        </form>
    </div>
</div>
<div class="col-12 col-xl-6">
    <div class="card p-3 mb-3">
        <div class="fw-bold mb-2">السنوات المالية وسياسة تقييم المخزون</div>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>السنة</th><th>الفترة</th><th>الحالة</th><th>سياسة التقييم</th></tr></thead>
            <tbody>
            @foreach ($years as $y)
                <tr>
                    <td class="fw-semibold">{{ $y->name }}</td>
                    <td class="small num">{{ $y->start_date->format('Y-m-d') }} → {{ $y->end_date->format('Y-m-d') }}</td>
                    <td>{!! $y->isOpen() ? '<span class="badge text-bg-success">مفتوحة</span>' : '<span class="badge text-bg-secondary">مقفلة</span>' !!}</td>
                    <td>
                        @if ($y->entries_count > 0)
                            {{ $y->valuationLabel() }} <i class="bi bi-lock text-muted" title="مقفلة لوجود حركات في السنة"></i>
                        @else
                            <form method="POST" action="{{ route('settings.years.update', $y) }}" class="d-flex gap-1">
                                @csrf @method('PUT')
                                <select class="form-select form-select-sm" name="valuation_method">
                                    @foreach (\App\Models\FiscalYear::METHODS as $k => $v)<option value="{{ $k }}" @selected($y->valuation_method === $k)>{{ $v }}</option>@endforeach
                                </select>
                                <button class="btn btn-sm btn-outline-secondary">حفظ</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="form-text">سياسة التقييم تُختار لكل سنة مالية، وتُقفل بعد أول حركة فيها (مبدأ الثبات المحاسبي). إقفال السنة وترحيل الأرباح من شاشة «إعادة التقييم والإقفال».</div>
    </div>
    <div class="card p-3">
        <div class="fw-bold mb-2">إضافة سنة مالية</div>
        <form method="POST" action="{{ route('settings.years.store') }}" class="row g-2">
            @csrf
            <div class="col-12 col-md-3"><input class="form-control" name="name" placeholder="الاسم مثل 2028" value="{{ old('name') }}" required></div>
            <div class="col-6 col-md-3"><input type="date" class="form-control" name="start_date" value="{{ old('start_date') }}" required></div>
            <div class="col-6 col-md-3"><input type="date" class="form-control" name="end_date" value="{{ old('end_date') }}" required></div>
            <div class="col-8 col-md-3"><select class="form-select" name="valuation_method">@foreach (\App\Models\FiscalYear::METHODS as $k => $v)<option value="{{ $k }}" @selected(setting('default_valuation_method') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-4 col-md-12"><button class="btn btn-brand w-100">إضافة</button></div>
        </form>
    </div>
</div>
</div>
@endsection
