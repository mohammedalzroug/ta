@extends('layouts.app')
@section('title', $doc->number)
@section('content')
@php $showCost = auth()->user()->can('inventory.costs'); $adj = $doc->type === 'adjustment'; @endphp
<x-page-header :title="$doc->typeLabel().' — '.$doc->number">
    @php $copyTargets = collect(['transfer' => 'stock.transfer', 'adjustment' => 'stock.adjust', 'damage' => 'stock.adjust', 'opening' => 'stock.opening'])->filter(fn ($p) => auth()->user()->can($p)); @endphp
    @if ($copyTargets->isNotEmpty() || auth()->user()->canAny(['purchases.local', 'purchases.import']))
        <div class="dropdown">
            <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-copy"></i> نسخ إلى</button>
            <ul class="dropdown-menu">
                @foreach ($copyTargets as $t => $p)
                    <li><a class="dropdown-item" href="{{ route('stock-docs.create', ['type' => $t, 'copy' => 'stock:'.$doc->id]) }}">{{ \App\Models\StockDocument::TYPES[$t][0] }}</a></li>
                @endforeach
                @can('purchases.local')<li><a class="dropdown-item" href="{{ route('purchases.create', ['kind' => 'local', 'copy' => 'stock:'.$doc->id]) }}">فاتورة مشتريات محلية</a></li>@endcan
                @can('purchases.import')<li><a class="dropdown-item" href="{{ route('purchases.create', ['kind' => 'import', 'copy' => 'stock:'.$doc->id]) }}">فاتورة استيراد</a></li>@endcan
            </ul>
        </div>
    @endif
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>
</x-page-header>
<div class="card p-3 mb-3">
    <div class="row g-2 small">
        <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $doc->doc_date->format('Y-m-d') }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">{{ $doc->type === 'transfer' ? 'من' : 'المستودع' }}:</span> <b>{{ $doc->warehouse->name }}</b> <span class="text-muted">({{ $doc->warehouse->branch->name }})</span></div>
        @if ($doc->toWarehouse)<div class="col-6 col-md-3"><span class="text-muted">إلى:</span> <b>{{ $doc->toWarehouse->name }}</b> <span class="text-muted">({{ $doc->toWarehouse->branch->name }})</span></div>@endif
        <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $doc->creator?->name }}</div>
        @if ($doc->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $doc->notes }}</div>@endif
        <div class="col-12">
            @if ($doc->journalEntry)
                <span class="text-muted">القيد المحاسبي:</span>
                @can('journal.view')<a href="{{ route('journal.show', $doc->journalEntry) }}">{{ $doc->journalEntry->number }}</a>@else{{ $doc->journalEntry->number }}@endcan
            @elseif ($doc->type === 'transfer')
                <span class="text-muted">نقل داخل نفس الفرع — لا يولّد قيداً محاسبياً.</span>
            @else
                <span class="text-muted">لا توجد فروقات ذات قيمة — لا قيد محاسبي.</span>
            @endif
        </div>
    </div>
</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr>
        <th>الصنف</th>
        @if ($adj)<th class="num">في النظام</th><th class="num">الفعلي</th><th class="num">الفرق</th>@else<th class="num">الكمية</th>@endif
        @if ($showCost)<th class="num">تكلفة الوحدة</th><th class="num">القيمة</th>@endif
    </tr></thead>
    <tbody>
    @foreach ($doc->lines as $l)
        <tr>
            <td><a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a> <span class="small text-muted">{{ $l->item->code }}</span>
                @if ($l->imei)<div class="small text-muted num">IMEI: {{ $l->imei }}</div>@endif
                @if ($l->notes)<div class="small text-muted">{{ $l->notes }}</div>@endif</td>
            @if ($adj)
                <td class="num">{{ $l->system_qty }}</td><td class="num">{{ $l->counted_qty }}</td>
                <td class="num fw-semibold {{ $l->qty > 0 ? 'text-success' : ($l->qty < 0 ? 'text-danger' : 'text-muted') }}">{{ $l->qty > 0 ? '+'.$l->qty : $l->qty }}</td>
            @else
                <td class="num">{{ abs($l->qty) }}</td>
            @endif
            @if ($showCost)<td class="num">{{ amount($l->unit_cost, 3, true) }}</td><td class="num">{{ amount($l->total_cost, 3, true) }}</td>@endif
        </tr>
    @endforeach
    @if ($showCost)
        @if ($adj)
            <tr class="row-total"><td colspan="4">الفائض (إيرادات أخرى)</td><td></td><td class="num text-success">{{ amount($doc->surplus_cost) }}</td></tr>
            <tr class="row-total"><td colspan="4">العجز (مصروف)</td><td></td><td class="num text-danger">{{ amount($doc->shortage_cost) }}</td></tr>
        @else
            <tr class="row-total"><td colspan="3">{{ $doc->type === 'damage' ? 'قيمة التالف (مصروف)' : 'الإجمالي' }}</td><td class="num">{{ amount($doc->total_cost) }}</td></tr>
        @endif
    @endif
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2 no-print">المستند مرحّل ولا يُعدّل. للتصحيح: نقل عكسي، أو تسوية جرد جديدة.</p>
@endsection
