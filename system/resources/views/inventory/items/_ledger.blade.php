{{-- حركة الصنف (دفتر أستاذ الصنف) — جدول واحد يُستخدم في صفحة حركة الصنف وكرت الصنف والنافذة السريعة --}}
@php
    $showCost = auth()->user()->can('inventory.costs') && empty($compact);
    $multiWh = $multiWh ?? true;
    $cols = 6 + ($ledger['has_prices'] ? 1 : 0) + ($showCost ? 3 : 0);
@endphp
<div class="table-responsive">
<table class="table table-sm align-middle mb-0 {{ empty($compact) ? '' : 'small' }}">
    <thead>
        <tr>
            <th class="d-none d-md-table-cell">التاريخ</th><th>المستند</th><th>البيان / الطرف</th>
            <th class="num">وارد</th><th class="num">صادر</th><th class="num">الرصيد</th>
            @if ($ledger['has_prices'])<th class="num">السعر</th>@endif
            @if ($showCost)<th class="num d-none d-md-table-cell">تكلفة الوحدة</th><th class="num d-none d-md-table-cell">القيمة</th><th class="num">رصيد القيمة</th>@endif
        </tr>
    </thead>
    <tbody>
        <tr class="row-group">
            <td class="num d-none d-md-table-cell">{{ \Illuminate\Support\Carbon::parse($ledger['from'])->format(empty($compact) ? 'Y-m-d' : 'm-d') }}</td>
            <td colspan="2"><span class="d-md-none num small text-muted">{{ $ledger['from'] }}</span> {{ $ledger['truncated'] ? 'رصيد ما قبل الحركات المعروضة' : 'رصيد أول المدة' }}</td>
            <td></td><td></td>
            <td class="num">{{ $ledger['opening_qty'] }}</td>
            @if ($ledger['has_prices'])<td></td>@endif
            @if ($showCost)<td class="d-none d-md-table-cell"></td><td class="d-none d-md-table-cell"></td><td class="num">{{ amount($ledger['opening_value']) }}</td>@endif
        </tr>
        @forelse ($ledger['rows'] as $r)
            @php $m = $r['m']; @endphp
            <tr>
                <td class="num text-nowrap d-none d-md-table-cell">{{ $m->movement_date->format(empty($compact) ? 'Y-m-d' : 'm-d') }}</td>
                <td class="text-nowrap">
                    <div class="d-md-none num small text-muted">{{ $m->movement_date->format('Y-m-d') }}</div><div class="small">{{ $m->typeLabel() }}</div>
                    @if ($m->sourceUrl())<a href="{{ $m->sourceUrl() }}" class="num small" @if (! empty($compact)) target="_blank" @endif>{{ $m->document_number ?? '#'.$m->source_id }}</a>@endif
                </td>
                <td class="small" style="min-width:7rem">{{ $m->party_name ?: '—' }}
                    @if ($multiWh)<div class="text-muted">{{ $m->warehouse->name }}</div>@endif</td>
                <td class="num text-success fw-semibold">{{ $r['in'] }}</td>
                <td class="num text-danger fw-semibold">{{ $r['out'] }}</td>
                <td class="num fw-bold">{{ $r['balance_qty'] }}</td>
                @if ($ledger['has_prices'])<td class="num">{{ $m->unit_price !== null ? amount($m->unit_price) : '' }}</td>@endif
                @if ($showCost)
                    <td class="num d-none d-md-table-cell">{{ $r['unit_cost'] === null ? '—' : amount($r['unit_cost']) }}</td>
                    <td class="num d-none d-md-table-cell {{ str_starts_with($r['value'], '-') ? 'text-danger' : '' }}">{{ amount($r['value']) }}</td>
                    <td class="num">{{ amount($r['balance_value']) }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $cols }}" class="text-center text-muted py-3">لا توجد حركات في هذه الفترة</td></tr>
        @endforelse
        <tr class="row-total">
            <td class="d-none d-md-table-cell"></td><td colspan="2">المجموع والرصيد الختامي</td>
            <td class="num text-success">{{ $ledger['in_qty'] }}</td>
            <td class="num text-danger">{{ $ledger['out_qty'] }}</td>
            <td class="num">{{ $ledger['closing_qty'] }}</td>
            @if ($ledger['has_prices'])<td></td>@endif
            @if ($showCost)<td class="d-none d-md-table-cell"></td><td class="num small d-none d-md-table-cell">+{{ amount($ledger['in_value']) }}<br>-{{ amount($ledger['out_value']) }}</td><td class="num">{{ amount($ledger['closing_value']) }}</td>@endif
        </tr>
    </tbody>
</table>
</div>
