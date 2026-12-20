@extends('layouts.app')
@section('title', 'تحديث الأسعار بسعر الصرف')
@section('content')
<x-page-header title="تحديث أسعار البيع عند تغير سعر الدولار" />
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> يتغير <b>سعر البيع</b> بنسبة تغير الدولار. اختر أقسام الهواتف (أو الأصناف المسعّرة بالدولار)، وتُستبعد الشواحن والكفرات والكماليات.
    <div class="mt-1"><b>إعادة تقييم التكلفة (اختياري):</b> تُرفع تكلفة الكمية الموجودة بنفس النسبة لتساوي تكلفة شرائها اليوم، فلا يتآكل رأس المال.
    الفرق <b>ليس ربحاً</b>: يُحفظ في «احتياطي المحافظة على رأس المال» ضمن حقوق الملكية — <span class="text-success">يزيد</span> عند ارتفاع الدولار و<span class="text-danger">ينقص</span> عند نزوله
    (وما ينزل عن التكلفة الأصلية بعد نفاد الاحتياطي يُقيَّد خسارة). ربح البيع بعدها يُحسب على التكلفة الجديدة، والاحتياطي لا يُقفل مع الأرباح في نهاية السنة.</div></div>
<form method="GET" class="card p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-lg-5"><label class="form-label">الأقسام</label>
            <div class="d-flex flex-wrap gap-2">@foreach ($categories as $c)<label class="btn btn-sm btn-outline-secondary {{ in_array($c->id, $selected, true) ? 'active' : '' }}"><input type="checkbox" class="d-none" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, $selected, true)) onchange="this.parentNode.classList.toggle('active', this.checked)"> {{ $c->name }}</label>@endforeach</div></div>
        <div class="col-6 col-lg-2"><label class="form-label">سعر الدولار الجديد</label><input class="form-control num" name="rate" value="{{ $rate }}" inputmode="decimal" required></div>
        <div class="col-6 col-lg-2"><label class="form-label">التقريب لأقرب</label><input class="form-control num" name="step" value="{{ $step }}" inputmode="decimal"></div>
        <div class="col-6 col-lg-2"><label class="form-label" title="للأصناف التي لم يُسجل لها سعر دولار">السعر السابق (افتراضي)</label><input class="form-control num" name="fallback" value="{{ $fallback }}" inputmode="decimal" placeholder="للأصناف بدون سعر"></div>
        <div class="col-6 col-lg-1"><button class="btn btn-light w-100"><i class="bi bi-calculator"></i></button></div>
        <div class="col-12"><label class="form-label mb-1">طريقة حساب سعر البيع الجديد</label>
            <div class="d-flex flex-wrap gap-3">@foreach (\App\Services\Inventory\PriceUpdateService::MODES as $k => $label)
                <div class="form-check"><input class="form-check-input" type="radio" name="mode" value="{{ $k }}" id="mode-{{ $k }}" @checked($mode === $k)><label class="form-check-label" for="mode-{{ $k }}">{{ $label }}</label></div>@endforeach</div>
            <div class="small text-muted">مثال: تكلفة 1000 وبيع 1100 والدولار يرتفع 10% ← ثبات النسبة: بيع 1210 (ربح 110) · ثبات المبلغ: بيع 1200 (ربح 100 كما هو).</div></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="imported" value="1" id="imp" @checked($imported)><label class="form-check-label" for="imp">الأصناف المشتراة بفواتير استيراد فقط</label></div></div>
    </div>
