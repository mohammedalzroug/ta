@extends('layouts.app')
@section('title', 'تحديث الأسعار بسعر الصرف')
@section('content')
<x-page-header title="تحديث أسعار البيع عند تغير سعر الدولار" />
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> يتغير <b>سعر البيع</b> فقط بنسبة تغير الدولار. <b>التكلفة لا تتغير</b>: البضاعة الموجودة تبقى بتكلفة يوم شرائها (تكلفة تاريخية)، والفرق يظهر ربحاً عند البيع. اختر أقسام الهواتف الجديدة أو الأصناف المستوردة فقط، وتُستبعد الشواحن والكفرات والكماليات.</div>
<form method="GET" class="card p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-lg-5"><label class="form-label">الأقسام</label>
            <div class="d-flex flex-wrap gap-2">@foreach ($categories as $c)<label class="btn btn-sm btn-outline-secondary {{ in_array($c->id, $selected, true) ? 'active' : '' }}"><input type="checkbox" class="d-none" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, $selected, true)) onchange="this.parentNode.classList.toggle('active', this.checked)"> {{ $c->name }}</label>@endforeach</div></div>
        <div class="col-6 col-lg-2"><label class="form-label">سعر الدولار الجديد</label><input class="form-control num" name="rate" value="{{ $rate }}" inputmode="decimal" required></div>
        <div class="col-6 col-lg-2"><label class="form-label">التقريب لأقرب</label><input class="form-control num" name="step" value="{{ $step }}" inputmode="decimal"></div>
        <div class="col-6 col-lg-2"><label class="form-label" title="للأصناف التي لم يُسجل لها سعر دولار">السعر السابق (افتراضي)</label><input class="form-control num" name="fallback" value="{{ $fallback }}" inputmode="decimal" placeholder="للأصناف بدون سعر"></div>
        <div class="col-6 col-lg-1"><button class="btn btn-light w-100"><i class="bi bi-calculator"></i></button></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="imported" value="1" id="imp" @checked($imported)><label class="form-check-label" for="imp">الأصناف المشتراة بفواتير استيراد فقط</label></div></div>
    </div>
</form>
@if (request()->has('rate'))
<form method="POST" action="{{ route('prices.apply') }}" onsubmit="return confirm('تطبيق الأسعار الجديدة على الأصناف المختارة؟')">@csrf
    <input type="hidden" name="rate" value="{{ $rate }}"><input type="hidden" name="step" value="{{ $step }}"><input type="hidden" name="fallback" value="{{ $fallback }}"><input type="hidden" name="imported" value="{{ $imported ? 1 : 0 }}">
    @foreach ($selected as $c)<input type="hidden" name="categories[]" value="{{ $c }}">@endforeach
    <div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th style="width:36px"><input type="checkbox" class="form-check-input" id="all" checked></th><th>الصنف</th><th class="num">دولار السعر الحالي</th><th class="num">سعر البيع</th><th class="num">الجديد</th><th class="num">الجملة</th><th class="num">الجديد</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php $up = (float) $r['new_sale'] - (float) $r['sale']; @endphp
            <tr><td><input type="checkbox" class="form-check-input it" name="items[]" value="{{ $r['item']->id }}" @checked(abs($up) > 0.0001)></td>
                <td>{{ $r['item']->name }}<div class="small text-muted">{{ $r['item']->category->name }} · <span class="num">{{ $r['item']->code }}</span></div></td>
                <td class="num">{{ number_format($r['base_rate'], 4) }}@unless ($r['item']->price_rate)<span class="text-muted small"> *</span>@endunless</td>
                <td class="num">{{ amount($r['sale']) }}</td><td class="num fw-semibold {{ $up > 0 ? 'text-danger' : ($up < 0 ? 'text-success' : '') }}">{{ amount($r['new_sale']) }}</td>
                <td class="num">{{ $r['wholesale'] !== null ? amount($r['wholesale']) : '—' }}</td><td class="num">{{ $r['new_wholesale'] !== null ? amount($r['new_wholesale']) : '—' }}</td></tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">لا توجد أصناف. اختر الأقسام، وأدخل «السعر السابق» للأصناف التي لم يُسجل لها سعر دولار.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    @if ($rows->count())
        <button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تطبيق على المختار</button>
        <div class="small text-muted mt-2">* سعر دولار افتراضي (الصنف لم يُسجل له سعر دولار بعد). يُسجّل سعر الدولار للصنف تلقائياً عند تحديد سعر البيع في فاتورة الشراء أو الاستيراد، وعند هذا التحديث.</div>
    @endif
</form>
@endif
@push('scripts')
<script>document.getElementById('all')?.addEventListener('change', e => document.querySelectorAll('.it').forEach(x => x.checked = e.target.checked));</script>
@endpush
@endsection
