@extends('layouts.app')
@section('title', 'جهاز '.$job->number)
@section('content')
@php $u = auth()->user(); @endphp
<x-page-header :title="'جهاز '.$job->typeLabel().' '.$job->number">
    <a href="{{ route('maintenance.index') }}" class="btn btn-light"><i class="bi bi-list"></i> الأجهزة</a>
    <a href="{{ route('maintenance.receipt', $job) }}" target="_blank" class="btn btn-outline-secondary" id="rcpt"><i class="bi bi-printer"></i> إيصال الاستلام</a>
</x-page-header>
@if (session('print_receipt'))<script>window.addEventListener('load', () => window.open(@json(route('maintenance.receipt', $job)), '_blank'));</script>@endif

<div class="row g-3">
<div class="col-lg-7">
    <div class="card p-3 mb-3"><div class="row g-2 small">
        <div class="col-12"><span class="badge text-bg-{{ $job->statusColor() }} fs-6">{{ $job->statusLabel() }}</span>
            @if ($job->invoice) — الفاتورة <a href="{{ route('sales.show', $job->invoice) }}" class="num">{{ $job->invoice->number }}</a> <b class="num">{{ money($job->invoice->total) }}</b>@endif</div>
        <div class="col-6"><span class="text-muted">الزبون:</span> <b>{{ $job->partyName() }}</b> <span class="num">{{ $job->partyPhone() }}</span></div>
        <div class="col-6"><span class="text-muted">النوع:</span> <span class="badge {{ $job->job_type === 'software' ? 'text-bg-info' : 'text-bg-secondary' }}"><i class="bi {{ $job->typeIcon() }}"></i> {{ $job->typeLabel() }}</span></div>
        <div class="col-6"><span class="text-muted">الجهاز:</span> <b>{{ $job->device }}</b> @if ($job->imei)<span class="num text-muted">{{ $job->imei }}</span>@endif</div>
        <div class="col-12"><span class="text-muted">العطل:</span> {{ $job->problem }}</div>
        @if ($job->accessories)<div class="col-6"><span class="text-muted">المرفقات:</span> {{ $job->accessories }}</div>@endif
        @if ($job->condition)<div class="col-6"><span class="text-muted">الحالة الظاهرة:</span> {{ $job->condition }}</div>@endif
        @if ($job->passcode)<div class="col-6"><span class="text-muted">رمز القفل:</span> <span class="num">{{ $job->passcode }}</span></div>@endif
        <div class="col-6"><span class="text-muted">الفني:</span> {{ $job->technician?->name ?? '—' }}</div>
        <div class="col-6"><span class="text-muted">التقدير:</span> <span class="num">{{ $job->estimate !== null ? money($job->estimate) : '—' }}</span></div>
        <div class="col-6"><span class="text-muted">الموعد:</span> <span class="num">{{ $job->promised_date?->format('Y-m-d') ?? '—' }}</span></div>
        <div class="col-6"><span class="text-muted">استلمه:</span> {{ $job->creator?->name }} <span class="num">{{ $job->created_at->format('Y-m-d H:i') }}</span></div>
        @if ($job->diagnosis)<div class="col-12"><span class="text-muted">التشخيص:</span> {{ $job->diagnosis }}</div>@endif
    </div></div>

    @if ($job->isActive() && $u->canAny(['maintenance.work', 'maintenance.receive']))
    <div class="card p-3 mb-3">
        <div class="fw-semibold mb-2"><i class="bi bi-wrench"></i> تحديث الحالة</div>
        <form method="POST" action="{{ route('maintenance.update', $job) }}" class="row g-2">@csrf
            <div class="col-6"><select class="form-select" name="status">@foreach (\App\Models\MaintenanceJob::WORK_STATUSES as $st)<option value="{{ $st }}" @selected($job->status === $st)>{{ \App\Models\MaintenanceJob::STATUSES[$st][0] }}</option>@endforeach</select></div>
            <div class="col-6"><input class="form-control num" name="estimate" value="{{ $job->estimate !== null ? (float) $job->estimate : '' }}" placeholder="التكلفة التقديرية" inputmode="decimal"></div>
            @can('maintenance.receive')<div class="col-12"><select class="form-select" name="technician_id"><option value="">— بدون فني —</option>@foreach ($technicians as $t)<option value="{{ $t->id }}" @selected($job->technician_id === $t->id)>{{ $t->name }}</option>@endforeach</select></div>@endcan
            <div class="col-12"><textarea class="form-control" name="diagnosis" rows="2" placeholder="التشخيص وما تم عمله">{{ $job->diagnosis }}</textarea></div>
            <div class="col-12"><input class="form-control" name="note" placeholder="ملاحظة في السجل (اختياري)" maxlength="500"></div>
            <div class="col-12"><button class="btn btn-outline-primary w-100">حفظ</button></div>
        </form>
    </div>
    @endif

    <div class="card"><div class="card-header bg-white fw-semibold">سجل الجهاز</div>
        <ul class="list-group list-group-flush">
            @foreach ($job->logs as $l)<li class="list-group-item small d-flex justify-content-between gap-2">
                <span>@if ($l->status)<span class="badge text-bg-{{ \App\Models\MaintenanceJob::STATUSES[$l->status][1] ?? 'secondary' }}">{{ \App\Models\MaintenanceJob::STATUSES[$l->status][0] ?? $l->status }}</span>@endif {{ $l->note }}</span>
                <span class="text-muted text-nowrap">{{ $l->user?->name }} <span class="num">{{ $l->created_at?->format('m-d H:i') }}</span></span></li>@endforeach
        </ul></div>
