@php $showCost = auth()->user()->can('inventory.costs'); $col = $method === 'fifo' ? 'fifo_value' : 'avg_value'; @endphp
<div class="d-flex gap-3 mb-3">
    @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" width="64" height="64" class="rounded border object-fit-cover" alt="">@endif
    <div class="small">
        <div class="fw-bold fs-6">{{ $item->name }}</div>
        <div class="text-muted">{{ $item->code }} · {{ $item->category->name }} @if ($item->barcode)· <span class="num">{{ $item->barcode }}</span>@endif</div>
        <div>سعر البيع: <b class="num">{{ money($item->sale_price) }}</b>
            @if ($item->wholesale_price) — الجملة: <span class="num">{{ money($item->wholesale_price) }}</span>@endif
            @if ($showCost && $item->last_cost) — آخر تكلفة: <span class="num">{{ money($item->last_cost) }}</span>@endif</div>
    </div>
</div>
<div class="fw-semibold small mb-1">الرصيد</div>
<table class="table table-sm mb-3">
    <tbody>
    @forelse ($balances as $b)
        <tr><td>{{ $b->warehouse->name }}</td><td class="num fw-bold {{ $b->qty <= 0 ? 'text-danger' : '' }}">{{ $b->qty }}</td>
            @if ($showCost)<td class="num small text-muted">{{ $b->qty > 0 ? '@ '.amount(\App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($b->{$col}) / $b->qty))) : '' }}</td>@endif</tr>
    @empty
        <tr><td class="text-muted">لا يوجد رصيد</td></tr>
    @endforelse
    </tbody>
</table>
<form class="row g-2 align-items-end mb-2" data-quick-form="{{ $item->id }}">
    <div class="col-12 col-sm-5"><label class="small text-muted">الفرع / المستودع</label>@include('inventory._scope-select')</div>
    <div class="col-6 col-sm-3"><label class="small text-muted">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $f['from'] }}"></div>
    <div class="col-6 col-sm-3"><label class="small text-muted">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $f['to'] }}"></div>
    <div class="col-12 col-sm-1"><button class="btn btn-sm btn-brand w-100" title="عرض"><i class="bi bi-search"></i></button></div>
</form>
@if ($ledger['truncated'])<div class="small text-muted mb-1">آخر 50 حركة — اختر الفترة واضغط عرض لكشف الحركة كاملة.</div>@endif
@include('inventory.items._ledger', ['ledger' => $ledger, 'compact' => true, 'multiWh' => $multiWh])
<div class="d-flex gap-2 mt-3">
    @can('reports.stock')<a href="{{ route('reports.item-ledger', ['item_id' => $item->id, 'scope' => $f['scope'], 'from' => $f['from'], 'to' => $f['to']]) }}" class="btn btn-sm btn-outline-secondary flex-fill" target="_blank"><i class="bi bi-printer"></i> دفتر أستاذ الصنف للطباعة</a>@endcan
    <a href="{{ route('items.show', $item) }}" class="btn btn-sm btn-outline-secondary flex-fill" target="_blank"><i class="bi bi-card-list"></i> كرت الصنف</a>
</div>
