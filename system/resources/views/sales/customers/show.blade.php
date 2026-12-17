@extends('layouts.app')
@section('title', $customer->name)
@section('content')
@php $cur = $customer->currency_code; $usd = $customer->isForeign(); @endphp
<x-page-header :title="$customer->name">
    @can('customer_receipts.create')<a href="{{ route('customer-receipts.create', ['customer_id' => $customer->id]) }}" class="btn btn-brand"><i class="bi bi-wallet2"></i> قبض</a>@endcan
    @if ($usd)
        @can('sales.wholesale')<a href="{{ route('sales.create', ['kind' => 'wholesale', 'customer_id' => $customer->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-truck"></i> فاتورة جملة</a>@endcan
    @else
        @can('sales.pos')<a href="{{ route('sales.create', ['kind' => 'pos', 'customer_id' => $customer->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-cart-check"></i> بيع</a>@endcan
    @endif
    @can('sales.return')<a href="{{ route('sales-returns.create') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-right"></i> مرتجع</a>@endcan
    @can('customers.manage')<a href="{{ route('customers.edit', $customer) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i></a>@endcan
</x-page-header>

<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="card p-3 h-100 stat-card"><div class="small text-muted">الدين على العميل</div>
        <div class="value num">{{ money($balance['amount'], $cur) }}</div>@if ($usd)<div class="small text-muted num">{{ money($balance['base']) }}</div>@endif</div></div>
    <div class="col-6 col-md-3"><div class="card p-3 h-100 stat-card"><div class="small text-muted">متأخر عن الاستحقاق</div>
        <div class="value num {{ \App\Support\Money::toMinor($aging['overdue']) > 0 ? 'text-danger' : '' }}">{{ money($aging['overdue'], $cur) }}</div></div></div>
    <div class="col-12 col-md-6"><div class="card p-3 h-100">
        <div class="small text-muted mb-1">أعمار الدين (من تاريخ الفاتورة)</div>
        <div class="d-flex justify-content-between text-center">
            @foreach (\App\Services\Accounting\PartyAging::BUCKETS as $k => $label)
                <div><div class="small text-muted">{{ $label }}</div><div class="fw-bold num {{ $k === 'over_90' && \App\Support\Money::toMinor($aging['buckets'][$k]) > 0 ? 'text-danger' : '' }}">{{ amount($aging['buckets'][$k], $usd ? 2 : 3) }}</div></div>
            @endforeach
        </div>
    </div></div>
</div>
<div class="small text-muted mb-3"><i class="bi bi-telephone"></i> <span class="num">{{ $customer->phone }}</span> · {{ $customer->code }} · الحساب {{ $customer->account->code }} · مدة السداد {{ $customer->payment_days }} يوماً @if ($customer->credit_limit)· سقف الدين <span class="num">{{ money($customer->credit_limit, $cur) }}</span>@endif @if ($customer->address)· {{ $customer->address }}@endif</div>

