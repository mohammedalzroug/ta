@extends('layouts.app')
@section('title', 'الوردية')
@section('content')
<x-page-header title="الوردية"><a href="{{ route('shifts.index') }}" class="btn btn-light"><i class="bi bi-list"></i> وردياتي</a></x-page-header>
<div class="card p-4 text-center" style="max-width:520px">
    <div class="fs-1 text-muted"><i class="bi bi-door-open"></i></div>
    <p class="mb-3">لا توجد وردية مفتوحة. تُفتح الوردية تلقائياً مع أول فاتورة بيع، أو افتحها الآن.</p>
    <form method="POST" action="{{ route('shifts.open') }}" class="d-flex gap-2 justify-content-center">@csrf
        <select class="form-select" name="cash_account_id" style="max-width:240px">@foreach ($boxes as $b)<option value="{{ $b->id }}" @selected($b->system_key === 'cash_lyd.branch.'.auth()->user()->branch_id)>{{ $b->name }}</option>@endforeach</select>
        <button class="btn btn-brand"><i class="bi bi-play-circle"></i> فتح وردية</button>
    </form>
</div>
@endsection
