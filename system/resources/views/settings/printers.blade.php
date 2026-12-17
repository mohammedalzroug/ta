@extends('layouts.app')
@section('title', 'الطابعات')
@section('content')
<x-page-header title="الطابعات">
    <a href="{{ route('settings.edit') }}" class="btn btn-light"><i class="bi bi-gear"></i> الإعدادات</a>
</x-page-header>
<div class="row g-3">
<div class="col-12 col-xl-7">
    <div class="card"><div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>الطابعة</th><th>النوع</th><th>تُستخدم لـ</th><th>الفرع</th><th></th></tr></thead>
        <tbody>
        @forelse ($printers as $p)
            <tr class="{{ $p->is_active ? '' : 'text-muted' }}">
                <td class="fw-semibold">{{ $p->name }} @unless ($p->is_active)<span class="badge text-bg-secondary">موقوفة</span>@endunless
                    @if ($p->notes)<div class="small text-muted">{{ $p->notes }}</div>@endif</td>
                <td class="small">{{ $p->typeLabel() }} @if ($p->type === 'label')<span class="num">({{ $p->label_width }}×{{ $p->label_height }} مم)</span>@endif</td>
                <td class="small">{{ collect($p->documents)->map(fn ($d) => \App\Models\Printer::DOCUMENTS[$d] ?? $d)->join('، ') ?: '—' }}</td>
                <td class="small">{{ $p->branch?->name ?? 'كل الفروع' }}</td>
                <td class="text-nowrap"><a href="{{ route('printers.edit', $p) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('printers.destroy', $p) }}" class="d-inline" onsubmit="return confirm('حذف الطابعة؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted text-center py-4">لا توجد طابعات معرّفة. الإيصال يُطبع بمقاس 80 مم افتراضياً.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="alert alert-light border small mt-3 mb-0">
        <i class="bi bi-info-circle"></i> المتصفح لا يسمح للمواقع باختيار الطابعة دون نافذة الطباعة. التعريف هنا يضبط <b>مقاس الورق</b> لكل مستند (إيصال 80 أو 58 مم، ملصق بمقاسه، A4).
        لطباعة أسرع: اجعل طابعة الإيصالات هي الافتراضية في جهاز الكاشير، وفي Chrome يمكن تشغيله بخيار <span class="num">--kiosk-printing</span> ليطبع مباشرة دون نافذة.
    </div>
</div>
<div class="col-12 col-xl-5">
    <div class="card p-3">
        <div class="fw-bold mb-2">{{ $edit->exists ? 'تعديل: '.$edit->name : 'إضافة طابعة' }}</div>
        <form method="POST" action="{{ $edit->exists ? route('printers.update', $edit) : route('printers.store') }}" class="row g-2">
            @csrf @if ($edit->exists) @method('PUT') @endif
            <div class="col-12"><label class="form-label">الاسم</label><input class="form-control" name="name" value="{{ old('name', $edit->name) }}" required placeholder="مثال: طابعة الكاشير — الفرع الرئيسي"></div>
            <div class="col-12"><label class="form-label">النوع</label>
                <select class="form-select" name="type" id="ptype">@foreach (\App\Models\Printer::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $edit->type) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-6 label-only"><label class="form-label">عرض الملصق (مم)</label><input class="form-control num" name="label_width" value="{{ old('label_width', $edit->label_width ?? 40) }}" inputmode="numeric"></div>
            <div class="col-6 label-only"><label class="form-label">ارتفاع الملصق (مم)</label><input class="form-control num" name="label_height" value="{{ old('label_height', $edit->label_height ?? 25) }}" inputmode="numeric"></div>
            <div class="col-12"><label class="form-label">تُستخدم لطباعة</label>
                @foreach (\App\Models\Printer::DOCUMENTS as $k => $v)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="documents[]" value="{{ $k }}" id="d{{ $k }}" @checked(in_array($k, old('documents', $edit->documents ?? []), true))><label class="form-check-label" for="d{{ $k }}">{{ $v }}</label></div>
                @endforeach</div>
            <div class="col-12"><label class="form-label">الفرع</label>
                <select class="form-select" name="branch_id"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $edit->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $edit->notes) }}" placeholder="مثال: Xprinter XP-365B على USB"></div>
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="pact" @checked(old('is_active', $edit->exists ? $edit->is_active : true))><label class="form-check-label" for="pact">نشطة</label></div></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-brand">حفظ</button>@if ($edit->exists)<a href="{{ route('printers.index') }}" class="btn btn-light">إلغاء</a>@endif</div>
        </form>
    </div>
</div>
</div>
@push('scripts')
<script>
(() => { const t = document.getElementById('ptype'); const s = () => document.querySelectorAll('.label-only').forEach(e => e.classList.toggle('d-none', t.value !== 'label')); t.addEventListener('change', s); s(); })();
</script>
@endpush
@endsection
