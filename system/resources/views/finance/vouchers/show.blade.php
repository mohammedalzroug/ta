@extends('layouts.app')
@section('title', $v->number)
@section('content')
@php $usd = $v->currency_code === 'USD'; $out = $v->type !== 'receipt'; @endphp
<x-page-header :title="$v->typeLabel().' — '.$v->number"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<div class="card p-3" style="max-width:560px">
    <div class="d-flex justify-content-between"><span class="text-muted">التاريخ</span><b class="num">{{ $v->voucher_date->format('Y-m-d') }}</b></div>
    <div class="d-flex justify-content-between"><span class="text-muted">{{ $v->type === 'transfer' ? 'من' : ($out ? 'من الصندوق' : 'إلى الصندوق') }}</span><span>{{ $v->moneyAccount->name }}</span></div>
    <div class="d-flex justify-content-between"><span class="text-muted">{{ $v->type === 'transfer' ? 'إلى' : (in_array($v->type, ['advance', 'salary'], true) ? 'الموظف' : 'الحساب') }}</span>
        <span>{{ in_array($v->type, ['advance', 'salary'], true) ? $v->employee?->name : $v->counterAccount->fullName() }}</span></div>
    @if ($v->party && ! in_array($v->type, ['advance', 'salary'], true))<div class="d-flex justify-content-between"><span class="text-muted">{{ $out ? 'المستفيد' : 'الدافع' }}</span><span>{{ $v->party }}</span></div>@endif
    <div class="d-flex justify-content-between fs-5 mt-2"><span>المبلغ</span><b class="num">{{ money($v->amount, $v->currency_code) }}</b></div>
    @if ($usd)<div class="d-flex justify-content-between small"><span class="text-muted">بالدينار @ <span class="num">{{ rtrim(rtrim($v->fx_rate, '0'), '.') }}</span></span><span class="num">{{ money($v->amount_base) }}</span></div>@endif
    @if ($v->notes)<div class="small mt-2"><span class="text-muted">البيان:</span> {{ $v->notes }}</div>@endif
    <div class="small text-muted mt-2">بواسطة {{ $v->creator?->name }} @if ($v->journalEntry)· القيد @can('journal.view')<a href="{{ route('journal.show', $v->journalEntry) }}" class="num">{{ $v->journalEntry->number }}</a>@else<span class="num">{{ $v->journalEntry->number }}</span>@endcan @endif</div>
    <div class="d-none d-print-flex justify-content-between mt-5 small"><span>المستلم: ............</span><span>المحاسب: ............</span></div>
</div>
<div class="mt-3" style="max-width:560px"><x-attachments :model="$v" /></div>
@endsection
