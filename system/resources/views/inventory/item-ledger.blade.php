@extends('layouts.app')
@section('title', 'دفتر أستاذ الأصناف')
@section('content')
<x-page-header title="دفتر أستاذ الأصناف">
    @if ($ledger)<button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>@endif
</x-page-header>
<div class="card p-3 mb-3 position-relative no-print">
    <label class="form-label" for="search"><i class="bi bi-upc-scan"></i> الصنف: اكتب الاسم أو امسح الباركود</label>
    <input class="form-control" id="search" placeholder="{{ $item ? $item->name : 'بحث...' }}" autocomplete="off">
    <div class="list-group position-absolute shadow" id="results" style="z-index:20; left:1rem; right:1rem; top:100%; max-height:320px; overflow:auto"></div>
</div>
@if ($ledger)
    <div class="card">
        <div class="card-header bg-white">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <div><b>{{ $item->name }}</b> <span class="text-muted small">{{ $item->code }} · {{ $item->category->name }}</span></div>
                <a href="{{ route('items.show', $item) }}" class="small no-print">كرت الصنف</a>
            </div>
            <div class="small text-muted d-none d-print-block">من {{ $f['from'] }} إلى {{ $f['to'] }}</div>
            @include('inventory._ledger-filters', ['action' => route('reports.item-ledger')])
        </div>
        @include('inventory.items._ledger', ['ledger' => $ledger, 'multiWh' => ! $f['warehouse_id'] && $warehouses->count() > 1])
    </div>
@else
    <div class="text-center text-muted py-5">اختر صنفاً لعرض دفتر أستاذه: رصيد أول المدة، ثم كل الحركات بالترتيب ولمن، والرصيد بعد كل حركة.</div>
@endif
@push('scripts')
<script>
(() => {
    const s = document.getElementById('search'), res = document.getElementById('results');
    const go = id => { const u = new URL(location.href); u.searchParams.set('item_id', id); location = u; };
    const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    let timer, last = [];
    const find = async q => (await fetch(@json(route('items.search')) + '?q=' + encodeURIComponent(q))).json();
    const show = list => { last = list; res.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action" data-i="${i}">${esc(it.name)} <small class="text-muted">${esc(it.code)}</small></button>`).join(''); };
    s.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(s.value.trim() ? await find(s.value.trim()) : []), 250); });
    s.addEventListener('keydown', async e => { if (e.key !== 'Enter') return; e.preventDefault(); const l = await find(s.value.trim()); l.length === 1 ? go(l[0].id) : show(l); });
    res.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) go(last[b.dataset.i].id); });
})();
</script>
@endpush
@endsection
