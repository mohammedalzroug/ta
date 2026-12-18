@extends('layouts.app')
@section('title', 'الحضور والانصراف')
@section('content')
@php $hm = fn ($m) => $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : '—'; @endphp
<x-page-header title="الحضور والانصراف" />
@unless ($enabled)
    <div class="alert alert-warning">الحضور والانصراف غير مفعّل. فعّله من الإعدادات العامة ← الموارد البشرية.</div>
@endunless
<form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div><label class="form-label small mb-0">اليوم</label><input type="date" class="form-control" name="date" value="{{ $date }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()"></div>
    <a class="btn btn-light" href="{{ route('attendance.index', ['date' => now()->toDateString()]) }}">اليوم</a>
    <div class="small text-muted ms-auto">الدوام الافتراضي <span class="num">{{ setting('work_start', '09:00') }} – {{ setting('work_end', '17:00') }}</span></div>
</form>
<form method="POST" action="{{ route('attendance.store') }}">
    @csrf <input type="hidden" name="date" value="{{ $date }}">
    <div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>الموظف</th><th>الدوام</th><th>الحالة</th><th>الحضور</th><th>الانصراف</th><th class="num">تأخير</th><th class="num">إضافي</th><th>ملاحظة</th></tr></thead>
        <tbody>
        @forelse ($employees as $e)
            @php $r = $records[$e->id] ?? null; $st = old("rows.{$e->id}.status", $r?->status ?? ''); @endphp
            <tr class="att-row">
                <td class="text-nowrap">{{ $e->name }}<div class="small text-muted">{{ $e->job_title }}</div></td>
                <td class="small num text-nowrap">{{ $e->workStart() }} – {{ $e->workEnd() }}</td>
                <td><select class="form-select form-select-sm att-st" name="rows[{{ $e->id }}][status]" style="min-width:90px">
                    <option value="">— لم يُسجَّل —</option>
                    @foreach (\App\Models\Attendance::STATUSES as $k => $v)<option value="{{ $k }}" @selected($st === $k)>{{ $v }}</option>@endforeach
                </select></td>
                <td><input type="time" class="form-control form-control-sm att-t" name="rows[{{ $e->id }}][check_in]" value="{{ old("rows.{$e->id}.check_in", $r?->check_in) }}"></td>
                <td><input type="time" class="form-control form-control-sm att-t" name="rows[{{ $e->id }}][check_out]" value="{{ old("rows.{$e->id}.check_out", $r?->check_out) }}"></td>
                <td class="num small {{ $r?->late_minutes ? 'text-danger' : '' }}">{{ $hm($r?->late_minutes) }}</td>
                <td class="num small {{ $r?->overtime_minutes ? 'text-success' : '' }}">{{ $hm($r?->overtime_minutes) }}</td>
                <td><input class="form-control form-control-sm" name="rows[{{ $e->id }}][notes]" value="{{ old("rows.{$e->id}.notes", $r?->notes) }}" maxlength="200"></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">لا يوجد موظفون نشطون.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    @if ($enabled && $employees->isNotEmpty())
        <div class="d-flex gap-2 mb-4">
            <button class="btn btn-brand"><i class="bi bi-check2-circle"></i> حفظ كشف اليوم</button>
            <button type="button" class="btn btn-outline-secondary" id="allPresent">الكل حاضر بوقت الدوام</button>
        </div>
    @endif
</form>

<div class="card">
    <div class="card-header bg-white fw-semibold">ملخص شهر <span class="num">{{ $month }}</span></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>الموظف</th><th class="num">حضور</th><th class="num">غياب</th><th class="num">إجازة</th><th class="num">تأخير (س:د)</th><th class="num">إضافي (س:د)</th></tr></thead>
        <tbody>
        @foreach ($employees as $e)
            @php $s = $summary[$e->id] ?? null; @endphp
            <tr><td>{{ $e->name }}</td><td class="num">{{ $s['present'] ?? 0 }}</td><td class="num {{ ($s['absent'] ?? 0) ? 'text-danger fw-semibold' : '' }}">{{ $s['absent'] ?? 0 }}</td>
                <td class="num">{{ $s['leave'] ?? 0 }}</td><td class="num">{{ $hm($s['late_minutes'] ?? 0) }}</td><td class="num">{{ $hm($s['overtime_minutes'] ?? 0) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="card-footer bg-white small text-muted">عند إعداد كشف مرتبات الشهر تُجلب أيام الغياب{{ \App\Models\Attendance::overtimeEnabled() ? ' وساعات الإضافي' : '' }} من هذا السجل، ويمكن تعديلها في الكشف قبل الترحيل.</div>
</div>
@push('scripts')
<script>
(() => {
    const sync = row => { const st = row.querySelector('.att-st').value; row.querySelectorAll('.att-t').forEach(i => i.disabled = st !== 'present'); };
    document.querySelectorAll('.att-row').forEach(row => { row.querySelector('.att-st').addEventListener('change', () => sync(row)); sync(row); });
    const times = @json($employees->mapWithKeys(fn ($e) => [$e->id => [$e->workStart(), $e->workEnd()]]));
    document.getElementById('allPresent')?.addEventListener('click', () => document.querySelectorAll('.att-row').forEach(row => {
        const st = row.querySelector('.att-st'); if (st.value) return;
        const id = st.name.match(/\d+/)[0]; st.value = 'present'; sync(row);
        const [a, b] = row.querySelectorAll('.att-t'); a.value = times[id][0]; b.value = times[id][1];
    }));
})();
</script>
@endpush
@endsection
