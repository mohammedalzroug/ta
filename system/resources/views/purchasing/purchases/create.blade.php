@extends('layouts.app')
@section('title', $label)
@section('content')
@php
    $import = $kind === 'import';
    $cur = $import ? '$' : 'د.ل';
    $selSupplier = old('supplier_id', request('supplier_id', ($copy['currency'] ?? null) === ($import ? 'USD' : 'LYD') ? ($copy['supplier_id'] ?? null) : null));
    $pt = old('payment_type', $selSupplier ? 'credit' : 'cash');
@endphp
<x-page-header :title="$label" />
@if ($import)
    <div class="alert alert-info small py-2">فاتورة بالدولار بسعر صرف يوم الفاتورة. تبقى <b>بضاعة في الطريق</b> ولا تدخل المخزون حتى الاستلام. بعد الحفظ أضف تكاليف الشحن (شحن، جمرك، تخليص...) ثم اضغط "استلام البضاعة" لتوزيعها على القطع حسب الكمية.</div>
@else
    <div class="alert alert-info small py-2">فاتورة بالدينار تدخل المخزون فوراً. <b>نقداً</b>: تُدفع من الصندوق أو المصرف. <b>آجل</b>: على حساب المورد مع تاريخ الاستحقاق. تكاليف الشحن (اختيارية) تُوزَّع على القطع حسب الكمية.</div>
@endif
@if ($copy)
    <div class="alert alert-secondary small py-2"><i class="bi bi-copy"></i> منسوخ من {{ $copy['source_label'] }} — راجع الأصناف والكميات والأسعار قبل الحفظ.
        @if (! empty($copy['new_items']))<div class="mt-1 text-danger"><i class="bi bi-exclamation-circle"></i> أصناف جديدة في الطلب لم تُعرَّف بعد — أضفها بزر «صنف جديد» ثم اكتب كميتها:
            <b>{{ collect($copy['new_items'])->map(fn ($n) => $n['name'].' ('.$n['qty'].')')->implode('، ') }}</b></div>@endif</div>
