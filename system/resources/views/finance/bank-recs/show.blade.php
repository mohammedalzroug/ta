@extends('layouts.app')
@section('title', 'مطابقة '.$rec->account->name)
@section('content')
@php $draft = $rec->status === 'draft'; $f = fn ($m) => amount(\App\Support\Money::fromMinor($m)); @endphp
<x-page-header :title="'مطابقة '.$rec->account->name.' حتى '.$rec->statement_date->format('Y-m-d')">
    @if ($draft)@can('journal.create')<a href="{{ route('journal.create') }}" class="btn btn-outline-secondary"><i class="bi bi-journal-plus"></i> قيد تسوية يدوي</a>@endcan @endif
    <a href="{{ route('bank-recs.index') }}" class="btn btn-light"><i class="bi bi-list"></i></a>
</x-page-header>
<div class="row g-2 mb-3 text-center">
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">رصيد الكشف</div><div class="num fw-bold">{{ $f($t['statement']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الرصيد الدفتري</div><div class="num fw-bold">{{ $f($t['book']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الرصيد المطابق</div><div class="num fw-bold" id="cleared">{{ $f($t['cleared']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الفرق</div><div class="num fw-bold" id="diff">{{ $f($t['difference']) }}</div></div></div>
</div>
<form method="POST" action="{{ route('bank-recs.update', $rec) }}">@csrf @method('PUT')
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th style="width:36px">@if ($draft)<input type="checkbox" class="form-check-input" id="all">@endif</th><th>التاريخ</th><th>القيد</th><th>البيان</th><th class="num">إيداع</th><th class="num">سحب</th></tr></thead>
    <tbody>
    @forelse ($t['lines'] as $l)
        <tr><td><input type="checkbox" class="form-check-input ln" name="lines[]" value="{{ $l->id }}" data-v="{{ \App\Support\Money::toMinor($l->debit) - \App\Support\Money::toMinor($l->credit) }}" @checked($l->bank_reconciliation_id === $rec->id) @disabled(! $draft)></td>
            <td class="num">{{ $l->entry_date->format('Y-m-d') }}</td>
            <td class="num small">@can('journal.view')<a href="{{ route('journal.show', $l->journal_entry_id) }}">{{ $l->entry->number }}</a>@else{{ $l->entry->number }}@endcan</td>
            <td class="small">{{ $l->memo ?: $l->entry->description }}</td>
            <td class="num">{{ (float) $l->debit ? amount($l->debit) : '' }}</td><td class="num">{{ (float) $l->credit ? amount($l->credit) : '' }}</td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد حركات غير مطابقة حتى تاريخ الكشف.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@if ($draft)
<div class="d-flex flex-wrap gap-2">
    <button class="btn btn-outline-primary" name="action" value="save"><i class="bi bi-save"></i> حفظ التعليم</button>
    <button class="btn btn-brand" name="action" value="complete"><i class="bi bi-check2-all"></i> إكمال المطابقة</button>
    <button type="submit" form="delrec" class="btn btn-outline-danger ms-auto">حذف</button>
</div>
<div class="small text-muted mt-2">الحركات غير المعلّمة (شيكات لم تُصرف، إيداعات في الطريق) تبقى ظاهرة في المطابقة القادمة.</div>
@endif
</form>
@if ($draft)<form method="POST" action="{{ route('bank-recs.destroy', $rec) }}" id="delrec" onsubmit="return confirm('حذف المطابقة؟')">@csrf @method('DELETE')</form>@endif
@push('scripts')
<script>
(() => {
    const prev = @json($t['prev']), stmt = @json($t['statement']);
    const f = m => (m / 1000).toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    const calc = () => { let c = prev; document.querySelectorAll('.ln:checked').forEach(x => c += +x.dataset.v);
        document.getElementById('cleared').textContent = f(c); const d = stmt - c, el = document.getElementById('diff'); el.textContent = f(d); el.classList.toggle('text-success', d === 0); el.classList.toggle('text-danger', d !== 0); };
    document.querySelectorAll('.ln').forEach(x => x.addEventListener('change', calc));
    document.getElementById('all')?.addEventListener('change', e => { document.querySelectorAll('.ln').forEach(x => x.checked = e.target.checked); calc(); });
    calc();
})();
</script>
@endpush
@endsection
