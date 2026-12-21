@extends('layouts.app')
@section('title', 'الأجهزة المعطوبة المرتجعة')
@section('content')
<x-page-header title="الأجهزة المعطوبة المرتجعة"></x-page-header>
<div class="alert alert-info small py-2"><i class="bi bi-tools"></i> موظف المبيعات يتحقق من الضمان ويعمل مرتجعاً عادياً ويعلّم الجهاز «معطوب». الجهاز يدخل المخزون وينتظر هنا قرارك:
    <b>إتلاف</b> (مصروف التالف) أو <b>إرجاع للمورد</b> (مردود مشتريات يُخصم من حسابه) أو <b>صالح للبيع</b> (سليم أو أُصلح). لا تبيعه قبل القرار.</div>
<div class="d-flex flex-wrap gap-2 mb-2 no-print">
    @foreach (\App\Models\SalesReturnLine::DEFECT + ['all' => ['الكل', 'dark']] as $k => [$label, $color])
        <a href="{{ route('defective.index', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-'.$color : 'btn-outline-'.$color }}">{{ $label }}@isset($counts[$k]) <span class="badge text-bg-light">{{ $counts[$k] }}</span>@endisset</a>
    @endforeach
</div>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>الصنف</th><th>IMEI</th><th>الكمية</th><th>التكلفة</th><th>المرتجع</th><th>المستودع</th><th>الحالة</th><th class="no-print"></th></tr></thead>
    <tbody>
    @forelse ($rows as $l)
        <tr>
            <td>{{ $l->item->name }}<div class="small text-muted">{{ $l->item->code }}</div></td>
            <td class="num small">{{ $l->imei ?: '—' }}</td>
            <td class="num">{{ $l->qty }}</td>
            <td class="num">{{ money($l->cost) }}</td>
            <td class="small"><a href="{{ route('sales-returns.show', $l->sales_return_id) }}" class="num">{{ $l->salesReturn->number }}</a>
                <div class="text-muted num">{{ $l->salesReturn->return_date->toDateString() }}</div>
                @if ($l->invoiceLine?->warranty_until)<span class="badge {{ $l->invoiceLine->warranty_until->toDateString() >= $l->salesReturn->return_date->toDateString() ? 'text-bg-success' : 'text-bg-danger' }} fw-normal">ضمان حتى {{ $l->invoiceLine->warranty_until->toDateString() }}</span>@endif</td>
            <td class="small">{{ $l->salesReturn->warehouse->name }}</td>
            <td><span class="badge text-bg-{{ \App\Models\SalesReturnLine::DEFECT[$l->defect_status][1] ?? 'secondary' }}">{{ \App\Models\SalesReturnLine::DEFECT[$l->defect_status][0] ?? $l->defect_status }}</span>
                @if ($l->defect_status !== 'pending')<div class="small text-muted">{{ $l->decider?->name }} · {{ $l->defect_decided_at?->format('Y-m-d') }}
                    @if ($u = $l->decisionUrl()) · <a href="{{ $u }}">المستند</a>@endif</div>@endif
                @if ($l->defect_notes)<div class="small text-muted">{{ $l->defect_notes }}</div>@endif</td>
            <td class="no-print" style="min-width:260px">
            @if ($l->defect_status === 'pending')
                @php $src = $sources[$l->id] ?? null; @endphp
                <form method="POST" action="{{ route('defective.decide', $l) }}" class="d-flex flex-column gap-1">
                    @csrf
                    <input class="form-control form-control-sm" name="notes" placeholder="ملاحظة (اختياري)" maxlength="300">
                    <div class="d-flex gap-1 flex-wrap">
                        <button class="btn btn-sm btn-outline-danger" name="decision" value="damage" onclick="return confirm('إتلاف الجهاز وتحميل تكلفته على مصروف التالف؟')"><i class="bi bi-trash"></i> إتلاف</button>
                        <button class="btn btn-sm btn-outline-success" name="decision" value="restock" onclick="return confirm('الجهاز صالح للبيع؟')"><i class="bi bi-check2"></i> صالح للبيع</button>
                        @can('purchases.return')<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#sup{{ $l->id }}"><i class="bi bi-truck"></i> للمورد</button>@endcan
                    </div>
                    @can('purchases.return')
                    <div class="collapse" id="sup{{ $l->id }}"><div class="border rounded p-2 small">
                        @if ($src)<div class="mb-1 text-success"><i class="bi bi-link-45deg"></i> اشتُري بالفاتورة <a href="{{ route('purchases.show', $src->purchase_invoice_id) }}" class="num">{{ $src->invoice->number }}</a> من {{ $src->invoice->supplier?->name }} — يُرجع عليها بسعرها.</div>@endif
                        <select class="form-select form-select-sm mb-1" name="supplier_id">
                            <option value="">{{ $src ? 'المورد الأصلي' : 'اختر المورد' }}</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}{{ $s->currency_code === 'USD' ? ' ($)' : '' }}</option>@endforeach
                        </select>
                        @unless ($src)<input class="form-control form-control-sm num mb-1" name="unit_price" placeholder="السعر — فارغ = التكلفة {{ money($l->cost / max(1, $l->qty)) }}" inputmode="decimal">
                        <input class="form-control form-control-sm num mb-1" name="fx_rate" placeholder="سعر الصرف (لمورد بالدولار)" inputmode="decimal">@endunless
                        <button class="btn btn-sm btn-primary w-100" name="decision" value="supplier" onclick="return confirm('إرجاع الجهاز للمورد وخصم قيمته من حسابه؟')">إرجاع للمورد</button>
                    </div></div>
                    @endcan
                </form>
            @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="text-center text-muted py-3">لا توجد أجهزة</td></tr>
    @endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $rows->links() }}</div>
@endsection
