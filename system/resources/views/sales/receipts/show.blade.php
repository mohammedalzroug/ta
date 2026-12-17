@extends('layouts.app')
@section('title', $r->number)
@section('content')
@php $usd = $r->currency_code === 'USD'; @endphp
<x-page-header :title="'سند قبض — '.$r->number"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<div class="card p-3" style="max-width:560px">
    <div class="d-flex justify-content-between"><span class="text-muted">التاريخ</span><b class="num">{{ $r->receipt_date->format('Y-m-d') }}</b></div>
    <div class="d-flex justify-content-between"><span class="text-muted">من العميل</span><a href="{{ route('customers.show', $r->customer) }}"><b>{{ $r->customer->name }}</b></a></div>
    <div class="d-flex justify-content-between"><span class="text-muted">إلى</span><span>{{ $r->account->name }}</span></div>
    <div class="d-flex justify-content-between fs-5 mt-2"><span>المبلغ</span><b class="num">{{ money($r->amount, $r->currency_code) }}</b></div>
    @if ($usd)
        <div class="d-flex justify-content-between small"><span class="text-muted">سعر الصرف</span><span class="num">{{ rtrim(rtrim($r->fx_rate, '0'), '.') }}</span></div>
        <div class="d-flex justify-content-between small"><span class="text-muted">المقبوض بالدينار</span><span class="num">{{ money($r->received_base) }}</span></div>
        <div class="d-flex justify-content-between small"><span class="text-muted">المخصوم من العميل بالدينار</span><span class="num">{{ money($r->customer_base) }}</span></div>
        @if ((float) $r->fx_diff != 0)<div class="d-flex justify-content-between small {{ $r->fx_diff > 0 ? 'text-danger' : 'text-success' }}"><span>{{ $r->fx_diff > 0 ? 'خسارة' : 'ربح' }} فروقات أسعار الصرف</span><span class="num">{{ money(abs($r->fx_diff)) }}</span></div>@endif
    @endif
    @if ($r->notes)<div class="small mt-2"><span class="text-muted">ملاحظات:</span> {{ $r->notes }}</div>@endif
    <div class="small text-muted mt-2">بواسطة {{ $r->creator?->name }} @if ($r->journalEntry)· القيد @can('journal.view')<a href="{{ route('journal.show', $r->journalEntry) }}" class="num">{{ $r->journalEntry->number }}</a>@else<span class="num">{{ $r->journalEntry->number }}</span>@endcan @endif</div>
</div>
@endsection
