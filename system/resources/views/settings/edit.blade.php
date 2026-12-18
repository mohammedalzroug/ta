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
                <div class="col-12 col-md-7"><label class="form-label">اسم المحل</label><input class="form-control" name="company_name" value="{{ old('company_name', setting('company_name')) }}" required></div>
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