</div>

<div class="col-lg-5">
    @if ($job->isActive() && $u->can('maintenance.receive') && $u->can('sales.pos'))
    <div class="card p-3 mb-3 border-success border-opacity-25">
        <div class="fw-semibold mb-2"><i class="bi bi-box-arrow-up"></i> تسليم الجهاز للزبون</div>
        <form method="POST" action="{{ route('maintenance.deliver', $job) }}" id="delform">@csrf
            <label class="form-label small">أجرة {{ $job->typeLabel() }} (د.ل)</label>
            <input class="form-control form-control-lg num mb-2" name="amount" value="{{ old('amount', $job->estimate !== null ? (float) $job->estimate : '') }}" inputmode="decimal">
            @unless ($job->technician_id)
            <select class="form-select form-select-sm mb-2" name="technician_id"><option value="">— الفني الذي نفّذ العمل —</option>@foreach ($technicians as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
            @endunless
            <div class="small fw-semibold">قطع غيار من المخزون (اختياري)</div>
            <div id="parts">
                @for ($i = 0; $i < 3; $i++)
                <div class="row g-1 mb-1"><div class="col-6"><input class="form-control form-control-sm num" name="parts[{{ $i }}][code]" placeholder="كود / باركود القطعة"></div>
                    <div class="col-2"><input class="form-control form-control-sm num" name="parts[{{ $i }}][qty]" value="1"></div>
                    <div class="col-4"><input class="form-control form-control-sm num" name="parts[{{ $i }}][unit_price]" placeholder="السعر (افتراضي)"></div></div>
                @endfor
            </div>
            @if ($warehouses->count() > 1)<select class="form-select form-select-sm mb-2" name="warehouse_id">@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected($w->branch_id === $job->branch_id && $w->is_default)>{{ $w->name }}</option>@endforeach</select>@endif
            <div class="row g-1 mb-2">
                <div class="col-6"><select class="form-select form-select-sm" name="payment_method" id="pm"><option value="cash">نقداً</option><option value="card">بطاقة</option><option value="transfer">تحويل</option>@if ($job->customer_id)<option value="credit">آجل على العميل</option>@endif</select></div>
                <div class="col-6"><select class="form-select form-select-sm" name="account_id" id="pacc">@foreach ($lydAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            </div>
            @can('sales.price_edit')<input class="form-control form-control-sm num mb-2" name="discount" placeholder="خصم (اختياري)" inputmode="decimal">@endcan
            <input class="form-control form-control-sm mb-2" name="notes" placeholder="ملاحظات" maxlength="300">
            <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="pay_share" value="1" id="paysh" checked><label class="form-check-label" for="paysh">صرف نصيب الفني <b>نقداً الآن</b> من خزينتي (نسبته من الأجرة فقط، وليس من القطع)</label></div>
            <div class="small text-muted mb-2">تُنشأ فاتورة مبيعات بالأجرة (مع نصيب الفني) والقطع. اترك الأجرة صفراً دون قطع للتسليم المجاني (ضمان).</div>
            <button class="btn btn-success w-100"><i class="bi bi-check2-circle"></i> تسليم وإصدار الفاتورة</button>
        </form>
    </div>
    <div class="card p-3">
        <form method="POST" action="{{ route('maintenance.close', $job) }}" class="d-flex gap-2" onsubmit="return confirm('تأكيد؟')">@csrf
            <select class="form-select form-select-sm" name="status"><option value="returned">أُرجع للزبون دون إصلاح</option><option value="cancelled">إلغاء الاستلام</option></select>
            <input class="form-control form-control-sm" name="note" placeholder="السبب">
            <button class="btn btn-sm btn-outline-danger text-nowrap">تنفيذ</button>
        </form>
    </div>
    @endif
</div>
</div>
@push('scripts')
<script>
const pm = document.getElementById('pm'), pacc = document.getElementById('pacc');
pm?.addEventListener('change', () => pacc.classList.toggle('d-none', pm.value !== 'cash'));
document.getElementById('delform')?.addEventListener('submit', e => { if (!confirm('تسليم الجهاز وترحيل الفاتورة؟')) e.preventDefault(); });
</script>
@endpush
@endsection
