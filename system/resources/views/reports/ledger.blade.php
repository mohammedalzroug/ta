@extends('layouts.app')
@section('title', 'دفتر الأستاذ')
@section('content')
<x-page-header title="دفتر الأستاذ">
    @if ($result)<button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i> طباعة</button>@endif
</x-page-header>
<form class="card p-2 mb-3 no-print">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4"><label class="form-label">الحساب</label>
            <select class="form-select form-select-sm" name="account_id" required data-searchable="اكتب اسم الحساب أو رقمه...">
                <option value="">— اختر الحساب —</option>
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($account?->id === $a->id)>{{ str_repeat('· ', $a->level - 1) }}{{ $a->fullName() }}</option>@endforeach
            </select></div>
        @include('reports._filters')
        <div class="col-6 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i> عرض</button></div>
    </div>
</form>

@if ($result)
    @php $fx = $result['show_fx']; $multi = $account->is_group; @endphp
    <div class="card p-3 mb-2">
        <div class="fw-bold">{{ $account->fullName() }} @if ($fx)<span class="badge text-bg-warning">USD</span>@endif</div>
        <div class="small text-muted">من <span class="num">{{ $from }}</span> إلى <span class="num">{{ $to }}</span> — الطبيعة: {{ $account->isDebitNature() ? 'مدين' : 'دائن' }}
            @if ($branchId) — {{ $branches->firstWhere('id', $branchId)?->name }} @endif</div>
    </div>
    <div class="card"><div class="table-responsive">
    <table class="table table-sm mb-0 align-middle">
        <thead><tr>
            <th>التاريخ</th><th>القيد</th><th>البيان</th>
            @if ($fx)<th class="num">مدين $</th><th class="num">دائن $</th><th class="num">السعر</th>@endif
            <th class="num">مدين</th><th class="num">دائن</th><th class="num">الرصيد</th>
            @if ($fx)<th class="num">الرصيد $</th>@endif
        </tr></thead>
        <tbody>
        <tr class="row-group"><td colspan="{{ $fx ? 8 : 5 }}">الرصيد الافتتاحي</td><td class="num">{{ amount($result['opening']) }}</td>@if ($fx)<td class="num">{{ amount($result['opening_fx'], 2) }}</td>@endif</tr>
        @if ($result['page'] > 1)
            <tr class="row-group"><td colspan="{{ $fx ? 8 : 5 }}">رصيد منقول من الصفحة السابقة</td><td class="num">{{ amount($result['page_opening']) }}</td>@if ($fx)<td class="num">{{ amount($result['page_opening_fx'], 2) }}</td>@endif</tr>
        @endif
        @forelse ($result['rows'] as $row)
            @php $l = $row['line']; @endphp
            <tr class="{{ $l->entry->status === 'reversed' ? 'text-muted' : '' }}">
                <td class="num">{{ $l->entry_date->format('Y-m-d') }}</td>
                <td class="num"><a href="{{ route('journal.show', $l->journal_entry_id) }}">{{ $l->entry->number }}</a></td>
                <td>{{ $l->memo ?: $l->entry->description }}
                    @if ($multi)<div class="small text-muted">{{ $l->account->code }} {{ $l->account->name }}</div>@endif</td>
                @if ($fx)
                    <td class="num">{{ amount($l->fx_debit, 2, true) }}</td><td class="num">{{ amount($l->fx_credit, 2, true) }}</td>
                    <td class="num small">{{ $l->fx_rate ? amount($l->fx_rate, 4) : '' }}</td>
                @endif
                <td class="num">{{ amount($l->debit, 3, true) }}</td>
                <td class="num">{{ amount($l->credit, 3, true) }}</td>
                <td class="num fw-semibold">{{ amount($row['balance']) }}</td>
                @if ($fx)<td class="num fw-semibold">{{ amount($row['fx_balance'], 2) }}</td>@endif
            </tr>
        @empty
            <tr><td colspan="{{ $fx ? 10 : 6 }}" class="text-center text-muted py-3">لا توجد حركات في هذه الفترة</td></tr>
        @endforelse
        <tr class="row-total">
            <td colspan="{{ $fx ? 6 : 3 }}">مجموع حركة الفترة كلها والرصيد الختامي</td>
            <td class="num">{{ amount($result['total_debit']) }}</td><td class="num">{{ amount($result['total_credit']) }}</td>
            <td class="num">{{ amount($result['closing']) }}</td>
            @if ($fx)<td class="num">{{ amount($result['closing_fx'], 2) }}</td>@endif
        </tr>
        </tbody>
    </table>
    </div></div>
    @if ($result['pages'] > 1)
        @php $q = request()->except('page', 'all'); @endphp
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 no-print">
            <span class="small text-muted">الصفحة <span class="num">{{ $result['page'] }}</span> من <span class="num">{{ $result['pages'] }}</span> — <span class="num">{{ number_format($result['count']) }}</span> حركة</span>
            @if ($result['page'] > 1)<a class="btn btn-sm btn-outline-secondary" href="?{{ http_build_query($q + ['page' => $result['page'] - 1]) }}"><i class="bi bi-chevron-right"></i> السابقة</a>@endif
            @if ($result['page'] < $result['pages'])<a class="btn btn-sm btn-outline-secondary" href="?{{ http_build_query($q + ['page' => $result['page'] + 1]) }}">التالية <i class="bi bi-chevron-left"></i></a>@endif
            <a class="btn btn-sm btn-outline-secondary" href="?{{ http_build_query($q + ['page' => $result['pages']]) }}">الأخيرة</a>
            <a class="btn btn-sm btn-link" href="?{{ http_build_query($q + ['all' => 1]) }}">عرض الكل للطباعة</a>
        </div>
    @endif
    <p class="small text-muted mt-2">الرصيد موجب في اتجاه طبيعة الحساب، وسالب إذا كان عكسها.</p>
@endif
@endsection
