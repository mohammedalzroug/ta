@extends('layouts.app')
@php $opening = request()->boolean('opening'); $yearStart = \App\Models\FiscalYear::whereDate('start_date', '<=', now())->whereDate('end_date', '>=', now())->value('start_date'); @endphp
@section('title', $opening ? 'قيد افتتاحي' : 'قيد يومية جديد')
@section('content')
@php
    $lines = old('lines', [[], []]);
    $defaultRate = $rate?->rate ? rtrim(rtrim($rate->rate, '0'), '.') : '';
@endphp
<x-page-header :title="$opening ? 'قيد افتتاحي (أرصدة أول المدة)' : 'قيد يومية جديد'" />
@if ($opening)
    <div class="alert alert-info small py-2"><i class="bi bi-info-circle"></i> أدخل أرصدة الصناديق والمصارف وخزنة الدولار والالتزامات عند بدء استخدام المنظومة، والطرف المقابل حساب <b>«{{ \App\Support\OpeningCounter::account()->name }}»</b> (من الإعدادات).
        المخزون يُدخل من <a href="{{ route('stock-import.create') }}">استيراد الرصيد الافتتاحي</a>، وأرصدة العملاء والموردين من بطاقة كل منهم، ومقابلها كلها نفس الحساب.</div>
@endif
<form method="POST" action="{{ route('journal.store') }}" id="jform" autocomplete="off" @if ($opening) data-no-date-check @endif>
    @csrf
    <div class="card p-3 mb-3">
        <div class="row g-2">
            <div class="col-6 col-md-3"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="entry_date" id="entry_date" value="{{ old('entry_date', $opening && $yearStart ? \Illuminate\Support\Carbon::parse($yearStart)->toDateString() : now()->toDateString()) }}" required></div>
            <div class="col-6 col-md-3"><label class="form-label">الفرع</label>
                <select class="form-select" name="branch_id" required>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', auth()->user()->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach
                </select></div>
            <div class="col-12 col-md-6"><label class="form-label">البيان</label><input class="form-control" name="description" value="{{ old('description', $opening ? 'قيد افتتاحي — أرصدة أول المدة' : '') }}" required maxlength="500" placeholder="مثال: سداد إيجار شهر يناير"></div>
            <div class="col-12 col-md-4"><label class="form-label">مرجع (اختياري)</label><input class="form-control" name="reference" value="{{ old('reference') }}" placeholder="رقم إيصال، فاتورة..."></div>
            <div class="col-12 col-md-8 d-flex align-items-end"><div class="small text-muted">سعر الدولار لتاريخ القيد: <b class="num" id="rate_label">{{ $defaultRate ?: 'غير مسجّل' }}</b> — يُستخدم تلقائياً لحسابات الدولار ويمكن تعديله في السطر.</div></div>
        </div>
    </div>

    <div id="lines"></div>
    <div class="d-flex gap-2 mb-3">
        <button type="button" class="btn btn-outline-secondary flex-grow-1" id="add"><i class="bi bi-plus-lg"></i> إضافة سطر</button>
        <x-quick-account />
    </div>

    <div class="totals-bar card p-2 px-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>مدين: <b class="num" id="td">0.000</b></div>
            <div>دائن: <b class="num" id="tc">0.000</b></div>
            <div id="diffbox">الفرق: <b class="num" id="tdiff">0.000</b></div>
            <button class="btn btn-brand ms-auto" id="submit"><i class="bi bi-check2-circle"></i> ترحيل القيد</button>
        </div>
    </div>
</form>

