@extends('layouts.app')
@section('title', 'إعادة التقييم والإقفال')
@section('content')
<x-page-header title="إعادة تقييم الدولار وإقفال الفترات" />
<div class="row g-3">
@can('fx.revalue')
<div class="col-lg-7">
    <div class="card p-3 mb-3">
        <div class="fw-semibold mb-1"><i class="bi bi-currency-exchange"></i> إعادة تقييم أرصدة الدولار</div>
        <div class="small text-muted mb-2">تُعاد قيمة كل حساب بالدولار (الخزائن، العملاء والموردون بالدولار) بالدينار حسب سعر الإقفال، والفرق إلى «فروقات أسعار الصرف». يُنصح بها آخر كل شهر قبل قراءة الميزانية.</div>
        <form class="row g-2 align-items-end mb-2">
            <div class="col-5"><label class="form-label small">التاريخ</label><input type="date" class="form-control form-control-sm" name="date" value="{{ $date }}"></div>
            <div class="col-4"><label class="form-label small">سعر الإقفال</label><input class="form-control form-control-sm num" name="rate" value="{{ $rate }}" inputmode="decimal"></div>
            <div class="col-3"><button class="btn btn-sm btn-outline-primary w-100">معاينة</button></div>
        </form>
        @if ($preview)
            <div class="table-responsive"><table class="table table-sm mb-2">
                <thead><tr><th>الحساب</th><th class="num">بالدولار</th><th class="num">بالدينار الآن</th><th class="num">بالسعر الجديد</th><th class="num">الفرق</th></tr></thead>
                @foreach ($preview as $r)
                    <tr><td class="small">{{ $r['account']->fullName() }}</td><td class="num">{{ amount(\App\Support\Money::fromMinor($r['fx']), 2) }}</td>
                        <td class="num">{{ amount(\App\Support\Money::fromMinor($r['base'])) }}</td><td class="num">{{ amount(\App\Support\Money::fromMinor($r['target'])) }}</td>
                        <td class="num fw-semibold {{ $r['diff'] > 0 ? 'text-success' : ($r['diff'] < 0 ? 'text-danger' : '') }}">{{ amount(\App\Support\Money::fromMinor($r['diff'])) }}</td></tr>
                @endforeach
                @php $net = array_sum(array_column($preview, 'diff')); @endphp
                <tr class="row-total"><td colspan="4">صافي {{ $net >= 0 ? 'الربح' : 'الخسارة' }} (حساب الأصول موجب = ربح؛ حساب الموردين موجب = نقص التزام)</td><td class="num">{{ amount(\App\Support\Money::fromMinor($net)) }}</td></tr>
            </table></div>
            <form method="POST" action="{{ route('closing.revalue') }}" onsubmit="return confirm('ترحيل قيد إعادة التقييم؟')">@csrf
                <input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="rate" value="{{ $rate }}">
                <button class="btn btn-brand"><i class="bi bi-check2-circle"></i> ترحيل إعادة التقييم</button></form>
        @else
            <div class="text-muted small">لا توجد أرصدة بالدولار، أو أدخل سعر الصرف.</div>
        @endif
    </div>
    @if ($revaluations->count())
    <div class="card"><div class="card-header bg-white fw-semibold">آخر عمليات التقييم</div>
        <table class="table table-sm mb-0">@foreach ($revaluations as $r)
            <tr><td class="num">{{ $r->number }}</td><td class="num">{{ $r->reval_date->format('Y-m-d') }}</td><td class="num">@ {{ rtrim(rtrim($r->rate, '0'), '.') }}</td>
                <td class="num text-success">+{{ amount($r->gain) }}</td><td class="num text-danger">−{{ amount($r->loss) }}</td>
                <td>@if ($r->journalEntry)@can('journal.view')<a href="{{ route('journal.show', $r->journalEntry) }}" class="num small">{{ $r->journalEntry->number }}</a>@endcan @endif</td></tr>
        @endforeach</table></div>
    @endif
</div>
@endcan
<div class="col-lg-5">
    <div class="card p-3 mb-3">
        <div class="fw-semibold mb-1"><i class="bi bi-lock"></i> إقفال الفترات</div>
        <div class="small text-muted mb-2">بعد مراجعة الشهر وجرده: لا يُقبل أي ترحيل أو تعديل بتاريخ حتى هذا اليوم.</div>
        <div class="mb-2">مقفل حتى: <b class="num">{{ $lockedUntil ?: '—' }}</b></div>
        @can('period.close')
        <form method="POST" action="{{ route('closing.lock') }}" class="d-flex gap-2">@csrf
            <input type="date" class="form-control" name="locked_until" value="{{ $lockedUntil ?: now()->subMonthNoOverflow()->endOfMonth()->toDateString() }}">
            <button class="btn btn-brand text-nowrap">حفظ</button></form>
        @endcan
    </div>
    <div class="card p-3">
        <div class="fw-semibold mb-1"><i class="bi bi-calendar-check"></i> السنوات المالية</div>
        <div class="small text-muted mb-2">قبل الإقفال: سوِّ عجز الصناديق وجرد المخزون، وسجّل المصروفات المستحقة والإهلاك، وأعد تقييم الدولار.
            عند الإقفال يُرحَّل صافي ربح السنة (أو خسارتها) إلى حساب «الأرباح والخسائر» وتُصفَّر الإيرادات والمصروفات، وتُقفل السنة نهائياً.
            بعدها وزّع الربح بقيد يومية في السنة الجديدة: مدين «الأرباح والخسائر» / دائن حساب كل شريك تحت «جاري الشركاء» (أو «أرباح مرحلة» إن لم يوجد شركاء).</div>
        <table class="table table-sm mb-0">
            @foreach ($years as $y)
                <tr><td class="fw-semibold">{{ $y->name }}</td><td class="small num">{{ $y->start_date->format('Y-m-d') }} → {{ $y->end_date->format('Y-m-d') }}</td>
                    <td>@if ($y->isOpen())<span class="badge text-bg-success">مفتوحة</span>@else<span class="badge text-bg-secondary">مقفلة</span>@endif</td>
                    <td class="text-end">@can('period.close')@if ($y->isOpen() && $y->end_date->lt(now()->startOfDay()))
                        <form method="POST" action="{{ route('closing.year', $y) }}" onsubmit="return confirm('إقفال السنة {{ $y->name }} نهائياً؟')">@csrf<button class="btn btn-sm btn-outline-danger">إقفال</button></form>
                    @endif @endcan</td></tr>
            @endforeach
        </table>
    </div>
</div>
</div>
@endsection
