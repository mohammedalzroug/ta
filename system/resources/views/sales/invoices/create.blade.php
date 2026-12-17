@extends('layouts.app')
@section('title', $label)
@section('content')
@php
    $pos = $kind === 'pos';
    $canPrice = auth()->user()->can('sales.price_edit');
    $branchCash = $lydAccounts->first(fn ($a) => $a->branch_id === $defaultWarehouse?->branch_id) ?? $lydAccounts->first();
@endphp
<x-page-header :title="$pos ? 'نقطة البيع' : $label">
    @can('sales.return')<a href="{{ route('sales-returns.create') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-right"></i> مرتجع</a>@endcan
</x-page-header>
@if ($last)
    <div class="alert alert-success py-2 d-flex flex-wrap gap-2 align-items-center no-print">
        <span><i class="bi bi-check2-circle"></i> آخر فاتورة: <a href="{{ route('sales.show', $last) }}" class="num fw-bold">{{ $last->number }}</a> — <b class="num">{{ money($last->total, $last->currency_code) }}</b></span>
        <a href="{{ route('sales.receipt', $last) }}" target="_blank" class="btn btn-sm btn-success ms-auto"><i class="bi bi-printer"></i> طباعة الإيصال</a>
    </div>
@endif
@if ($copy)<div class="alert alert-secondary small py-2"><i class="bi bi-copy"></i> منسوخ من {{ $copy['source_label'] }} — الأسعار من أسعار البيع الحالية.</div>@endif

