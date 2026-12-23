@extends('layouts.app')
@section('title', 'القيد '.$entry->number)
@section('content')
<x-page-header :title="'القيد '.$entry->number">
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>
</x-page-header>

@if ($entry->isReversed())
    <div class="alert alert-secondary">هذا القيد <b>معكوس</b> بالقيد <a href="{{ route('journal.show', $entry->reversedBy) }}">{{ $entry->reversedBy?->number }}</a>.</div>
@endif
@if ($entry->reversalOf)
    <div class="alert alert-info">هذا قيد عكسي للقيد <a href="{{ route('journal.show', $entry->reversalOf) }}">{{ $entry->reversalOf->number }}</a>.</div>
@endif

<div class="card p-3 mb-3">
    <div class="row g-2 small">
        <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $entry->entry_date->format('Y-m-d') }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">الفرع:</span> <b>{{ $entry->branch?->name ?? '—' }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">النوع:</span> <b>{{ $entry->sourceLabel() }}</b>
            @if ($entry->sourceUrl())<a href="{{ $entry->sourceUrl() }}" class="ms-1"><i class="bi bi-box-arrow-up-left"></i> المستند</a>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">السنة المالية:</span> <b>{{ $entry->fiscalYear->name }}</b></div>
        <div class="col-12"><span class="text-muted">البيان:</span> <b>{{ $entry->description }}</b></div>
        @if ($entry->reference)<div class="col-12"><span class="text-muted">المرجع:</span> {{ $entry->reference }}</div>@endif
        <div class="col-12 text-muted">أُنشئ بواسطة {{ $entry->creator?->name ?? 'النظام' }} في <span class="num">{{ $entry->created_at->format('Y-m-d H:i') }}</span></div>
    </div>
</div>

<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>#</th><th>الحساب</th><th class="d-none d-md-table-cell">الفرع</th><th class="num">مدين</th><th class="num">دائن</th></tr></thead>
    <tbody>
    @foreach ($entry->lines as $l)
        <tr>
            <td>{{ $l->line_no }}</td>
            <td>
                @can('reports.ledger')<a href="{{ route('reports.ledger', ['account_id' => $l->account_id, 'from' => $entry->entry_date->copy()->startOfYear()->toDateString()]) }}">{{ $l->account->fullName() }}</a>@else{{ $l->account->fullName() }}@endcan
                @if ($l->currency_code)<div class="small text-muted num">{{ money($l->fx_debit > 0 ? $l->fx_debit : $l->fx_credit, 'USD') }} × {{ amount($l->fx_rate, 4) }}</div>@endif
                @if ($l->memo)<div class="small text-muted">{{ $l->memo }}</div>@endif
            </td>
            <td class="d-none d-md-table-cell small">{{ $l->branch?->name }}</td>
            <td class="num">{{ amount($l->debit, 3, true) }}</td>
            <td class="num">{{ amount($l->credit, 3, true) }}</td>
        </tr>
    @endforeach
    <tr class="row-total"><td colspan="2">الإجمالي</td><td class="d-none d-md-table-cell"></td><td class="num">{{ amount($entry->total) }}</td><td class="num">{{ amount($entry->total) }}</td></tr>
    </tbody>
</table>
</div></div>

@can('journal.reverse')
    @if (! $entry->isReversed() && $entry->source_type !== 'reversal')
        <div class="card p-3 no-print" style="max-width:640px">
            <div class="fw-bold mb-1"><i class="bi bi-arrow-counterclockwise"></i> عكس القيد</div>
            <div class="small text-muted mb-2">القيود المرحّلة لا تُحذف ولا تُعدّل. للتصحيح يُنشأ قيد عكسي يلغي أثر هذا القيد، ثم تُدخل القيد الصحيح.</div>
            <form method="POST" action="{{ route('journal.reverse', $entry) }}" class="row g-2" onsubmit="return confirm('تأكيد عكس القيد {{ $entry->number }}؟')">
                @csrf
                <div class="col-5 col-md-4"><input type="date" class="form-control" name="date" value="{{ now()->toDateString() }}" required></div>
                <div class="col-7 col-md-6"><input class="form-control" name="reason" placeholder="سبب العكس" required></div>
                <div class="col-12 col-md-2"><button class="btn btn-outline-danger w-100">عكس</button></div>
            </form>
        </div>
    @endif
@endcan
<div class="mt-3"><x-attachments :model="$entry" /></div>
@endsection
