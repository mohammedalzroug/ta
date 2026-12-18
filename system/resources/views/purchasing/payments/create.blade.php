@extends('layouts.app')
@section('title', 'سداد مورد')
@section('content')
<x-page-header title="سداد مورد" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ route('supplier-payments.store') }}" id="payform">
    @csrf
    <div class="row g-3">
        <div class="col-12"><label class="form-label">المورد</label>
            <select class="form-select" name="supplier_id" id="sup" required>
                <option value="">— اختر —</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" data-cur="{{ $s->currency_code }}" @selected(old('supplier_id', $selected?->id) == $s->id)>{{ $s->name }} ({{ $s->isForeign() ? 'دولار' : 'دينار' }})</option>@endforeach
            </select>
            @if ($selected && $balance)<div class="form-text">الرصيد المستحق: <b class="num">{{ money($balance['amount'], $selected->currency_code) }}</b>@if ($selected->isForeign()) — بالدينار <span class="num">{{ money($balance['base']) }}</span>@endif</div>@endif
        </div>
        <div class="col-6"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" required></div>
        @if ($selected && $selected->isForeign())
        <div class="col-6"><label class="form-label">المبلغ (دولار)</label><input class="form-control num" name="amount" value="{{ old('amount') }}" inputmode="decimal" required></div>
        <div class="col-12"><label class="form-label">يُدفع من</label>
            <select class="form-select" name="pay_account_id" required>
                @foreach ($usdAccounts as $a)<option value="{{ $a->id }}" @selected(old('pay_account_id') == $a->id)>{{ $a->name }} — رصيد {{ number_format($a->usd_balance, 2) }}$ @if ($a->avg_rate)@ {{ $a->avg_rate }}@endif</option>@endforeach
            </select>
            <div class="form-text">المورد بالدولار: يُدفع من خزنة الدولار. يُخصم من المورد بسعر فواتيره، ويخرج من الخزنة بمتوسط تكلفة الدولار، والفرق يُقيَّد تلقائياً في <b>فروقات أسعار الصرف</b>.</div>
        </div>
        @else
        <div class="col-12">
            <div class="d-flex align-items-center gap-2 mb-1">
                <label class="form-label mb-0">السداد (دينار)</label>
                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="addpay"><i class="bi bi-plus-lg"></i> دفع متعدد</button>
            </div>
            <div class="form-text mt-0 mb-1">نقداً من الصندوق، أو بطاقة / تحويل مصرفي من حساب المصرف. يمكن الجمع بينها، وكل دفعة تُسجَّل بسند مستقل.</div>
            <div id="pays"></div>
            <div class="small mt-1">الإجمالي: <b class="num" id="paytotal">0.000</b> د.ل</div>
        </div>
        @endif
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تسجيل السداد</button><a href="{{ url()->previous() }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => {
    const sup = document.getElementById('sup');
    sup.addEventListener('change', () => { if (sup.value) location = @json(route('supplier-payments.create')) + '?supplier_id=' + sup.value; });
    document.getElementById('payform').addEventListener('submit', e => { if (!confirm('تسجيل السداد وترحيل قيده؟')) e.preventDefault(); });
    const pays = document.getElementById('pays');
    if (!pays) return;
    const ACCS = @json($lydAccounts->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values());
    const BANKS = new Set(@json($bankIds));
    const OLD = @json(array_values(old('payments', [])));
    const METHODS = {cash: 'نقداً', card: 'بطاقة', transfer: 'تحويل مصرفي'};
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const opts = (m, sel) => ACCS.filter(a => (m === 'cash') !== BANKS.has(a.id)).map(a => `<option value="${a.id}" ${a.id == sel ? 'selected' : ''}>${esc(a.name)}</option>`).join('')
        || '<option value="">— لا يوجد ' + (m === 'cash' ? 'صندوق' : 'حساب مصرفي') + ' —</option>';
    function add(p = {}) {
        const used = [...pays.querySelectorAll('.pm')].map(s => s.value);
        const m = p.method || ['cash', 'transfer', 'card'].find(x => !used.includes(x)) || 'cash';
        const el = document.createElement('div');
        el.className = 'row g-2 mb-1';
        el.innerHTML = `<div class="col-6 col-md-3"><select class="form-select form-select-sm pm" data-name="method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}" ${k === m ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
            <div class="col-6 col-md-4"><select class="form-select form-select-sm" data-name="account_id">${opts(m, p.account_id)}</select></div>
            <div class="col-5 col-md-2"><input class="form-control form-control-sm num pamt" data-name="amount" inputmode="decimal" placeholder="المبلغ" value="${esc(p.amount || '')}" required></div>
            <div class="col-5 col-md-2"><input class="form-control form-control-sm pref" data-name="reference" maxlength="100" placeholder="رقم العملية" value="${esc(p.reference || '')}"></div>
            <div class="col-2 col-md-1"><button type="button" class="btn btn-sm btn-outline-danger w-100 pdel"><i class="bi bi-x-lg"></i></button></div>`;
        pays.appendChild(el);
        const pm = el.querySelector('.pm'), ref = () => el.querySelector('.pref').classList.toggle('invisible', pm.value === 'cash');
        pm.addEventListener('change', () => { el.querySelector('[data-name=account_id]').innerHTML = opts(pm.value); ref(); });
        el.querySelector('.pamt').addEventListener('input', sum);
        el.querySelector('.pdel').addEventListener('click', () => { el.remove(); renum(); });
        ref(); renum();
        return el;
    }
    function renum() {
        [...pays.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `payments[${i}][${inp.dataset.name}]`));
        pays.querySelectorAll('.pdel').forEach(b => b.classList.toggle('invisible', pays.children.length < 2));
        sum();
    }
    function sum() {
        const t = [...pays.querySelectorAll('.pamt')].reduce((s, i) => s + toNum(i.value), 0);
        document.getElementById('paytotal').textContent = t.toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    }
    (OLD.length ? OLD : [{}]).forEach(add);
    document.getElementById('addpay').addEventListener('click', () => add().querySelector('.pamt').focus());
})();
</script>
@endpush
@endsection
