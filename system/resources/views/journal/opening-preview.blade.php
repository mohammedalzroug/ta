@extends('layouts.app')
@section('title', 'مراجعة القيد الافتتاحي')
@section('content')
<x-page-header title="مراجعة القيد الافتتاحي قبل الترحيل"><a href="{{ route('opening-import.create') }}" class="btn btn-light"><i class="bi bi-arrow-right"></i> رفع ملف آخر</a></x-page-header>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الحسابات</div><div class="fw-bold num">{{ count($p['rows']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">مجموع المدين</div><div class="fw-bold num">{{ money($p['debit']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">مجموع الدائن</div><div class="fw-bold num">{{ money($p['credit']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الفرق → الأرصدة الافتتاحية</div><div class="fw-bold num {{ (float) $p['difference'] ? 'text-warning' : 'text-success' }}">{{ money($p['difference']) }}</div></div></div>
</div>
<div class="small text-muted mb-2">{{ $file }} — بتاريخ <span class="num">{{ $date }}</span></div>
@if ($p['errors'])<div class="alert alert-danger">في الملف <b>{{ $p['errors'] }}</b> سطر به أخطاء (بالأحمر). صحّحها وارفع الملف من جديد.</div>@endif
<div class="card mb-3"><div class="table-responsive" style="max-height:60vh">
<table class="table table-sm mb-0">
    <thead class="sticky-top bg-white"><tr><th>سطر</th><th>الحساب</th><th class="num">مدين</th><th class="num">دائن</th><th class="num">دولار</th><th>ملاحظة</th></tr></thead>
    @foreach ($p['rows'] as $r)
        <tr class="{{ $r['errors'] ? 'table-danger' : '' }}">
            <td class="num">{{ $r['row'] }}</td>
            <td>@if ($r['account_id'] || ($r['create'] ?? null))<span class="num text-muted">{{ $r['account_code'] }}</span> {{ $r['account_name'] }}@else{{ $r['code'] }} {{ $r['name'] }}@endif
                @foreach ($r['errors'] as $e)<div class="small text-danger">{{ $e }}</div>@endforeach</td>
            <td class="num">{{ $r['debit'] ? amount($r['debit']) : '' }}</td>
            <td class="num">{{ $r['credit'] ? amount($r['credit']) : '' }}</td>
            <td class="num">{{ $r['usd'] ? amount($r['usd'], 2) : '' }}</td>
            <td class="small">{{ $r['memo'] }}</td>
        </tr>
    @endforeach
</table></div></div>
@unless ($p['errors'])
<form method="POST" action="{{ route('opening-import.store') }}" onsubmit="if (!confirm('ترحيل القيد الافتتاحي؟')) return false; this.querySelector('button').disabled = true;">@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <button class="btn btn-brand btn-lg"><i class="bi bi-check2-circle"></i> ترحيل القيد الافتتاحي</button>
</form>
@endunless
@endsection