@endif
<form method="POST" action="{{ route('purchases.store', $kind) }}" id="docform" autocomplete="off">
    @csrf @if (! empty($copy['purchase_request_id']))<input type="hidden" name="purchase_request_id" value="{{ $copy['purchase_request_id'] }}">@endif
    <div class="card p-3 mb-3">
        <div class="row g-2">
            <div class="col-6 col-md-3"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="invoice_date" id="inv-date" value="{{ old('invoice_date', now()->toDateString()) }}" required></div>
            <div class="col-6 col-md-3"><label class="form-label">{{ $import ? 'مستودع الاستلام' : 'المستودع' }}</label>
                <select class="form-select" name="warehouse_id" id="wh" required>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id', $copy['warehouse_id'] ?? null) == $w->id)>{{ $w->name }}</option>@endforeach
                </select></div>
            @unless ($import)
                <div class="col-12 col-md-6"><label class="form-label">طريقة الدفع</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="payment_type" value="cash" id="pt-cash" @checked($pt === 'cash')><label class="btn btn-outline-secondary" for="pt-cash"><i class="bi bi-cash"></i> نقداً</label>
                        <input type="radio" class="btn-check" name="payment_type" value="credit" id="pt-credit" @checked($pt === 'credit')><label class="btn btn-outline-secondary" for="pt-credit"><i class="bi bi-hourglass-split"></i> آجل</label>
                    </div></div>
            @endunless
            <div class="col-12 col-md-6"><label class="form-label">المورد <span class="text-danger req-sup">{{ $import ? '*' : '' }}</span></label>
                <select class="form-select" name="supplier_id" id="supplier" data-days='@json($suppliers->pluck('payment_days', 'id'))'>
                    <option value="">{{ $import ? '— اختر —' : '— بدون (شراء نقدي) —' }}</option>
                    @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected($selSupplier == $s->id)>{{ $s->name }} — {{ $s->phone }}</option>@endforeach
                </select>
                @if ($suppliers->isEmpty())<div class="form-text text-danger">لا يوجد موردون {{ $import ? 'بالدولار' : 'بالدينار' }}. @can('suppliers.manage')<a href="{{ route('suppliers.create') }}">أضف مورداً</a>@endcan</div>@endif
            </div>
            @unless ($import)
                <div class="col-12 cash-only">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <label class="form-label mb-0">السداد</label>
                        <span class="small text-muted">نقداً من الصندوق، أو بطاقة / تحويل مصرفي من حساب المصرف — ويمكن الجمع بينها</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="addpay"><i class="bi bi-plus-lg"></i> دفع متعدد</button>
                    </div>
                    <div id="pays"></div>
                    <div class="small mt-1" id="paystate"></div>
                </div>
            @endunless
            <div class="col-6 col-md-3 credit-only"><label class="form-label">تاريخ الاستحقاق</label><input type="date" class="form-control" name="due_date" id="due" value="{{ old('due_date') }}"></div>
            @if ($import)
                <div class="col-6 col-md-3"><label class="form-label">سعر الصرف</label><input class="form-control num" name="fx_rate" id="rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal" required></div>
            @endif
            <div class="col-6 col-md-3"><label class="form-label">رقم فاتورة المورد</label><input class="form-control num" name="supplier_ref" value="{{ old('supplier_ref') }}" maxlength="50"></div>
            <div class="col-12 {{ $import ? 'col-md-12' : 'col-md-6' }}"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $copy['notes'] ?? '') }}" maxlength="500"></div>
        </div>
    </div>

    <div class="card p-3 mb-3 position-relative">
        <label class="form-label" for="search"><i class="bi bi-upc-scan"></i> أضف صنفاً: اكتب الاسم أو امسح الباركود</label>
        <div class="d-flex gap-2">
            <input class="form-control form-control-lg" id="search" placeholder="بحث..." autocomplete="off">
            @can('items.manage')<button type="button" class="btn btn-outline-success text-nowrap" id="ni-open" title="إضافة صنف غير موجود في المنظومة"><i class="bi bi-plus-square"></i><span class="d-none d-md-inline"> صنف جديد</span></button>@endcan
        </div>
        <div class="list-group position-absolute shadow" id="results" style="z-index:20; left:1rem; right:1rem; top:100%; max-height:320px; overflow:auto"></div>
    </div>

    <div id="lines"></div>
    <div id="empty" class="text-center text-muted py-4">لم تُضف أصناف بعد</div>

    @unless ($import)
        <div class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <b class="small"><i class="bi bi-truck"></i> تكاليف الشحن والنقل (اختياري)</b>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="addcost"><i class="bi bi-plus"></i> بند</button>
            </div>
            <div id="costs"></div>
            <div class="small text-muted">تُضاف إلى تكلفة الأصناف وتُوزَّع حسب الكمية (مثلاً 100 د.ل على 100 قطعة = دينار للقطعة).</div>
        </div>
    @endunless

    <div class="totals-bar card p-2 px-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>القطع: <b class="num" id="cnt">0</b></div>
            <div>الإجمالي: <b class="num" id="sum">0</b> {{ $cur }}</div>
            @if ($import)<div class="small text-muted">≈ <span class="num" id="sumlyd">0</span> د.ل</div>@else<div class="small text-muted" id="costbox"></div>@endif
            <button class="btn btn-brand ms-auto" id="submit" disabled><i class="bi bi-check2-circle"></i> {{ $import ? 'حفظ (في الطريق)' : 'ترحيل الفاتورة' }}</button>
        </div>
    </div>
</form>

