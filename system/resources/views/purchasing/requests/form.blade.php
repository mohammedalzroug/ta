@extends('layouts.app')
@section('title', $pr ? 'تعديل طلب الشراء' : 'طلب شراء جديد')
@section('content')
<x-page-header :title="$pr ? 'تعديل طلب الشراء '.$pr->number : 'طلب شراء جديد'" />
<form method="POST" action="{{ $pr ? route('purchase-requests.update', $pr) : route('purchase-requests.store') }}" autocomplete="off" id="prform">@csrf @if ($pr) @method('PUT') @endif
<div class="card p-3 mb-3"><div class="row g-2">
    <div class="col-6 col-md-3"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="request_date" value="{{ old('request_date', $pr?->request_date?->toDateString() ?? now()->toDateString()) }}" required></div>
    <div class="col-6 col-md-4"><label class="form-label">المورد (اختياري)</label><select class="form-select" name="supplier_id"><option value="">— لم يُحدد —</option>
        @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $pr?->supplier_id) == $s->id)>{{ $s->name }}{{ $s->currency_code === 'USD' ? ' ($)' : '' }}</option>@endforeach</select></div>
    <div class="col-12 col-md-5"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $pr?->notes) }}" maxlength="500"></div>
</div></div>

<div class="card p-3 mb-3">
    <div class="row g-2 mb-2">
        <div class="col-12 col-md-8 position-relative">
            <input class="form-control" id="search" placeholder="ابحث عن صنف موجود بالاسم أو الكود أو الباركود...">
            <div class="list-group position-absolute w-100 shadow-sm" id="results" style="z-index:20;max-height:320px;overflow:auto"></div>
        </div>
        <div class="col-12 col-md-4"><button type="button" class="btn btn-outline-primary w-100" id="add-new"><i class="bi bi-plus-square-dotted"></i> صنف جديد (لم نشتره من قبل)</button></div>
    </div>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>الصنف</th><th class="num" style="width:80px">الرصيد</th><th class="num" style="width:90px">الكمية</th><th class="num" style="width:120px">سعر الشراء</th>
            <th class="num" style="width:120px">سعر البيع</th><th class="num" style="width:110px">الإجمالي</th><th class="d-none d-lg-table-cell" style="width:160px">ملاحظة</th><th style="width:36px"></th></tr></thead>
        <tbody id="lines"></tbody>
        <tfoot><tr class="fw-semibold"><td colspan="2">الإجمالي التقديري</td><td class="num" id="tq">0</td><td></td><td></td><td class="num" id="tt">0.000</td><td colspan="2"></td></tr></tfoot>
    </table></div>
    <div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> سعر الشراء يُعبأ تلقائياً بآخر سعر شراء للصنف، وسعر البيع بسعره الحالي — يمكنك تعديلهما. الأصناف الجديدة تُكتب بالاسم فقط وتُعرَّف عند الشراء.</div>
</div>
<button class="btn btn-brand btn-lg"><i class="bi bi-check2-circle"></i> حفظ الطلب</button>
</form>
@push('scripts')
<script>
(() => {
    const body = document.getElementById('lines'), URL = @json(route('items.search'));
    let n = 0;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const num = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
    function total() {
        let q = 0, t = 0;
        body.querySelectorAll('tr').forEach(tr => {
            const qty = num(tr.querySelector('.qty').value), cost = num(tr.querySelector('.cost').value);
            q += qty; t += qty * cost; tr.querySelector('.lt').textContent = (qty * cost).toLocaleString('en', {minimumFractionDigits: 3, maximumFractionDigits: 3});
        });
        document.getElementById('tq').textContent = q;
        document.getElementById('tt').textContent = t.toLocaleString('en', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    }
    function add(d) {
        if (d.item_id && body.querySelector(`[data-item="${d.item_id}"]`)) { const q = body.querySelector(`[data-item="${d.item_id}"] .qty`); q.value = num(q.value) + 1; total(); return; }
        const i = n++, tr = document.createElement('tr');
        if (d.item_id) tr.dataset.item = d.item_id;
        tr.innerHTML = `<td>${d.item_id
                ? `<input type="hidden" name="lines[${i}][item_id]" value="${d.item_id}">${esc(d.name)}<div class="small text-muted num">${esc(d.code ?? '')}</div>`
                : `<input class="form-control form-control-sm" name="lines[${i}][name]" value="${esc(d.name)}" placeholder="اسم الصنف الجديد" required><span class="badge text-bg-warning mt-1">صنف جديد</span>`}</td>
            <td class="num">${d.item_id ? esc(d.stock ?? 0) : '—'}</td>
            <td><input class="form-control form-control-sm num qty" name="lines[${i}][qty]" value="${esc(d.qty ?? 1)}" inputmode="numeric"></td>
            <td><input class="form-control form-control-sm num cost" name="lines[${i}][unit_cost]" value="${d.unit_cost != null ? num(d.unit_cost) : ''}" inputmode="decimal"></td>
            <td><input class="form-control form-control-sm num" name="lines[${i}][sale_price]" value="${d.sale_price != null ? num(d.sale_price) : ''}" inputmode="decimal"></td>
            <td class="num lt">0.000</td>
            <td class="d-none d-lg-table-cell"><input class="form-control form-control-sm" name="lines[${i}][note]" value="${esc(d.note ?? '')}" maxlength="200"></td>
            <td><button type="button" class="btn btn-sm btn-link text-danger del" title="حذف"><i class="bi bi-x-lg"></i></button></td>`;
        tr.querySelector('.del').onclick = () => { tr.remove(); total(); };
        tr.querySelectorAll('input').forEach(x => x.addEventListener('input', total));
        body.appendChild(tr); total();
        if (!d.item_id) tr.querySelector('input').focus();
    }
    (@json(old('lines') ? array_values(old('lines')) : $lines)).forEach(add);

    const search = document.getElementById('search'), results = document.getElementById('results');
    let timer;
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => {
        const q = search.value.trim(); if (!q) { results.innerHTML = ''; return; }
        const list = await (await fetch(URL + '?total_stock=1&q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}})).json();
        results.innerHTML = '';
        list.forEach(it => { const a = document.createElement('button'); a.type = 'button'; a.className = 'list-group-item list-group-item-action';
            a.innerHTML = `${esc(it.name)} <span class="small text-muted num">${esc(it.code)}</span>`;
            a.onclick = () => { add({item_id: it.id, name: it.name, code: it.code, qty: 1, unit_cost: it.last_cost ?? it.unit_cost, sale_price: it.sale_price, stock: it.stock_total});
                search.value = ''; results.innerHTML = ''; search.focus(); };
            results.appendChild(a); });
        if (!list.length) results.innerHTML = '<div class="list-group-item small text-muted">لا يوجد — استعمل زر «صنف جديد» لإضافته بالاسم</div>';
    }, 250); });
    document.getElementById('add-new').onclick = () => add({name: search.value.trim(), qty: 1});
    document.getElementById('prform').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target === search) e.preventDefault(); });
})();
</script>
@endpush
@endsection
