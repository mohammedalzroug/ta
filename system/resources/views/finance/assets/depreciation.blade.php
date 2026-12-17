@extends('layouts.app')
@section('title', 'الإهلاك')
@section('content')
<x-page-header title="احتساب الإهلاك نهاية الفترة" />
<div class="card p-3 mb-3">
    <form class="d-flex flex-wrap gap-2 align-items-end" method="GET">
        <div><label class="form-label small mb-1">حتى تاريخ (نهاية الفترة)</label><input type="date" class="form-control" name="to" value="{{ $to }}"></div>
        <button class="btn btn-light"><i class="bi bi-calculator"></i> احتساب</button>
    </form>
    <div class="form-text">قسط ثابت: (التكلفة − الخردة) × النسبة السنوية × عدد الأيام من آخر إهلاك ÷ 365. يتوقف عند بلوغ الأصل قيمة الخردة.</div>
</div>
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>الأصل</th><th>التصنيف</th><th>من</th><th class="num">أيام</th><th class="num">الإهلاك</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td><span class="num">{{ $r['asset']->code }}</span> {{ $r['asset']->name }} @if ($r['fully'])<span class="badge text-bg-secondary">يكتمل إهلاكه</span>@endif</td>
            <td class="small">{{ $r['asset']->category->name }} {{ (float) $r['asset']->category->rate }}%</td><td class="num">{{ $r['from'] }}</td><td class="num">{{ $r['days'] }}</td>
            <td class="num fw-semibold">{{ amount(\App\Support\Money::fromMinor($r['amount'])) }}</td></tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا يوجد إهلاك مستحق حتى هذا التاريخ.</td></tr>
    @endforelse
    @if ($rows)
        <tr class="row-total"><td colspan="4">إجمالي قيد الإهلاك</td><td class="num">{{ amount(\App\Support\Money::fromMinor(array_sum(array_column($rows, 'amount')))) }}</td></tr>
    @endif
    </tbody>
</table></div></div>
@if ($rows)
    <form method="POST" action="{{ route('depreciation.run') }}" onsubmit="return confirm('ترحيل قيد الإهلاك؟')" class="mb-4">@csrf
        <input type="hidden" name="to" value="{{ $to }}">
        <button class="btn btn-brand"><i class="bi bi-check2-circle"></i> ترحيل قيد واحد: مدين مصروف الإهلاك / دائن مجمع الإهلاك</button>
    </form>
@endif
<div class="fw-semibold mb-2">قيود الإهلاك السابقة</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>الرقم</th><th>حتى</th><th class="num">المبلغ</th><th>أصول</th><th>القيد</th><th></th></tr></thead>
    <tbody>
    @forelse ($runs as $i => $run)
        <tr><td class="num">{{ $run->number }}</td><td class="num">{{ $run->run_date->format('Y-m-d') }}</td><td class="num">{{ amount($run->total) }}</td><td class="num">{{ count($run->lines) }}</td>
            <td>@if ($run->journalEntry)@can('journal.view')<a href="{{ route('journal.show', $run->journalEntry) }}" class="num">{{ $run->journalEntry->number }}</a>@else<span class="num">{{ $run->journalEntry->number }}</span>@endcan @endif</td>
            <td>@if ($i === 0 && $runs->currentPage() === 1)<form method="POST" action="{{ route('depreciation.cancel', $run) }}" onsubmit="return confirm('إلغاء آخر قيد إهلاك بقيد عكسي؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">إلغاء</button></form>@endif</td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-3">لا توجد قيود إهلاك.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@endsection
