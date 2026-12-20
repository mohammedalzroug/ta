@extends('layouts.app')
@section('title', 'العُهد النقدية')
@section('content')
<x-page-header title="العُهد النقدية"></x-page-header>
<div class="alert alert-info small py-2">
    <b>العهدة</b>: مبلغ تسلّمه لشخص ليشتري به بضاعة أو يدفع مصروفات. لكل شخص حساب في دليل الحسابات تحت «العُهد النقدية».
    <ol class="mb-0 mt-1 ps-3">
        <li><b>صرف العهدة</b> من الصندوق أو المصرف: مدين العهدة / دائن الصندوق.</li>
        <li><b>التسوية بفاتورة مشتريات</b>: في الفاتورة النقدية اختر طريقة الدفع «من عهدة» واختر حساب العهدة.</li>
        <li><b>مصروف من العهدة</b> (نقل، تحميل...)، ثم <b>رد الباقي</b> للصندوق حتى يصبح رصيد العهدة صفراً.</li>
    </ol>
</div>
<div class="row g-3">
    <div class="col-md-8">
        <div class="card"><div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead><tr><th>رقم الحساب</th><th>صاحب العهدة</th><th class="num">الرصيد لديه</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td class="num">{{ $r['account']->code }}</td>
                    <td><a href="{{ route('custody.show', $r['account']) }}" class="fw-semibold">{{ $r['account']->name }}</a></td>
                    <td class="num fw-semibold {{ $r['balance'] > 0 ? 'text-warning-emphasis' : 'text-muted' }}">{{ amount(\App\Support\Money::fromMinor($r['balance'])) }}</td>
                    <td class="text-end"><a href="{{ route('custody.show', $r['account']) }}" class="btn btn-sm btn-outline-primary">صرف / تسوية</a></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-4">لا توجد حسابات عهد بعد — افتح حساباً من النموذج.</td></tr>
            @endforelse
            </tbody>
            @if ($rows->isNotEmpty())<tfoot><tr class="row-total"><td colspan="2">إجمالي العهد غير المسوّاة</td><td class="num">{{ amount(\App\Support\Money::fromMinor($total)) }}</td><td></td></tr></tfoot>@endif
        </table>
        </div></div>
    </div>
    <div class="col-md-4">
        <form method="POST" action="{{ route('custody.store') }}" class="card p-3">
            @csrf
            <div class="fw-semibold mb-2"><i class="bi bi-person-plus"></i> فتح حساب عهدة</div>
            <label class="form-label small">اسم صاحب العهدة</label>
            <input class="form-control mb-2" name="name" required maxlength="120" placeholder="مثال: أحمد — مندوب المشتريات">
            @if ($branches->count() > 1)
                <label class="form-label small">الفرع (اختياري)</label>
                <select class="form-select mb-2" name="branch_id"><option value="">— عام —</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            @endif
            <button class="btn btn-brand">فتح الحساب</button>
            <div class="form-text">يُنشأ حساب «عهدة + الاسم» في دليل الحسابات. يمكنك أيضاً إضافته يدوياً من دليل الحسابات تحت «العُهد النقدية» فيظهر هنا تلقائياً.</div>
        </form>
    </div>
</div>
@endsection
