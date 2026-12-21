@extends('layouts.app')
@section('title', 'تسوية البطاقات اليومية')
@section('content')
<x-page-header title="تسوية مبيعات البطاقات">
    @can('vouchers.transfer')@if ($processor)<a href="{{ route('vouchers.create', ['type' => 'transfer', 'from' => $processor->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-bank"></i> إيداع الصافي في المصرف</a>@endif @endcan
</x-page-header>
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-6">
        <div class="card p-3">
            <form class="d-flex gap-2 mb-3 flex-wrap" method="GET"><input type="date" class="form-control" name="date" value="{{ $date }}" style="max-width:200px">
                @if ($branches->count() > 1)
                <select class="form-select" name="branch" style="max-width:220px" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>ماكينة {{ $b->name }}</option>@endforeach
                    <option value="all" @selected($branchId === null)>كل الماكينات (تسوية مجمّعة)</option>
                </select>
                @endif
                <button class="btn btn-light"><i class="bi bi-arrow-repeat"></i></button></form>
            @if ($branchId)<div class="small text-muted mb-2">يشمل ما دُفع على هذه الماكينة من فواتير فرع آخر (عند تعطل ماكينته)، ولا يشمل ما دفعه هذا الفرع على ماكينة غيره.</div>@endif
            <div class="d-flex justify-content-between py-1"><span class="text-muted">مبيعات البطاقة في اليوم</span><b class="num">{{ money($p['day']) }}</b></div>
            <div class="d-flex justify-content-between py-1 border-top"><span class="text-muted">غير المسوّى حتى التاريخ (وسيط البطاقات)</span><b class="num">{{ money($p['open']) }}</b></div>
            <div class="d-flex justify-content-between py-1 border-top"><span class="text-muted">نسبة العمولة (من الإعدادات)</span><b class="num">{{ (float) $p['rate'] }}%</b></div>
            @if ((float) $p['open'] > 0)
            <form method="POST" action="{{ route('card-settlements.store') }}" class="mt-3 border-top pt-3" id="csform">@csrf
                <input type="hidden" name="settle_date" value="{{ $date }}"><input type="hidden" name="branch_id" value="{{ $branchId }}">
                <label class="form-label">الإجمالي المؤكد من كشف الجهاز / الشركة</label>
                <input class="form-control num fs-5" name="gross" id="gross" value="{{ old('gross', amount(min((float) $p['day'] > 0 ? $p['day'] : $p['open'], $p['open']))) }}" inputmode="decimal" required>
                <div class="row text-center mt-2 g-2">
                    <div class="col-6"><div class="small text-muted">العمولة</div><div class="num fw-semibold text-danger" id="fee">—</div></div>
                    <div class="col-6"><div class="small text-muted">الصافي لشركة خدمات الدفع</div><div class="num fw-semibold text-success" id="net">—</div></div>
                </div>
                <input class="form-control mt-2" name="notes" placeholder="ملاحظة (اختياري)" maxlength="255">
                <button class="btn btn-brand w-100 mt-3"><i class="bi bi-check2-circle"></i> تأكيد وترحيل التسوية</button>
            </form>
            @else
                <div class="alert alert-success mt-3 mb-0 small">لا توجد مبيعات بطاقات غير مسوّاة حتى هذا التاريخ.</div>
            @endif
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card p-3 h-100">
            <div class="fw-semibold mb-2"><i class="bi bi-diagram-3"></i> الدورة المحاسبية</div>
            <ol class="small mb-3 ps-3">
                <li>عند البيع بالبطاقة: مدين وسيط البطاقات / دائن المبيعات.</li>
                <li>نهاية اليوم بعد مطابقة كشف الجهاز: مدين عمولات البطاقات + مدين شركة خدمات الدفع (الصافي) / دائن وسيط البطاقات.</li>
                <li>عند إيداع الشركة في المصرف: سند تحويل من «{{ $processor?->name }}» إلى حساب المصرف بالصافي.</li>
            </ol>
            <div class="d-flex justify-content-between border-top pt-2"><span class="text-muted">رصيد شركة خدمات الدفع (لم يُودع بعد)</span><b class="num">{{ money($processorBalance) }}</b></div>
            @can('settings.manage')<div class="small mt-2"><a href="{{ route('settings.edit') }}">تغيير نسبة العمولة من الإعدادات</a></div>@endcan
        </div>
    </div>
</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>الرقم</th><th>اليوم</th><th>الماكينة</th><th class="num">مبيعات اليوم</th><th class="num">المؤكد</th><th class="num">النسبة</th><th class="num">العمولة</th><th class="num">الصافي</th><th>القيد</th></tr></thead>
    <tbody>
    @forelse ($list as $s)
        <tr><td class="num">{{ $s->number }}</td><td class="num">{{ $s->settle_date->format('Y-m-d') }}</td><td class="small">{{ $s->per_branch ? $s->branch?->name : 'كل الفروع' }}</td><td class="num">{{ amount($s->card_sales) }}</td><td class="num">{{ amount($s->gross) }}</td>
            <td class="num">{{ (float) $s->rate }}%</td><td class="num text-danger">{{ amount($s->fee) }}</td><td class="num fw-semibold">{{ amount($s->net) }}</td>
            <td>@if ($s->journalEntry)@can('journal.view')<a href="{{ route('journal.show', $s->journalEntry) }}" class="num">{{ $s->journalEntry->number }}</a>@else<span class="num">{{ $s->journalEntry->number }}</span>@endcan @endif</td></tr>
    @empty
        <tr><td colspan="9" class="text-center text-muted py-4">لا توجد تسويات بعد.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $list->links() }}</div>
@push('scripts')
<script>
(() => {
    const g = document.getElementById('gross'); if (!g) return;
    const rate = @json((float) $p['rate']);
    const f = n => n.toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    const calc = () => { const v = parseFloat(g.value) || 0, fee = Math.round(v * rate * 10) / 1000; document.getElementById('fee').textContent = f(fee); document.getElementById('net').textContent = f(v - fee); };
    g.addEventListener('input', calc); calc();
    document.getElementById('csform').addEventListener('submit', e => { if (!confirm('ترحيل التسوية؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
