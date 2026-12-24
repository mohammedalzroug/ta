@extends('layouts.app')
@section('title', $label)
@section('content')
@php $canCost = auth()->user()->can('inventory.costs'); @endphp
<x-page-header :title="$label">
    @if ($type === 'opening')<a href="{{ route('stock-import.create') }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> استيراد من إكسل</a>@endif
</x-page-header>
@if ($type === 'adjustment')
    <div class="alert alert-info small py-2">اكتب <b>الكمية الفعلية</b> التي عددتها. الفائض يُقيَّد إيراداً أخرى، والعجز مصروفاً، بتكلفة الصنف. يمكنك مسح الباركود لكل قطعة: كل مسح يزيد العدد واحداً.</div>
@elseif ($type === 'damage')
    <div class="alert alert-warning small py-2"><i class="bi bi-trash3"></i> للبضاعة <b>التالفة أو المكسورة أو المنتهية</b>: تُخرج الكمية من المستودع <b>بسعر التكلفة</b>. القيد: مدين «تالف المخزون» (مصروف) / دائن المخزون. اكتب سبب التلف لكل صنف.</div>
@elseif ($type === 'transfer')
    <div class="alert alert-info small py-2">تُنقل البضاعة <b>بسعر التكلفة</b>. بين فرعين يُنشأ قيد من مخزون فرع إلى آخر، وداخل نفس الفرع تتحرك الكميات فقط.</div>
@else
    <div class="alert alert-info small py-2">للبضاعة الموجودة يوم بدء العمل بالمنظومة: الكمية وتكلفة الوحدة. القيد: مدين المخزون / دائن {{ \App\Support\OpeningCounter::account()->name }}.</div>
@endif
@if ($copy)
    <div class="alert alert-secondary small py-2"><i class="bi bi-copy"></i> منسوخ من {{ $copy['source_label'] }} — راجع الأصناف والكميات{{ $type === 'adjustment' ? ' واكتب الكميات الفعلية' : '' }} قبل الترحيل.</div>
@endif
<form method="POST" action="{{ route('stock-docs.store', $type) }}" id="docform" autocomplete="off">
    @csrf
    <div class="card p-3 mb-3">
        <div class="row g-2">
            <div class="col-6 col-md-3"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="doc_date" value="{{ old('doc_date', now()->toDateString()) }}" required></div>
            <div class="col-6 col-md-3"><label class="form-label">{{ $type === 'transfer' ? 'من مستودع' : 'المستودع' }}</label>
                <select class="form-select" name="warehouse_id" id="wh" required>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id', $copy['warehouse_id'] ?? null) == $w->id)>{{ $w->name }}</option>@endforeach
                </select></div>
            @if ($type === 'transfer')
                <div class="col-12 col-md-3"><label class="form-label">إلى مستودع</label>
                    <select class="form-select" name="to_warehouse_id" required>
                        <option value="">— اختر —</option>
                        @foreach ($allWarehouses as $w)<option value="{{ $w->id }}" @selected(old('to_warehouse_id', $copy['to_warehouse_id'] ?? null) == $w->id)>{{ $w->name }} ({{ $w->branch->name }})</option>@endforeach
                    </select></div>
            @endif
            <div class="col-12 {{ $type === 'transfer' ? 'col-md-3' : 'col-md-6' }}"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $copy['notes'] ?? '') }}" maxlength="500"></div>
        </div>
    </div>

    <div class="card p-3 mb-3 position-relative">
        <label class="form-label" for="search"><i class="bi bi-upc-scan"></i> أضف صنفاً: اكتب الاسم أو امسح الباركود</label>
        <input class="form-control form-control-lg" id="search" placeholder="بحث..." autocomplete="off">
        <div class="list-group position-absolute shadow" id="results" style="z-index:20; left:1rem; right:1rem; top:100%; max-height:320px; overflow:auto"></div>
        @if ($type === 'adjustment')
            <div class="d-flex gap-2 mt-2">
                <select class="form-select form-select-sm" id="cat"><option value="">— جرد قسم كامل —</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="loadcat">تحميل أصناف القسم</button>
            </div>
            <div class="border rounded p-2 mt-2 bg-body-tertiary">
                <div class="small fw-semibold mb-1"><i class="bi bi-file-earmark-excel text-success"></i> الجرد من ملف إكسل</div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-success" id="cnt-tpl"><i class="bi bi-download"></i> ١. تنزيل قالب الجرد</button>
                    <div class="form-check small mb-0"><input class="form-check-input" type="checkbox" id="cnt-instock" checked><label class="form-check-label" for="cnt-instock">الأصناف التي لها رصيد فقط</label></div>
                    <label class="btn btn-sm btn-success mb-0"><i class="bi bi-upload"></i> ٢. رفع الملف بعد كتابة الكميات<input type="file" id="cnt-file" accept=".xlsx,.csv" hidden></label>
                </div>
                <div class="form-text">القالب فيه أصناف المستودع (أو القسم المختار أعلاه) وكمياتها في النظام. اكتب «الكمية الفعلية» لكل صنف عددته، ثم ارفع الملف: تظهر الأصناف هنا بالعجز والفائض لتراجعها قبل الترحيل.</div>
                <div id="cnt-msg" class="small mt-1"></div>
            </div>
        @endif
    </div>

    <div id="lines"></div>
    <div id="empty" class="text-center text-muted py-4">لم تُضف أصناف بعد</div>

    <div class="totals-bar card p-2 px-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>الأصناف: <b class="num" id="cnt">0</b></div>
            <div id="sumbox" class="small"></div>
            <button class="btn btn-brand ms-auto" id="submit" disabled><i class="bi bi-check2-circle"></i> ترحيل المستند</button>
        </div>
    </div>
