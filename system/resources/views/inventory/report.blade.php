@extends('layouts.app')
@section('title', 'تقرير المخزون')
@section('content')
<x-page-header title="تقرير المخزون">
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>
</x-page-header>
<form class="card p-2 mb-3 no-print">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-3"><label class="form-label">المستودع</label><select class="form-select form-select-sm" name="warehouse_id"><option value="">كل المستودعات</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label">القسم</label><select class="form-select form-select-sm" name="category_id"><option value="">كل الأقسام</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        @if ($showCost)
            <div class="col-6 col-md-2"><label class="form-label">طريقة التقييم</label><select class="form-select form-select-sm" name="method">@foreach (\App\Models\FiscalYear::METHODS as $k => $v)<option value="{{ $k }}" @selected($method === $k)>{{ $v }}{{ $k === $official ? ' ✓' : '' }}</option>@endforeach</select></div>
        @endif
        <div class="col-6 col-md-2"><label class="form-label">عرض</label><select class="form-select form-select-sm" name="filter"><option value="">الأصناف التي لها رصيد</option><option value="low" @selected(request('filter') === 'low')>تحت حد الطلب</option><option value="all" @selected(request('filter') === 'all')>كل الأصناف</option></select></div>
        <div class="col-8 col-md-2"><label class="form-label">بحث</label><input class="form-control form-control-sm" name="q" value="{{ request('q') }}"></div>
        <div class="col-4 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card stat-card p-3"><div class="text-muted small">إجمالي الكميات</div><div class="value num">{{ number_format($totalQty) }}</div></div></div>
    @if ($showCost)
        <div class="col-6 col-md-4"><div class="card stat-card p-3"><div class="text-muted small">قيمة المخزون حتى الآن</div><div class="value num">{{ money(\App\Support\Money::fromMinor($totalValue)) }}</div>
            <div class="small text-muted">{{ \App\Models\FiscalYear::METHODS[$method] }} @if ($method !== $official)<span class="badge text-bg-warning">للمقارنة فقط</span>@endif</div></div></div>
    @endif
</div>

@if ($reconcile)
    <div class="card p-3 mb-3">
        <div class="fw-bold mb-2"><i class="bi bi-check2-square"></i> مطابقة المخزون مع دفتر الأستاذ <span class="small text-muted fw-normal">(بالسياسة المعتمدة)</span></div>
        @foreach ($reconcile as $r)
            @php $d = $r['stock'] - $r['gl']; @endphp
            <div class="d-flex flex-wrap gap-3 small border-bottom py-1">
                <b>{{ $r['branch']->name }}</b>
                <span>قيمة الأصناف: <span class="num">{{ amount(\App\Support\Money::fromMinor($r['stock'])) }}</span></span>
                <span>حساب المخزون: <span class="num">{{ amount(\App\Support\Money::fromMinor($r['gl'])) }}</span></span>
                @if ($d === 0)<span class="text-success"><i class="bi bi-check-circle"></i> مطابق</span>@else<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> فرق <span class="num">{{ amount(\App\Support\Money::fromMinor($d)) }}</span></span>@endif
            </div>
        @endforeach
    </div>
@endif

<div class="card"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th class="d-none d-md-table-cell">الكود</th><th>الصنف</th><th class="num">الكمية</th>@if ($showCost)<th class="num">تكلفة الوحدة</th><th class="num">القيمة</th>@endif<th class="num d-none d-md-table-cell">سعر البيع</th></tr></thead>
    <tbody>
    @forelse ($byCategory as $cat => $rows)
        <tr class="row-group"><td colspan="6">{{ $cat }}</td></tr>
        @foreach ($rows as $r)
            <tr>
                <td class="num small d-none d-md-table-cell">{{ $r['item']->code }}</td>
                <td><a class="text-reset text-decoration-none" href="{{ route('items.show', $r['item']) }}" data-item-menu="{{ $r['item']->id }}">{{ $r['item']->name }}</a>
                    <span class="d-md-none small text-muted num">{{ $r['item']->code }}</span>
                    @if ($r['low'])<span class="badge text-bg-warning">تحت حد الطلب ({{ $r['item']->min_qty }})</span>@endif</td>
                <td class="num fw-semibold {{ $r['qty'] <= 0 ? 'text-danger' : '' }}">{{ $r['qty'] }}</td>
                @if ($showCost)<td class="num">{{ amount(\App\Support\Money::fromMinor($r['unit'])) }}</td><td class="num">{{ amount(\App\Support\Money::fromMinor($r['value'])) }}</td>@endif
                <td class="num d-none d-md-table-cell">{{ amount($r['item']->sale_price) }}</td>
            </tr>
        @endforeach
        <tr class="row-total"><td class="d-none d-md-table-cell"></td><td>مجموع {{ $cat }}</td><td class="num">{{ $rows->sum('qty') }}</td>@if ($showCost)<td></td><td class="num">{{ amount(\App\Support\Money::fromMinor($rows->sum('value'))) }}</td>@endif<td class="d-none d-md-table-cell"></td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد بيانات</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
@endsection
