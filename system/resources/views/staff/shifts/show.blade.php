@extends('layouts.app')
@section('title', 'الوردية '.$shift->number)
@section('content')
@php
    $s = $summary ?? [];
    $manager = auth()->user()->can('shifts.manage');
    $open = $shift->isOpen();
    $pending = $shift->isPending();
    $mine = $shift->user_id === auth()->id();
    // ما يراه الموظف (غير المحاسب) من ملخص ورديته — من الإعدادات
    $see = fn ($k) => $manager || setting("handover_show_{$k}", '1') === '1';
@endphp
<x-page-header :title="'الوردية '.$shift->number">
    <a href="{{ route('shifts.index') }}" class="btn btn-light"><i class="bi bi-list"></i> الورديات</a>
    @if (! $open)<button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>@endif
    @if ($open && $mine)@can('sales.pos')<a href="{{ route('sales.create', 'pos') }}" class="btn btn-outline-secondary"><i class="bi bi-cart-check"></i> نقطة البيع</a>@endcan @endif
</x-page-header>

<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-12"><span class="badge text-bg-{{ $shift->statusColor() }}">{{ $shift->statusLabel() }}</span>
        @if ($shift->isStale())<span class="badge text-bg-danger"><i class="bi bi-exclamation-triangle"></i> لم تُسلَّم — متوقفة منذ {{ $shift->idleFor() }} ساعة</span>@endif</div>
    <div class="col-6 col-md-3"><span class="text-muted">الموظف:</span> <b>{{ $shift->user->name }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">الفرع:</span> {{ $shift->branch->name }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الخزينة:</span> {{ $shift->cashAccount->name }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الفتح:</span> <span class="num">{{ $shift->opened_at->format('Y-m-d H:i') }}</span></div>
    @if ($shift->submitted_at)<div class="col-6 col-md-3"><span class="text-muted">التسليم:</span> <span class="num">{{ $shift->submitted_at->format('Y-m-d H:i') }}</span>
        @if ($shift->declared_cash !== null) — سلّم <b class="num">{{ amount($shift->declared_cash) }}</b>@endif</div>@endif
    @if ($shift->status === 'closed')
        <div class="col-6 col-md-3"><span class="text-muted">الإقفال:</span> <span class="num">{{ $shift->closed_at?->format('Y-m-d H:i') }}</span> — {{ $shift->closer?->name }}</div>
        @if ($shift->journalEntry)<div class="col-6 col-md-3"><span class="text-muted">القيد:</span> @can('journal.view')<a href="{{ route('journal.show', $shift->journalEntry) }}" class="num">{{ $shift->journalEntry->number }}</a>@else<span class="num">{{ $shift->journalEntry->number }}</span>@endcan</div>@endif
    @endif
    @if ($shift->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $shift->notes }}</div>@endif
</div></div>