</form>
@if (request()->has('rate'))
<form method="POST" action="{{ route('prices.apply') }}" onsubmit="return confirm('تطبيق الأسعار الجديدة على الأصناف المختارة؟')">@csrf
    <input type="hidden" name="rate" value="{{ $rate }}"><input type="hidden" name="step" value="{{ $step }}"><input type="hidden" name="fallback" value="{{ $fallback }}"><input type="hidden" name="imported" value="{{ $imported ? 1 : 0 }}"><input type="hidden" name="mode" value="{{ $mode }}">
    @foreach ($selected as $c)<input type="hidden" name="categories[]" value="{{ $c }}">@endforeach
    <div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th style="width:36px"><input type="checkbox" class="form-check-input" id="all" checked></th><th>الصنف</th><th class="num">دولار السعر الحالي</th><th class="num">تكلفة القطعة</th><th class="num">الجديدة</th><th class="num">سعر البيع</th><th class="num">الجديد</th><th class="num">الربح</th><th class="num">بعد</th><th class="num">الجملة</th><th class="num">الجديد</th><th class="num">الكمية</th><th class="num">تكلفة المخزون</th><th class="num">بعد إعادة التقييم</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php $up = (float) $r['new_sale'] - (float) $r['sale']; @endphp
            <tr><td><input type="checkbox" class="form-check-input it" name="items[]" value="{{ $r['item']->id }}" @checked(abs($up) > 0.0001)></td>
                <td><span data-item-quick="{{ $r['item']->id }}" role="button">{{ $r['item']->name }}</span><div class="small text-muted">{{ $r['item']->category->name }} · <span class="num">{{ $r['item']->code }}</span></div></td>
                <td class="num">{{ number_format($r['base_rate'], 4) }}@unless ($r['item']->price_rate)<span class="text-muted small"> *</span>@endunless</td>
                <td class="num text-muted">{{ $r['unit_cost'] > 0 ? amount($r['unit_cost']) : '—' }}</td><td class="num">{{ $r['unit_cost'] > 0 ? amount($r['new_unit_cost']) : '—' }}</td>
                <td class="num">{{ amount($r['sale']) }}</td><td class="num fw-semibold {{ $up > 0 ? 'text-danger' : ($up < 0 ? 'text-success' : '') }}">{{ amount($r['new_sale']) }}@if ($mode === 'amount' && ! $r['by_amount'])<div class="small text-warning" title="لا توجد تكلفة معروفة للصنف">بالنسبة</div>@endif</td>
                <td class="num text-muted">{{ $r['unit_cost'] > 0 ? amount((float) $r['sale'] - $r['unit_cost']) : '—' }}</td><td class="num">{{ $r['unit_cost'] > 0 ? amount((float) $r['new_sale'] - $r['new_unit_cost']) : '—' }}</td>
                <td class="num">{{ $r['wholesale'] !== null ? amount($r['wholesale']) : '—' }}</td><td class="num">{{ $r['new_wholesale'] !== null ? amount($r['new_wholesale']) : '—' }}</td>
                <td class="num">{{ $r['stock_qty'] ?: '—' }}</td><td class="num">@if ($r['stock_qty']){{ amount($r['stock_value']) }}<div class="small text-muted" title="سعر الدولار الذي تمثله التكلفة الحالية">بدولار {{ number_format($r['cost_rate'], 2) }}</div>@else — @endif</td>
                <td class="num">{{ $r['stock_qty'] ? amount($r['new_stock_value']) : '—' }}</td></tr>
        @empty
            <tr><td colspan="14" class="text-center text-muted py-4">لا توجد أصناف. اختر الأقسام، وأدخل «السعر السابق» للأصناف التي لم يُسجل لها سعر دولار.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    @if ($rows->count())
        @php $diff = $rows->filter(fn ($r) => abs((float) $r['new_sale'] - (float) $r['sale']) > 0.0001)->sum(fn ($r) => (float) $r['new_stock_value'] - (float) $r['stock_value']); @endphp
        @if (auth()->user()->isAdmin() || auth()->user()->can('journal.create'))
        <div class="card p-3 mb-3"><div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="revalue" value="1" id="revalue" @checked($mode === 'amount')>
            <label class="form-check-label" for="revalue"><b>إعادة تقييم تكلفة المخزون الموجود بسعر الدولار الجديد</b>
                <span class="d-block small text-muted">فرق التكلفة التقريبي للأصناف المختارة:
                    <b class="num {{ $diff >= 0 ? 'text-success' : 'text-danger' }}">{{ amount(abs($diff)) }}</b> د.ل {{ $diff >= 0 ? 'زيادة' : 'تخفيض' }} — يُرحَّل قيد بتاريخ اليوم: المخزون مقابل احتياطي المحافظة على رأس المال.</span></label>
        </div></div>
        @endif
        <button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تطبيق على المختار</button>
        <div class="small text-muted mt-2">* سعر دولار افتراضي (الصنف لم يُسجل له سعر دولار بعد). يُسجّل سعر الدولار للصنف تلقائياً عند تحديد سعر البيع في فاتورة الشراء أو الاستيراد، وعند هذا التحديث.</div>
    @endif
</form>
@endif
@push('scripts')
<script>document.getElementById('all')?.addEventListener('change', e => document.querySelectorAll('.it').forEach(x => x.checked = e.target.checked));</script>
@endpush
@endsection
