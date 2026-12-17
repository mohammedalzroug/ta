@extends('layouts.app')
@section('title', 'طباعة ملصقات الباركود')
@section('content')
<x-page-header title="طباعة ملصقات الباركود" />
<form method="POST" action="{{ route('labels.print') }}" target="_blank" id="lform">
@csrf
<div class="row g-3">
<div class="col-12 col-lg-8">
    <div class="card p-3">
        <div class="position-relative mb-2">
            <input class="form-control" id="lq" placeholder="ابحث بالاسم أو الكود أو امسح الباركود لإضافة صنف" autocomplete="off">
            <div class="list-group position-absolute w-100 shadow-sm d-none" id="lres" style="z-index:20"></div>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>الصنف</th><th>الباركود</th><th style="width:110px">عدد الملصقات</th><th></th></tr></thead>
            <tbody id="lrows"></tbody>
        </table></div>
        <div class="small text-muted mt-2" id="lempty">أضف الأصناف، أو افتح هذه الشاشة من فاتورة شراء لتأتي الكميات تلقائياً.</div>
    </div>
</div>
<div class="col-12 col-lg-4">
    <div class="card p-3">
        <label class="form-label">الطابعة</label>
        <select class="form-select" name="printer_id" id="lprinter">
            <option value="">مقاس يدوي</option>
            @foreach ($printers as $p)<option value="{{ $p->id }}" data-type="{{ $p->type }}" @selected($default?->id === $p->id)>{{ $p->name }} @if ($p->type === 'label')({{ $p->label_width }}×{{ $p->label_height }})@else(A4)@endif</option>@endforeach
        </select>
        <div class="row g-2 mt-1" id="lsize">
            <div class="col-6"><label class="form-label small">العرض مم</label><input class="form-control num" name="width" value="40"></div>
            <div class="col-6"><label class="form-label small">الارتفاع مم</label><input class="form-control num" name="height" value="25"></div>
        </div>
        <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="show_name" value="1" id="sn" checked><label class="form-check-label" for="sn">اسم الصنف</label></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="show_price" value="1" id="sp" checked><label class="form-check-label" for="sp">سعر البيع</label></div>
        <button class="btn btn-brand w-100 mt-3"><i class="bi bi-printer"></i> معاينة وطباعة</button>
        <div class="form-text">الصنف بدون باركود يُطبع بكوده. عرّف طابعة الملصقات ومقاسها من <a href="{{ route('printers.index') }}">الطابعات</a>.</div>
    </div>
</div>
</div>
</form>
@push('scripts')
<script>
(() => {
    const rows = document.getElementById('lrows'), q = document.getElementById('lq'), res = document.getElementById('lres'), empty = document.getElementById('lempty');
    const pr = document.getElementById('lprinter');
    const syncSize = () => document.getElementById('lsize').classList.toggle('d-none', !!pr.value);
    pr.addEventListener('change', syncSize); syncSize();
    let n = 0;
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const add = (it, qty = 1) => {
        const ex = rows.querySelector(`[data-id="${it.id}"]`);
        if (ex) { const i = ex.querySelector('.qty'); i.value = +i.value + qty; return; }
        const i = n++;
        rows.insertAdjacentHTML('beforeend', `<tr data-id="${it.id}"><td>${esc(it.name)}<div class="small text-muted num">${esc(it.code)}</div>
            <input type="hidden" name="items[${i}][id]" value="${it.id}"></td><td class="num small">${esc(it.barcode || it.code)}</td>
            <td><input class="form-control form-control-sm num qty" name="items[${i}][qty]" value="${qty}" inputmode="numeric"></td>
            <td><button type="button" class="btn btn-sm btn-light rm"><i class="bi bi-x-lg"></i></button></td></tr>`);
        empty.classList.add('d-none');
    };
    rows.addEventListener('click', e => { if (e.target.closest('.rm')) e.target.closest('tr').remove(); });
    @json($rows).forEach(r => add(r, r.qty));
    let t;
    const search = async () => {
        const term = q.value.trim(); if (!term) { res.classList.add('d-none'); return; }
        const list = await (await fetch(@json(route('items.search')) + '?q=' + encodeURIComponent(term), {headers: {Accept: 'application/json'}})).json();
        if (list.length === 1 && (list[0].barcode === term || list[0].code === term)) { add(list[0]); q.value = ''; res.classList.add('d-none'); return; }
        res.innerHTML = list.map((it, k) => `<button type="button" class="list-group-item list-group-item-action" data-k="${k}">${esc(it.name)} <span class="small text-muted num">${esc(it.code)}</span></button>`).join('') || '<div class="list-group-item text-muted">لا نتائج</div>';
        res.classList.remove('d-none');
        res.onclick = e => { const b = e.target.closest('[data-k]'); if (b) { add(list[b.dataset.k]); q.value = ''; res.classList.add('d-none'); q.focus(); } };
    };
    q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(search, 250); });
    q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(t); search(); } });
})();
</script>
@endpush
@endsection
