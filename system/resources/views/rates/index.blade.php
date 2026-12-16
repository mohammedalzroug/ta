@extends('layouts.app')
@section('title', 'أسعار الصرف')
@section('content')
<x-page-header title="سعر صرف الدولار" />
<div class="card p-3 mb-3" style="max-width:640px">
    <form method="POST" action="{{ route('rates.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-6 col-md-4"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="rate_date" value="{{ old('rate_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
        <div class="col-6 col-md-3"><label class="form-label">السعر (د.ل)</label><input class="form-control num" name="rate" inputmode="decimal" value="{{ old('rate') }}" required></div>
        <div class="col-8 col-md-3"><label class="form-label">ملاحظة</label><input class="form-control" name="note" value="{{ old('note') }}"></div>
        <div class="col-4 col-md-2"><button class="btn btn-brand w-100">حفظ</button></div>
    </form>
    <div class="form-text mt-2">إذا أدخلت سعراً لتاريخ موجود يُستبدل. الفواتير والقيود السابقة تحتفظ بالسعر الذي سُجلت به ولا تتأثر.</div>
</div>
<div class="card" style="max-width:640px"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>التاريخ</th><th class="num">السعر</th><th class="num">التغير</th><th>بواسطة</th></tr></thead>
    <tbody>
    @foreach ($rates as $i => $r)
        @php $prev = $rates[$i + 1] ?? null; $diff = $prev ? (float) $r->rate - (float) $prev->rate : 0; @endphp
        <tr>
            <td class="num">{{ $r->rate_date->format('Y-m-d') }}</td>
            <td class="num fw-semibold">{{ amount($r->rate, 4) }}</td>
            <td class="num {{ $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : 'text-muted') }}">{{ $diff ? sprintf('%+.4f', $diff) : '—' }}</td>
            <td class="small">{{ $r->creator?->name }} @if($r->note)<span class="text-muted">— {{ $r->note }}</span>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
@endsection
