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
<div class="alert alert-info small py-2">
    @if ($sale)
        <b>مرتجع حر:</b> أدخل كود الصنف أو امسح الباركود مباشرة. <b>أو من فاتورة:</b> اكتب رقم الفاتورة (أو IMEI الجهاز) واضغط «تحميل» فتنزل أصنافها بالكمية المتبقية للإرجاع.
        ثم اختر: <b>رد نقدي</b> من صندوق أو مصرف، أو <b>خصم من حساب العميل</b>.
    @else
        <b>مردود حر:</b> أدخل كود الصنف مباشرة واختر المورد. <b>أو من فاتورة:</b> اكتب رقم الفاتورة (أو رقم فاتورة المورد) واضغط «تحميل».
        ثم اختر: <b>خصم من حساب المورد</b>، أو <b>استرداد نقدي</b> إلى صندوق أو مصرف.
    @endif
</div>
<form method="POST" action="{{ $action }}" id="retform" autocomplete="off">
@csrf
<input type="hidden" name="{{ $invField }}" id="inv-id">
<div class="card p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label class="form-label">رقم الفاتورة <span class="text-muted small">(اختياري)</span></label>
            <div class="input-group">
                <input class="form-control num" id="inv-no" placeholder="{{ $sale ? 'PS-2026-00012 أو آخر الأرقام أو IMEI' : 'PL-2026-00003 أو رقم فاتورة المورد' }}">
                <button type="button" class="btn btn-outline-secondary" id="inv-load"><i class="bi bi-download"></i> تحميل</button>
                <button type="button" class="btn btn-outline-danger d-none" id="inv-clear" title="فك الربط"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="small mt-1" id="inv-info"></div>
        </div>
        <div class="col-6 col-md-3"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="return_date" value="{{ old('return_date', now()->toDateString()) }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">المستودع</label>
            <select class="form-select" name="warehouse_id" id="wh">@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-5"><label class="form-label">{{ $partyLabel }}</label>
            <select class="form-select" name="{{ $partyField }}" id="party">
                <option value="" data-cur="LYD">{{ $sale ? '— زبون نقدي —' : '— بدون مورد (استرداد نقدي) —' }}</option>
                @foreach ($parties as $p)<option value="{{ $p->id }}" data-cur="{{ $p->currency_code }}" @selected(old($partyField) == $p->id)>{{ $p->name }} — {{ $p->phone }}{{ $p->currency_code === 'USD' ? ' ($)' : '' }}</option>@endforeach
            </select></div>
        @if ($sale)
            <div class="col-12 col-md-4" id="cname-box"><label class="form-label">اسم الزبون <span class="text-muted small">(اختياري)</span></label><input class="form-control" name="customer_name" value="{{ old('customer_name') }}" maxlength="150"></div>
        @endif
        <div class="col-6 col-md-3 d-none" id="rate-box"><label class="form-label">سعر الصرف</label><input class="form-control num" name="fx_rate" id="rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal"></div>
        <div class="col-12 col-md-5"><label class="form-label">{{ $sale ? 'طريقة الرد' : 'الاسترداد' }}</label>
            <div class="btn-group w-100" role="group">
                <input type="radio" class="btn-check" name="refund_type" value="cash" id="rf-cash" @checked($oldRefund === 'cash')><label class="btn btn-outline-secondary" for="rf-cash"><i class="bi bi-cash"></i> {{ $sale ? 'رد نقدي' : 'استرداد نقدي' }}</label>
                <input type="radio" class="btn-check" name="refund_type" value="{{ $creditValue }}" id="rf-credit" @checked($oldRefund === $creditValue)><label class="btn btn-outline-secondary" for="rf-credit"><i class="bi bi-person-lines-fill"></i> خصم من حساب {{ $partyLabel }}</label>
            </div></div>
        <div class="col-12 col-md-4" id="acc-box"><label class="form-label">{{ $sale ? 'يُدفع من' : 'يُستلم في' }}</label>
            <select class="form-select" name="refund_account_id" id="acc">@foreach ($moneyAccounts as $a)<option value="{{ $a->id }}" @selected(old('refund_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    </div>
</div>

<div class="card p-3 mb-3 position-relative" id="search-card">
    <label class="form-label" for="search"><i class="bi bi-upc-scan"></i> أضف صنفاً: اكتب الكود أو الاسم أو امسح الباركود</label>
    <input class="form-control form-control-lg" id="search" placeholder="بحث..." autocomplete="off">
    <div class="list-group position-absolute shadow" id="results" style="z-index:20; left:1rem; right:1rem; top:100%; max-height:320px; overflow:auto"></div>
</div>

<div id="lines"></div>
<div id="empty" class="text-center text-muted py-4">لم تُضف أصناف بعد</div>

<div class="card p-3 mb-3"><label class="form-label">ملاحظات / سبب الإرجاع</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>

<div class="totals-bar card p-2 px-3">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div>القطع: <b class="num" id="cnt">0</b></div>
        <div>القيمة: <b class="num" id="sum">0</b> <span id="curlbl">د.ل</span></div>
        <button class="btn btn-brand ms-auto" id="submit" disabled><i class="bi bi-arrow-return-left"></i> ترحيل {{ $sale ? 'المرتجع' : 'المردود' }}</button>
    </div>
</div>
</form>

<template id="tpl">
    <div class="jline">
        <input type="hidden" data-name="item_id"><input type="hidden" data-name="invoice_line_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> <span class="avail"></span></div></div>
            <button type="button" class="btn btn-sm btn-outline-danger remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="row g-2 mt-1">
            <div class="col-4"><label class="small text-muted">الكمية</label><input class="form-control num qty" data-name="qty" inputmode="numeric"></div>
            <div class="col-4"><label class="small text-muted">السعر</label><input class="form-control num price" data-name="unit_price" inputmode="decimal"></div>
            <div class="col-4"><label class="small text-muted">الإجمالي</label><div class="form-control-plaintext num fw-bold line-total">0</div></div>
            <div class="col-12 imei-box d-none"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري)"></div>
        </div>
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
        cash.disabled = usd; credit.disabled = !hasParty;
        if (usd || (!cash.checked && !credit.checked && hasParty)) credit.checked = true;
        if (!hasParty) cash.checked = true;
        document.getElementById('acc-box').classList.toggle('d-none', !cash.checked);
        document.getElementById('rate-box').classList.toggle('d-none', !usd || !!invoice);
        document.getElementById('curlbl').textContent = usd ? '$' : 'د.ل';
        document.getElementById('cname-box')?.classList.toggle('d-none', hasParty);
        party.disabled = !!invoice; wh.dataset.locked = invoice ? 1 : '';
        document.getElementById('search-card').classList.toggle('d-none', !!invoice);
        update();
    }
    party.addEventListener('change', syncMode);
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
            el.querySelector('.avail').textContent = `· مباع ${data.sold} · متاح للإرجاع ${data.available}`;
            if (data.available <= 0) { q.disabled = true; q.placeholder = '0'; }
        } else if (it.qty != null) el.querySelector('.avail').textContent = '· الرصيد ' + it.qty;
        q.value = data.qty ?? (data.invoice_line_id ? '' : 1);
        el.querySelector('.price').value = data.unit_price != null ? toNum(data.unit_price) : '';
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
        invoice = d; invId.value = d.id; invNo.value = d.number;
        party.value = d.party_id || ''; wh.value = d.warehouse_id;
        if (!d.party_id || (d.cash && d.currency !== 'USD')) document.getElementById('rf-cash').checked = true; else document.getElementById('rf-credit').checked = true;
        if (d.pay_account_id && [...document.getElementById('acc').options].some(o => o.value == d.pay_account_id)) document.getElementById('acc').value = d.pay_account_id;
        box.innerHTML = '';
        d.lines.forEach(l => addLine({id: l.item_id, name: l.name, code: l.code, track_imei: l.track_imei}, {...l, imei_hint: l.imei}));
        invInfo.innerHTML = `<span class="text-success"><i class="bi bi-link-45deg"></i> مرتبط بالفاتورة <b class="num">${esc(d.number)}</b> بتاريخ <span class="num">${esc(d.date)}</span> — ${esc(d.party_name)}${d.currency === 'USD' ? ' — بالدولار @ ' + toNum(d.fx_rate) : ''}</span>. اكتب الكمية المرتجعة لكل صنف.`;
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
            <span>${esc(it.name)} <small class="text-muted">${esc(it.code)}</small></span><span class="small text-muted">رصيد ${it.qty}</span></button>`).join('')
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

    document.getElementById('retform').addEventListener('submit', e => {
        if (!confirm('ترحيل {{ $sale ? 'المرتجع' : 'المردود' }}؟ لا يمكن تعديله بعد الترحيل.')) { e.preventDefault(); return; }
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
