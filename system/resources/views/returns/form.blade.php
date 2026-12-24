@extends('layouts.app')
@section('title', $title)
@section('content')
@php
    $sale = $side === 'sale';
    $invField = $sale ? 'sales_invoice_id' : 'purchase_invoice_id';
    $partyField = $sale ? 'customer_id' : 'supplier_id';
    $partyLabel = $sale ? 'العميل' : 'المورد';
    $creditValue = $sale ? 'credit' : 'supplier';
    $oldRefund = old('refund_type');
@endphp
<x-page-header :title="$title" />
<form method="POST" action="{{ $action }}" id="retform" autocomplete="off">
@csrf
<input type="hidden" name="{{ $invField }}" id="inv-id">
@if ($shift ?? null)
<input type="hidden" name="shift_id" value="{{ $shift->id }}">
<div class="alert alert-info py-2"><i class="bi bi-door-open"></i> مرتجع على الوردية <b class="num">{{ $shift->number }}</b> ({{ $shift->user->name }}) — الرد النقدي يخرج من «{{ $shift->cashAccount->name }}». <a href="{{ route('shifts.show', $shift) }}">رجوع للوردية</a></div>
@endif

{{-- الطريقة: بدون فاتورة أو من فاتورة --}}
<div class="btn-group w-100 mb-2" role="group">
    <input type="radio" class="btn-check" name="_mode" value="free" id="mode-free" checked><label class="btn btn-outline-brand" for="mode-free"><i class="bi bi-upc-scan"></i> بكود الصنف</label>
    <input type="radio" class="btn-check" name="_mode" value="invoice" id="mode-inv"><label class="btn btn-outline-brand" for="mode-inv"><i class="bi bi-receipt"></i> من فاتورة</label>
</div>

<div class="mb-2 d-none" id="inv-box">
    <div class="input-group input-group-lg">
        <input class="form-control num" id="inv-no" placeholder="{{ $sale ? 'رقم الفاتورة أو آخره أو IMEI' : 'رقم الفاتورة أو رقم فاتورة المورد' }}" inputmode="text">
        <button type="button" class="btn btn-brand" id="inv-load"><i class="bi bi-download"></i> تحميل</button>
        <button type="button" class="btn btn-outline-danger d-none" id="inv-clear" title="فك الربط"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="small mt-1" id="inv-info"></div>
</div>

<div class="position-relative mb-2" id="search-card">
    <div class="input-group input-group-lg">
        <input class="form-control" id="search" placeholder="🔍 كود الصنف أو الاسم أو الباركود" autocomplete="off">
    </div>
    <div class="list-group position-absolute shadow w-100" id="results" style="z-index:20; top:100%; max-height:320px; overflow:auto"></div>
</div>
<div id="lines"></div>
<div id="empty" class="text-center text-muted py-3 small">لم تُضف أصناف بعد</div>