<form method="POST" action="{{ route('sales.store', $kind) }}" id="saleform" autocomplete="off">
@csrf
<input type="hidden" name="customer_id" id="cust-id" value="{{ $customer?->id }}">
<div class="card p-2 p-md-3 mb-2">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5 position-relative">
            <label class="form-label small mb-1">العميل</label>
            <div id="cust-chip" class="{{ $customer ? '' : 'd-none' }} form-control d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-check text-success"></i> <b id="cust-name">{{ $customer?->name }}</b> <span class="small text-muted" id="cust-bal"></span></span>
                <button type="button" class="btn btn-sm btn-link text-danger p-0" id="cust-clear"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="input-group {{ $customer ? 'd-none' : '' }}" id="cust-search-box">
                <input class="form-control" id="cust-q" placeholder="ابحث بالاسم أو الهاتف (فارغ = زبون نقدي)">
                @can('customers.manage')<button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#newCust" title="عميل جديد"><i class="bi bi-person-plus"></i></button>@endcan
            </div>
            <div class="list-group position-absolute shadow w-100" id="cust-results" style="z-index:30"></div>
        </div>
        <div class="col-6 col-md-3 {{ $warehouses->count() > 1 ? '' : 'd-none' }}"><label class="form-label small mb-1">المستودع</label>
            <select class="form-select" name="warehouse_id" id="wh">@foreach ($warehouses as $w)<option value="{{ $w->id }}" data-branch="{{ $w->branch_id }}" @selected(old('warehouse_id', $defaultWarehouse?->id) == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">التاريخ</label><input type="date" class="form-control" name="invoice_date" value="{{ old('invoice_date', now()->toDateString()) }}" @unless($canPrice) readonly @endunless></div>
        @unless ($pos)
            <div class="col-6 col-md-2"><label class="form-label small mb-1">العملة</label>
                <select class="form-select" name="currency_code" id="cur"><option value="LYD">دينار</option><option value="USD" @selected(old('currency_code') === 'USD')>دولار</option></select></div>
            <div class="col-6 col-md-2 d-none" id="rate-box"><label class="form-label small mb-1">سعر الصرف</label><input class="form-control num" name="fx_rate" id="rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal"></div>
        @endunless
        <div class="col-12 small" id="walkin">
            <a class="text-decoration-none" data-bs-toggle="collapse" href="#walkin-box"><i class="bi bi-person"></i> اسم وهاتف الزبون النقدي (اختياري)</a>
            <div class="collapse {{ old('customer_name') ? 'show' : '' }}" id="walkin-box"><div class="row g-2 mt-1">
                <div class="col-6"><input class="form-control form-control-sm" name="customer_name" value="{{ old('customer_name') }}" placeholder="الاسم" maxlength="150"></div>
                <div class="col-6"><input class="form-control form-control-sm num" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="الهاتف" maxlength="30"></div>
            </div></div>
        </div>
    </div>
</div>

<div class="card p-2 p-md-3 mb-2 position-relative">
    <div class="input-group input-group-lg">
        <input class="form-control" id="search" placeholder="الكود أو الاسم أو الباركود..." autocomplete="off" @if ($pos) autofocus @endif>
        <button type="button" class="btn btn-outline-secondary d-none" id="cam" title="مسح بالكاميرا"><i class="bi bi-camera"></i></button>
    </div>
    <div class="list-group position-absolute shadow" id="results" style="z-index:20; left:.5rem; right:.5rem; top:100%; max-height:320px; overflow:auto"></div>
</div>

@if ($pos && $tiles->isNotEmpty())
    <div class="pos-tiles mb-2" id="tiles">
        @foreach ($tiles as $t)
            <button type="button" class="pos-tile" data-tile='@json($t)'>
                @if ($t['image'])<img src="{{ $t['image'] }}" alt="">@else<i class="bi bi-phone"></i>@endif
                <span class="t-name">{{ $t['name'] }}</span><span class="t-price num">{{ amount($t['sale_price']) }}</span>
            </button>
        @endforeach
    </div>
@endif

<div id="lines"></div>
<div id="empty" class="text-center text-muted py-3 small">السلة فارغة — اختر صنفاً أو امسح الباركود</div>

<div class="card p-2 p-md-3 mb-2">
    <div class="d-flex justify-content-between"><span>الإجمالي قبل الخصم</span><b class="num" id="subtotal">0</b></div>
    @if ($canPrice)
        <div class="d-flex justify-content-between align-items-center mt-1"><span>خصم</span><input class="form-control form-control-sm num text-end" style="max-width:140px" name="discount" id="discount" value="{{ old('discount') }}" inputmode="decimal" placeholder="0"></div>
    @endif
    <div class="d-flex justify-content-between fs-5 mt-1"><span>الصافي</span><b class="num" id="total">0</b></div>
    <hr class="my-2">
    <div class="d-flex justify-content-between align-items-center mb-1"><b class="small">الدفع</b>
        <div class="btn-group btn-group-sm" id="quickpay">
            <button type="button" class="btn btn-outline-success" data-all="cash"><i class="bi bi-cash"></i> نقداً</button>
            <button type="button" class="btn btn-outline-primary lyd-only" data-all="card"><i class="bi bi-credit-card"></i> بطاقة</button>
            <button type="button" class="btn btn-outline-warning" data-all="credit"><i class="bi bi-hourglass-split"></i> آجل</button>
        </div>
    </div>
    <div id="payments"></div>
    <button type="button" class="btn btn-sm btn-link px-0" id="addpay"><i class="bi bi-plus"></i> دفع متعدد (أضف طريقة)</button>
    <div class="small" id="paystate"></div>
    <div class="d-flex gap-2 align-items-center mt-1 cash-tender"><span class="small text-muted">المستلم من الزبون</span><input class="form-control form-control-sm num" style="max-width:120px" id="tendered" inputmode="decimal"><span class="small" id="change"></span></div>
    <div class="mt-2"><input class="form-control form-control-sm" name="notes" value="{{ old('notes') }}" placeholder="ملاحظات (اختياري)" maxlength="500"></div>
</div>

<div class="totals-bar card p-2 px-3">
    <div class="d-flex align-items-center gap-3">
        <div>القطع <b class="num" id="cnt">0</b></div>
        <div class="fs-5 fw-bold num" id="total2">0</div>
        <button class="btn btn-brand btn-lg ms-auto" id="submit" disabled><i class="bi bi-check2-circle"></i> ترحيل</button>
    </div>
</div>
</form>

<template id="tpl">
    <div class="jline">
        <input type="hidden" data-name="item_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="flex-grow-1"><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> <span class="avail"></span></div></div>
            <div class="fw-bold num line-total">0</div>
            <button type="button" class="btn btn-sm btn-outline-danger remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="d-flex gap-2 mt-1 align-items-center">
            <div class="input-group input-group-sm" style="max-width:140px">
                <button type="button" class="btn btn-outline-secondary minus">−</button>
                <input class="form-control num text-center qty" data-name="qty" inputmode="numeric">
                <button type="button" class="btn btn-outline-secondary plus">+</button>
            </div>
            <span class="small text-muted">×</span>
            <input class="form-control form-control-sm num price" style="max-width:120px" data-name="unit_price" inputmode="decimal" @unless($canPrice) readonly tabindex="-1" @endunless>
        </div>
        <div class="imei-box d-none mt-1"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري)"></div>
    </div>
