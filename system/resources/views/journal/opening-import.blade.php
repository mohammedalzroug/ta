@extends('layouts.app')
@section('title', 'قيد افتتاحي من إكسل')
@section('content')
<x-page-header title="القيد الافتتاحي من إكسل (أرصدة المنظومة السابقة)">
    <a href="{{ route('journal.create', ['opening' => 1]) }}" class="btn btn-light"><i class="bi bi-pencil-square"></i> إدخال يدوي</a>
</x-page-header>
<div class="row g-3">
<div class="col-12 col-lg-7">
    <div class="card p-3 mb-3">
        <div class="fw-bold mb-2"><span class="badge text-bg-primary rounded-pill">1</span> حمّل القالب (دليل حساباتك) واملأ الأرصدة</div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('opening-import.template') }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> قالب حسابات الميزانية</a>
            <a href="{{ route('opening-import.template', ['scope' => 'all']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet"></i> كل الحسابات (للنقل أثناء السنة)</a>
            <a href="{{ route('opening-import.template', ['scope' => 'assets']) }}" class="btn btn-outline-primary"><i class="bi bi-building"></i> قالب الأصول الثابتة</a>
        </div>
        <div class="form-text">الأعمدة: رقم الحساب، اسم الحساب، <b>مدين</b>، <b>دائن</b>، المبلغ بالدولار (لحسابات الدولار)، ملاحظة. العملاء والموردون موجودون في القالب بحساباتهم.</div>
        <div class="border-top mt-2 pt-2 small"><b>حساب غير موجود في دليل الحسابات؟</b> طريقتان:
            <ol class="mb-1 ps-3">
                <li>في الملف: أضف سطراً بلا رقم حساب، اكتب الاسم، وفي عمود <b>«رقم الحساب الرئيسي»</b> رقم المجموعة التي يندرج تحتها — يُنشأ تلقائياً عند الترحيل. (للعملاء والموردين: اكتب «عميل» أو «مورد» في نوع الطرف.)</li>
                <li><b>الأصول الثابتة</b> (أثاث، ديكور، أجهزة، تجهيز المحل): سطر لكل أصل — نوع الطرف «أصل»، التكلفة في المدين، التصنيف في «رقم الحساب الرئيسي» (مثل: الأثاث والديكورات أو 1201)، وتاريخ الشراء ومجمع الإهلاك حتى تاريخ القيد والفرع. تصنيف جديد: اكتب اسمه ونسبة إهلاكه فيُفتح له حساب أصل ومجمع إهلاك. يُسجل كل أصل في سجل الأصول ويُحسب إهلاكه بعد ذلك.</li>
                <li>أو أضفه الآن ثم اكتب رقمه في الملف: <x-quick-account /> <span id="qa-made" class="text-success fw-semibold"></span></li>
            </ol></div>
    </div>
    <div class="card p-3">
        <div class="fw-bold mb-2"><span class="badge text-bg-primary rounded-pill">2</span> ارفع الملف وراجع قبل الترحيل</div>
        <form method="POST" action="{{ route('opening-import.preview') }}" enctype="multipart/form-data" data-no-date-check class="row g-2">@csrf
            <div class="col-6"><label class="form-label">تاريخ القيد</label><input type="date" class="form-control" name="entry_date" value="{{ old('entry_date', $date) }}" required></div>
            <div class="col-6"><label class="form-label">سعر الدولار (لحسابات الدولار بلا قيمة بالدينار)</label><input class="form-control num" name="rate" value="{{ old('rate', $rate) }}" inputmode="decimal"></div>
            <div class="col-12"><label class="form-label">حساب الفرق (القيمة الدفترية للأصول وفرق باقي الأرصدة)</label>
                <select class="form-select" name="diff_account_id">@foreach ($diffAccounts as $a)<option value="{{ $a->id }}" @selected(old('diff_account_id', $diffDefault) == $a->id)>{{ $a->code }} — {{ $a->name }}</option>@endforeach</select>
                <div class="form-text">رأس المال افتراضياً: يُرحَّل الفرق إليه مباشرة دون تسوية لاحقة. ملف الأصول وملف باقي الحسابات يظهر كل منهما بقيمة مستقلة في رأس المال.</div></div>
            <div class="col-12"><label class="form-label">ملف إكسل (xlsx) أو CSV</label><input type="file" class="form-control" name="file" accept=".xlsx,.csv" required></div>
            <div class="col-12"><button class="btn btn-brand"><i class="bi bi-search"></i> قراءة ومراجعة</button></div>
        </form>
    </div>
</div>
<div class="col-12 col-lg-5">
    <div class="card p-3 mb-3 small">
        <div class="fw-semibold mb-1"><i class="bi bi-info-circle"></i> خطوات النقل من المنظومة السابقة</div>
        <ol class="mb-0 ps-3">
            <li>أضف العملاء والموردين (ومنهم الموردون بالدولار) من شاشاتهم.</li>
            <li>أدخل المخزون من «المخزون ← استيراد الرصيد الافتتاحي (إكسل)».</li>
            <li>أدخل باقي الأرصدة هنا: الصناديق، المصارف، خزنة الدولار، العملاء، الموردون، الأصول، الالتزامات، رأس المال.</li>
            <li>الفرق بين المدين والدائن يذهب إلى <b>{{ \App\Support\OpeningCounter::account()->name }}</b> مباشرة (يمكن تغييره أعلاه أو من الإعدادات)، وكذلك مقابل المخزون الافتتاحي والأصول — فلا حاجة لقيد تسوية. لا تكتب رأس المال في الملف إن أردت أن يُحسب تلقائياً.</li>
            <li>راجع ميزان المراجعة وقارنه بميزان المنظومة السابقة.</li>
        </ol>
    </div>
    <div class="card"><div class="card-header bg-white fw-semibold small">قيود افتتاحية سابقة</div>
        <div class="list-group list-group-flush">
        @forelse ($recent as $e)
            <a href="{{ route('journal.show', $e) }}" class="list-group-item list-group-item-action d-flex justify-content-between small"><span class="num">{{ $e->number }} · {{ $e->entry_date->format('Y-m-d') }}</span><b class="num">{{ amount($e->total) }}</b></a>
        @empty<div class="list-group-item text-muted small">لا يوجد.</div>@endforelse
        </div></div>
</div>
</div>
@push('scripts')
<script>document.addEventListener('account-created', ({detail: a}) => { document.getElementById('qa-made').textContent = 'أُضيف: ' + a.label + ' — اكتب الرقم ' + a.code + ' في الملف'; });</script>
@endpush
@endsection
