@extends('layouts.app')
@section('title', 'تحصيل '.$s->number)
@section('content')
<x-page-header :title="'تحصيل التوصيل '.$s->number"><a href="{{ route('delivery.collect', ['company' => $s->delivery_company_id]) }}" class="btn btn-light">رجوع</a><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-6 col-md-3"><span class="text-muted">الشركة:</span> <b>{{ $s->company->name }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <span class="num">{{ $s->settle_date->format('Y-m-d') }}</span></div>
    <div class="col-6 col-md-3"><span class="text-muted">استُلم في:</span> {{ $s->account->name }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $s->creator?->name }}</div>
    @if ($s->journalEntry)<div class="col-6 col-md-3"><span class="text-muted">القيد:</span> @can('journal.view')<a href="{{ route('journal.show', $s->journalEntry) }}" class="num">{{ $s->journalEntry->number }}</a>@else<span class="num">{{ $s->journalEntry->number }}</span>@endcan</div>@endif
    @if ($s->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $s->notes }}</div>@endif
</div></div>
<div class="card"><table class="table table-sm mb-0">
    <thead><tr><th>الفاتورة</th><th>المستلم</th><th class="num">القيمة</th><th class="num">العمولة</th><th class="num">الصافي</th></tr></thead>
    @foreach ($s->orders as $o)<tr><td class="num">{{ $o->invoice->number }}</td><td>{{ $o->recipient_name }}</td><td class="num">{{ amount($o->amount) }}</td><td class="num">{{ amount($o->fee) }}</td><td class="num">{{ amount((float) $o->amount - (float) $o->fee) }}</td></tr>@endforeach
    <tr class="row-total"><td colspan="2">الإجمالي</td><td class="num">{{ amount($s->gross) }}</td><td class="num">{{ amount($s->fee) }}</td><td class="num">{{ amount($s->net) }}</td></tr>
</table></div>
@endsection