</form>

<template id="tpl">
    <div class="jline">
        <input type="hidden" data-name="item_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> · <span class="avail"></span></div></div>
            <button type="button" class="btn btn-sm btn-outline-danger remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="row g-2 mt-1">
            @if ($type === 'adjustment')
                <div class="col-6"><label class="small text-muted">الكمية الفعلية</label><input class="form-control num counted" data-name="counted_qty" inputmode="numeric"></div>
                <div class="col-6 d-flex align-items-end"><div class="diff fw-bold fs-5 num"></div></div>
                @if ($canCost)<div class="col-12 surplus-cost d-none"><label class="small text-muted">تكلفة وحدة الفائض</label><input class="form-control num cost" data-name="unit_cost" inputmode="decimal"></div>@endif
            @else
                <div class="col-6"><label class="small text-muted">الكمية</label><input class="form-control num qty" data-name="qty" inputmode="numeric"></div>
                @if ($type === 'opening')
                    <div class="col-6"><label class="small text-muted">تكلفة الوحدة (د.ل)</label><input class="form-control num cost" data-name="unit_cost" inputmode="decimal"></div>
                @endif
                @if ($type === 'damage')<div class="col-6"><label class="small text-muted">سبب التلف</label><input class="form-control" data-name="notes" maxlength="255" placeholder="كسر، عطل مصنعي..."></div>@endif
                <div class="col-12 imei-box d-none"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري، افصل بفاصلة لأكثر من جهاز)"></div>
            @endif
        </div>
    </div>