<div class="card p-2 p-md-3 mb-2">
    <label class="form-label small mb-1">{{ $partyLabel }}</label>
    <select class="form-select mb-2" name="{{ $partyField }}" id="party">
        <option value="" data-cur="LYD">{{ $sale ? 'زبون نقدي' : 'بدون مورد (استرداد نقدي)' }}</option>
        @foreach ($parties as $p)<option value="{{ $p->id }}" data-cur="{{ $p->currency_code }}" @selected(old($partyField) == $p->id)>{{ $p->name }} — {{ $p->phone }}{{ $p->currency_code === 'USD' ? ' ($)' : '' }}</option>@endforeach
    </select>
    <label class="form-label small mb-1">{{ $sale ? 'كيف يُرد المبلغ؟' : 'كيف يُسترد المبلغ؟' }}</label>
    <div class="btn-group w-100 mb-2" role="group">
        <input type="radio" class="btn-check" name="refund_type" value="cash" id="rf-cash" @checked($oldRefund === 'cash')><label class="btn btn-outline-secondary" for="rf-cash"><i class="bi bi-cash"></i> نقداً</label>
        <input type="radio" class="btn-check" name="refund_type" value="{{ $creditValue }}" id="rf-credit" @checked($oldRefund === $creditValue)><label class="btn btn-outline-secondary" for="rf-credit"><i class="bi bi-person-lines-fill"></i> من حساب {{ $partyLabel }}</label>
    </div>
    @if (! $sale || ($canPickAccount ?? true) || ($shift ?? null))
    <div id="acc-box" class="mb-2"><div class="input-group"><span class="input-group-text small">{{ $sale ? 'من' : 'إلى' }}</span>
        <select class="form-select" name="refund_account_id" id="acc">@foreach ($moneyAccounts as $a)<option value="{{ $a->id }}" @selected(old('refund_account_id') == $a->id)>{{ $a->name }}{{ isset($shiftLabels[$a->id]) ? ' — '.$shiftLabels[$a->id] : '' }}</option>@endforeach</select></div>
        @if ($sale)<div class="form-text">خزينة كاشير ورديته لم تُقفل: يُنسب المرتجع لورديته ويظهر عند إقفالها.</div>@endif</div>
    @else
    <div id="acc-box" class="mb-2 small text-muted"><i class="bi bi-wallet2"></i> يُرد المبلغ نقداً من خزينتك ضمن ورديتك.</div>
    @endif
    <div class="d-none mb-2" id="rate-box"><div class="input-group"><span class="input-group-text small">سعر الصرف</span><input class="form-control num" name="fx_rate" id="rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal"></div></div>

    <a class="small text-decoration-none text-muted" data-bs-toggle="collapse" href="#more-box"><i class="bi bi-sliders"></i> المزيد: التاريخ، المستودع{{ $sale ? '، اسم الزبون' : '' }}، السبب</a>
    <div class="collapse {{ old('notes') || old('customer_name') ? 'show' : '' }}" id="more-box"><div class="row g-2 mt-1">
        <div class="col-6"><input type="date" class="form-control form-control-sm" name="return_date" value="{{ old('return_date', now()->toDateString()) }}" required></div>
        <div class="col-6"><select class="form-select form-select-sm" name="warehouse_id" id="wh">@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        @if ($sale)<div class="col-12" id="cname-box"><input class="form-control form-control-sm" name="customer_name" value="{{ old('customer_name') }}" placeholder="اسم الزبون (اختياري)" maxlength="150"></div>@endif
        <div class="col-12"><input class="form-control form-control-sm" name="notes" value="{{ old('notes') }}" placeholder="سبب الإرجاع / ملاحظات" maxlength="500"></div>
    </div></div>
</div>

<div class="totals-bar card p-2 px-3">
    <div class="d-flex align-items-center gap-3">
        <div class="small text-muted">القطع <b class="num text-body" id="cnt">0</b></div>
        <div class="fw-bold fs-5"><span class="num" id="sum">0</span> <span id="curlbl" class="small">د.ل</span></div>
        <button class="btn btn-brand ms-auto" id="submit" disabled><i class="bi bi-arrow-return-left"></i> ترحيل {{ $sale ? 'المرتجع' : 'المردود' }}</button>
    </div>
</div>
</form>

<template id="tpl">
    <div class="jline cart-line">
        <input type="hidden" data-name="item_id"><input type="hidden" data-name="invoice_line_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> <span class="avail"></span></div></div>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="d-flex gap-2 mt-1 align-items-center">
            <input class="form-control form-control-sm num text-center qty" style="max-width:70px" data-name="qty" inputmode="numeric" placeholder="الكمية">
            <span class="small text-muted">×</span>
            <input class="form-control form-control-sm num price" style="max-width:110px" data-name="unit_price" inputmode="decimal" placeholder="السعر">
            <div class="fw-bold num line-total ms-auto">0</div>
        </div>
        <div class="imei-box d-none mt-1"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري)"></div>
        @if ($sale)<div class="form-check mt-1 small"><input class="form-check-input defect" type="checkbox" value="1" data-name="defective"><label class="form-check-label text-danger"><i class="bi bi-tools"></i> معطوب — يقرر المحاسب: إتلاف أو إرجاع للمورد أو صالح للبيع</label></div>@endif
    </div>
