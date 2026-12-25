@extends('layouts.app')
@section('title', 'الأصول الثابتة')
@section('content')
<x-page-header title="سجل الأصول الثابتة">
    <a href="{{ route('assets.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> أصل جديد</a>
    @can('journal.create')<a href="{{ route('opening-import.template', ['scope' => 'assets']) }}" class="btn btn-outline-success" title="لإدخال أصول المنظومة السابقة دفعة واحدة مع مجمع إهلاكها، ثم رفعه من «قيد افتتاحي من إكسل»"><i class="bi bi-file-earmark-excel"></i> قالب إكسل للأصول</a>
    <a href="{{ route('opening-import.create') }}" class="btn btn-outline-secondary"><i class="bi bi-upload"></i> رفع الأصول (قيد افتتاحي)</a>@endcan
    @can('assets.depreciate')<a href="{{ route('depreciation.index') }}" class="btn btn-outline-secondary"><i class="bi bi-graph-down"></i> الإهلاك</a>@endcan
</x-page-header>
<form class="d-flex gap-2 mb-3" method="GET" style="max-width:420px">
    <select class="form-select" name="category_id" onchange="this.form.submit()"><option value="">كل التصنيفات</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }} ({{ (float) $c->rate }}%)</option>@endforeach</select>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>الكود</th><th>الأصل</th><th>التصنيف</th><th>تاريخ الاقتناء</th><th class="num">التكلفة</th><th class="num">مجمع الإهلاك</th><th class="num">القيمة الدفترية</th><th>مُهلك حتى</th><th></th></tr></thead>
    <tbody>
    @forelse ($assets as $a)
        <tr class="{{ $a->is_active ? '' : 'text-muted' }}"><td class="num">{{ $a->code }}</td><td class="fw-semibold">{{ $a->name }}<div class="small text-muted">{{ $a->branch?->name }}</div></td>
            <td class="small">{{ $a->category->name }} <span class="num">{{ (float) $a->category->rate }}%</span></td><td class="num">{{ $a->acquired_at->format('Y-m-d') }}</td>
            <td class="num">{{ amount($a->cost) }}</td><td class="num">{{ amount($a->accumulated) }}</td><td class="num fw-semibold">{{ amount($a->bookValue()) }}</td>
            <td class="num small">{{ $a->depreciated_to?->format('Y-m-d') ?? '—' }}</td>
            <td>@if ($a->funding === 'opening' && ! in_array($a->id, $depreciatedIds, true))
                <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#accModal"
                    data-url="{{ route('assets.opening-accum', $a) }}" data-name="{{ $a->code }} {{ $a->name }}" data-acc="{{ (float) $a->accumulated }}" data-max="{{ (float) $a->cost - (float) $a->salvage }}"
                    data-date="{{ $a->journalEntry?->entry_date?->format('Y-m-d') }}"
                    @php
                        $to = $a->journalEntry?->entry_date ?? now();
                        $base = (float) $a->cost - (float) $a->salvage;
                        $sug = $to->gte($a->acquired_at) ? min($base, round($base * (float) $a->category->rate / 100 * ($a->acquired_at->diffInDays($to) + 1) / 365, 3)) : 0;
                    @endphp
                    data-suggest="{{ $sug }}"><i class="bi bi-graph-down"></i> مجمع سابق</button>@endif</td></tr>
    @empty
        <tr><td colspan="9" class="text-center text-muted py-4">لا توجد أصول مسجلة.</td></tr>
    @endforelse
    @if ($assets->count())
        <tr class="row-total"><td colspan="4">المجموع</td>
            @foreach (['cost', 'accumulated'] as $k)<td class="num">{{ amount(\App\Support\Money::fromMinor($assets->sum(fn ($a) => \App\Support\Money::toMinor($a->{$k})))) }}</td>@endforeach
            <td class="num">{{ amount(\App\Support\Money::fromMinor($assets->sum(fn ($a) => \App\Support\Money::toMinor($a->bookValue())))) }}</td><td></td><td></td></tr>
    @endif
    </tbody>
</table></div></div>
<div class="modal fade" id="accModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form method="POST" class="modal-content" id="accForm">@csrf
    <div class="modal-header"><h6 class="modal-title">مجمع الإهلاك السابق — <span id="accName"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <label class="form-label">مجمع الإهلاك الكامل حتى تاريخ القيد <span class="num" id="accDate"></span></label>
        <input class="form-control form-control-lg num" name="accumulated" id="accInput" inputmode="decimal" required>
        <div class="form-text">من المنظومة السابقة. القيد: مدين {{ \App\Support\OpeningCounter::account()->name }} / دائن مجمع إهلاك التصنيف بالفرق، بتاريخ قيد الأصل. الإهلاك الشهري بعده يبدأ من اليوم التالي لتاريخ القيد.</div>
        <div class="alert alert-info small py-2 mt-2 mb-1" id="accSug"></div>
        <div class="small text-muted mt-1">المسجّل حالياً: <span class="num" id="accNow"></span> — الحد الأقصى: <span class="num" id="accMax"></span></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button><button class="btn btn-brand">ترحيل</button></div>
</form></div></div>
@push('scripts')
<script>
document.getElementById('accModal').addEventListener('show.bs.modal', e => {
    const b = e.relatedTarget, f = document.getElementById('accForm');
    f.action = b.dataset.url; f.dataset.confirm = 'ترحيل مجمع الإهلاك السابق للأصل ' + b.dataset.name + '؟';
    document.getElementById('accName').textContent = b.dataset.name;
    document.getElementById('accDate').textContent = b.dataset.date || '';
    document.getElementById('accNow').textContent = b.dataset.acc; document.getElementById('accMax').textContent = b.dataset.max;
    document.getElementById('accInput').value = '';
    const sug = parseFloat(b.dataset.suggest || 0);
    document.getElementById('accSug').innerHTML = sug > 0 ? `المحسوب بنسبة التصنيف من تاريخ الشراء حتى تاريخ القيد: <b class="num">${sug.toFixed(3)}</b> <button type="button" class="btn btn-sm btn-link p-0" id="accUse">استخدمه</button><div>إن كان إهلاكه في المنظومة السابقة مختلفاً فاكتب رقمها.</div>` : 'اكتب مجمع الإهلاك من المنظومة السابقة.';
    document.getElementById('accUse')?.addEventListener('click', () => document.getElementById('accInput').value = sug.toFixed(3));
});
</script>
@endpush
@endsection
