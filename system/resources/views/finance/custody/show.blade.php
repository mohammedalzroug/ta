@extends('layouts.app')
@section('title', $account->name)
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); $today = now()->toDateString(); @endphp
<x-page-header :title="$account->name">
    @can('reports.ledger')<a href="{{ route('reports.ledger', ['account_id' => $account->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-journal-text"></i> دفتر الأستاذ</a>@endcan
    <a href="{{ route('custody.index') }}" class="btn btn-light border">كل العهد</a>
</x-page-header>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="card p-2 stat-card"><div class="small text-muted">رقم الحساب</div><div class="value num">{{ $account->code }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2 stat-card {{ $balance > 0 ? 'border-warning' : '' }}"><div class="small text-muted">الرصيد لدى صاحب العهدة</div><div class="value num">{{ $m($balance) }}</div><div class="small text-muted">{{ $balance > 0 ? 'لم تُسوَّ بعد' : 'مسوّاة بالكامل' }}</div></div></div>
</div>
<div class="row g-3 mb-3 no-print">
    @foreach ([
        'issue' => ['صرف عهدة', 'bi-box-arrow-up-left', 'btn-brand', 'من صندوق / مصرف', $boxes],
        'expense' => ['مصروف من العهدة', 'bi-receipt', 'btn-outline-secondary', 'حساب المصروف', $expenses],
        'refund' => ['رد الباقي للصندوق', 'bi-box-arrow-in-down-right', 'btn-outline-success', 'إلى صندوق / مصرف', $boxes],
    ] as $type => [$title, $icon, $btn, $accLabel, $list])
        <div class="col-md-4">
            <form method="POST" action="{{ route('custody.move', [$account, $type]) }}" class="card p-3 h-100" onsubmit="return confirm('{{ $title }}؟')">
                @csrf
                <div class="fw-semibold mb-2"><i class="bi {{ $icon }}"></i> {{ $title }}</div>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label small">التاريخ</label><input type="date" class="form-control form-control-sm" name="date" value="{{ $today }}" required></div>
                    <div class="col-6"><label class="form-label small">المبلغ</label><input class="form-control form-control-sm num" name="amount" inputmode="decimal" required @if ($type === 'refund' && $balance > 0) value="{{ \App\Support\Money::fromMinor($balance) }}" @endif></div>
                    <div class="col-12"><label class="form-label small">{{ $accLabel }}</label><select class="form-select form-select-sm" name="account_id" required @if ($type === 'expense') data-searchable @endif>@foreach ($list as $a)<option value="{{ $a->id }}">{{ $a->code }} — {{ $a->name }}</option>@endforeach</select></div>
                    <div class="col-12"><input class="form-control form-control-sm" name="notes" maxlength="255" placeholder="البيان (اختياري)"></div>
                </div>
                <button class="btn btn-sm {{ $btn }} mt-2">{{ $title }}</button>
            </form>
        </div>
    @endforeach
</div>
<div class="alert alert-light border small py-2 no-print"><i class="bi bi-cart-plus"></i> <b>تسوية بفاتورة مشتريات:</b> افتح
    @can('purchases.local')<a href="{{ route('purchases.create', 'local') }}">فاتورة مشتريات محلية</a>@else فاتورة مشتريات محلية @endcan
    نقدية، واختر طريقة الدفع <b>«من عهدة»</b> ثم هذا الحساب. تُخصم قيمة الفاتورة من العهدة ولا يُصرف منها أكثر من رصيدها.</div>
<div class="card"><div class="card-header fw-semibold">حركات العهدة</div><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>التاريخ</th><th>القيد</th><th>البيان</th><th class="num">صرف له</th><th class="num">تسوية / رد</th><th class="num">الرصيد</th></tr></thead>
    <tbody>
    @forelse ($moves as $mv)
        <tr>
            <td class="num">{{ $mv['entry']->entry_date->format('Y-m-d') }}</td>
            <td class="num">@can('journal.view')<a href="{{ route('journal.show', $mv['entry']) }}">{{ $mv['entry']->number }}</a>@else{{ $mv['entry']->number }}@endcan</td>
            <td class="small">@if ($url = $mv['entry']->sourceUrl())<a href="{{ $url }}">{{ $mv['entry']->description }}</a>@else{{ $mv['entry']->description }}@endif</td>
            <td class="num">{{ $mv['in'] ? $m($mv['in']) : '' }}</td>
            <td class="num">{{ $mv['out'] ? $m($mv['out']) : '' }}</td>
            <td class="num fw-semibold">{{ $m($mv['balance']) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد حركات</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
@endsection
