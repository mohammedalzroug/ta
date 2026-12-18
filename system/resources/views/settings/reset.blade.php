@extends('layouts.app')
@section('title', 'تصفير البيانات')
@section('content')
<x-page-header title="تصفير البيانات لبدء العمل الرسمي" />

<div class="alert alert-warning">
    <b><i class="bi bi-exclamation-triangle"></i> قبل البدء:</b> هذه العملية لا يمكن التراجع عنها من داخل المنظومة.
    @if ($sqlite)
        تُحفظ تلقائياً نسخة احتياطية من البيانات الحالية في مجلد <code dir="ltr">storage/app/backups</code> قبل التصفير.
    @else
        قاعدة البيانات MySQL: خذ نسخة احتياطية أولاً (من phpMyAdmin: تصدير / Export) قبل التصفير.
    @endif
</div>

<div class="row g-3">
    <div class="col-md-6"><div class="card p-3 h-100">
        <b class="mb-2">الحركات الحالية (ستُحذف في الخيارين)</b>
        @foreach ($counts as [$label, $n])<div class="d-flex justify-content-between small"><span>{{ $label }}</span><span class="num">{{ $n }}</span></div>@endforeach
    </div></div>
    <div class="col-md-6"><div class="card p-3 h-100">
        <b class="mb-2">البيانات الأساسية الحالية</b>
        @foreach ($master as [$label, $n])<div class="d-flex justify-content-between small"><span>{{ $label }}</span><span class="num">{{ $n }}</span></div>@endforeach
    </div></div>
</div>

<form method="POST" action="{{ route('data-reset.store') }}" class="card p-3 mt-3" id="resetForm">
    @csrf
    <label class="form-label fw-bold">ماذا تريد أن تحذف؟</label>
    <div class="form-check mb-2">
        <input class="form-check-input" type="radio" name="mode" value="transactions" id="m1" @checked(old('mode', 'transactions') === 'transactions')>
        <label class="form-check-label" for="m1"><b>حذف الحركات فقط</b> — تبقى الفروع والمستخدمون ودليل الحسابات والأصناف والعملاء والموردون والموظفون والإعدادات،
            وتُحذف كل القيود والفواتير وأرصدة المخزون والسندات والورديات والرواتب، وتبدأ الترقيمات من 1.
            <div class="small text-muted">مناسب إذا أدخلت الأصناف والعملاء الحقيقيين أثناء التجربة.</div></label>
    </div>
    <div class="form-check mb-3">
        <input class="form-check-input" type="radio" name="mode" value="all" id="m2" @checked(old('mode') === 'all')>
        <label class="form-check-label" for="m2"><b>تصفير كامل</b> — قاعدة بيانات جديدة: يبقى دليل الحسابات الأساسي والأدوار فقط،
            وتُحذف كل الأصناف والعملاء والموردين والموظفين والمستخدمين والفروع، ثم يُنشأ مدير وفرع أول بالبيانات التالية.
            <div class="small text-muted">مناسب للبدء من الصفر بعد انتهاء التجربة بالبيانات الوهمية.</div></label>
    </div>

    <div class="row g-2 mb-2">
        <div class="col-md-6"><label class="form-label">اسم الشركة / المحل</label>
            <input class="form-control" name="company_name" value="{{ old('company_name', setting('company_name')) }}"></div>
    </div>
    <div id="allFields" class="border rounded p-2 mb-2 bg-light">
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label">اسم الفرع الأول</label><input class="form-control" name="branch_name" value="{{ old('branch_name', 'الفرع الرئيسي') }}"></div>
            <div class="col-md-4"><label class="form-label">اسم المدير</label><input class="form-control" name="admin_name" value="{{ old('admin_name', 'المدير') }}"></div>
            <div class="col-md-4"><label class="form-label">اسم المستخدم للدخول</label><input class="form-control" name="username" dir="ltr" value="{{ old('username', 'admin') }}"></div>
            <div class="col-md-4"><label class="form-label">كلمة المرور الجديدة</label><input class="form-control" type="password" name="password" autocomplete="new-password"></div>
            <div class="col-md-4"><label class="form-label">تأكيد كلمة المرور</label><input class="form-control" type="password" name="password_confirmation" autocomplete="new-password"></div>
            <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input type="hidden" name="keep_settings" value="0"><input class="form-check-input" type="checkbox" name="keep_settings" value="1" id="ks" checked><label class="form-check-label" for="ks">الإبقاء على الإعدادات الحالية</label></div></div>
        </div>
        <div class="small text-muted mt-1">بعد التصفير: أضف الفروع الأخرى والمستخدمين، ثم الأصناف والعملاء والموردين، ثم الأرصدة الافتتاحية (قيد افتتاحي من Excel ومخزون افتتاحي من Excel).</div>
    </div>

    <div class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label">كلمة مرورك الحالية</label><input class="form-control" type="password" name="current_password" required autocomplete="current-password"></div>
        <div class="col-md-4"><label class="form-label">للتأكيد اكتب: <b>تصفير</b></label><input class="form-control" name="confirm" required autocomplete="off"></div>
        <div class="col-md-4"><button class="btn btn-danger w-100" onclick="return confirm('سيتم حذف البيانات نهائياً. هل أنت متأكد؟')"><i class="bi bi-eraser"></i> تصفير البيانات</button></div>
    </div>
</form>

@if ($backups->isNotEmpty())
    <div class="card p-3 mt-3 small">
        <b>النسخ الاحتياطية السابقة</b> <span class="text-muted">(في <code dir="ltr">storage/app/backups</code>؛ للاسترجاع: أوقف المنظومة وانسخ الملف مكان <code dir="ltr">database/database.sqlite</code>)</span>
        @foreach ($backups->take(10) as $b)<div class="num" dir="ltr">{{ $b }}</div>@endforeach
    </div>
@endif

@push('scripts')
<script>
(() => {
    const f = document.getElementById('resetForm'), box = document.getElementById('allFields');
    const sync = () => { const all = f.querySelector('[name=mode]:checked')?.value === 'all'; box.style.display = all ? '' : 'none'; box.querySelectorAll('input').forEach(i => i.disabled = !all); };
    f.querySelectorAll('[name=mode]').forEach(r => r.addEventListener('change', sync)); sync();
})();
</script>
@endpush
@endsection