<div class="row g-3">
<div class="col-lg-7">
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4"><div class="card kpi p-3 h-100"><span class="small text-muted">الفواتير</span><div class="fs-5 fw-bold num">{{ $s['invoices'] ?? 0 }}</div></div></div>
        <div class="col-6 col-md-4"><div class="card kpi p-3 h-100"><span class="small text-muted">صافي المبيعات</span><div class="fs-5 fw-bold num">{{ money($s['sales_total'] ?? 0) }}</div>@if ((float) ($s['discount'] ?? 0))<div class="small text-muted">خصم <span class="num">{{ amount($s['discount']) }}</span></div>@endif</div></div>
        <div class="col-6 col-md-4"><div class="card kpi p-3 h-100"><span class="small text-muted">المرتجعات</span><div class="fs-5 fw-bold num text-danger">{{ money($s['returns_total'] ?? 0) }}</div><div class="small text-muted">{{ $s['returns_n'] ?? 0 }} مرتجع</div></div></div>
    </div>
    <div class="card mb-3"><div class="card-header bg-white fw-semibold">حسب طريقة الدفع</div>
        <table class="table table-sm mb-0">
            @foreach ($s['methods'] ?? [] as $mk => $m)@if ($m['n'] || $mk === 'cash')<tr><td>{{ $m['label'] }} <span class="small text-muted">({{ $m['n'] }})</span></td><td class="num text-end">{{ ! $see('cash') && in_array($mk, ['cash', 'usd', 'change'], true) ? '—' : amount($m['total']) }}</td></tr>@endif @endforeach
            @if (($s['receipts_n'] ?? 0) > 0)<tr><td>قبض من العملاء <span class="small text-muted">({{ $s['receipts_n'] }})</span></td><td class="num text-end">{{ amount($s['receipts_total']) }}</td></tr>@endif
            @if ($see('cash') && ($s['tech_paid_n'] ?? 0) > 0)<tr><td>نصيب الفنيين المصروف نقداً <span class="small text-muted">({{ $s['tech_paid_n'] }})</span></td><td class="num text-end text-danger">− {{ amount($s['tech_paid']) }}</td></tr>@endif
            @if ($see('cash'))<tr class="row-total"><td>حركة الخزينة من المبيعات (نقدي − مرتجع نقدي + قبض{{ ($s['tech_paid_n'] ?? 0) > 0 ? ' − نصيب الفنيين' : '' }})</td><td class="num text-end">{{ amount($s['box_movement'] ?? 0) }}</td></tr>@endif
            @if (($s['usd_invoices'] ?? 0) > 0)<tr><td>مبيعات بالدولار ({{ $s['usd_invoices'] }})</td><td class="num text-end">{{ number_format((float) $s['usd_sales'], 2) }} $</td></tr>@endif
            @if (($s['usd_mixed_n'] ?? 0) > 0)<tr><td>دولار مقبوض في فواتير الدينار ({{ $s['usd_mixed_n'] }})</td><td class="num text-end">{{ number_format((float) $s['usd_mixed'], 2) }} $</td></tr>@endif
        </table></div>
    @if (! empty($s['adjustments']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><i class="bi bi-pencil-square"></i> تعديلات المحاسب ومصروفات الوردية</div>
        <table class="table table-sm mb-0">
            @foreach ($s['adjustments'] as $a)<tr><td>@can('journal.view')<a href="{{ route('journal.show', $a['id']) }}" class="num">{{ $a['number'] }}</a>@else<span class="num">{{ $a['number'] }}</span>@endcan <span class="small">{{ $a['description'] }}</span></td><td class="num text-end">{{ amount($a['total']) }}</td></tr>@endforeach
        </table></div>
    @endif
    @if ($see('services') && ! empty($s['services']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><i class="bi bi-tools"></i> الخدمات</div>
        <table class="table table-sm mb-0">
            @foreach ($s['services'] as $sv)<tr><td>{{ $sv['label'] }} <span class="small text-muted">({{ $sv['n'] }})</span></td><td class="num text-end">{{ amount($sv['total']) }}</td></tr>@endforeach
            @if ($see('tech'))@foreach ($s['tech_shares'] ?? [] as $t)<tr class="small text-muted"><td>نصيب الفني {{ $t['name'] }} ({{ $t['n'] }})@if ((float) ($t['paid'] ?? 0) > 0) — صُرف نقداً <span class="num">{{ amount($t['paid']) }}</span>@endif</td><td class="num text-end">{{ amount($t['total']) }}</td></tr>@endforeach @endif
        </table></div>
    @endif
    @if ($manager && $invoices->count())
    <div class="card mb-3"><div class="card-header bg-white fw-semibold">فواتير الوردية</div><div class="table-responsive" style="max-height:360px">
        <table class="table table-sm table-hover mb-0"><thead><tr><th>الفاتورة</th><th>الزبون</th><th>الدفع</th><th class="num">القيمة</th><th></th></tr></thead>
            @foreach ($invoices as $inv)<tr><td><a href="{{ route('sales.show', $inv) }}" class="num">{{ $inv->number }}</a></td><td class="small">{{ $inv->partyName() }}</td>
                <td class="small">{{ $inv->paymentSummary() }}</td><td class="num">{{ $inv->currency_code === 'USD' ? money($inv->total, 'USD') : amount($inv->total) }}</td>
                <td>@if ($pending)@can('sales.return')<a class="btn btn-sm btn-outline-danger py-0" href="{{ route('sales-returns.create', ['invoice' => $inv->id, 'shift_id' => $shift->id]) }}">مرتجع</a>@endcan @endif</td></tr>@endforeach
        </table></div></div>
    @endif
    @if ($see('items') && ! empty($s['items']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold">الأصناف المباعة</div><div class="table-responsive" style="max-height:320px">
        <table class="table table-sm mb-0"><thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">القيمة</th></tr></thead>
            @foreach ($s['items'] as $it)<tr><td>{{ $it['name'] }}</td><td class="num">{{ $it['qty'] }}</td><td class="num">{{ amount($it['total']) }}</td></tr>@endforeach
        </table></div></div>
    @endif
</div>

<div class="col-lg-5">
    @if (! empty($s['commissions']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><i class="bi bi-percent"></i> عمولة البيع {{ $pending ? '(تقديرية حتى الإقفال)' : '' }}</div>
        <table class="table table-sm mb-0"><thead><tr><th>القاعدة</th><th class="num">المبيعات / الهدف</th><th class="num">العمولة</th></tr></thead>
            @foreach ($s['commissions'] as $c)<tr><td>{{ $c['rule'] }} <span class="small text-muted">{{ (float) $c['rate'] }}%</span></td>
                <td class="num">{{ amount($c['sales']) }} / {{ amount($c['target']) }}</td><td class="num fw-semibold">{{ amount($c['amount']) }}</td></tr>@endforeach
        </table>
        @if ($pending && ! $employee)<div class="small text-warning p-2"><i class="bi bi-exclamation-triangle"></i> المستخدم غير مربوط بموظف — لن تُسجل العمولة.</div>@endif
    </div>
    @endif

    @if ($open && ! $manager)
        {{-- الكاشير: تسليم الوردية للمحاسب --}}
        <div class="card p-3 border-primary border-opacity-25">
            <div class="fw-semibold mb-2"><i class="bi bi-box-arrow-up"></i> تسليم الوردية</div>
            <div class="small text-muted mb-2">عند نهاية دوامك سلّم النقد للمحاسب واضغط «تسليم». المحاسب يعدّه ويقفل الوردية. بيعك التالي يفتح وردية جديدة.</div>
            @include('staff.shifts._handover', ['s' => $s])
            <form method="POST" action="{{ route('shifts.submit', $shift) }}" id="submitform">@csrf
                <label class="form-label small">النقد الذي سلّمته (اختياري)</label>
                <input class="form-control num mb-2" name="declared_cash" inputmode="decimal" value="{{ old('declared_cash') }}">
                @if ($shift->usd_account_id)
                <label class="form-label small">الدولار الذي سلّمته (اختياري)</label>
                <input class="form-control num mb-2" name="declared_usd" inputmode="decimal" value="{{ old('declared_usd') }}">
                @endif
                <input class="form-control form-control-sm mb-2" name="notes" placeholder="ملاحظات للمحاسب" maxlength="500">
                <button class="btn btn-brand w-100"><i class="bi bi-box-arrow-up"></i> تسليم الوردية</button>
            </form>
        </div>
    @elseif ($pending && $manager)
        {{-- المحاسب: تعديلات الوردية ثم الإقفال --}}
        <div class="card p-3 mb-3">
            <div class="fw-semibold mb-2"><i class="bi bi-tools"></i> تعديلات قبل الإقفال</div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @can('sales.pos')<a class="btn btn-sm btn-outline-primary" href="{{ route('sales.create', ['kind' => 'pos', 'shift_id' => $shift->id]) }}"><i class="bi bi-receipt-cutoff"></i> فاتورة منسية على الوردية</a>@endcan
                @can('sales.return')<a class="btn btn-sm btn-outline-danger" href="{{ route('sales-returns.create', ['shift_id' => $shift->id]) }}"><i class="bi bi-arrow-return-left"></i> مرتجع على الوردية</a>@endcan
                @can('vouchers.payment')<a class="btn btn-sm btn-outline-secondary" href="{{ route('vouchers.create', ['type' => 'payment', 'shift_id' => $shift->id]) }}"><i class="bi bi-receipt"></i> مصروف من خزينة الوردية</a>@endcan
            </div>
            <form method="POST" action="{{ route('shifts.adjust', $shift) }}" class="border-top pt-2" id="adjustform">@csrf
                <div class="small fw-semibold mb-1">تصحيح طريقة الدفع</div>
                <div class="row g-1">
                    <div class="col-6"><select class="form-select form-select-sm" name="from"><option value="cash">سُجّل نقداً</option><option value="card">سُجّل بطاقة</option><option value="transfer">سُجّل تحويلاً</option></select></div>
                    <div class="col-6"><select class="form-select form-select-sm" name="to"><option value="card">والصحيح بطاقة</option><option value="cash">والصحيح نقداً</option><option value="transfer">والصحيح تحويل</option></select></div>
                    <div class="col-5"><input class="form-control form-control-sm num" name="amount" placeholder="المبلغ" inputmode="decimal" required></div>
                    <div class="col-7"><input class="form-control form-control-sm" name="note" placeholder="السبب / رقم الفاتورة" maxlength="200"></div>
                </div>
                <button class="btn btn-sm btn-outline-primary mt-2 w-100">تسجيل التصحيح</button>
            </form>
        </div>
        <div class="card p-3 border-primary border-opacity-25">
            <div class="fw-semibold mb-2"><i class="bi bi-calculator"></i> إقفال الوردية</div>
            <table class="table table-sm mb-2">
                @if ($s['opening_cash'] !== null && (float) $s['opening_cash'] != 0)<tr><td class="text-muted">رصيد البداية (فكة)</td><td class="num text-end">{{ amount($s['opening_cash']) }}</td></tr>@endif
                <tr class="fw-bold"><td>النقد المفروض في الخزينة (المنظومة)</td><td class="num text-end">{{ money($s['expected_cash']) }}</td></tr>
                @if ($shift->declared_cash !== null)<tr><td class="text-muted">ما صرّح به الكاشير</td><td class="num text-end">{{ amount($shift->declared_cash) }}</td></tr>@endif
                @if (($s['expected_usd'] ?? null) !== null)
                <tr class="fw-bold"><td>الدولار المفروض في خزينة الكاشير</td><td class="num text-end" id="expected-usd" data-v="{{ (float) $s['expected_usd'] }}">{{ number_format((float) $s['expected_usd'], 2) }} $</td></tr>
                @if ($shift->declared_usd !== null)<tr><td class="text-muted">الدولار الذي صرّح به</td><td class="num text-end">{{ number_format((float) $shift->declared_usd, 2) }} $</td></tr>@endif
                @endif
            </table>
            <form method="POST" action="{{ route('shifts.close', $shift) }}" id="closeform">@csrf
                <label class="form-label">النقد الفعلي الذي وجدته (د.ل)</label>
                <input class="form-control form-control-lg num mb-1" name="counted_cash" id="counted" value="{{ old('counted_cash') }}" inputmode="decimal" required>
                <div class="small mb-2" id="diffhint"></div>
                @if (($s['expected_usd'] ?? null) !== null)
                <label class="form-label">الدولار الفعلي الذي وجدته ($)</label>
                <input class="form-control num mb-1" name="counted_usd" id="counted-usd" value="{{ old('counted_usd') }}" inputmode="decimal" required>
                <div class="small mb-2" id="usdhint"></div>
                @endif
                <label class="form-label small">في حال وجود عجز يُحمَّل على</label>
                <select class="form-select form-select-sm mb-2" name="shortage_to">
                    <option value="employee">الموظف (يُخصم من مرتبه)</option>
                    <option value="expense">مصروفات المحل (عجز خزينة)</option>
                </select>
                <label class="form-label small">فكة تبقى في خزينة الكاشير (اختياري)</label>
                <input class="form-control form-control-sm num mb-2" name="float_left" value="{{ old('float_left', '0') }}" inputmode="decimal">
                <input class="form-control form-control-sm mb-2" name="notes" value="{{ old('notes') }}" placeholder="ملاحظات" maxlength="500">
                <div class="small text-muted mb-2">بعد الإقفال يُرحَّل النقد (عدا الفكة) إلى «خزينة الإيرادات» للفرع{{ ($s['expected_usd'] ?? null) !== null ? '، والدولار كاملاً إلى «خزنة الدولار الرئيسية»' : '' }}.</div>
                <button class="btn btn-brand w-100"><i class="bi bi-lock"></i> إقفال الوردية وترحيل الإيراد</button>
            </form>
        </div>
    @elseif ($shift->status === 'submitted')
        <div class="alert alert-warning"><i class="bi bi-hourglass-split"></i> سُلّمت الوردية، بانتظار إقفال المحاسب.</div>
    @else
    <div class="card p-3">
        <div class="d-flex justify-content-between"><span class="text-muted">النقد المفروض</span><b class="num">{{ money($shift->expected_cash) }}</b></div>
        <div class="d-flex justify-content-between"><span class="text-muted">النقد الفعلي</span><b class="num">{{ money($shift->counted_cash) }}</b></div>
        @php $d = (float) $shift->difference; @endphp
        <div class="d-flex justify-content-between fs-5 mt-1 {{ $d < 0 ? 'text-danger' : ($d > 0 ? 'text-success' : '') }}"><span>{{ $d < 0 ? 'عجز' : ($d > 0 ? 'زيادة' : 'مطابق') }}</span><b class="num">{{ money(abs($d)) }}</b></div>
        @if ($d < 0)<div class="small text-muted">حُمّل على: {{ $shift->shortage_to === 'expense' ? 'مصروفات المحل' : 'الموظف' }}</div>@endif
        @if ((float) $shift->commission > 0)<div class="d-flex justify-content-between mt-2"><span class="text-muted">عمولة البيع المسجلة</span><b class="num">{{ money($shift->commission) }}</b></div>@endif
        @if ((float) $shift->transferred > 0)<div class="d-flex justify-content-between mt-2"><span class="text-muted">رُحّل إلى {{ $shift->revenueAccount?->name }}</span><b class="num">{{ money($shift->transferred) }}</b></div>@endif
        @if ((float) $shift->float_left > 0)<div class="d-flex justify-content-between"><span class="text-muted">فكة بقيت في الخزينة</span><b class="num">{{ money($shift->float_left) }}</b></div>@endif
        @if ($shift->counted_usd !== null)<div class="d-flex justify-content-between"><span class="text-muted">الدولار: متوقع {{ number_format((float) $shift->expected_usd, 2) }} — معدود {{ number_format((float) $shift->counted_usd, 2) }}@if ((float) $shift->difference_usd != 0) <span class="{{ $shift->difference_usd < 0 ? 'text-danger' : 'text-success' }}">({{ $shift->difference_usd < 0 ? 'عجز' : 'زيادة' }} {{ number_format(abs((float) $shift->difference_usd), 2) }})</span>@endif</span><b class="num">{{ number_format((float) $shift->transferred_usd, 2) }} $ ← الخزنة الرئيسية</b></div>@endif
    </div>
    @endif
</div>
</div>
@push('scripts')
<script>
{ const f = document.getElementById('closeform'); if (f) f.dataset.confirm = 'إقفال الوردية وترحيل الفروقات والإيراد؟'; }
{ const f = document.getElementById('submitform'); if (f) f.dataset.confirm = 'تسليم الوردية للمحاسب؟'; }
const counted = document.getElementById('counted');
if (counted) {
    const expected = {{ $manager ? (float) ($s['expected_cash'] ?? 0) : 'null' }}; // العد الأعمى: لا يظهر للموظف في الصفحة
    const hint = document.getElementById('diffhint');
    counted.addEventListener('input', () => {
        const v = parseFloat(counted.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
        if (isNaN(v) || expected === null) { hint.textContent = ''; return; }
        const d = Math.round((v - expected) * 1000) / 1000;
        hint.className = 'small mb-2 fw-semibold ' + (d < 0 ? 'text-danger' : d > 0 ? 'text-success' : 'text-success');
        hint.textContent = d === 0 ? 'مطابق ✓' : (d < 0 ? 'عجز ' : 'زيادة ') + Math.abs(d).toFixed(3);
    });
}
const cu = document.getElementById('counted-usd'), uh = document.getElementById('usdhint');
cu?.addEventListener('input', () => {
    const v = parseFloat(cu.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
    if (isNaN(v)) { uh.textContent = ''; return; }
    const d = Math.round((v - parseFloat(document.getElementById('expected-usd').dataset.v)) * 100) / 100;
    uh.className = 'small mb-2 fw-semibold ' + (d < 0 ? 'text-danger' : 'text-success');
    uh.textContent = d === 0 ? 'مطابق ✓' : (d < 0 ? 'عجز ' : 'زيادة ') + Math.abs(d).toFixed(2) + ' $';
});
</script>
@endpush
@endsection
