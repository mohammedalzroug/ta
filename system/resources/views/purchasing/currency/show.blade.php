@extends('layouts.app')
@section('title', $ex->number)
@section('content')
<x-page-header :title="'شراء عملة — '.$ex->number" />
<div class="card p-3 mb-3" style="max-width:640px">
    <div class="row g-2">
        <div class="col-12"><span class="badge {{ $ex->status === 'pending' ? 'text-bg-warning' : 'text-bg-success' }}">{{ $ex->statusLabel() }}</span></div>
        <div class="col-6"><span class="text-muted small">التاريخ</span><div class="num">{{ $ex->exchange_date->format('Y-m-d') }}</div></div>
        <div class="col-6"><span class="text-muted small">الصراف</span><div>{{ $ex->exchanger ?: '—' }}</div></div>
        <div class="col-6"><span class="text-muted small">الدولار</span><div class="fs-5 fw-bold num">{{ money($ex->usd_amount, 'USD') }}</div>@if ($ex->usd_received && $ex->usd_received != $ex->usd_amount)<div class="small text-danger">المستلم فعلاً: <span class="num">{{ money($ex->usd_received, 'USD') }}</span></div>@endif</div>
        <div class="col-6"><span class="text-muted small">الدينار المدفوع</span><div class="fs-5 fw-bold num">{{ money($ex->lyd_amount) }}</div><div class="small text-muted">بسعر <span class="num">{{ rtrim(rtrim($ex->rate, '0'), '.') }}</span></div></div>
        <div class="col-6"><span class="text-muted small">من</span><div>{{ $ex->payAccount->name }}</div></div>
        <div class="col-6"><span class="text-muted small">إلى</span><div>{{ $ex->safeAccount->name }}</div></div>
        @if ($ex->received_date)<div class="col-6"><span class="text-muted small">تاريخ الاستلام</span><div class="num">{{ $ex->received_date->format('Y-m-d') }}</div></div>@endif
        <div class="col-12 small"><span class="text-muted">القيود:</span>
            @foreach ([$ex->payEntry, $ex->receiveEntry] as $e)@if ($e)@can('journal.view')<a href="{{ route('journal.show', $e) }}" class="num">{{ $e->number }}</a>@else<span class="num">{{ $e->number }}</span>@endcan @endif @endforeach</div>
    </div>
</div>
@if ($ex->status === 'pending')
    <div class="card p-3" style="max-width:640px">
        <form method="POST" action="{{ route('currency.receive', $ex) }}" onsubmit="return confirm('تأكيد استلام الدولار في الخزنة؟')">
            @csrf
            <div class="fw-semibold mb-2">استلام الدولار</div>
            <div class="row g-2">
                <div class="col-6"><input type="date" class="form-control" name="received_date" value="{{ now()->toDateString() }}" required></div>
                <div class="col-6"><input class="form-control num" name="usd_received" value="{{ amount($ex->usd_amount, 2) }}" inputmode="decimal"></div>
                <div class="col-12"><button class="btn btn-brand"><i class="bi bi-safe"></i> استلام في الخزنة</button></div>
            </div>
        </form>
    </div>
@endif
@endsection