@can('items.manage')
<div class="modal fade" id="newItem" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title"><i class="bi bi-plus-square"></i> صنف جديد</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="row g-2">
        <div class="col-12"><label class="form-label">اسم الصنف <span class="text-danger">*</span></label><input class="form-control" id="ni-name" maxlength="150"></div>
        <div class="col-7"><label class="form-label">القسم <span class="text-danger">*</span></label>
            <select class="form-select" id="ni-cat"><option value="">— اختر —</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach<option value="new">+ قسم جديد...</option></select>
            <input class="form-control mt-1 d-none" id="ni-catname" placeholder="اسم القسم الجديد" maxlength="100"></div>
        <div class="col-5"><label class="form-label">الوحدة</label><input class="form-control" id="ni-unit" value="قطعة" maxlength="20"></div>
        <div class="col-12"><label class="form-label">الباركود</label><input class="form-control num" id="ni-barcode" maxlength="64" placeholder="امسحه أو اتركه فارغاً"></div>
        <div class="col-6"><label class="form-label">سعر البيع</label><input class="form-control num" id="ni-sale" inputmode="decimal"></div>
        <div class="col-6"><label class="form-label">سعر الجملة</label><input class="form-control num" id="ni-whole" inputmode="decimal"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="ni-imei"><label class="form-check-label" for="ni-imei">هاتف بـ IMEI (رقم تسلسلي لكل جهاز)</label></div></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="ni-war" onchange="document.getElementById('ni-wbox').classList.toggle('d-none', !this.checked)"><label class="form-check-label" for="ni-war"><i class="bi bi-shield-check"></i> عليه ضمان (اختياري)</label></div>
            <div class="d-flex gap-2 mt-1 d-none" id="ni-wbox"><input class="form-control form-control-sm num" id="ni-wper" value="12" inputmode="numeric" style="max-width:90px"><select class="form-select form-select-sm" id="ni-wunit" style="max-width:110px">@foreach (\App\Models\Item::WARRANTY_UNITS as $k => [$one])<option value="{{ $k }}" @selected($k === 'month')>{{ $one }}</option>@endforeach</select></div></div>
        <div class="col-12 small text-muted">الكود يُولّد تلقائياً. تكلفة الشراء تُكتب في سطر الفاتورة. يمكن إكمال بقية البيانات والصورة لاحقاً من شاشة الأصناف.</div>
        <div class="col-12 small text-danger" id="ni-err"></div>
    </div></div>
    <div class="modal-footer"><button type="button" class="btn btn-brand" id="ni-save"><i class="bi bi-check2"></i> حفظ وإضافته للفاتورة</button></div>
</div></div></div>
@endcan

<template id="tpl">
    <div class="jline">
        <input type="hidden" data-name="item_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> · <span class="avail"></span></div></div>
            <button type="button" class="btn btn-sm btn-outline-danger remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="row g-2 mt-1">
            <div class="col-4"><label class="small text-muted">الكمية</label><input class="form-control num qty" data-name="qty" inputmode="numeric"></div>
            <div class="col-4"><label class="small text-muted">سعر الوحدة ({{ $cur }})</label><input class="form-control num price" data-name="unit_price" inputmode="decimal"></div>
            <div class="col-4"><label class="small text-muted">الإجمالي</label><div class="form-control-plaintext num fw-bold line-total">0</div></div>
            @unless ($import)
                <div class="col-6"><label class="small text-muted">سعر بيع جديد (اختياري)</label><input class="form-control form-control-sm num sale" data-name="sale_price" inputmode="decimal"></div>
            @endunless
            <div class="col-12 imei-box d-none"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري، افصل بفاصلة لأكثر من جهاز)"></div>
        </div>
    </div>