</template>
<template id="paytpl">
    <div class="d-flex gap-1 mb-1 pay-row">
        <select class="form-select form-select-sm pmethod" data-pname="method" style="max-width:120px">
            <option value="cash">نقداً</option><option value="card" class="lyd-only">بطاقة</option><option value="transfer" class="lyd-only">تحويل</option><option value="credit">آجل</option>
        </select>
        <input class="form-control form-control-sm num pamount" data-pname="amount" inputmode="decimal" placeholder="المبلغ" style="max-width:120px">
        <select class="form-select form-select-sm pacc" data-pname="account_id">
            @foreach ($lydAccounts as $a)<option value="{{ $a->id }}" data-cur="LYD" @selected($branchCash?->id === $a->id)>{{ $a->name }}</option>@endforeach
            @foreach ($usdAccounts as $a)<option value="{{ $a->id }}" data-cur="USD">{{ $a->name }}</option>@endforeach
        </select>
        <button type="button" class="btn btn-sm btn-outline-danger premove"><i class="bi bi-x"></i></button>
    </div>
</template>

@can('customers.manage')
<div class="modal fade" id="newCust" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">عميل جديد</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">الاسم</label><input class="form-control" id="nc-name"></div>
        <div class="mb-2"><label class="form-label">الهاتف <span class="text-danger">*</span></label><input class="form-control num" id="nc-phone" inputmode="tel"></div>
        @unless ($pos)<div class="mb-2"><label class="form-label">عملة الحساب</label><select class="form-select" id="nc-cur"><option value="LYD">دينار</option><option value="USD">دولار</option></select></div>@endunless
        <div class="small text-danger" id="nc-err"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-brand" id="nc-save">حفظ واختيار</button></div>
</div></div></div>
@endcan

