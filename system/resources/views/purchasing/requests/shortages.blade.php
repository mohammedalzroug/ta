@extends('layouts.app')
@section('title', 'نواقص المحل')
@section('content')
<x-page-header title="نواقص المحل">
    <a href="{{ route('purchase-requests.index') }}" class="btn btn-light"><i class="bi bi-clipboard-check"></i> طلبات الشراء</a>
</x-page-header>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i>
    الأصناف التي ستنفد قريباً حسب <b>سرعة بيعها</b> في آخر <b class="num">{{ $days }}</b> يوماً. «الأيام المتبقية» = الرصيد ÷ متوسط البيع اليومي.
    «الكمية المقترحة» تكفي <b class="num">{{ $cover }}</b> يوماً من البيع (ولا تقل عن الحد الأدنى المحدد في بطاقة الصنف). اختر الأصناف وعدّل الكميات ثم أنشئ طلب الشراء.</div>
<form method="GET" class="card p-2 mb-2 no-print"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label small">المستودع</label><select class="form-select form-select-sm" name="warehouse_id"><option value="">كل المستودعات</option>
        @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="form-label small">القسم</label><select class="form-select form-select-sm" name="category_id"><option value="">كل الأقسام</option>
        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-4 col-md-2"><label class="form-label small">فترة البيع (يوم)</label><input class="form-control form-control-sm num" name="days" value="{{ $days }}" inputmode="numeric"></div>
    <div class="col-4 col-md-2"><label class="form-label small">تغطية لـ (يوم)</label><input class="form-control form-control-sm num" name="cover" value="{{ $cover }}" inputmode="numeric"></div>
    <div class="col-4 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i> عرض</button></div>
    <div class="col-12"><div class="form-check form-check-inline small"><input class="form-check-input" type="checkbox" name="all" value="1" id="all" @checked(request('all'))>
        <label class="form-check-label" for="all">عرض كل الأصناف (وليس النواقص فقط)</label></div></div>
</div></form>

<form method="GET" action="{{ route('purchase-requests.create') }}">
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><th class="no-print" style="width:34px"><input type="checkbox" class="form-check-input" id="pick-all"></th><th>الصنف</th><th class="num">الرصيد</th>
        <th class="num">بيع {{ $days }} يوم</th><th class="num">الأيام المتبقية</th><th>الحالة</th><th class="num" style="width:90px">الكمية المطلوبة</th>
        @if ($showCost)<th class="num d-none d-md-table-cell">آخر سعر شراء</th>@endif<th class="num d-none d-md-table-cell">سعر البيع</th><th class="d-none d-lg-table-cell">آخر مورد</th></tr></thead>
    <tbody>
    @forelse ($rows as $n => $r)
        @php $i = $r['item']; $color = $r['qty'] <= 0 ? 'danger' : ($r['reason'] === 'تحت الحد الأدنى' ? 'warning' : ($r['reason'] ? 'info' : 'light')); @endphp
        <tr>
            <td class="no-print"><input type="checkbox" class="form-check-input pick" name="lines[{{ $n }}][pick]" value="1" @checked($r['suggested'] > 0 && $r['reason'])>
                <input type="hidden" name="lines[{{ $n }}][item_id]" value="{{ $i->id }}"></td>
            <td><span data-item-quick="{{ $i->id }}" role="button">{{ $i->name }}</span><div class="small text-muted">{{ $i->category?->name }} · <span class="num">{{ $i->code }}</span>@if ($i->min_qty) · الحد الأدنى <span class="num">{{ $i->min_qty }}</span>@endif</div></td>
            <td class="num fw-semibold {{ $r['qty'] <= 0 ? 'text-danger' : '' }}">{{ $r['qty'] }}</td>
            <td class="num">{{ $r['sold'] }}<div class="small text-muted">{{ number_format($r['daily'], 1) }}/يوم</div></td>
            <td class="num">{{ $r['days_left'] === null ? '—' : number_format($r['days_left'], 0) }}</td>
            <td>@if ($r['reason'])<span class="badge text-bg-{{ $color }}">{{ $r['reason'] }}</span>@else<span class="text-muted small">كافٍ</span>@endif</td>
            <td><input class="form-control form-control-sm num" name="lines[{{ $n }}][qty]" value="{{ $r['suggested'] ?: 1 }}" inputmode="numeric"></td>
            @if ($showCost)<td class="num d-none d-md-table-cell">{{ $i->last_cost !== null ? amount($i->last_cost) : '—' }}</td>@endif
            <td class="num d-none d-md-table-cell">{{ amount($i->sale_price) }}</td>
            <td class="d-none d-lg-table-cell small">{{ $r['last_supplier'] ?? '—' }}@if ($r['last_date'])<div class="text-muted num">{{ \Illuminate\Support\Carbon::parse($r['last_date'])->format('Y-m-d') }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="10" class="text-center text-muted py-4"><i class="bi bi-check2-circle text-success"></i> لا توجد نواقص حسب حركة البيع في هذه الفترة.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@if ($rows->count())
<div class="d-flex gap-2 mt-3 no-print">
    <button class="btn btn-brand"><i class="bi bi-clipboard-plus"></i> إنشاء طلب شراء من المختار</button>
    <a href="{{ route('purchase-requests.create') }}" class="btn btn-light"><i class="bi bi-plus-lg"></i> طلب شراء فارغ</a>
</div>
@endif
</form>
@push('scripts')
<script>document.getElementById('pick-all')?.addEventListener('change', e => document.querySelectorAll('.pick').forEach(x => x.checked = e.target.checked));</script>
@endpush
@endsection
