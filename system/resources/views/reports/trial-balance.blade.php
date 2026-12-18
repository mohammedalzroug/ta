@extends('layouts.app')
@section('title', 'ميزان المراجعة')
@section('content')
<x-page-header title="ميزان المراجعة">
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>
</x-page-header>
<form class="card p-2 mb-3 no-print">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label">حساب رئيسي وحساباته الفرعية</label>
            <select class="form-select form-select-sm" name="parent_id" data-searchable="كل الحسابات — أو اكتب: العملاء، الموردون، المصروفات...">
                <option value="">كل الحسابات</option>
                @foreach ($groups as $g)<option value="{{ $g->id }}" @selected($rootId === $g->id)>{{ str_repeat('· ', $g->level - 1) }}{{ $g->code }} — {{ $g->name }}</option>@endforeach
            </select></div>
        @include('reports._filters')
        <div class="col-6 col-md-2"><label class="form-label">المستوى</label>
            <select class="form-select form-select-sm" name="level">
                <option value="99">كل الحسابات</option>
                @foreach ([1 => 'الرئيسية فقط', 2 => 'حتى المستوى 2', 3 => 'حتى المستوى 3'] as $k => $v)<option value="{{ $k }}" @selected($level == $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="show_zero" value="1" id="z" @checked(! $hideZero)><label class="form-check-label small" for="z">إظهار الحسابات الصفرية</label></div></div>
        <div class="col-12 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i> عرض</button></div>
    </div>
</form>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
    <div class="small text-muted">من <span class="num">{{ $from }}</span> إلى <span class="num">{{ $to }}</span> @if ($branchId) — {{ $branches->firstWhere('id', $branchId)?->name }} @else — كل الفروع @endif</div>
    @if ($result['root'])
        <span class="badge text-bg-primary fs-6"><i class="bi bi-diagram-3"></i> {{ $result['root']->name }} وحساباته الفرعية <a href="{{ request()->fullUrlWithQuery(['parent_id' => null]) }}" class="text-white ms-1" title="كل الحسابات"><i class="bi bi-x-circle"></i></a></span>
    @elseif ($result['balanced'])
        <span class="badge text-bg-success fs-6"><i class="bi bi-check2-circle"></i> الميزان متوازن</span>
    @else
        <span class="badge text-bg-danger fs-6"><i class="bi bi-x-circle"></i> الميزان غير متوازن</span>
    @endif
</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-bordered mb-0 align-middle">
    <thead>
        <tr><th rowspan="2">الرقم</th><th rowspan="2">الحساب</th><th colspan="2" class="text-center">الرصيد الافتتاحي</th><th colspan="2" class="text-center">حركة الفترة</th><th colspan="2" class="text-center">الرصيد الختامي</th></tr>
        <tr><th class="num">مدين</th><th class="num">دائن</th><th class="num">مدين</th><th class="num">دائن</th><th class="num">مدين</th><th class="num">دائن</th></tr>
    </thead>
    <tbody>
    @foreach ($result['rows'] as $r)
        <tr class="{{ $r['is_summary'] ? 'row-group' : '' }}">
            <td class="num">{{ $r['account']->code }}</td>
            <td class="indent-{{ min($r['account']->level, 5) }}">
                @if ($r['is_summary'] && $r['account']->id !== $rootId)<a class="no-print text-muted small float-start" href="{{ request()->fullUrlWithQuery(['parent_id' => $r['account']->id]) }}" title="عرض حساباته الفرعية فقط"><i class="bi bi-diagram-3"></i></a>@endif
                @can('reports.ledger')<a class="text-reset text-decoration-none" href="{{ route('reports.ledger', ['account_id' => $r['account']->id, 'from' => $from, 'to' => $to, 'branch_id' => $branchId]) }}">{{ $r['account']->name }}</a>@else{{ $r['account']->name }}@endcan
            </td>
            @foreach (['open_d', 'open_c', 'pd', 'pc', 'close_d', 'close_c'] as $k)<td class="num">{{ amount($r[$k], 3, true) }}</td>@endforeach
        </tr>
    @endforeach
    <tr class="row-total">
        <td colspan="2">{{ $result['root'] ? 'إجمالي '.$result['root']->name : 'الإجمالي' }}</td>
        @foreach (['open_d', 'open_c', 'pd', 'pc', 'close_d', 'close_c'] as $k)<td class="num">{{ amount($result['totals'][$k]) }}</td>@endforeach
    </tr>
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2">الإجمالي محسوب من الحسابات الفرعية فقط (بدون تكرار مجاميع الحسابات التجميعية).</p>
@endsection
