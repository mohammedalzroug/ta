@extends('layouts.app')
@section('title', 'الرئيسية')
@section('content')
<x-page-header title="مرحباً {{ auth()->user()->name }}">
    <span class="text-muted small">{{ now()->format('Y-m-d') }}</span>
</x-page-header>

@if (! $todayRate)
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div><i class="bi bi-exclamation-triangle"></i> لم يُسجَّل سعر الدولار لهذا اليوم.
            @if ($lastRate) آخر سعر: <b class="num">{{ amount($lastRate->rate, 4) }}</b> بتاريخ {{ $lastRate->rate_date->format('Y-m-d') }} @endif
        </div>
        @can('rates.manage')
            <form method="POST" action="{{ route('rates.store') }}" class="d-flex gap-2">
                @csrf
                <input type="hidden" name="rate_date" value="{{ now()->toDateString() }}">
                <input class="form-control form-control-sm" style="width:110px" name="rate" inputmode="decimal" placeholder="سعر اليوم" required>
                <button class="btn btn-sm btn-brand">حفظ</button>
            </form>
        @endcan
    </div>
@endif

@php
    $actions = array_filter([
        auth()->user()->can('sales.pos') ? ['نقطة البيع', 'bi-shop', route('sales.create', 'pos'), 'green'] : null,
        auth()->user()->can('sales.wholesale') ? ['فاتورة جملة', 'bi-boxes', route('sales.create', 'wholesale'), 'teal'] : null,
        auth()->user()->can('sales.return') ? ['مرتجع مبيعات', 'bi-arrow-return-right', route('sales-returns.create'), 'orange'] : null,
        auth()->user()->can('customer_receipts.create') ? ['قبض من عميل', 'bi-cash-coin', route('customer-receipts.create'), 'red'] : null,
        auth()->user()->can('purchases.local') ? ['فاتورة مشتريات', 'bi-cart-plus', route('purchases.create', 'local'), 'blue'] : null,
        auth()->user()->can('purchases.return') ? ['مردود مشتريات', 'bi-box-arrow-left', route('purchase-returns.create'), 'purple'] : null,
        auth()->user()->can('inventory.view') ? ['الأصناف', 'bi-phone', route('items.index'), 'brown'] : null,
        auth()->user()->can('vouchers.payment') ? ['سند صرف', 'bi-box-arrow-up', route('vouchers.create', 'payment'), 'red'] : null,
        auth()->user()->can('shifts.close') ? ['ورديتي', 'bi-door-closed', route('shifts.current'), 'teal'] : null,
        auth()->user()->can('reports.analytics') ? ['التحليلات', 'bi-graph-up', route('reports.analytics'), 'purple'] : null,
    ]);
@endphp
@if ($actions)
    <div class="quick-actions mb-3">
        @foreach ($actions as [$label, $icon, $url, $color])
            <a href="{{ $url }}" class="qa"><span class="kpi-ic {{ $color }}"><i class="bi {{ $icon }}"></i></span><span>{{ $label }}</span></a>
        @endforeach
    </div>
@endif

@if ($cards)
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-2" id="dash-filter">
        <div class="btn-group btn-group-sm flex-wrap">
            @foreach (\App\Http\Controllers\DashboardController::PERIODS as $k => $l)
                <a href="{{ route('dashboard', array_filter(['period' => $k, 'branch_id' => $branchId])) }}" class="btn {{ $period === $k ? 'btn-brand' : 'btn-outline-secondary' }}">{{ $l }}</a>
            @endforeach
            <button type="button" class="btn {{ $period === 'custom' ? 'btn-brand' : 'btn-outline-secondary' }}" data-bs-toggle="collapse" data-bs-target="#custom-range"><i class="bi bi-calendar-range"></i></button>
        </div>
        @if ($branches->count() > 1)
            <select name="branch_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <option value="">كل الفروع</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach
            </select>
        @endif
        <input type="hidden" name="period" value="{{ $period }}">
        <div class="collapse w-100 {{ $period === 'custom' ? 'show' : '' }}" id="custom-range">
            <div class="d-flex gap-2 align-items-center">
                <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}">
                <span class="small">إلى</span>
                <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}">
                <button class="btn btn-sm btn-brand" onclick="this.form.period.value='custom'">عرض</button>
            </div>
        </div>
    </form>
    <div class="small text-muted mb-2">الفترة: <span class="num">{{ $from }}</span>@if ($from !== $to) — <span class="num">{{ $to }}</span>@endif</div>
    <div class="row g-2 g-md-3 mb-3">
        @foreach ($cards as $c)
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ $c['url'] }}" class="card kpi p-2 p-md-3 h-100 text-decoration-none text-body" data-kpi="{{ $c['key'] }}">
                    <span class="kpi-ic {{ $c['color'] }} mb-2"><i class="bi {{ $c['icon'] }}"></i></span>
                    <div class="small text-muted">{{ $c['label'] }}</div>
                    <div class="kpi-value num">{{ money($c['value']) }}</div>
                    <div class="small text-muted">{{ $c['sub'] }}</div>
                </a>
            </div>
        @endforeach
    </div>
