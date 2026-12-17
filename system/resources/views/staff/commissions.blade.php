@extends('layouts.app')
@section('title', 'قواعد عمولة البيع')
@section('content')
<x-page-header title="قواعد عمولة البيع اليومية"><a href="{{ route('employees.index') }}" class="btn btn-light"><i class="bi bi-people"></i> الموظفون</a></x-page-header>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> تُحسب العمولة عند إقفال الوردية على صافي مبيعات الموظف من أقسام القاعدة (بعد المرتجعات).
    إذا بلغ الهدف اليومي: النسبة على كل المبيعات أو على الزيادة فقط حسب الأساس. القيد: مدين «عمولات البيع» / دائن مستحقات الموظف، وتُصرف مع المرتب.</div>
@php
    $form = function ($r = null) use ($categories) {
        return view('staff._commission-form', ['r' => $r, 'categories' => $categories])->render();
    };
@endphp
<div class="row g-3">
    @foreach ($rules as $r)
        <div class="col-md-6 col-xl-4"><div class="card p-3 h-100 {{ $r->is_active ? '' : 'opacity-75' }}">
            <form method="POST" action="{{ route('commission-rules.update', $r) }}">@csrf @method('PUT') {!! $form($r) !!}
                <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ra{{ $r->id }}" @checked($r->is_active)><label class="form-check-label" for="ra{{ $r->id }}">فعّالة</label></div>
                <button class="btn btn-sm btn-brand mt-2"><i class="bi bi-check2"></i> حفظ</button></form>
        </div></div>
    @endforeach
    <div class="col-md-6 col-xl-4"><div class="card p-3 h-100 border-primary border-opacity-25">
        <div class="fw-semibold mb-2"><i class="bi bi-plus-circle"></i> قاعدة جديدة</div>
        <form method="POST" action="{{ route('commission-rules.store') }}">@csrf {!! $form() !!}<button class="btn btn-sm btn-brand mt-2"><i class="bi bi-plus-lg"></i> إضافة</button></form>
    </div></div>
</div>
@endsection
