@extends('layouts.app')
@section('title', 'مستندات المخزون')
@section('content')
<x-page-header title="مستندات المخزون">
    @can('stock.transfer')<a href="{{ route('stock-docs.create', 'transfer') }}" class="btn btn-brand"><i class="bi bi-arrow-left-right"></i> نقل</a>@endcan
    @can('stock.adjust')<a href="{{ route('stock-docs.create', 'adjustment') }}" class="btn btn-outline-secondary"><i class="bi bi-clipboard-check"></i> جرد</a>
        <a href="{{ route('stock-docs.create', 'damage') }}" class="btn btn-outline-danger"><i class="bi bi-trash3"></i> إتلاف</a>@endcan
</x-page-header>
<form class="card p-2 mb-2">
    <div class="row g-2">
        <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="type"><option value="">كل الأنواع</option>@foreach (\App\Models\StockDocument::TYPES as $k => [$l])<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-4 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="رقم المستند أو ملاحظة"></div>
        <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>النوع</th><th>المستودع</th>@can('inventory.costs')<th class="num">القيمة</th>@endcan</tr></thead>
    <tbody>
    @forelse ($docs as $d)
        <tr onclick="location='{{ route('stock-docs.show', $d) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('stock-docs.show', $d) }}">{{ $d->number }}</a></td>
            <td class="num">{{ $d->doc_date->format('Y-m-d') }}</td>
            <td class="small">{{ $d->typeLabel() }}</td>
            <td class="small">{{ $d->warehouse->name }} @if ($d->toWarehouse)<i class="bi bi-arrow-left"></i> {{ $d->toWarehouse->name }}@endif</td>
            @can('inventory.costs')<td class="num">{{ amount($d->type === 'adjustment' ? $d->total_cost : $d->total_cost) }}</td>@endcan
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا توجد مستندات</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $docs->links() }}</div>
@endsection