@if ($aging['open'])
<div class="card mb-3">
    <div class="card-header bg-white fw-bold">فواتير غير محصّلة <span class="small text-muted fw-normal">(القبض يُطبَّق على الأقدم أولاً)</span></div>
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
        <thead><tr><th>المستند</th><th class="d-none d-md-table-cell">التاريخ</th><th>الاستحقاق</th><th class="num">العمر</th><th class="num d-none d-md-table-cell">المبلغ</th><th class="num">المتبقي</th></tr></thead>
        <tbody>
        @foreach ($aging['open'] as $o)
            <tr class="{{ $o['late'] ? 'table-danger' : '' }}">
                <td>@if ($o['source_url'])<a href="{{ $o['source_url'] }}" class="num">{{ $o['ref'] }}</a>@else<span class="num">{{ $o['ref'] }}</span>@endif
                    @if ($o['ext_ref'])<div class="small text-muted num">{{ $o['ext_ref'] }}</div>@endif
                    <div class="small text-muted num d-md-none">{{ $o['date']->format('Y-m-d') }}</div></td>
                <td class="num d-none d-md-table-cell">{{ $o['date']->format('Y-m-d') }}</td>
                <td class="num">{{ $o['due']->format('Y-m-d') }} @if ($o['late'])<span class="badge text-bg-danger">متأخر</span>@endif</td>
                <td class="num">{{ $o['age'] }} يوم</td>
                <td class="num d-none d-md-table-cell">{{ amount($o['amount'], $usd ? 2 : 3) }}</td>
                <td class="num fw-bold">{{ amount($o['remaining'], $usd ? 2 : 3) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endif

<div class="card mb-3">
    <div class="card-header bg-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <b>كشف الحساب {{ $usd ? '(بالدولار وما يقابله بالدينار)' : '' }}</b>
            <form class="d-flex flex-wrap gap-2 no-print">
                <input type="date" class="form-control form-control-sm" style="width:auto" name="from" value="{{ $from }}">
                <input type="date" class="form-control form-control-sm" style="width:auto" name="to" value="{{ $to }}">
                <button class="btn btn-sm btn-brand"><i class="bi bi-search"></i></button>
                <button type="button" onclick="print()" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer"></i></button>
            </form>
        </div>
    </div>
    @php $st = $statement; $d = $usd ? 2 : 3; @endphp
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
        <thead><tr><th class="d-none d-md-table-cell">التاريخ</th><th>البيان</th><th class="num">مدين (فاتورة)</th><th class="num">دائن (قبض/مرتجع)</th><th class="num">الرصيد</th>@if ($usd)<th class="num d-none d-md-table-cell">الرصيد د.ل</th>@endif</tr></thead>
        <tbody>
            <tr class="row-group"><td class="num d-none d-md-table-cell">{{ $from }}</td><td>رصيد أول المدة</td><td></td><td></td><td class="num">{{ amount($usd ? $st['opening_fx'] : $st['opening'], $d) }}</td>@if ($usd)<td class="num d-none d-md-table-cell">{{ amount($st['opening']) }}</td>@endif</tr>
            @forelse ($st['rows'] as $r)
                @php $l = $r['line']; $e = $l->entry; @endphp
                <tr>
                    @php $desc = trim(str_replace([' — '.$customer->name, 'للعميل '.$customer->name, 'العميل '.$customer->name], ['', '', ''], $e->description)); @endphp
                    <td class="num text-nowrap d-none d-md-table-cell">{{ $l->entry_date->format('Y-m-d') }}</td>
                    <td class="small" style="min-width:9rem"><div class="num text-muted d-md-none">{{ $l->entry_date->format('Y-m-d') }}</div>
                        @if ($e->sourceUrl())<a href="{{ $e->sourceUrl() }}">{{ $desc }}</a>@else{{ $desc }}@endif
                        @if ($usd && $l->fx_rate)<span class="text-muted num">@ {{ rtrim(rtrim($l->fx_rate, '0'), '.') }}</span>@endif</td>
                    <td class="num">{{ amount($usd ? $l->fx_debit : $l->debit, $d, true) }}</td>
                    <td class="num">{{ amount($usd ? $l->fx_credit : $l->credit, $d, true) }}</td>
                    <td class="num fw-semibold">{{ amount($usd ? $r['fx_balance'] : $r['balance'], $d) }}</td>
                    @if ($usd)<td class="num d-none d-md-table-cell">{{ amount($r['balance']) }}</td>@endif
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">لا توجد حركات في الفترة</td></tr>
            @endforelse
            <tr class="row-total"><td class="d-none d-md-table-cell"></td><td colspan="3">الرصيد الختامي</td><td class="num">{{ amount($usd ? $st['closing_fx'] : $st['closing'], $d) }}</td>@if ($usd)<td class="num d-none d-md-table-cell">{{ amount($st['closing']) }}</td>@endif</tr>
        </tbody>
    </table></div>
</div>

@if ($invoices->isNotEmpty())
<div class="card">
    <div class="card-header bg-white fw-bold">آخر المشتريات (الأصناف)</div>
    <div class="list-group list-group-flush">
        @foreach ($invoices as $i)
            <a href="{{ route('sales.show', $i) }}" class="list-group-item list-group-item-action">
                <div class="d-flex justify-content-between"><span><span class="num">{{ $i->number }}</span> <span class="small text-muted">{{ $i->invoice_date->format('Y-m-d') }}</span></span>
                <span class="num">{{ money($i->total, $i->currency_code) }}</span></div>
                <div class="small text-muted">{{ $i->lines->map(fn ($l) => $l->item->name.' ×'.$l->qty)->implode('، ') }}</div>
            </a>
        @endforeach
    </div>
</div>
@endif
@endsection
