@extends('layouts.app')
@section('title', $e->exists ? 'تعديل موظف' : 'موظف جديد')
@section('content')
<x-page-header :title="$e->exists ? 'تعديل الموظف — '.$e->name : 'موظف جديد'" />
<div class="card p-3" style="max-width:760px">
<form method="POST" action="{{ $e->exists ? route('employees.update', $e) : route('employees.store') }}">
    @csrf @if ($e->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label">الاسم</label><input class="form-control" name="name" value="{{ old('name', $e->name) }}" required maxlength="150"></div>
        <div class="col-6 col-md-3"><label class="form-label">الهاتف</label><input class="form-control num" name="phone" value="{{ old('phone', $e->phone) }}" maxlength="30"></div>
        <div class="col-6 col-md-3"><label class="form-label">الوظيفة</label><input class="form-control" name="job_title" value="{{ old('job_title', $e->job_title) }}" maxlength="100" placeholder="بائع، فني، محاسب"></div>
        <div class="col-6 col-md-4"><label class="form-label">الفرع</label>
            <select class="form-select" name="branch_id"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $e->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-4"><label class="form-label">مستخدم المنظومة</label>
            <select class="form-select" name="user_id"><option value="">— بدون —</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(old('user_id', $e->user_id) == $u->id)>{{ $u->name }} ({{ $u->username }})</option>@endforeach</select>
            <div class="form-text">للربط بالوردية والعمولة وعجز الصندوق.</div></div>
        <div class="col-6 col-md-4"><label class="form-label">تاريخ التعيين</label><input type="date" class="form-control" name="hired_at" value="{{ old('hired_at', $e->hired_at?->toDateString()) }}"></div>
        <div class="col-6 col-md-4"><label class="form-label">المرتب الأساسي (د.ل)</label><input class="form-control num" name="base_salary" value="{{ old('base_salary', $e->exists ? (float) $e->base_salary : '') }}" inputmode="decimal"></div>
        <div class="col-6 col-md-4 d-flex align-items-end"><div class="form-check form-switch mb-2">
            <input type="hidden" name="is_technician" value="0"><input class="form-check-input" type="checkbox" name="is_technician" value="1" id="istech" @checked(old('is_technician', $e->is_technician))>
            <label class="form-check-label" for="istech">فني صيانة / تركيب</label></div></div>
        <div class="col-6 col-md-4"><label class="form-label">نسبة الفني من الخدمة %</label><input class="form-control num" name="technician_rate" value="{{ old('technician_rate', $e->exists ? (float) $e->technician_rate : '') }}" inputmode="decimal"></div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold small">الاستقطاع الشهري على أقساط</div></div>
        <div class="col-6 col-md-4"><label class="form-label">قسط السلفة الشهري (د.ل)</label><input class="form-control num" name="advance_installment" value="{{ old('advance_installment', (float) $e->advance_installment ?: '') }}" inputmode="decimal" placeholder="0 = حسب نسبة الكشف"></div>
        <div class="col-6 col-md-4"><label class="form-label">قسط دين المشتريات الشهري (د.ل)</label><input class="form-control num" name="customer_installment" value="{{ old('customer_installment', (float) $e->customer_installment ?: '') }}" inputmode="decimal" placeholder="0 = حسب نسبة الكشف"></div>
        <div class="col-12 col-md-4 form-text align-self-end">يُخصم القسط كل شهر في كشف المرتبات حتى ينتهي الرصيد، ويمكن تعديله في الكشف قبل الترحيل.</div>
        @if (\App\Models\Attendance::enabled() || \App\Models\Attendance::overtimeEnabled())
            <div class="col-6 col-md-4"><label class="form-label">بداية الدوام</label><input type="time" class="form-control" name="work_start" value="{{ old('work_start', $e->work_start) }}"><div class="form-text">فارغ = {{ setting('work_start', '09:00') }} من الإعدادات</div></div>
            <div class="col-6 col-md-4"><label class="form-label">نهاية الدوام</label><input type="time" class="form-control" name="work_end" value="{{ old('work_end', $e->work_end) }}"><div class="form-text">فارغ = {{ setting('work_end', '17:00') }} من الإعدادات</div></div>
        @endif
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $e->notes) }}" maxlength="500"></div>
        @if ($e->exists)
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="active" @checked(old('is_active', $e->is_active))><label class="form-check-label" for="active">نشط</label></div></div>
        @else
            <div class="col-12 small text-muted"><i class="bi bi-info-circle"></i> تُنشأ للموظف تلقائياً حسابات: مستحقات (تحت المرتبات المستحقة)، سلف، عجز خزينة، وحساب عميل لمشترياته بالآجل.</div>
        @endif
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2"></i> حفظ</button><a href="{{ url()->previous() }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
