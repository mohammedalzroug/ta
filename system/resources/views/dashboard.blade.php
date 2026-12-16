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

<div class="text-center text-muted small mt-4">المرحلة الأولى: الأساس المحاسبي — المبيعات والمشتريات والمخزون في المراحل القادمة.</div>
@endsection
