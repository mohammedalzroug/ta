@extends('layouts.app')
@section('title', 'خزنة الدولار وشراء العملة')
@section('content')
<x-page-header title="خزنة الدولار وشراء العملة">
    <a href="{{ route('currency.create') }}" class="btn btn-brand"><i class="bi bi-currency-exchange"></i> شراء دولار</a>
</x-page-header>
<div class="row g-2 mb-3">
    @foreach ($safes as $s)
        <div class="col-12 col-md-4"><div class="card p-3 stat-card h-100">
            <div class="small text-muted">{{ $s['account']->name }}</div>
            <div class="value num">{{ money(\App\Support\Money::fromMinor($s['fx']), 'USD') }}</div>
            <div class="small text-muted">يقابلها <span class="num">{{ money(\App\Support\Money::fromMinor($s['base'])) }}</span>
                @if ($s['rate'])· متوسط التكلفة <b class="num">{{ $s['rate'] }}</b>@endif</div>
            @if ($todayRate && $s['fx'] > 0)
                @php $rev = \App\Support\Money::toMinor(\App\Support\Money::multiply(\App\Support\Money::fromMinor($s['fx']), $todayRate)) - $s['base']; @endphp
                <div class="small mt-1">بسعر اليوم <span class="num">{{ rtrim(rtrim($todayRate, '0'), '.') }}</span>: <span class="num {{ $rev >= 0 ? 'text-success' : 'text-danger' }}">{{ $rev >= 0 ? '+' : '' }}{{ amount(\App\Support\Money::fromMinor($rev)) }}</span> <span class="text-muted">(غير محقق — يُقيَّد عند إقفال الفترة)</span></div>
            @endif
        </div></div>
    @endforeach
    @if ($clearing)
        <div class="col-12 col-md-4"><div class="card p-3 stat-card h-100 border border-warning">
            <div class="small text-muted">دينار مدفوع للصراف بانتظار الدولار</div>
            <div class="value num">{{ money(\App\Support\Money::fromMinor($clearing)) }}</div>
            <div class="small text-muted">حساب وسيط شراء العملة</div>
        </div></div>
    @endif
</div>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th class="d-none d-md-table-cell">الصراف</th><th class="num">الدولار</th><th class="num">السعر</th><th class="num">الدينار</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse ($exchanges as $e)
        <tr onclick="location='{{ route('currency.show', $e) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('currency.show', $e) }}">{{ $e->number }}</a></td>
            <td class="num">{{ $e->exchange_date->format('Y-m-d') }}</td>
            <td class="small d-none d-md-table-cell">{{ $e->exchanger }}</td>
            <td class="num">{{ amount($e->usd_received ?? $e->usd_amount, 2) }}</td>
            <td class="num">{{ rtrim(rtrim($e->rate, '0'), '.') }}</td>
            <td class="num">{{ amount($e->lyd_amount) }}</td>
            <td><span class="badge {{ $e->status === 'pending' ? 'text-bg-warning' : 'text-bg-light border' }}">{{ $e->statusLabel() }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-center text-muted py-4">لا توجد عمليات شراء عملة</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $exchanges->links() }}</div>
@endsection