<div class="modal fade" id="camModal" tabindex="-1"><div class="modal-dialog modal-fullscreen-sm-down"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">مسح الباركود</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-0 bg-black"><video id="camvideo" playsinline muted style="width:100%;max-height:70vh"></video></div>
</div></div></div>
@push('scripts')
<script>
(() => {
    const POS = @json($pos), CAN_PRICE = @json($canPrice), SEARCH = @json(route('items.search')), CUST = @json(route('customers.search'));
    const old = @json($oldLines), oldPays = @json(old('payments', []));
    const box = document.getElementById('lines'), tpl = document.getElementById('tpl'), wh = document.getElementById('wh');
    const search = document.getElementById('search'), results = document.getElementById('results'), payBox = document.getElementById('payments');
    const curSel = document.getElementById('cur');
    let customer = @json($customer ? ['id' => $customer->id, 'name' => $customer->name, 'currency' => $customer->currency_code] : null);
    let autoPay = true;
    const cur = () => curSel?.value || 'LYD';
    const dec = () => cur() === 'USD' ? 2 : 3;
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const fmt = n => n.toLocaleString('en-US', {minimumFractionDigits: dec(), maximumFractionDigits: dec()});
    const round = n => Math.round(n * 1000) / 1000;
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const priceOf = it => (!POS && it.wholesale_price && toNum(it.wholesale_price) > 0 ? toNum(it.wholesale_price) : toNum(it.sale_price));

    // ===== السلة =====
    function renumber() {
        [...box.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`));
        document.getElementById('empty').style.display = box.children.length ? 'none' : '';
        update();
    }
    function addItem(it, data = {}) {
        const same = [...box.children].find(el => el.querySelector('[data-name=item_id]').value == it.id);
        if (same && !data.force) { const q = same.querySelector('.qty'); q.value = (parseInt(q.value) || 0) + 1; update(); flash(same); return; }
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelector('[data-name=item_id]').value = it.id;
        el.querySelector('.item-name').textContent = it.name;
        el.querySelector('.item-name').dataset.itemQuick = it.id;
        el.querySelector('.item-code').textContent = it.code;
        if (it.qty != null) el.querySelector('.avail').textContent = '· الرصيد ' + it.qty;
        el.querySelector('.qty').value = data.qty || 1;
        const p = el.querySelector('.price');
        p.value = data.unit_price != null && data.unit_price !== '' ? toNum(data.unit_price) : (cur() === 'USD' ? '' : priceOf(it));
        if (it.track_imei || data.imei) { el.querySelector('.imei-box').classList.remove('d-none'); if (data.imei) el.querySelector('[data-name=imei]').value = data.imei; }
        el.querySelector('.remove').onclick = () => { el.remove(); renumber(); };
        el.querySelector('.minus').onclick = () => { const q = el.querySelector('.qty'); q.value = Math.max(1, (parseInt(q.value) || 1) - 1); update(); };
        el.querySelector('.plus').onclick = () => { const q = el.querySelector('.qty'); q.value = (parseInt(q.value) || 0) + 1; update(); };
        el.addEventListener('input', update);
        box.prepend(el); renumber(); flash(el);
        if (cur() === 'USD') p.focus();
    }
    const flash = el => { el.classList.add('flash'); setTimeout(() => el.classList.remove('flash'), 400); };

    function totals() {
        let sub = 0, qty = 0;
        for (const el of box.children) {
            const q = parseInt(el.querySelector('.qty').value) || 0, p = toNum(el.querySelector('.price').value);
            el.querySelector('.qty').classList.toggle('is-invalid', q <= 0);
            el.querySelector('.line-total').textContent = fmt(q * p);
            sub += q * p; qty += q;
        }
        const disc = toNum(document.getElementById('discount')?.value);
        return {sub: round(sub), qty, disc, total: round(sub - disc)};
    }
    function update() {
        const t = totals();
        document.getElementById('subtotal').textContent = fmt(t.sub);
        document.getElementById('total').textContent = document.getElementById('total2').textContent = fmt(t.total) + (cur() === 'USD' ? ' $' : ' د.ل');
        document.getElementById('cnt').textContent = t.qty;
        if (autoPay && payBox.children.length === 1) payBox.querySelector('.pamount').value = t.total > 0 ? t.total : '';
        const paid = round([...payBox.querySelectorAll('.pamount')].reduce((s, i) => s + toNum(i.value), 0));
        const credit = [...payBox.children].some(r => r.querySelector('.pmethod').value === 'credit' && toNum(r.querySelector('.pamount').value) > 0);
        const diff = round(t.total - paid);
        const st = document.getElementById('paystate');
        let ok = box.children.length > 0 && t.total > 0 && diff === 0 && t.disc >= 0 && t.disc <= t.sub && ![...box.querySelectorAll('.qty')].some(q => !(parseInt(q.value) > 0));
        st.innerHTML = diff > 0 ? `<span class="text-danger">متبقٍ <b class="num">${fmt(diff)}</b> — أضفه لطريقة دفع</span>` : diff < 0 ? `<span class="text-danger">الدفعات تزيد عن الفاتورة بـ <b class="num">${fmt(-diff)}</b></span>` : '';
        if (credit && !customer) { ok = false; st.innerHTML += '<div class="text-danger">البيع الآجل يتطلب اختيار العميل.</div>'; }
        if (credit && customer && customer.currency !== cur()) { ok = false; st.innerHTML += '<div class="text-danger">عملة حساب العميل تختلف عن عملة الفاتورة.</div>'; }
        const cashPay = [...payBox.children].filter(r => r.querySelector('.pmethod').value === 'cash').reduce((s, r) => s + toNum(r.querySelector('.pamount').value), 0);
        const tend = toNum(document.getElementById('tendered').value);
        document.getElementById('change').innerHTML = tend > 0 && cashPay > 0 ? (tend >= cashPay ? `الباقي للزبون: <b class="num text-success">${fmt(tend - cashPay)}</b>` : '<span class="text-danger">أقل من المبلغ النقدي</span>') : '';
        document.getElementById('submit').disabled = !ok;
    }
    document.getElementById('discount')?.addEventListener('input', update);
    document.getElementById('tendered').addEventListener('input', update);

    // ===== الدفع =====
    function syncPayRow(r) {
        const m = r.querySelector('.pmethod').value, acc = r.querySelector('.pacc');
        acc.classList.toggle('d-none', m !== 'cash');
        [...acc.options].forEach(o => o.hidden = o.dataset.cur !== cur());
        if (acc.selectedOptions[0]?.hidden) acc.value = [...acc.options].find(o => !o.hidden)?.value || '';
        r.querySelectorAll('.lyd-only').forEach(o => o.hidden = cur() === 'USD');
        if (cur() === 'USD' && ['card', 'transfer'].includes(m)) r.querySelector('.pmethod').value = 'cash';
    }
    function renamePays() { [...payBox.children].forEach((r, i) => { r.querySelectorAll('[data-pname]').forEach(x => x.name = `payments[${i}][${x.dataset.pname}]`); syncPayRow(r); }); update(); }
    function addPay(data = {}) {
        const r = document.getElementById('paytpl').content.firstElementChild.cloneNode(true);
        if (data.method) r.querySelector('.pmethod').value = data.method;
        if (data.amount != null) r.querySelector('.pamount').value = data.amount;
        if (data.account_id) r.querySelector('.pacc').value = data.account_id;
        r.querySelector('.premove').onclick = () => { r.remove(); if (!payBox.children.length) addPay(); renamePays(); };
        r.querySelector('.pmethod').addEventListener('change', () => { syncPayRow(r); update(); });
        r.querySelector('.pamount').addEventListener('input', () => { autoPay = false; update(); });
        payBox.append(r); renamePays();
    }
    document.getElementById('addpay').onclick = () => {
        autoPay = false;
        const t = totals(), paid = [...payBox.querySelectorAll('.pamount')].reduce((s, i) => s + toNum(i.value), 0);
        addPay({method: 'card', amount: round(t.total - paid) > 0 ? round(t.total - paid) : ''});
    };
    document.querySelectorAll('#quickpay [data-all]').forEach(b => b.onclick = () => {
        payBox.innerHTML = ''; autoPay = true; addPay({method: b.dataset.all}); update();
    });

    // ===== العملة (الجملة) =====
    curSel?.addEventListener('change', () => {
        document.getElementById('rate-box').classList.toggle('d-none', cur() !== 'USD');
        document.querySelectorAll('#quickpay .lyd-only').forEach(b => b.classList.toggle('d-none', cur() === 'USD'));
        box.querySelectorAll('.price').forEach(p => { if (cur() === 'USD') p.value = ''; });
        renamePays();
    });

    // ===== العميل =====
    const cq = document.getElementById('cust-q'), cres = document.getElementById('cust-results');
    let ctimer, clist = [];
    function setCustomer(c) {
        customer = c;
        document.getElementById('cust-id').value = c ? c.id : '';
        document.getElementById('cust-chip').classList.toggle('d-none', !c);
        document.getElementById('cust-search-box').classList.toggle('d-none', !!c);
        document.getElementById('walkin').classList.toggle('d-none', !!c);
        if (c) {
            document.getElementById('cust-name').textContent = c.name;
            document.getElementById('cust-bal').textContent = c.balance != null ? '· الرصيد ' + toNum(c.balance).toLocaleString('en-US') + (c.currency === 'USD' ? ' $' : '') : '';
            if (curSel && c.currency !== cur()) { curSel.value = c.currency; curSel.dispatchEvent(new Event('change')); }
        }
        cres.innerHTML = ''; cq.value = ''; update();
    }
    cq.addEventListener('input', () => { clearTimeout(ctimer); ctimer = setTimeout(async () => {
        if (!cq.value.trim()) { cres.innerHTML = ''; return; }
        clist = await (await fetch(CUST + '?q=' + encodeURIComponent(cq.value.trim()), {headers: {Accept: 'application/json'}})).json();
        cres.innerHTML = clist.map((c, i) => `<button type="button" class="list-group-item list-group-item-action small" data-c="${i}">${esc(c.name)} <span class="text-muted num">${esc(c.phone)}</span>${c.currency === 'USD' ? ' ($)' : ''}</button>`).join('') || '<div class="list-group-item small text-muted">لا يوجد</div>';
    }, 250); });
    cres.addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (b) setCustomer(clist[b.dataset.c]); });
    document.getElementById('cust-clear').onclick = () => setCustomer(null);
    document.getElementById('nc-save')?.addEventListener('click', async () => {
        const r = await fetch(@json(route('customers.store')), {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=_token]').value},
            body: JSON.stringify({name: document.getElementById('nc-name').value || document.getElementById('nc-phone').value, phone: document.getElementById('nc-phone').value, currency_code: document.getElementById('nc-cur')?.value || 'LYD'})});
        const d = await r.json();
        if (!r.ok) { document.getElementById('nc-err').textContent = d.message || 'تعذر الحفظ'; return; }
        setCustomer(d); bootstrap.Modal.getInstance(document.getElementById('newCust')).hide();
    });

    // ===== البحث والاختصارات =====
    async function fetchItems(params) {
        const r = await fetch(SEARCH + '?' + new URLSearchParams({...params, warehouse_id: wh.value}), {headers: {Accept: 'application/json'}});
        return r.ok ? r.json() : [];
    }
    let timer, last = [];
    function show(list) {
        last = list;
        results.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-i="${i}">
            <span>${esc(it.name)} <small class="text-muted">${esc(it.code)}</small></span><span class="small"><span class="num">${fmt(priceOf(it))}</span> · <span class="${it.qty > 0 ? 'text-muted' : 'text-danger'}">رصيد ${it.qty}</span></span></button>`).join('')
            || (search.value.trim() ? '<div class="list-group-item text-muted small">لا توجد نتائج</div>' : '');
    }
    const pick = it => { addItem(it); search.value = ''; show([]); if (POS) search.focus(); };
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(search.value.trim() ? await fetchItems({q: search.value.trim()}) : []), 250); });
    search.addEventListener('keydown', async e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); clearTimeout(timer);
        if (!search.value.trim()) return;
        const list = await fetchItems({q: search.value.trim()});
        list.length === 1 ? pick(list[0]) : show(list);
    });
    results.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) pick(last[b.dataset.i]); });
    document.querySelectorAll('[data-tile]').forEach(b => b.onclick = () => addItem(JSON.parse(b.dataset.tile)));

    // ===== الكاميرا =====
    if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
        const camBtn = document.getElementById('cam'), modalEl = document.getElementById('camModal'), video = document.getElementById('camvideo');
        camBtn.classList.remove('d-none');
        let stream, running = false;
        const detector = new BarcodeDetector();
        camBtn.onclick = async () => {
            try { stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}}); } catch (e) { alert('تعذر فتح الكاميرا: ' + e.message); return; }
            video.srcObject = stream; await video.play(); running = true;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            const loop = async () => {
                if (!running) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length) {
                        running = false; bootstrap.Modal.getInstance(modalEl).hide();
                        const list = await fetchItems({q: codes[0].rawValue});
                        list.length === 1 ? pick(list[0]) : (search.value = codes[0].rawValue, show(list));
                        return;
                    }
                } catch (e) {}
                requestAnimationFrame(loop);
            };
            loop();
        };
        modalEl.addEventListener('hidden.bs.modal', () => { running = false; stream?.getTracks().forEach(t => t.stop()); });
    }

    wh.addEventListener('change', async () => {
        if (!box.children.length) return;
        const info = new Map((await fetchItems({ids: [...box.querySelectorAll('[data-name=item_id]')].map(i => i.value).join(',')})).map(i => [String(i.id), i]));
        for (const el of box.children) { const it = info.get(el.querySelector('[data-name=item_id]').value); if (it) el.querySelector('.avail').textContent = '· الرصيد ' + it.qty; }
    });
    document.getElementById('saleform').addEventListener('submit', e => {
        if (!POS && !confirm('ترحيل فاتورة الجملة؟')) { e.preventDefault(); return; }
        document.getElementById('submit').disabled = true;
    });

    (async () => {
        if (old.length) {
            const info = new Map((await fetchItems({ids: old.map(l => l.item_id).join(',')})).map(i => [i.id, i]));
            old.slice().reverse().forEach(l => addItem(info.get(+l.item_id) || l.item, {...l, force: true}));
        }
        if (oldPays.length) { autoPay = false; oldPays.forEach(p => addPay(p)); } else addPay({method: 'cash'});
        curSel?.dispatchEvent(new Event('change'));
        renumber();
    })();
})();
</script>
@endpush
@endsection
