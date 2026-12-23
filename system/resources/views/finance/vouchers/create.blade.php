@extends('layouts.app')
@section('title', $label)
@section('content')
@php
    $types = ['asset' => 'الأصول', 'liability' => 'الالتزامات', 'equity' => 'حقوق الملكية', 'revenue' => 'الإيرادات', 'expense' => 'المصروفات'];
    $out = $type !== 'receipt';
@endphp
<x-page-header :title="$label">
    @can('vouchers.view')<a href="{{ route('vouchers.index', ['type' => $type]) }}" class="btn btn-light"><i class="bi bi-list"></i> السندات</a>@endcan
</x-page-header>
<div class="card p-3" style="max-width:680px">
<form method="POST" action="{{ route('vouchers.store', $type) }}" id="vform">
    @csrf
    <div class="row g-3">
        <div class="col-6"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="voucher_date" value="{{ old('voucher_date', now()->toDateString()) }}" required></div>
        <div class="col-6"><label class="form-label">المبلغ (<span id="curlbl">د.ل</span>)</label><input class="form-control num" name="amount" value="{{ old('amount') }}" inputmode="decimal" required></div>
        <div class="col-12"><label class="form-label">{{ $type === 'transfer' ? 'من' : ($out ? 'يُصرف من' : 'يُستلم في') }}</label>
            @if ($shift ?? null)
            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
            <div class="alert alert-info py-2 mb-1 small">على الوردية <b class="num">{{ $shift->number }}</b> ({{ $shift->user->name }}) — يُصرف من «{{ $shift->cashAccount->name }}».</div>
            @endif
            <select class="form-select" name="money_account_id" id="money" required @if ($shift ?? null) style="display:none" @endif>
                @if ($shift ?? null)<option value="{{ $shift->cash_account_id }}" data-cur="LYD" selected>{{ $shift->cashAccount->name }}</option>@endif
                @if ($processor ?? null)<option value="{{ $processor->id }}" data-cur="LYD" data-processor="1" @selected(old('money_account_id', request('from')) == $processor->id)>{{ $processor->name }}</option>@endif
                @foreach ($money as $a)<option value="{{ $a->id }}" data-cur="{{ $a->isForeign() ? 'USD' : 'LYD' }}" @selected(old('money_account_id') == $a->id)>{{ $a->name }}{{ $a->isForeign() ? ' ($)' : '' }}</option>@endforeach
            </select></div>
        @if ($type === 'transfer')
            <div class="col-12"><label class="form-label">إلى</label>
                <select class="form-select" name="counter_account_id" id="to" required>
                    @foreach ($money as $a)<option value="{{ $a->id }}" data-cur="{{ $a->isForeign() ? 'USD' : 'LYD' }}" @selected(old('counter_account_id') == $a->id)>{{ $a->name }}{{ $a->isForeign() ? ' ($)' : '' }}</option>@endforeach
                </select><div class="form-text">بين حسابين بنفس العملة. الإيداع في المصرف أو السحب منه يكون بالتحويل. عند إيداع شركة خدمات الدفع لصافي البطاقات في المصرف: من «{{ $processor?->name }}» إلى المصرف.</div></div>
        @elseif ($type === 'salary')
            <div class="col-12"><label class="form-label">الموظف</label>
                <select class="form-select" name="employee_id" id="emp" required><option value="">— اختر —</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}" data-due="{{ $e->due }}" @selected(old('employee_id', request('employee_id')) == $e->id)>{{ $e->name }} — المستحق {{ amount($e->due) }}</option>@endforeach
                </select><div class="form-text">يُخصم من حساب «مستحقات الموظف» الذي تُرحّل إليه صافي المرتبات من كشف المرتبات. يمكن صرف جزء منه.</div></div>
        @elseif ($type === 'advance')
            <div class="col-12"><label class="form-label">الموظف</label>
                <select class="form-select" name="employee_id" required><option value="">— اختر —</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(old('employee_id', request('employee_id')) == $e->id)>{{ $e->name }} — {{ $e->job_title }}</option>@endforeach
                </select><div class="form-text">تُسجل على حساب سلف الموظف وتُستقطع من مرتبه في كشف الشهر.</div></div>
            <div class="col-6"><label class="form-label">القسط الشهري (اختياري)</label><input class="form-control num" name="installment" value="{{ old('installment') }}" inputmode="decimal" placeholder="مثال 100">
                <div class="form-text">يُخصم من مرتبه كل شهر حتى تنتهي السلفة. فارغ = كامل الرصيد في كشف الشهر.</div></div>
        @else
            <div class="col-12"><div class="d-flex justify-content-between align-items-end mb-1"><label class="form-label mb-0">{{ $out ? 'نوع المصروف / الحساب المدين' : 'مصدر القبض / الحساب الدائن' }}</label>
                <x-quick-account :types="$out ? ['expense', 'asset', 'liability', 'equity'] : ['revenue', 'liability', 'equity', 'asset']" :lyd-only="true" /></div>
                <select class="form-select" name="counter_account_id" id="counter" required data-searchable="اكتب اسم الحساب أو رقمه..."><option value="">— اختر —</option>
                    @foreach ($counters->groupBy('type') as $t => $list)
                        <optgroup label="{{ $types[$t] ?? $t }}" data-type="{{ $t }}">@foreach ($list as $a)<option value="{{ $a->id }}" @selected(old('counter_account_id') == $a->id)>{{ $a->code }} — {{ $a->name }}</option>@endforeach</optgroup>
                    @endforeach
                </select></div>
            <div class="col-12"><label class="form-label">{{ $out ? 'المستفيد' : 'الدافع' }}</label><input class="form-control" name="party" value="{{ old('party') }}" maxlength="150" placeholder="{{ $out ? 'مثال: شركة الكهرباء، صاحب العقار' : '' }}"></div>
        @endif
        @if ($type === 'receipt')
            <div class="col-6 d-none" id="rate-box"><label class="form-label">سعر الصرف</label><input class="form-control num" name="fx_rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal"></div>
        @endif
        <div class="col-12"><label class="form-label">البيان</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>
    </div>
    @if ($out)<div class="small text-muted mt-2"><i class="bi bi-shield-check"></i> لا يُسمح بالصرف بأكثر من رصيد الصندوق. الصرف من خزنة الدولار بمتوسط تكلفة الدولار فيها.</div>@endif
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2-circle"></i> ترحيل السند</button><a href="{{ url()->previous() }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => {
    const money = document.getElementById('money'), to = document.getElementById('to'), emp = document.getElementById('emp'), amt = document.querySelector('[name=amount]');
    if (emp) { const fill = () => { const d = emp.selectedOptions[0]?.dataset.due; if (d && !amt.dataset.touched) amt.value = (+d).toFixed(3); }; emp.addEventListener('change', fill); amt.addEventListener('input', () => amt.dataset.touched = 1); if (!amt.value) fill(); }
    const sync = () => {
        const cur = money.selectedOptions[0]?.dataset.cur || 'LYD';
        document.getElementById('curlbl').textContent = cur === 'USD' ? 'دولار' : 'د.ل';
        document.getElementById('rate-box')?.classList.toggle('d-none', cur !== 'USD');
        if (to) { [...to.options].forEach(o => o.hidden = o.dataset.cur !== cur || o.value === money.value); if (to.selectedOptions[0]?.hidden) to.value = [...to.options].find(o => !o.hidden)?.value || ''; }
    };
    money.addEventListener('change', sync); sync();
    document.addEventListener('account-created', ({detail: a}) => {
        const sel = document.getElementById('counter'); if (!sel) return;
        const grp = [...sel.querySelectorAll('optgroup')].find(g => g.dataset.type === a.type) || sel;
        const o = new Option(a.label, a.id); grp.appendChild(o); sel.value = a.id; sel.dispatchEvent(new Event('change', {bubbles: true}));
    });
    document.getElementById('vform').addEventListener('submit', e => { if (!confirm('ترحيل السند؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
