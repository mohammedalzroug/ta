@extends('layouts.app')
@section('title', 'استلام جهاز صيانة / سوفت وير')
@section('content')
<x-page-header title="استلام جهاز صيانة / سوفت وير"><a href="{{ route('maintenance.index') }}" class="btn btn-light"><i class="bi bi-list"></i> الأجهزة المستلمة</a></x-page-header>
<div class="card p-3" style="max-width:760px">
<form method="POST" action="{{ route('maintenance.store') }}" autocomplete="off">@csrf
<div class="row g-3">
    <div class="col-12"><label class="form-label">نوع العمل</label>
        <div class="btn-group w-100" role="group">
            @foreach (\App\Models\MaintenanceJob::TYPES as $k => [$l, $icon])
                <input type="radio" class="btn-check" name="job_type" id="jt-{{ $k }}" value="{{ $k }}" @checked(old('job_type', request('type', 'maintenance')) === $k)>
                <label class="btn btn-outline-primary btn-lg" for="jt-{{ $k }}"><i class="bi {{ $icon }}"></i> {{ $l }}</label>
            @endforeach
        </div></div>
    <div class="col-12"><label class="form-label">عميل مسجّل (اختياري)</label>
        <select class="form-select" name="customer_id" id="cust"><option value="">— زبون عابر —</option>
            @foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ $c->name }} {{ $c->phone }}</option>@endforeach</select></div>
    <div class="col-6 walk"><label class="form-label">اسم الزبون</label><input class="form-control" name="customer_name" value="{{ old('customer_name') }}" maxlength="120"></div>
    <div class="col-6 walk"><label class="form-label">الهاتف</label><input class="form-control num" name="customer_phone" value="{{ old('customer_phone') }}" inputmode="tel" maxlength="30"></div>
    <div class="col-md-6"><label class="form-label">الجهاز (النوع والموديل)</label><input class="form-control" name="device" value="{{ old('device') }}" required maxlength="150" placeholder="مثال: سامسونج A55"></div>
    <div class="col-md-6"><label class="form-label">IMEI / الرقم التسلسلي</label><input class="form-control num" name="imei" value="{{ old('imei') }}" maxlength="60"></div>
    <div class="col-12"><label class="form-label" id="problem-label">العطل كما وصفه الزبون</label><textarea class="form-control" name="problem" rows="2" required maxlength="2000">{{ old('problem') }}</textarea></div>
    <div class="col-md-6"><label class="form-label">المرفقات المستلمة</label><input class="form-control" name="accessories" value="{{ old('accessories') }}" placeholder="شاحن، كفر، شريحة..." maxlength="255"></div>
    <div class="col-md-6"><label class="form-label">حالة الجهاز الظاهرة</label><input class="form-control" name="condition" value="{{ old('condition') }}" placeholder="خدوش، كسر بالشاشة..." maxlength="255"></div>
    <div class="col-6 col-md-3"><label class="form-label">رمز القفل</label><input class="form-control num" name="passcode" value="{{ old('passcode') }}" maxlength="60"></div>
    <div class="col-6 col-md-3"><label class="form-label">التكلفة التقديرية</label><input class="form-control num" name="estimate" value="{{ old('estimate') }}" inputmode="decimal"></div>
    <div class="col-6 col-md-3"><label class="form-label">الموعد المتوقع</label><input type="date" class="form-control" name="promised_date" value="{{ old('promised_date') }}"></div>
    <div class="col-6 col-md-3"><label class="form-label">الفني</label><select class="form-select" name="technician_id"><option value="">— لاحقاً —</option>
        @foreach ($technicians as $t)<option value="{{ $t->id }}" @selected(old('technician_id') == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
</div>
<button class="btn btn-brand btn-lg mt-3 w-100"><i class="bi bi-box-arrow-in-down"></i> استلام وطباعة الإيصال</button>
</form>
</div>
@push('scripts')
<script>
const cust = document.getElementById('cust');
const syncType = () => {
    const sw = document.getElementById('jt-software')?.checked;
    document.getElementById('problem-label').textContent = sw ? 'المطلوب (تفليش، تحديث نظام، تخطي حساب، نقل بيانات...)' : 'العطل كما وصفه الزبون';
};
document.querySelectorAll('[name=job_type]').forEach(r => r.addEventListener('change', syncType)); syncType();
const sync = () => document.querySelectorAll('.walk').forEach(e => e.classList.toggle('d-none', !!cust.value));
cust.addEventListener('change', sync); sync();
</script>
@endpush
@endsection