</template>
<template id="costtpl">
    <div class="row g-2 mb-2 cost-row">
        <div class="col-12 col-md-5"><input class="form-control form-control-sm" data-cname="description" placeholder="البيان (شحن، نقل...)"></div>
        <div class="col-5 col-md-2"><input class="form-control form-control-sm num camount" data-cname="amount" placeholder="المبلغ" inputmode="decimal"></div>
        <div class="col-5 col-md-4"><select class="form-select form-select-sm" data-cname="pay_account_id">@foreach ($moneyAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div class="col-2 col-md-1"><button type="button" class="btn btn-sm btn-outline-danger w-100 cremove"><i class="bi bi-x"></i></button></div>
    </div>
</template>
@push('scripts')
<script>
(() => {
    const IMPORT = @json($import), URL = @json(route('items.search'));
    const old = @json($oldLines), oldCosts = @json(old('costs', []));
    const box = document.getElementById('lines'), tpl = document.getElementById('tpl');
    const search = document.getElementById('search'), results = document.getElementById('results'), wh = document.getElementById('wh');
    const rows = new Map();
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const fmt = (n, d = IMPORT ? 2 : 3) => n.toLocaleString('en-US', {minimumFractionDigits: d, maximumFractionDigits: d});
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

    // دفعات الفاتورة النقدية
    const ACCS = @json($moneyAccounts->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values());
    const BANKS = new Set(@json($bankIds));
    const OLDPAYS = @json(array_values(old('payments', [])));
    const CUSTODIES = @json($custodies ?? []);
    const METHODS = Object.assign({cash: 'نقداً', card: 'بطاقة', transfer: 'تحويل مصرفي'}, CUSTODIES.length ? {custody: 'من عهدة'} : {});
    const pays = document.getElementById('pays');
    let invTotal = 0;
    function accOptions(method, sel) {
        const list = method === 'custody' ? CUSTODIES : ACCS.filter(a => (method === 'cash') !== BANKS.has(a.id));
        return list.map(a => `<option value="${a.id}" ${a.id == sel ? 'selected' : ''}>${esc(a.name)}</option>`).join('')
            || '<option value="">— لا يوجد ' + (method === 'cash' ? 'صندوق' : method === 'custody' ? 'حساب عهدة' : 'حساب مصرفي') + ' —</option>';
    }
    function addPay(p = {}) {
        if (!pays) return;
        const used = [...pays.querySelectorAll('.pm')].map(s => s.value);
        const method = p.method || ['cash', 'card', 'transfer'].find(m => !used.includes(m)) || 'cash';
        const el = document.createElement('div');
        el.className = 'row g-2 mb-1 ppay-row';
        el.innerHTML = `<div class="col-6 col-md-2"><select class="form-select form-select-sm pm" data-name="method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}" ${k === method ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
            <div class="col-6 col-md-4"><select class="form-select form-select-sm pa" data-name="account_id">${accOptions(method, p.account_id)}</select></div>
            <div class="col-5 col-md-2"><input class="form-control form-control-sm num pamt" data-name="amount" inputmode="decimal" placeholder="المبلغ" value="${esc(p.amount || '')}"></div>
            <div class="col-5 col-md-3"><input class="form-control form-control-sm pref" data-name="reference" maxlength="100" placeholder="رقم العملية / الحوالة" value="${esc(p.reference || '')}"></div>
            <div class="col-2 col-md-1"><button type="button" class="btn btn-sm btn-outline-danger w-100 pdel" title="حذف"><i class="bi bi-x-lg"></i></button></div>`;
        pays.appendChild(el);
        const pm = el.querySelector('.pm');
        const syncRef = () => el.querySelector('.pref').classList.toggle('invisible', pm.value === 'cash' || pm.value === 'custody');
        pm.addEventListener('change', () => { el.querySelector('.pa').innerHTML = accOptions(pm.value); syncRef(); });
        el.querySelector('.pamt').addEventListener('input', () => { el.querySelector('.pamt').dataset.auto = ''; update(); });
        el.querySelector('.pdel').addEventListener('click', () => { el.remove(); payRenumber(); update(); });
        syncRef(); payRenumber();
        return el;
    }
    function payRenumber() {
        if (!pays) return;
        [...pays.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `payments[${i}][${inp.dataset.name}]`));
        pays.querySelectorAll('.pdel').forEach(b => b.classList.toggle('invisible', pays.children.length < 2));
        payUpdate();
    }
    function payUpdate() {
        if (!pays) return true;
        const rowsEl = [...pays.children], st = document.getElementById('paystate');
        if (rowsEl.length === 1) {
            const a = rowsEl[0].querySelector('.pamt');
            a.placeholder = fmt(invTotal);
            if (a.dataset.auto !== '' || !a.value) { a.value = ''; a.dataset.auto = '1'; }
            st.innerHTML = ''; return true;
        }
        // الصف الأخير الآلي يأخذ المتبقي
        const auto = rowsEl.find(r => r.querySelector('.pamt').dataset.auto === '1');
        const others = rowsEl.filter(r => r !== auto).reduce((s, r) => s + toNum(r.querySelector('.pamt').value), 0);
        if (auto) auto.querySelector('.pamt').value = Math.max(0, invTotal - others) ? fmt(Math.max(0, invTotal - others)).replace(/,/g, '') : '';
        const paid = rowsEl.reduce((s, r) => s + toNum(r.querySelector('.pamt').value), 0), rest = Math.round((invTotal - paid) * 1000) / 1000;
        st.innerHTML = rest === 0 ? '<span class="text-success"><i class="bi bi-check-circle"></i> مجموع الدفعات يساوي الإجمالي</span>'
            : `<span class="text-danger">${rest > 0 ? 'المتبقي' : 'زيادة'}: <b class="num">${fmt(Math.abs(rest))}</b></span>`;
        return rest === 0;
    }
    document.getElementById('addpay')?.addEventListener('click', () => {
        if (pays.children.length === 1) { const a = pays.children[0].querySelector('.pamt'); if (!a.value) { a.value = fmt(invTotal).replace(/,/g, ''); } a.dataset.auto = ''; }
        const el = addPay(); el.querySelector('.pamt').dataset.auto = '1'; payUpdate(); update();
        pays.children[0].querySelector('.pamt').focus();
    });
    if (pays) { (OLDPAYS.length ? OLDPAYS : [{account_id: @json(old('pay_account_id'))}]).forEach(p => { const el = addPay(p); if (p.amount) el.querySelector('.pamt').dataset.auto = ''; }); }

    // نقداً / آجل
    const sup = document.getElementById('supplier'), due = document.getElementById('due'), date = document.getElementById('inv-date');
    const days = JSON.parse(sup.dataset.days || '{}');
    function mode() {
        const credit = IMPORT || document.getElementById('pt-credit')?.checked;
        document.querySelectorAll('.cash-only').forEach(e => e.classList.toggle('d-none', credit));
        pays?.querySelectorAll('select,input').forEach(i => i.disabled = credit);
        if (typeof update === 'function' && box) update();
        document.querySelectorAll('.credit-only').forEach(e => e.classList.toggle('d-none', !credit));
        document.querySelector('.req-sup').textContent = credit ? '*' : '';
        sup.required = credit;
        if (credit && sup.value && !due.dataset.touched) {
            const d = new Date(date.value); d.setDate(d.getDate() + (days[sup.value] ?? 30)); due.value = d.toISOString().slice(0, 10);
        }
    }
    document.querySelectorAll('[name=payment_type]').forEach(r => r.addEventListener('change', mode));
    sup.addEventListener('change', mode); due.addEventListener('input', () => due.dataset.touched = 1);
    date.addEventListener('change', async () => {
        mode();
        if (IMPORT) { const r = await (await fetch(@json(route('rates.lookup')) + '?date=' + date.value)).json(); if (r.rate) { document.getElementById('rate').value = r.rate; update(); } }
    });

    function renumber() {
        [...box.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`));
        document.getElementById('empty').style.display = box.children.length ? 'none' : '';
        update();
    }
    function setInfo(el, it) {
        el.querySelector('.avail').innerHTML = stockBadge(it.qty) + (it.sale_price ? ' · سعر البيع <span class="num">' + toNum(it.sale_price).toFixed(3) + '</span>' : '');
        const s = el.querySelector('.sale'); if (s && it.sale_price) s.placeholder = toNum(it.sale_price).toFixed(3);
        const p = el.querySelector('.price'); if (!IMPORT && p && !p.value && it.unit_cost && toNum(it.unit_cost) > 0) p.placeholder = 'آخر تكلفة ' + toNum(it.unit_cost).toFixed(3);
    }
    function addItem(it, data = {}) {
        if (rows.has(it.id) && !data.force) {
            const el = rows.get(it.id), inp = el.querySelector('.qty');
            inp.value = (parseInt(inp.value) || 0) + 1; update(); el.scrollIntoView({block: 'center'}); return;
        }
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelector('[data-name=item_id]').value = it.id;
        el.querySelector('.item-name').textContent = it.name;
        el.querySelector('.item-name').dataset.itemQuick = it.id;
        el.querySelector('.item-code').textContent = it.code;
        el.querySelectorAll('[data-name]').forEach(inp => { if (data[inp.dataset.name] != null && inp.dataset.name !== 'item_id') inp.value = data[inp.dataset.name]; });
        if (!el.querySelector('.qty').value) el.querySelector('.qty').value = 1;
        if (it.track_imei || data.imei) el.querySelector('.imei-box').classList.remove('d-none');
        setInfo(el, it);
        el.querySelector('.remove').onclick = () => { rows.delete(it.id); el.remove(); renumber(); };
        el.addEventListener('input', update);
        box.prepend(el); rows.set(it.id, el); renumber();
        if (!data.unit_price) el.querySelector('.price').focus();
        return el;
    }
    function update() {
        let total = 0, qty = 0, bad = !box.children.length;
        for (const el of box.children) {
            const q = parseInt(el.querySelector('.qty').value) || 0, p = toNum(el.querySelector('.price').value);
            el.querySelector('.qty').classList.toggle('is-invalid', q <= 0);
            if (q <= 0) bad = true;
            qty += q; total += q * p;
            el.querySelector('.line-total').textContent = fmt(q * p);
        }
        if (total <= 0) bad = true;
        document.getElementById('cnt').textContent = qty;
        document.getElementById('sum').textContent = fmt(total);
        if (IMPORT) document.getElementById('sumlyd').textContent = fmt(total * toNum(document.getElementById('rate').value), 3);
        else {
            const c = [...document.querySelectorAll('.camount')].reduce((s, i) => s + toNum(i.value), 0);
            document.getElementById('costbox').innerHTML = c > 0 && qty > 0 ? `+ شحن <span class="num">${fmt(c)}</span> (<span class="num">${fmt(c / qty)}</span> للقطعة)` : '';
        }
        invTotal = total;
        if (!IMPORT && !document.getElementById('pt-credit')?.checked && !payUpdate()) bad = true;
        document.getElementById('submit').disabled = bad;
    }
    document.getElementById('rate')?.addEventListener('input', update);

    // تكاليف الشحن (المحلية)
    const costs = document.getElementById('costs');
    function addCost(data = {}) {
        const el = document.getElementById('costtpl').content.firstElementChild.cloneNode(true);
        el.querySelectorAll('[data-cname]').forEach(i => { if (data[i.dataset.cname] != null) i.value = data[i.dataset.cname]; });
        el.querySelector('.cremove').onclick = () => { el.remove(); renameCosts(); };
        el.addEventListener('input', update);
        costs.append(el); renameCosts();
    }
    function renameCosts() { [...costs.children].forEach((el, i) => el.querySelectorAll('[data-cname]').forEach(x => x.name = `costs[${i}][${x.dataset.cname}]`)); update(); }
    document.getElementById('addcost')?.addEventListener('click', () => addCost());
    oldCosts.forEach(c => addCost(c));

    async function fetchItems(params) {
        const r = await fetch(URL + '?' + new URLSearchParams({...params, warehouse_id: wh.value}), {headers: {Accept: 'application/json'}});
        return r.ok ? r.json() : [];
    }
    let timer, last = [];
    function show(list) {
        last = list;
        results.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-i="${i}">
            <span><span class="fw-semibold">${esc(it.name)}</span> <small class="text-muted">${esc(it.code)}</small><div class="small">${stockBadge(it.qty)}</div></span></button>`).join('')
            || (search.value.trim() ? '<div class="list-group-item text-muted small d-flex justify-content-between align-items-center">لا توجد نتائج'
                + (NEW_ITEM ? ' <button type="button" class="btn btn-sm btn-success" data-new-item><i class="bi bi-plus-square"></i> إضافته كصنف جديد</button>' : '') + '</div>' : '');
    }
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(search.value.trim() ? await fetchItems({q: search.value.trim()}) : []), 250); });
    search.addEventListener('keydown', async e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); clearTimeout(timer);
        const list = await fetchItems({q: search.value.trim()});
        if (list.length === 1) { addItem(list[0]); search.value = ''; show([]); } else show(list);
    });
    // ===== صنف جديد من داخل الفاتورة =====
    const NEW_ITEM = !!document.getElementById('newItem');
    function openNewItem() {
        const t = search.value.trim(), isCode = /^[0-9]{6,}$/.test(t);
        ['ni-name', 'ni-barcode', 'ni-sale', 'ni-whole', 'ni-catname'].forEach(id => document.getElementById(id).value = '');
        document.getElementById('ni-imei').checked = false; document.getElementById('ni-err').textContent = '';
        document.getElementById('ni-war').checked = false; document.getElementById('ni-wbox').classList.add('d-none');
        document.getElementById(isCode ? 'ni-barcode' : 'ni-name').value = t;
        search.value = ''; show([]);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('newItem')).show();
        setTimeout(() => document.getElementById(isCode ? 'ni-name' : (t ? 'ni-cat' : 'ni-name')).focus(), 300);
    }
    document.getElementById('ni-open')?.addEventListener('click', openNewItem);
    document.getElementById('ni-cat')?.addEventListener('change', e => document.getElementById('ni-catname').classList.toggle('d-none', e.target.value !== 'new'));
    document.getElementById('ni-save')?.addEventListener('click', async () => {
        const cat = document.getElementById('ni-cat').value, btn = document.getElementById('ni-save'), err = document.getElementById('ni-err');
        btn.disabled = true; err.textContent = '';
        try {
            const r = await fetch(@json(route('items.quick-store')), {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=_token]').value},
                body: JSON.stringify({name: document.getElementById('ni-name').value, category_id: cat && cat !== 'new' ? cat : null, category_name: cat === 'new' ? document.getElementById('ni-catname').value : null,
                    barcode: document.getElementById('ni-barcode').value, unit: document.getElementById('ni-unit').value, sale_price: toNum(document.getElementById('ni-sale').value) || null,
                    wholesale_price: toNum(document.getElementById('ni-whole').value) || null, track_imei: document.getElementById('ni-imei').checked,
                    warranty_period: document.getElementById('ni-war').checked ? parseInt(document.getElementById('ni-wper').value) || 0 : null, warranty_unit: document.getElementById('ni-wunit').value})});
            const d = await r.json();
            if (!r.ok) { err.textContent = d.errors ? Object.values(d.errors).flat().join(' ') : (d.message || 'تعذر الحفظ'); return; }
            const catSel = document.getElementById('ni-cat');
            if (cat === 'new' && ![...catSel.options].some(x => x.value == d.category_id)) catSel.insertBefore(new Option(d.category_name, d.category_id), catSel.querySelector('[value=new]'));
            catSel.value = d.category_id; document.getElementById('ni-catname').classList.add('d-none');
            bootstrap.Modal.getInstance(document.getElementById('newItem')).hide();
            addItem(d);
        } finally { btn.disabled = false; }
    });
    results.addEventListener('click', e => {
        if (e.target.closest('[data-new-item]')) { openNewItem(); return; }
        const b = e.target.closest('[data-i]'); if (!b) return;
        addItem(last[b.dataset.i]); search.value = ''; show([]);
    });
    wh.addEventListener('change', async () => {
        if (!rows.size) return;
        (await fetchItems({ids: [...rows.keys()].join(',')})).forEach(it => rows.get(it.id) && setInfo(rows.get(it.id), it));
    });
    document.getElementById('docform').dataset.confirm = IMPORT ? 'حفظ فاتورة الاستيراد؟ ستبقى في الطريق حتى الاستلام.' : 'ترحيل الفاتورة؟ لا يمكن تعديلها بعد الترحيل.';
    document.getElementById('docform').addEventListener('submit', e => {
        document.getElementById('submit').disabled = true;
    });
    (async () => {
        if (old.length) {
            const info = new Map((await fetchItems({ids: old.map(l => l.item_id).join(',')})).map(i => [i.id, i]));
            old.slice().reverse().forEach(l => addItem(info.get(+l.item_id) || {id: +l.item_id, name: l.name, code: l.code, qty: 0, track_imei: l.track_imei}, {...l, force: true}));
        }
        mode(); renumber();
    })();
})();
</script>
@endpush
@endsection