<template id="line-tpl">
    <div class="jline">
        <div class="d-flex gap-2 align-items-start">
            <span class="badge text-bg-light border mt-2 line-no"></span>
            <div class="flex-grow-1">
                <select class="form-select account" data-name="account_id" data-searchable="اكتب اسم الحساب أو رقمه...">
                    <option value="">— اختر الحساب —</option>
                    @foreach ($accounts as $a)
                        <option value="{{ $a->id }}" data-cur="{{ $a->isForeign() ? $a->currency_code : '' }}">{{ $a->code }} — {{ $a->name }}{{ $a->isForeign() ? ' ($)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger mt-1 remove" title="حذف السطر"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="row g-2 mt-1">
            <div class="col-6 lyd-only"><input class="form-control num debit" data-name="debit" inputmode="decimal" placeholder="مدين"></div>
            <div class="col-6 lyd-only"><input class="form-control num credit" data-name="credit" inputmode="decimal" placeholder="دائن"></div>
            <div class="col-6 col-md-4 fx-only"><input class="form-control num fx_debit" data-name="fx_debit" inputmode="decimal" placeholder="مدين $"></div>
            <div class="col-6 col-md-4 fx-only"><input class="form-control num fx_credit" data-name="fx_credit" inputmode="decimal" placeholder="دائن $"></div>
            <div class="col-6 col-md-2 fx-only"><input class="form-control num fx_rate" data-name="fx_rate" inputmode="decimal" placeholder="السعر"></div>
            <div class="col-6 col-md-2 fx-only"><div class="form-control-plaintext small num lyd-eq text-muted"></div></div>
            <div class="col-12 col-md-8"><input class="form-control form-control-sm" data-name="memo" placeholder="ملاحظة السطر (اختياري)"></div>
            <div class="col-12 col-md-4">
                <select class="form-select form-select-sm" data-name="branch_id">
                    <option value="">فرع القيد</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                </select>
            </div>
        </div>
    </div>
</template>
@push('scripts')
<script>
(() => {
    const old = @json(array_values($lines));
    let rate = @json($defaultRate);
    const box = document.getElementById('lines');
    const tpl = document.getElementById('line-tpl');
    const toNum = v => {
        v = String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '');
        const n = parseFloat(v); return isNaN(n) ? 0 : n;
    };
    const r3 = n => Math.round(n * 1000) / 1000;
    const fmt = n => r3(n).toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});

    function renumber() {
        box.querySelectorAll('.jline').forEach((el, i) => {
            el.querySelector('.line-no').textContent = i + 1;
            el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`);
        });
    }
    function syncFx(el) {
        const opt = el.querySelector('.account').selectedOptions[0];
        const isFx = !!(opt && opt.dataset.cur);
        el.classList.toggle('is-fx', isFx);
        if (isFx) {
            el.querySelector('.debit').value = ''; el.querySelector('.credit').value = '';
            const r = el.querySelector('.fx_rate'); if (!r.value) r.value = rate || '';
        } else {
            ['.fx_debit', '.fx_credit', '.fx_rate'].forEach(s => el.querySelector(s).value = '');
        }
    }
    function lineAmounts(el) {
        if (el.classList.contains('is-fx')) {
            const r = toNum(el.querySelector('.fx_rate').value);
            const d = r3(toNum(el.querySelector('.fx_debit').value) * r), c = r3(toNum(el.querySelector('.fx_credit').value) * r);
            el.querySelector('.lyd-eq').textContent = (d || c) ? '= ' + fmt(d || c) + ' د.ل' : '';
            return [d, c];
        }
        return [toNum(el.querySelector('.debit').value), toNum(el.querySelector('.credit').value)];
    }
    function totals() {
        let d = 0, c = 0;
        box.querySelectorAll('.jline').forEach(el => { const [a, b] = lineAmounts(el); d += a; c += b; });
        d = r3(d); c = r3(c);
        document.getElementById('td').textContent = fmt(d);
        document.getElementById('tc').textContent = fmt(c);
        document.getElementById('tdiff').textContent = fmt(Math.abs(d - c));
        const ok = d > 0 && d === c;
        document.getElementById('diffbox').className = ok ? 'text-success' : 'text-danger';
        document.getElementById('submit').disabled = !ok;
    }
    function addLine(data = {}) {
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelectorAll('[data-name]').forEach(inp => { if (data[inp.dataset.name] != null) inp.value = data[inp.dataset.name]; });
        box.appendChild(el);
        window.makeSearchable(el.querySelector('.account'));
        if (el.querySelector('.account').selectedOptions[0]?.dataset.cur) el.classList.add('is-fx');
        el.querySelector('.account').addEventListener('change', () => { syncFx(el); totals(); });
        el.querySelector('.remove').addEventListener('click', () => {
            if (box.children.length > 2) { el.remove(); renumber(); totals(); }
        });
        // إدخال المدين يمسح الدائن في نفس السطر والعكس
        [['.debit', '.credit'], ['.fx_debit', '.fx_credit']].forEach(([a, b]) => {
            el.querySelector(a).addEventListener('input', e => { if (e.target.value) el.querySelector(b).value = ''; });
            el.querySelector(b).addEventListener('input', e => { if (e.target.value) el.querySelector(a).value = ''; });
        });
        el.addEventListener('input', totals);
        renumber();
        return el;
    }
    document.getElementById('add').addEventListener('click', () => addLine().querySelector('.ss-wrap input').focus());
    // حساب جديد من دليل الحسابات: يُضاف لكل الأسطر ويُختار في السطر الحالي (أو أول سطر فارغ)
    let lastSel = null;
    box.addEventListener('focusin', e => { if (e.target.closest('.ss-wrap')) lastSel = e.target.closest('.ss-wrap').querySelector('.account'); });
    document.addEventListener('account-created', ({detail: a}) => {
        const mk = () => { const o = new Option(a.label, a.id); o.dataset.cur = a.cur; return o; };
        tpl.content.querySelector('.account').appendChild(mk());
        box.querySelectorAll('.account').forEach(sel => sel.appendChild(mk()));
        const target = (lastSel && box.contains(lastSel) && !lastSel.value ? lastSel : null)
            || [...box.querySelectorAll('.account')].find(sel => !sel.value) || addLine().querySelector('.account');
        target.value = a.id; target.dispatchEvent(new Event('change', {bubbles: true}));
    });
    document.getElementById('entry_date').addEventListener('change', async e => {
        const res = await fetch(@json(route('rates.lookup')) + '?date=' + e.target.value);
        const j = await res.json();
        rate = j.rate ? String(parseFloat(j.rate)) : '';
        document.getElementById('rate_label').textContent = rate ? `${rate} (${j.date})` : 'غير مسجّل';
    });
    document.getElementById('jform').addEventListener('submit', () => document.getElementById('submit').disabled = true);
    (old.length ? old : [{}, {}]).forEach(addLine);
    totals();
})();
</script>
@endpush
@endsection
