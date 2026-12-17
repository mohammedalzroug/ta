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
<div class="fw-semibold small mb-1">حركة الصنف من {{ $ledger['from'] }} @if ($ledger['truncated'])<span class="text-muted fw-normal">(آخر 20 حركة)</span>@endif</div>
@include('inventory.items._ledger', ['ledger' => $ledger, 'compact' => true, 'multiWh' => $multiWh])
<a href="{{ route('items.show', $item) }}" class="btn btn-sm btn-outline-secondary w-100 mt-3" target="_blank"><i class="bi bi-card-list"></i> دفتر أستاذ الصنف الكامل</a>
