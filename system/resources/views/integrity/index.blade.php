@extends('layouts.app')
@section('title', 'فحص سلامة المنظومة')
@section('content')
<x-page-header title="فحص سلامة المنظومة" />
<div class="alert {{ $ok ? 'alert-success' : 'alert-danger' }} d-flex align-items-center gap-2">
    <i class="bi {{ $ok ? 'bi-shield-check' : 'bi-exclamation-octagon' }} fs-4"></i>
    <div>
        <b>{{ $ok ? 'المنظومة سليمة: كل الفحوص ناجحة.' : 'توجد ملاحظات تحتاج مراجعة (بالأحمر أدناه).' }}</b>
        <div class="small">استغرق الفحص <span class="num">{{ number_format($ms / 1000, 2) }}</span> ثانية على
            @foreach ($counts as $label => $n)<span class="num">{{ number_format($n) }}</span> {{ $label }}{{ $loop->last ? '.' : '، ' }}@endforeach</div>
    </div>
</div>
<div class="card"><div class="list-group list-group-flush">
@foreach ($results as $r)
    <div class="list-group-item">
        <div class="d-flex justify-content-between align-items-center">
            <span><i class="bi {{ $r['ok'] ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' }}"></i> {{ $r['title'] }}</span>
            <span class="small text-muted num">{{ $r['ms'] }}ms</span>
        </div>
        @foreach ($r['details'] as $d)<div class="small text-danger ms-4">{{ $d }}</div>@endforeach
    </div>
@endforeach
</div></div>
<div class="small text-muted mt-2">يُنصح بتشغيل الفحص بعد إقفال الشهر وقبل إقفال السنة. أي ملاحظة هنا تعني تعديلاً على قاعدة البيانات من خارج المنظومة أو خطأً يجب إبلاغ المطوّر به.</div>
@endsection