</template>
@push('scripts')
<script>
(() => {
    const SALE = @json($sale), LOOKUP = @json($lookupUrl), SEARCH = @json(route('items.search'));
    const preload = @json($preload), oldLines = @json(old('lines', []));
    const box = document.getElementById('lines'), tpl = document.getElementById('tpl');
    const party = document.getElementById('party'), wh = document.getElementById('wh'), search = document.getElementById('search'), results = document.getElementById('results');
    const invId = document.getElementById('inv-id'), invNo = document.getElementById('inv-no'), invInfo = document.getElementById('inv-info');
    let invoice = null, currency = 'LYD';
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const fmt = n => n.toLocaleString('en-US', {minimumFractionDigits: currency === 'USD' ? 2 : 3, maximumFractionDigits: currency === 'USD' ? 2 : 3});
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

    function syncMode() {
        currency = invoice ? invoice.currency : (party.selectedOptions[0]?.dataset.cur || 'LYD');
        const usd = currency === 'USD', hasParty = !!(invoice ? invoice.party_id : party.value);
        const cash = document.getElementById('rf-cash'), credit = document.getElementById('rf-credit');
        // مرتجع بيع بالدولار يمكن رده نقداً من خزينة دولار الكاشير؛ مردود الشراء بالدولار على حساب المورد
        cash.disabled = usd && !SALE; credit.disabled = !hasParty;
        if ((usd && !SALE) || (!cash.checked && !credit.checked && hasParty)) credit.checked = true;
        if (!hasParty) cash.checked = true;
        document.getElementById('acc-box').classList.toggle('d-none', !cash.checked || usd);
        document.getElementById('rate-box').classList.toggle('d-none', !usd || !!invoice);
        document.getElementById('curlbl').textContent = usd ? '$' : 'د.ل';
        document.getElementById('cname-box')?.classList.toggle('d-none', hasParty);
        party.disabled = !!invoice; wh.dataset.locked = invoice ? 1 : '';
        const invMode = document.getElementById('mode-inv').checked;
        document.getElementById('inv-box').classList.toggle('d-none', !invMode);
        document.getElementById('search-card').classList.toggle('d-none', invMode);
        update();
    }
    party.addEventListener('change', syncMode);
    document.querySelectorAll('[name=_mode]').forEach(r => r.addEventListener('change', () => {
        if (document.getElementById('mode-free').checked && invoice) document.getElementById('inv-clear').click();
        syncMode();
        (document.getElementById('mode-inv').checked ? invNo : search).focus();
    }));
    document.querySelectorAll('[name=refund_type]').forEach(r => r.addEventListener('change', syncMode));

    function renumber() {
        [...box.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`));
        document.getElementById('empty').style.display = box.children.length ? 'none' : '';
        update();
    }
    function addLine(it, data = {}) {
        if (!data.invoice_line_id) {
            const same = [...box.children].find(el => el.querySelector('[data-name=item_id]').value == it.id);
            if (same) { const q = same.querySelector('.qty'); q.value = (parseInt(q.value) || 0) + 1; update(); return; }
        }
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelector('[data-name=item_id]').value = it.id;
        el.querySelector('[data-name=invoice_line_id]').value = data.invoice_line_id || '';
        el.querySelector('.item-name').textContent = it.name;
        el.querySelector('.item-name').dataset.itemQuick = it.id;
        el.querySelector('.item-code').textContent = it.code;
        const q = el.querySelector('.qty');
        if (data.available != null) {
            q.dataset.max = data.available;
            el.querySelector('.avail').innerHTML = esc(`· مباع ${data.sold} · متاح للإرجاع ${data.available}`)
                + (data.warranty_until ? ` <span class="badge ${data.warranty_valid ? 'text-bg-success' : 'text-bg-danger'} fw-normal"><i class="bi bi-shield-${data.warranty_valid ? 'check' : 'x'}"></i> ${data.warranty_valid ? 'تحت الضمان' : 'انتهى الضمان'} حتى ${esc(data.warranty_until)}</span>` : '');
            if (data.available <= 0) { q.disabled = true; q.placeholder = '0'; }
        } else if (it.qty != null) el.querySelector('.avail').innerHTML = stockBadge(it.qty);
        q.value = data.qty ?? (data.invoice_line_id ? '' : 1);
        el.querySelector('.price').value = data.unit_price != null ? toNum(data.unit_price) : '';
        const dc = el.querySelector('.defect');
        if (dc) { dc.id = 'df' + Math.random().toString(36).slice(2); dc.nextElementSibling.htmlFor = dc.id; dc.checked = ['1', 1, true, 'true'].includes(data.defective); }
        if (it.track_imei || data.imei) { el.querySelector('.imei-box').classList.remove('d-none'); if (data.imei_hint) el.querySelector('[data-name=imei]').placeholder = 'IMEI: ' + data.imei_hint; }
        el.querySelector('.remove').onclick = () => { el.remove(); renumber(); };
        el.addEventListener('input', update);
        data.invoice_line_id ? box.append(el) : box.prepend(el);
        renumber();
    }
    function update() {
        let total = 0, qty = 0, ok = box.children.length > 0;
        for (const el of box.children) {
            const qi = el.querySelector('.qty'), q = parseInt(qi.value) || 0, p = toNum(el.querySelector('.price').value);
            const bad = q < 0 || (qi.dataset.max != null && q > +qi.dataset.max) || (!el.querySelector('[data-name=invoice_line_id]').value && q <= 0);
            qi.classList.toggle('is-invalid', bad); if (bad) ok = false;
            qty += Math.max(q, 0); total += Math.max(q, 0) * p;
            el.querySelector('.line-total').textContent = q ? fmt(q * p) : '';
        }
        if (qty <= 0) ok = false;
        document.getElementById('cnt').textContent = qty;
        document.getElementById('sum').textContent = fmt(total);
        document.getElementById('submit').disabled = !ok;
    }

    // تحميل فاتورة
    function applyInvoice(d) {
        invoice = d; invId.value = d.id; invNo.value = d.number; document.getElementById('mode-inv').checked = true;
        party.value = d.party_id || ''; wh.value = d.warehouse_id;
        if (!d.party_id || (d.cash && (d.currency !== 'USD' || SALE))) document.getElementById('rf-cash').checked = true; else document.getElementById('rf-credit').checked = true;
        const accSel = document.getElementById('acc'); // غير موجود لموظف المبيعات (يرد من خزينته)
        if (accSel && d.pay_account_id && [...accSel.options].some(o => o.value == d.pay_account_id)) accSel.value = d.pay_account_id;
        box.innerHTML = '';
        d.lines.forEach(l => addLine({id: l.item_id, name: l.name, code: l.code, track_imei: l.track_imei}, {...l, imei_hint: l.imei}));
        invInfo.innerHTML = `<span class="text-success"><i class="bi bi-link-45deg"></i> <b class="num">${esc(d.number)}</b> · <span class="num">${esc(d.date)}</span> · ${esc(d.party_name)}${d.currency === 'USD' ? ' · $ @ ' + toNum(d.fx_rate) : ''}</span><div class="text-muted">اكتب الكمية المرتجعة لكل صنف.</div>`;
        document.getElementById('inv-clear').classList.remove('d-none');
        syncMode();
    }
    async function loadInvoice() {
        const n = invNo.value.trim(); if (!n) return;
        const r = await fetch(LOOKUP + '?number=' + encodeURIComponent(n), {headers: {Accept: 'application/json'}});
        const d = await r.json();
        if (!r.ok) { invInfo.innerHTML = `<span class="text-danger">${esc(d.message || 'لم توجد الفاتورة')}</span>`; return; }
        applyInvoice(d);
    }
    document.getElementById('inv-load').onclick = loadInvoice;
    invNo.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); loadInvoice(); } });
    document.getElementById('inv-clear').onclick = () => {
        invoice = null; invId.value = ''; invNo.value = ''; invInfo.innerHTML = ''; box.innerHTML = '';
        document.getElementById('inv-clear').classList.add('d-none'); renumber(); syncMode();
    };

    // البحث عن الأصناف (المرتجع الحر)
    async function fetchItems(params) {
        const r = await fetch(SEARCH + '?' + new URLSearchParams({...params, warehouse_id: wh.value}), {headers: {Accept: 'application/json'}});
        return r.ok ? r.json() : [];
    }
    const defaultPrice = it => SALE ? it.sale_price : (currency === 'USD' ? null : it.unit_cost);
    let timer, last = [];
    function show(list) {
        last = list;
        results.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-i="${i}">
            <span><span class="fw-semibold">${esc(it.name)}</span> <small class="text-muted">${esc(it.code)}</small><div class="small">${stockBadge(it.qty)}</div></span></button>`).join('')
            || (search.value.trim() ? '<div class="list-group-item text-muted small">لا توجد نتائج</div>' : '');
    }
    const pick = it => { addLine(it, {unit_price: defaultPrice(it)}); search.value = ''; show([]); };
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(search.value.trim() ? await fetchItems({q: search.value.trim()}) : []), 250); });
    search.addEventListener('keydown', async e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); clearTimeout(timer);
        const list = await fetchItems({q: search.value.trim()});
        list.length === 1 ? pick(list[0]) : show(list);
    });
    results.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) pick(last[b.dataset.i]); });

    document.getElementById('retform').dataset.confirm = 'ترحيل {{ $sale ? 'المرتجع' : 'المردود' }}؟ لا يمكن تعديله بعد الترحيل.';
    document.getElementById('retform').addEventListener('submit', e => {
        party.disabled = false;
        document.getElementById('submit').disabled = true;
    });

    (async () => {
        if (preload) applyInvoice(preload);
        else if (oldLines.length) {
            const info = new Map((await fetchItems({ids: oldLines.map(l => l.item_id).filter(Boolean).join(',')})).map(i => [i.id, i]));
            oldLines.slice().reverse().forEach(l => info.get(+l.item_id) && addLine(info.get(+l.item_id), l));
        }
        syncMode(); renumber();
    })();
})();
</script>
@endpush
@endsection
