@extends('layouts.app')
@section('title', $payment->number)
@section('content')
@php $usd = $payment->currency_code === 'USD'; $diff = \App\Support\Money::toMinor($payment->fx_diff); @endphp
<x-page-header :title="'سند سداد مورد — '.$payment->number"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button></x-page-header>
<div class="card p-3" style="max-width:640px">
    <div class="row g-2">
        <div class="col-6"><span class="text-muted small">التاريخ</span><div class="num fw-bold">{{ $payment->payment_date->format('Y-m-d') }}</div></div>
        <div class="col-6"><span class="text-muted small">المورد</span><div><a href="{{ route('suppliers.show', $payment->supplier) }}">{{ $payment->supplier->name }}</a></div></div>
        <div class="col-6"><span class="text-muted small">المبلغ</span><div class="fs-4 fw-bold num">{{ money($payment->amount, $payment->currency_code) }}</div></div>
        <div class="col-6"><span class="text-muted small">من</span><div>{{ $payment->payAccount->name }}</div></div>
        <div class="col-6"><span class="text-muted small">طريقة الدفع</span><div>{{ $payment->methodLabel() }}</div></div>
        @if ($payment->reference)<div class="col-6"><span class="text-muted small">رقم العملية / الحوالة</span><div class="num">{{ $payment->reference }}</div></div>@endif
        @if ($usd)
            <div class="col-12"><table class="table table-sm mb-0">
                <tr><td>خُصم من حساب المورد (بسعر فواتيره)</td><td class="num">{{ money($payment->supplier_base) }}</td></tr>
                <tr><td>خرج من الخزنة (بمتوسط تكلفة الدولار)</td><td class="num">{{ money($payment->paid_base) }}</td></tr>
                <tr class="row-total"><td>فروقات أسعار الصرف</td><td class="num {{ $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : '') }}">{{ $diff > 0 ? 'خسارة' : ($diff < 0 ? 'ربح' : '—') }} {{ $diff ? money(\App\Support\Money::fromMinor(abs($diff))) : '' }}</td></tr>
            </table></div>
        @endif
        @if ($payment->notes)<div class="col-12 small"><span class="text-muted">ملاحظات:</span> {{ $payment->notes }}</div>@endif
        <div class="col-12 small"><span class="text-muted">القيد:</span> @if ($payment->journalEntry)@can('journal.view')<a href="{{ route('journal.show', $payment->journalEntry) }}" class="num">{{ $payment->journalEntry->number }}</a>@else<span class="num">{{ $payment->journalEntry->number }}</span>@endcan @endif · بواسطة {{ $payment->creator?->name }}</div>
    </div>
</div>
@endsection
