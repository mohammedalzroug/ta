@extends('layouts.app')
@section('title', $item->name)
@section('content')
@php $showCost = auth()->user()->can('inventory.costs'); $col = $method === 'fifo' ? 'fifo_value' : 'avg_value'; @endphp
<x-page-header :title="$item->name">
    @can('items.manage')<a href="{{ route('items.edit', $item) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> تعديل</a>@endcan
</x-page-header>
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-5">
        <div class="card p-3 h-100">
            <div class="d-flex gap-3">
                @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" width="96" height="96" class="rounded border object-fit-cover" alt="">@endif
                <div class="small">
                    <div><span class="text-muted">الكود:</span> <b class="num">{{ $item->code }}</b></div>
                    <div><span class="text-muted">القسم:</span> {{ $item->category->name }}</div>
                    @if ($item->barcode)<div><span class="text-muted">الباركود:</span> <span class="num">{{ $item->barcode }}</span></div>@endif
                    <div><span class="text-muted">سعر البيع:</span> <b class="num">{{ money($item->sale_price) }}</b></div>
                    @if ($item->wholesale_price)<div><span class="text-muted">سعر الجملة:</span> <span class="num">{{ money($item->wholesale_price) }}</span></div>@endif
                    @if ($showCost && $item->last_cost)<div><span class="text-muted">آخر تكلفة:</span> <span class="num">{{ money($item->last_cost) }}</span></div>@endif
                    <div class="mt-1">
                        @if ($item->is_spare_part)<span class="badge text-bg-light border">قطعة غيار</span>@endif
                        @if ($item->track_imei)<span class="badge text-bg-light border">IMEI</span>@endif
                        @unless ($item->is_active)<span class="badge text-bg-secondary">موقوف</span>@endunless
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white fw-bold">الرصيد في المستودعات</div>
            <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>المستودع</th><th class="num">الكمية</th>@if ($showCost)<th class="num">تكلفة الوحدة</th><th class="num">القيمة</th>@endif</tr></thead>
                <tbody>
                @forelse ($balances as $b)
                    <tr>
                        <td>{{ $b->warehouse->name }}</td>
                        <td class="num fw-semibold {{ $b->qty <= 0 ? 'text-danger' : '' }}">{{ $b->qty }}</td>
                        @if ($showCost)
                            <td class="num">{{ $b->qty > 0 ? amount(\App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($b->{$col}) / $b->qty))) : '—' }}</td>
                            <td class="num">{{ amount($b->{$col}) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted text-center">لا يوجد رصيد</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            @if ($showCost)<div class="card-footer bg-white small text-muted">التكلفة حسب سياسة السنة الحالية: {{ \App\Models\FiscalYear::METHODS[$method] }}</div>@endif
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <b>كرت الصنف — الحركات</b>
        <form class="d-flex gap-2"><select class="form-select form-select-sm" name="warehouse_id" onchange="this.form.submit()"><option value="">كل المستودعات</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></form>
    </div>
    <div class="table-responsive">
    <table class="table table-sm mb-0 align-middle">
        <thead><tr><th>التاريخ</th><th>الحركة</th><th class="d-none d-md-table-cell">المستودع</th><th class="num">وارد</th><th class="num">صادر</th><th class="num">الرصيد</th>@if ($showCost)<th class="num">التكلفة</th>@endif<th></th></tr></thead>
        <tbody>
        @forelse ($movements as $m)
            <tr>
                <td class="num small">{{ $m->movement_date->format('Y-m-d') }}</td>
                <td class="small">{{ $m->typeLabel() }}</td>
                <td class="d-none d-md-table-cell small">{{ $m->warehouse->name }}</td>
                <td class="num text-success">{{ $m->qty > 0 ? $m->qty : '' }}</td>
                <td class="num text-danger">{{ $m->qty < 0 ? -$m->qty : '' }}</td>
                <td class="num fw-semibold">{{ $m->qty_after }}</td>
                @if ($showCost)<td class="num small">{{ amount(ltrim($method === 'fifo' ? $m->cost_fifo : $m->cost_avg, '-')) }}</td>@endif
                <td>@if ($m->source_type === 'stock_document')<a href="{{ route('stock-docs.show', $m->source_id) }}" class="small"><i class="bi bi-file-text"></i></a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-3">لا توجد حركات</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
<div class="mt-2">{{ $movements->links() }}</div>
@endsection