@endif

@if ($alerts->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <b><i class="bi bi-exclamation-octagon text-danger"></i> تنبيه المخزون</b>
            <span class="badge text-bg-danger">{{ $alerts->count() }}</span>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($alerts as $a)
                <a href="{{ route('items.show', $a['item']) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><span data-item-quick="{{ $a['item']->id }}">{{ $a['item']->name }}</span> <small class="text-muted">{{ $a['item']->code }}</small></span>
                    <span class="small"><b class="num {{ $a['qty'] <= 0 ? 'text-danger' : 'text-warning' }}">{{ amount($a['qty'], 0) }}</b> <span class="text-muted">/ الحد {{ amount($a['item']->min_qty, 0) }}</span></span>
                </a>
            @endforeach
        </div>
    </div>
@endif

<h2 class="h6 fw-bold mb-2">الخزينة والعملة</h2>
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3 h-100">
            <div class="text-muted small"><i class="bi bi-currency-dollar"></i> سعر الدولار اليوم</div>
            <div class="value num text-brand">{{ $todayRate ? amount($todayRate->rate, 4) : '—' }}</div>
            <div class="small text-muted">دينار لكل دولار</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3 h-100">
            <div class="text-muted small"><i class="bi bi-calendar3"></i> السنة المالية</div>
            <div class="value">{{ $fiscalYear?->name ?? 'غير محددة' }}</div>
            <div class="small text-muted">التقييم: {{ $fiscalYear?->valuationLabel() ?? '—' }}</div>
        </div>
    </div>
    @if ($usdSafe)
        <div class="col-12 col-md-6">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small"><i class="bi bi-safe"></i> {{ $usdSafe['account']->name }}</div>
                <div class="value num">{{ money($usdSafe['usd'], 'USD') }}</div>
                <div class="small text-muted">القيمة الدفترية: <span class="num">{{ money($usdSafe['lyd']) }}</span></div>
            </div>
        </div>
    @endif
</div>

@if ($cash)
    <h2 class="h6 fw-bold mb-2">أرصدة الصناديق</h2>
    <div class="row g-3 mb-3">
        @foreach ($cash as $c)
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('reports.ledger', ['account_id' => $c['account']->id]) }}" class="card stat-card p-3 text-decoration-none text-body">
                    <div class="text-muted small"><i class="bi bi-cash-stack"></i> {{ $c['account']->name }}</div>
                    <div class="value num">{{ money($c['balance']) }}</div>
                </a>
            </div>
        @endforeach
    </div>
@endif

@if ($recent->isNotEmpty())
    <div class="card">
        <div class="card-header bg-white d-flex justify-content-between">
            <b>آخر القيود</b> <a href="{{ route('journal.index') }}" class="small">عرض الكل</a>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($recent as $e)
                <a href="{{ route('journal.show', $e) }}" class="list-group-item list-group-item-action">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold">{{ $e->number }}</span>
                        <span class="num">{{ money($e->total) }}</span>
                    </div>
                    <div class="small text-muted">{{ $e->entry_date->format('Y-m-d') }} — {{ $e->description }}</div>
                </a>
            @endforeach
        </div>
    </div>
@endif

@endsection
