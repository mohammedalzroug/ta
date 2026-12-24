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
    <thead><tr><th>الكود</th><th>الأصل</th><th>التصنيف</th><th>تاريخ الاقتناء</th><th class="num">التكلفة</th><th class="num">مجمع الإهلاك</th><th class="num">القيمة الدفترية</th><th>مُهلك حتى</th></tr></thead>
    <tbody>
    @forelse ($assets as $a)
        <tr class="{{ $a->is_active ? '' : 'text-muted' }}"><td class="num">{{ $a->code }}</td><td class="fw-semibold">{{ $a->name }}<div class="small text-muted">{{ $a->branch?->name }}</div></td>
            <td class="small">{{ $a->category->name }} <span class="num">{{ (float) $a->category->rate }}%</span></td><td class="num">{{ $a->acquired_at->format('Y-m-d') }}</td>
            <td class="num">{{ amount($a->cost) }}</td><td class="num">{{ amount($a->accumulated) }}</td><td class="num fw-semibold">{{ amount($a->bookValue()) }}</td>
            <td class="num small">{{ $a->depreciated_to?->format('Y-m-d') ?? '—' }}</td></tr>
    @empty
        <tr><td colspan="8" class="text-center text-muted py-4">لا توجد أصول مسجلة.</td></tr>
    @endforelse
    @if ($assets->count())
        <tr class="row-total"><td colspan="4">المجموع</td>
            @foreach (['cost', 'accumulated'] as $k)<td class="num">{{ amount(\App\Support\Money::fromMinor($assets->sum(fn ($a) => \App\Support\Money::toMinor($a->{$k})))) }}</td>@endforeach
            <td class="num">{{ amount(\App\Support\Money::fromMinor($assets->sum(fn ($a) => \App\Support\Money::toMinor($a->bookValue())))) }}</td><td></td></tr>
    @endif
    </tbody>
</table></div></div>
@endsection