</template>
@push('scripts')
<script>
(() => {
    const TYPE = @json($type), CAN_COST = @json($canCost), URL = @json(route('items.search'));
    const old = @json($oldLines);
    const box = document.getElementById('lines'), tpl = document.getElementById('tpl');
    const search = document.getElementById('search'), results = document.getElementById('results'), wh = document.getElementById('wh');
    const rows = new Map(); // item_id → element
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const fmt = n => n.toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

    function renumber() {
        [...box.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`));
        document.getElementById('cnt').textContent = box.children.length;
        document.getElementById('empty').style.display = box.children.length ? 'none' : '';
        update();
    }
    function setInfo(el, it) {
        el.dataset.qty = it.qty; el.dataset.cost = it.unit_cost ?? '';
        el.querySelector('.avail').textContent = (TYPE === 'opening' ? 'الرصيد الحالي: ' : TYPE === 'adjustment' ? 'في النظام: ' : 'المتاح: ') + it.qty;
        const cost = el.querySelector('.cost');
        if (cost && TYPE === 'adjustment' && it.unit_cost) cost.placeholder = toNum(it.unit_cost).toFixed(3);
        if (cost && TYPE === 'opening' && !cost.value && it.unit_cost && toNum(it.unit_cost) > 0) cost.value = toNum(it.unit_cost).toFixed(3);
    }
    function addItem(it, data = {}) {
        if (rows.has(it.id)) { // مسح نفس الصنف مرة أخرى يزيد الكمية
            const el = rows.get(it.id), inp = el.querySelector(TYPE === 'adjustment' ? '.counted' : '.qty');
            inp.value = (parseInt(inp.value) || 0) + 1; update(); el.scrollIntoView({block: 'center'}); return;
        }
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelector('[data-name=item_id]').value = it.id;
        el.querySelector('.item-name').textContent = it.name;
        el.querySelector('.item-name').dataset.itemQuick = it.id;
        el.querySelector('.item-code').textContent = it.code;
        el.querySelectorAll('[data-name]').forEach(inp => { if (data[inp.dataset.name] != null && inp.dataset.name !== 'item_id') inp.value = data[inp.dataset.name]; });
        const qtyInp = el.querySelector(TYPE === 'adjustment' ? '.counted' : '.qty');
        if (!qtyInp.value) qtyInp.value = TYPE === 'adjustment' ? '' : 1;
        if (it.track_imei) el.querySelector('.imei-box')?.classList.remove('d-none');
        setInfo(el, it);
        el.querySelector('.remove').onclick = () => { rows.delete(it.id); el.remove(); renumber(); };
        el.addEventListener('input', update);
        box.prepend(el); rows.set(it.id, el); renumber();
        return el;
    }
    function update() {
        let total = 0, sur = 0, sho = 0, bad = false;
        for (const el of box.children) {
            const avail = parseInt(el.dataset.qty) || 0, cost = toNum(el.dataset.cost);
            if (TYPE === 'adjustment') {
                const c = el.querySelector('.counted').value, d = c === '' ? null : (parseInt(c) - avail);
                const dEl = el.querySelector('.diff');
                dEl.textContent = d === null ? '' : (d > 0 ? '+' + d : d);
                dEl.className = 'diff fw-bold fs-5 num ' + (d > 0 ? 'text-success' : d < 0 ? 'text-danger' : 'text-muted');
                el.querySelector('.surplus-cost')?.classList.toggle('d-none', !(d > 0));
                if (c === '') bad = true;
                if (d > 0) sur += d * (toNum(el.querySelector('.cost')?.value) || cost); else if (d < 0) sho += -d * cost;
            } else {
                const q = parseInt(el.querySelector('.qty').value) || 0;
                if (q <= 0) bad = true;
                const over = (TYPE === 'transfer' || TYPE === 'damage') && q > avail;
                el.querySelector('.qty').classList.toggle('is-invalid', over || q <= 0);
                if (over) bad = true;
                total += q * (TYPE === 'opening' ? toNum(el.querySelector('.cost').value) : cost);
            }
        }
        const s = document.getElementById('sumbox');
        if (CAN_COST) s.innerHTML = TYPE === 'adjustment'
            ? `فائض: <b class="num text-success">${fmt(sur)}</b> — عجز: <b class="num text-danger">${fmt(sho)}</b> <span class="text-muted">(تقديري)</span>`
            : `القيمة: <b class="num">${fmt(total)}</b>${TYPE !== 'opening' ? ' <span class="text-muted">(تقديرية)</span>' : ''}`;
        document.getElementById('submit').disabled = bad || !box.children.length;
    }
    async function fetchItems(params) {
        const r = await fetch(URL + '?' + new URLSearchParams({...params, warehouse_id: wh.value}), {headers: {Accept: 'application/json'}});
        return r.ok ? r.json() : [];
    }
    let timer, last = [];
    function show(list) {
        last = list;
        results.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-i="${i}">
            <span><span class="fw-semibold">${esc(it.name)}</span> <small class="text-muted">${esc(it.code)}</small><div class="small">${stockBadge(it.qty)}</div></span></button>`).join('')
            || (search.value.trim() ? '<div class="list-group-item text-muted small">لا توجد نتائج</div>' : '');
    }
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(search.value.trim() ? await fetchItems({q: search.value.trim()}) : []), 250); });
    search.addEventListener('keydown', async e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); clearTimeout(timer);
        const list = await fetchItems({q: search.value.trim()});
        if (list.length === 1) { addItem(list[0]); search.value = ''; show([]); } else show(list);
    });
    results.addEventListener('click', e => {
        const b = e.target.closest('[data-i]'); if (!b) return;
        addItem(last[b.dataset.i]); search.value = ''; show([]); search.focus();
    });
    document.getElementById('loadcat')?.addEventListener('click', async () => {
        const c = document.getElementById('cat').value; if (!c) return;
        (await fetchItems({category_id: c})).reverse().forEach(it => { if (!rows.has(it.id)) addItem(it); });
    });
    // ===== الجرد من إكسل =====
    document.getElementById('cnt-tpl')?.addEventListener('click', () => {
        location.href = @json(route('stock-count.template')) + '?' + new URLSearchParams({warehouse_id: wh.value, category_id: document.getElementById('cat').value, in_stock: document.getElementById('cnt-instock').checked ? 1 : 0});
    });
    document.getElementById('cnt-file')?.addEventListener('change', async e => {
        const f = e.target.files[0], msg = document.getElementById('cnt-msg'); if (!f) return;
        msg.innerHTML = '<span class="text-muted"><span class="spinner-border spinner-border-sm"></span> جارٍ قراءة الملف...</span>';
        const fd = new FormData(); fd.append('file', f);
        const r = await fetch(@json(route('stock-count.import')), {method: 'POST', body: fd, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=_token]').value}});
        e.target.value = '';
        const d = await r.json().catch(() => ({message: 'تعذرت قراءة الملف.'}));
        if (!r.ok) { msg.innerHTML = `<div class="alert alert-danger py-1 px-2 mb-0">${esc(d.errors ? Object.values(d.errors).flat().join(' ') : d.message)}</div>`; return; }
        const want = new Map(d.lines.map(l => [l.item_id, l.counted_qty]));
        const ids = [...want.keys()];
        for (let i = 0; i < ids.length; i += 400) {
            const info = await fetchItems({ids: ids.slice(i, i + 400).join(',')});
            info.slice().reverse().forEach(it => {
                const el = rows.get(it.id) || addItem(it);
                el.querySelector('.counted').value = want.get(it.id);
            });
        }
        update();
        const rowsHtml = d.errors.length ? `<div class="alert alert-warning py-1 px-2 mt-1 mb-0"><b>${d.errors.length} سطر لم يُحمّل:</b><ul class="mb-0 ps-3">${d.errors.slice(0, 30).map(x => `<li>${esc(x)}</li>`).join('')}</ul>${d.errors.length > 30 ? '…' : ''}</div>` : '';
        msg.innerHTML = `<div class="text-success"><i class="bi bi-check2-circle"></i> تم تحميل <b>${d.lines.length}</b> صنف من الملف${d.skipped ? ` — ${d.skipped} صنف بدون كمية فعلية لم يدخل` : ''}. راجع العجز والفائض ثم اضغط «ترحيل المستند».</div>` + rowsHtml;
    });
    wh.addEventListener('change', async () => {
        if (!rows.size) return;
        (await fetchItems({ids: [...rows.keys()].join(',')})).forEach(it => rows.get(it.id) && setInfo(rows.get(it.id), it));
        update();
    });
    document.getElementById('docform').dataset.confirm = 'ترحيل المستند؟ لا يمكن تعديله بعد الترحيل.';
    document.getElementById('docform').addEventListener('submit', e => {
        document.getElementById('submit').disabled = true;
    });
    // إعادة السطور بعد خطأ في الحفظ
    (async () => {
        if (!old.length) return;
        const info = new Map((await fetchItems({ids: old.map(l => l.item_id).join(',')})).map(i => [i.id, i]));
        old.slice().reverse().forEach(l => addItem(info.get(+l.item_id) || {id: +l.item_id, name: l.name, code: l.code, qty: 0, track_imei: l.track_imei}, l));
    })();
    renumber();
})();
</script>
@endpush
@endsection
