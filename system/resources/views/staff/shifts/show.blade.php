@extends('layouts.app')
@section('title', 'الوردية '.$shift->number)
@section('content')
@php
    $s = $summary ?? [];
    $manager = auth()->user()->can('shifts.manage');
    $open = $shift->isOpen();
@endphp
<x-page-header :title="'الوردية '.$shift->number">
    <a href="{{ route('shifts.index') }}" class="btn btn-light"><i class="bi bi-list"></i> الورديات</a>
    @if (! $open)<button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>@endif
    @if ($open && $shift->user_id === auth()->id())@can('sales.pos')<a href="{{ route('sales.create', 'pos') }}" class="btn btn-outline-secondary"><i class="bi bi-cart-check"></i> نقطة البيع</a>@endcan @endif
</x-page-header>

<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-12">@if ($open)<span class="badge text-bg-success">مفتوحة</span>@else<span class="badge text-bg-secondary">مقفلة</span>@endif</div>
    <div class="col-6 col-md-3"><span class="text-muted">الموظف:</span> <b>{{ $shift->user->name }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">الفرع:</span> {{ $shift->branch->name }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الصندوق:</span> {{ $shift->cashAccount->name }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الفتح:</span> <span class="num">{{ $shift->opened_at->format('Y-m-d H:i') }}</span></div>
    @unless ($open)
        <div class="col-6 col-md-3"><span class="text-muted">الإقفال:</span> <span class="num">{{ $shift->closed_at?->format('Y-m-d H:i') }}</span> — {{ $shift->closer?->name }}</div>
        @if ($shift->journalEntry)<div class="col-6 col-md-3"><span class="text-muted">القيد:</span> @can('journal.view')<a href="{{ route('journal.show', $shift->journalEntry) }}" class="num">{{ $shift->journalEntry->number }}</a>@else<span class="num">{{ $shift->journalEntry->number }}</span>@endcan</div>@endif
        @if ($shift->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $shift->notes }}</div>@endif
    @endunless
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
            @foreach ($s['methods'] ?? [] as $m)<tr><td>{{ $m['label'] }} <span class="small text-muted">({{ $m['n'] }})</span></td><td class="num text-end">{{ amount($m['total']) }}</td></tr>@endforeach
            @if (($s['receipts_n'] ?? 0) > 0)<tr><td>قبض من العملاء <span class="small text-muted">({{ $s['receipts_n'] }})</span></td><td class="num text-end">{{ amount($s['receipts_total']) }}</td></tr>@endif
            <tr class="row-total"><td>حركة الصندوق في الوردية (نقدي − مرتجع نقدي + قبض)</td><td class="num text-end">{{ amount($s['box_movement'] ?? 0) }}</td></tr>
        </table></div>
    @if (! empty($s['services']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><i class="bi bi-tools"></i> الخدمات</div>
        <table class="table table-sm mb-0">
            @foreach ($s['services'] as $sv)<tr><td>{{ $sv['label'] }} <span class="small text-muted">({{ $sv['n'] }})</span></td><td class="num text-end">{{ amount($sv['total']) }}</td></tr>@endforeach
            @foreach ($s['tech_shares'] ?? [] as $t)<tr class="small text-muted"><td>نصيب الفني {{ $t['name'] }} ({{ $t['n'] }})</td><td class="num text-end">{{ amount($t['total']) }}</td></tr>@endforeach
        </table></div>
    @endif
    @if (! empty($s['items']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold">الأصناف المباعة</div><div class="table-responsive" style="max-height:320px">
        <table class="table table-sm mb-0"><thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">القيمة</th></tr></thead>
            @foreach ($s['items'] as $it)<tr><td>{{ $it['name'] }}</td><td class="num">{{ $it['qty'] }}</td><td class="num">{{ amount($it['total']) }}</td></tr>@endforeach
        </table></div></div>
    @endif
</div>

<div class="col-lg-5">
    @if (! empty($s['commissions']))
    <div class="card mb-3"><div class="card-header bg-white fw-semibold"><i class="bi bi-percent"></i> عمولة البيع {{ $open ? '(تقديرية حتى الإقفال)' : '' }}</div>
        <table class="table table-sm mb-0"><thead><tr><th>القاعدة</th><th class="num">المبيعات / الهدف</th><th class="num">العمولة</th></tr></thead>
            @foreach ($s['commissions'] as $c)<tr><td>{{ $c['rule'] }} <span class="small text-muted">{{ (float) $c['rate'] }}%</span></td>
                <td class="num">{{ amount($c['sales']) }} / {{ amount($c['target']) }}</td><td class="num fw-semibold">{{ amount($c['amount']) }}</td></tr>@endforeach
        </table>
        @if ($open && ! $employee)<div class="small text-warning p-2"><i class="bi bi-exclamation-triangle"></i> المستخدم غير مربوط بموظف — لن تُسجل العمولة.</div>@endif
    </div>
    @endif

    @if ($open)
    <div class="card p-3 border-primary border-opacity-25">
        <div class="fw-semibold mb-2"><i class="bi bi-calculator"></i> جرد الصندوق وإقفال الوردية</div>
        @if ($manager)<div class="small mb-2">الرصيد الدفتري لـ«{{ $shift->cashAccount->name }}» الآن: <b class="num">{{ money($s['expected_cash']) }}</b></div>
        @else<div class="small text-muted mb-2">عُدّ النقد الموجود في الصندوق كاملاً وأدخله (جرد أعمى: المنظومة تقارنه بالرصيد الدفتري).</div>@endif
        <form method="POST" action="{{ route('shifts.close', $shift) }}" id="closeform">@csrf
            <label class="form-label">النقد الموجود فعلاً (د.ل)</label>
            <input class="form-control form-control-lg num mb-2" name="counted_cash" value="{{ old('counted_cash') }}" inputmode="decimal" required>
            <label class="form-label small">في حال وجود عجز يُحمَّل على</label>
            <select class="form-select form-select-sm mb-2" name="shortage_to">
                <option value="employee">الموظف (يُخصم من مرتبه)</option>
                @if ($manager)<option value="expense">مصروفات المحل (عجز خزينة)</option>@endif
            </select>
            <input class="form-control form-control-sm mb-2" name="notes" value="{{ old('notes') }}" placeholder="ملاحظات" maxlength="500">
            <button class="btn btn-brand w-100"><i class="bi bi-lock"></i> إقفال الوردية</button>
        </form>
    </div>
    @else
    <div class="card p-3">
        <div class="d-flex justify-content-between"><span class="text-muted">الرصيد الدفتري</span><b class="num">{{ money($shift->expected_cash) }}</b></div>
        <div class="d-flex justify-content-between"><span class="text-muted">النقد الفعلي</span><b class="num">{{ money($shift->counted_cash) }}</b></div>
        @php $d = (float) $shift->difference; @endphp
        <div class="d-flex justify-content-between fs-5 mt-1 {{ $d < 0 ? 'text-danger' : ($d > 0 ? 'text-success' : '') }}"><span>{{ $d < 0 ? 'عجز' : ($d > 0 ? 'زيادة' : 'مطابق') }}</span><b class="num">{{ money(abs($d)) }}</b></div>
        @if ($d < 0)<div class="small text-muted">حُمّل على: {{ $shift->shortage_to === 'expense' ? 'مصروفات المحل' : 'الموظف' }}</div>@endif
        @if ((float) $shift->commission > 0)<div class="d-flex justify-content-between mt-2"><span class="text-muted">عمولة البيع المسجلة</span><b class="num">{{ money($shift->commission) }}</b></div>@endif
    </div>
    @endif
</div>
</div>
@push('scripts')
<script>document.getElementById('closeform')?.addEventListener('submit', e => { if (!confirm('إقفال الوردية وترحيل الفروقات والعمولة؟')) e.preventDefault(); });</script>
@endpush
@endsection
