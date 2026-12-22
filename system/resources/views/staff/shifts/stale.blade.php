@extends('layouts.app')
@section('title', 'سلّم ورديتك السابقة')
@section('content')
<x-page-header title="سلّم ورديتك السابقة أولاً" />
<div class="card p-3 border-warning" style="max-width:560px">
    <div class="alert alert-warning mb-3"><i class="bi bi-exclamation-triangle"></i>
        ورديتك <b class="num">{{ $shift->number }}</b> مفتوحة منذ <b class="num">{{ $shift->opened_at->format('Y-m-d H:i') }}</b>
        ولم تُسلَّم، وآخر عملية عليها كانت <b class="num">{{ $shift->lastActivityAt()->format('Y-m-d H:i') }}</b> (قبل {{ $shift->idleFor() }} ساعة).
        <div class="small mt-1">يبدو أن الدوام انتهى وأُغلق الجهاز دون تسليم. كل دوام له وردية مستقلة: سلّم النقد للمحاسب واضغط «تسليم»، ثم يفتح بيعك التالي وردية جديدة.</div>
    </div>
    @include('staff.shifts._handover', ['s' => $summary])
    <form method="POST" action="{{ route('shifts.submit', $shift) }}">@csrf
        <input type="hidden" name="back" value="{{ $kind }}">
        <label class="form-label small">النقد الذي سلّمته من الوردية السابقة (اختياري)</label>
        <input class="form-control num mb-2" name="declared_cash" inputmode="decimal" value="{{ old('declared_cash') }}">
        @if ($shift->usd_account_id)
        <label class="form-label small">الدولار الذي سلّمته (اختياري)</label>
        <input class="form-control num mb-2" name="declared_usd" inputmode="decimal" value="{{ old('declared_usd') }}">
        @endif
        <input class="form-control form-control-sm mb-2" name="notes" placeholder="ملاحظات للمحاسب (مثال: نسيت التسليم أمس)" maxlength="500">
        <button class="btn btn-brand w-100"><i class="bi bi-box-arrow-up"></i> تسليم الوردية السابقة وبدء وردية اليوم</button>
    </form>
    <div class="small mt-2"><a href="{{ route('shifts.show', $shift) }}">عرض الوردية السابقة</a></div>
</div>
@endsection
