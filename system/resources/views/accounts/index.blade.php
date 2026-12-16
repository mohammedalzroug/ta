@extends('layouts.app')
@section('title', 'دليل الحسابات')
@section('content')
<x-page-header title="دليل الحسابات">
    @can('accounts.manage')<a href="{{ route('accounts.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> حساب جديد</a>@endcan
</x-page-header>
<div class="card p-2 mb-2 no-print">
    <input id="filter" class="form-control" placeholder="ابحث برقم الحساب أو اسمه..." value="{{ $q }}">
</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle" id="tree">
    <thead><tr><th>الرقم</th><th>اسم الحساب</th><th class="num">الرصيد</th><th class="no-print"></th></tr></thead>
    <tbody>
    @foreach ($accounts as $a)
        <tr class="{{ $a->is_group ? 'row-group' : '' }} {{ $a->is_active ? '' : 'text-muted' }}" data-search="{{ $a->code }} {{ $a->name }}">
            <td class="num">{{ $a->code }}</td>
            <td class="indent-{{ min($a->level, 5) }}">
                @if ($a->is_group)<i class="bi bi-folder2-open text-brand"></i>@else<i class="bi bi-dot"></i>@endif
                {{ $a->name }}
                @if ($a->isForeign())<span class="badge text-bg-warning">{{ $a->currency_code }}</span>@endif
                @if ($a->branch)<span class="badge text-bg-light border">{{ $a->branch->name }}</span>@endif
                @unless ($a->allow_manual)<span class="badge text-bg-light border" title="تتم الحركة عليه من شاشاته فقط"><i class="bi bi-lock"></i></span>@endunless
                @unless ($a->is_active)<span class="badge text-bg-secondary">موقوف</span>@endunless
            </td>
            <td class="num {{ str_starts_with($balances[$a->id] ?? '0', '-') ? 'text-danger' : '' }}">{{ amount($balances[$a->id] ?? 0, 3, true) }}</td>
            <td class="no-print text-nowrap">
                @can('reports.ledger')<a class="btn btn-sm btn-link p-0 px-1" href="{{ route('reports.ledger', ['account_id' => $a->id]) }}" title="دفتر الأستاذ"><i class="bi bi-book"></i></a>@endcan
                @can('accounts.manage')
                    @if ($a->is_group)<a class="btn btn-sm btn-link p-0 px-1" href="{{ route('accounts.create', ['parent' => $a->id]) }}" title="إضافة حساب فرعي"><i class="bi bi-plus-circle"></i></a>@endif
                    <a class="btn btn-sm btn-link p-0 px-1" href="{{ route('accounts.edit', $a) }}" title="تعديل"><i class="bi bi-pencil"></i></a>
                @endcan
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2">الرصيد يُعرض حسب طبيعة الحساب حتى اليوم؛ الأحمر يعني رصيداً عكس طبيعته. <i class="bi bi-lock"></i> = لا يقبل القيود اليدوية.</p>
@push('scripts')
<script>
const f = document.getElementById('filter');
const apply = () => {
    const q = f.value.trim();
    document.querySelectorAll('#tree tbody tr').forEach(tr => tr.style.display = !q || tr.dataset.search.includes(q) ? '' : 'none');
};
f.addEventListener('input', apply); apply();
</script>
@endpush
@endsection
