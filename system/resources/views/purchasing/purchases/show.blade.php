@extends('layouts.app')
@section('title', $inv->number)
@section('content')
@php
    $showCost = auth()->user()->can('inventory.costs');
    $usd = $inv->currency_code === 'USD';
    $d = $usd ? 2 : 3;
    $badge = ['posted' => 'text-bg-success', 'received' => 'text-bg-success', 'in_transit' => 'text-bg-warning', 'cancelled' => 'text-bg-danger'][$inv->status];
    $copyTargets = collect([
        ['purchases.create', ['kind' => 'local'], 'purchases.local', 'فاتورة مشتريات محلية'],
        ['purchases.create', ['kind' => 'import'], 'purchases.import', 'فاتورة استيراد'],
        ['stock-docs.create', ['type' => 'transfer'], 'stock.transfer', 'نقل بضاعة'],
        ['stock-docs.create', ['type' => 'adjustment'], 'stock.adjust', 'تسوية جرد'],
    ])->filter(fn ($t) => auth()->user()->can($t[2]));
@endphp
@if (session('labels_hint') && $inv->lines->isNotEmpty())
    <div class="alert alert-info py-2 d-flex align-items-center gap-2"><i class="bi bi-upc-scan"></i> هل تريد طباعة ملصقات الباركود لأصناف هذه الفاتورة؟
        <a href="{{ route('labels.create', ['purchase' => $inv->id]) }}" class="btn btn-sm btn-brand ms-auto">طباعة الملصقات</a></div>
@endif
<x-page-header :title="$inv->kindLabel().' — '.$inv->number">
    <a href="{{ route('labels.create', ['purchase' => $inv->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-upc-scan"></i> ملصقات كل الأصناف</a>
    @if ($inv->inTransit())
        @can('purchases.import')<a href="{{ route('purchases.receive', $inv) }}" class="btn btn-brand"><i class="bi bi-box-arrow-in-down"></i> استلام البضاعة</a>@endcan
        @can('purchases.cancel')<button class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#cancelbox"><i class="bi bi-x-circle"></i> إلغاء الفاتورة</button>@endcan
    @endif
    @if ($inv->canReturn())
        @can('purchases.return')<a href="{{ route('purchase-returns.create', ['invoice' => $inv->id]) }}" class="btn btn-outline-danger"><i class="bi bi-arrow-return-left"></i> مردود</a>@endcan
    @endif
    @if ($copyTargets->isNotEmpty())
        <div class="dropdown">
            <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-copy"></i> نسخ إلى</button>
            <ul class="dropdown-menu">
                @foreach ($copyTargets as [$route, $params, $perm, $label])
                    <li><a class="dropdown-item" href="{{ route($route, $params + ['copy' => 'purchase:'.$inv->id]) }}">{{ $label }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>
</x-page-header>

@if ($inv->inTransit())
@can('purchases.cancel')
<form method="POST" action="{{ route('purchases.cancel', $inv) }}" class="card p-3 mb-3 border-danger collapse no-print" id="cancelbox"
      onsubmit="return confirm('إلغاء الفاتورة وعكس قيدها وكل قيود تكاليف الشحن؟ لا يمكن التراجع.')">
    @csrf
    <div class="fw-semibold text-danger mb-2"><i class="bi bi-x-circle"></i> إلغاء فاتورة استيراد في الطريق</div>
    <div class="small text-muted mb-2">يُعكس قيد الفاتورة (فيرجع رصيد المورد) وقيود كل تكاليف الشحن (فترجع المبالغ للصندوق/الخزنة/شركة الشحن). إن كانت بعض التكاليف لا تُسترد فعلاً سجّلها بعد ذلك مصروفاً بقيد يدوي.</div>
    <div class="row g-2">
        <div class="col-6 col-md-3"><input type="date" class="form-control form-control-sm" name="cancel_date" value="{{ old('cancel_date', now()->toDateString()) }}" required></div>
        <div class="col-12 col-md-6"><input class="form-control form-control-sm" name="reason" value="{{ old('reason') }}" placeholder="سبب الإلغاء" required maxlength="300"></div>
        <div class="col-12 col-md-3"><button class="btn btn-sm btn-danger w-100">تأكيد الإلغاء</button></div>
    </div>
</form>
@endcan
@endif

<div class="card p-3 mb-3">
    <div class="row g-2 small">
        <div class="col-12"><span class="badge {{ $badge }}">{{ $inv->statusLabel() }}</span>
            <span class="badge text-bg-light border">{{ $inv->payment_type === 'cash' ? 'نقداً' : 'آجل' }}</span>
            @if ($usd)<span class="badge text-bg-light border">بالدولار @ <span class="num">{{ rtrim(rtrim($inv->fx_rate, '0'), '.') }}</span></span>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $inv->invoice_date->format('Y-m-d') }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">المورد:</span> @if ($inv->supplier)<a href="{{ route('suppliers.show', $inv->supplier) }}"><b>{{ $inv->supplier->name }}</b></a>@else<b>{{ $inv->partyName() }}</b>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">المستودع:</span> <b>{{ $inv->warehouse->name }}</b></div>
        @if ($inv->due_date)<div class="col-6 col-md-3"><span class="text-muted">الاستحقاق:</span> <b class="num">{{ $inv->due_date->format('Y-m-d') }}</b></div>@endif
        @if ($inv->payments->isNotEmpty())
            <div class="col-12"><span class="text-muted">السداد:</span>
                @foreach ($inv->payments as $p)
                    <span class="badge text-bg-light border fw-normal me-1">{{ $p->methodLabel() }} — {{ $p->account?->name }}: <b class="num">{{ \App\Support\Money::format($p->amount) }}</b>@if ($p->reference) · <span class="num">{{ $p->reference }}</span>@endif</span>
                @endforeach
            </div>
        @elseif ($inv->payAccount)<div class="col-6 col-md-3"><span class="text-muted">دُفعت من:</span> {{ $inv->payAccount->name }}</div>@endif
        @if ($inv->supplier_ref)<div class="col-6 col-md-3"><span class="text-muted">رقم فاتورة المورد:</span> <span class="num">{{ $inv->supplier_ref }}</span></div>@endif
        @if ($inv->received_date && $inv->isImport())<div class="col-6 col-md-3"><span class="text-muted">تاريخ الاستلام:</span> <b class="num">{{ $inv->received_date->format('Y-m-d') }}</b></div>@endif
        <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $inv->creator?->name }}</div>
        @if ($inv->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $inv->notes }}</div>@endif
        @if ($inv->isCancelled())<div class="col-12 text-danger"><i class="bi bi-x-circle"></i> أُلغيت بتاريخ <span class="num">{{ $inv->cancelled_date?->format('Y-m-d') }}</span> — {{ $inv->cancel_reason }}</div>@endif
        <div class="col-12"><span class="text-muted">القيود:</span>
            @foreach ([$inv->journalEntry, $inv->receiveEntry] as $e)
                @if ($e)@can('journal.view')<a href="{{ route('journal.show', $e) }}" class="num">{{ $e->number }}</a>@else<span class="num">{{ $e->number }}</span>@endcan @endif
            @endforeach
        </div>
    </div>
</div>

<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr>
        <th>الصنف</th><th class="num">الكمية</th><th class="num">السعر {{ $usd ? '$' : '' }}</th><th class="num">الإجمالي {{ $usd ? '$' : '' }}</th>
        @if ($usd)<th class="num d-none d-md-table-cell">بالدينار</th>@endif
        @if ($showCost && $inv->canReturn())<th class="num">نصيب الشحن</th><th class="num">تكلفة القطعة</th>@endif
        <th class="num d-none d-md-table-cell">سعر البيع</th>
    </tr></thead>
    <tbody>
    @foreach ($inv->lines as $l)
        <tr>
            <td><a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a> <span class="small text-muted">{{ $l->item->code }}</span>
                @can('inventory.view')<a href="{{ route('labels.create', ['item' => $l->item_id, 'qty' => $l->qty]) }}" class="btn btn-sm btn-link p-0 ms-1 no-print" title="ملصقات هذا الصنف ({{ $l->qty }})"><i class="bi bi-upc-scan"></i></a>@endcan
                @if ($l->imei)<div class="small text-muted num">IMEI: {{ $l->imei }}</div>@endif</td>
            <td class="num">{{ $l->qty }}</td>
            <td class="num">{{ amount($l->unit_price, $d) }}</td>
            <td class="num">{{ amount($l->line_total, $d) }}</td>
            @if ($usd)<td class="num d-none d-md-table-cell">{{ amount($l->line_base) }}</td>@endif
            @if ($showCost && $inv->canReturn())<td class="num">{{ amount($l->cost_share, 3, true) }}</td><td class="num fw-semibold">{{ amount($l->unit_cost) }}</td>@endif
            <td class="num d-none d-md-table-cell">{{ $l->sale_price ? amount($l->sale_price) : '' }}</td>
        </tr>
    @endforeach
        <tr class="row-total"><td>المجموع</td><td class="num">{{ $inv->totalQty() }}</td><td></td><td class="num">{{ money($inv->subtotal, $inv->currency_code) }}</td>
            @if ($usd)<td class="num d-none d-md-table-cell">{{ amount($inv->subtotal_base) }}</td>@endif
            @if ($showCost && $inv->canReturn())<td class="num">{{ amount($inv->costs_base, 3, true) }}</td><td></td>@endif<td class="d-none d-md-table-cell"></td></tr>
    </tbody>
</table>
</div></div>

<div class="card mb-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <b><i class="bi bi-truck"></i> تكاليف الشحن</b>
        <span class="small text-muted">تُوزَّع على {{ $inv->totalQty() }} قطعة حسب الكمية</span>
    </div>
    @if ($inv->costs->isNotEmpty())
        <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <thead><tr><th>التاريخ</th><th>البيان</th><th>الجهة</th><th class="num">المبلغ</th><th class="num">بالدينار</th></tr></thead>
            <tbody>
            @foreach ($inv->costs as $c)
                <tr><td class="num">{{ $c->cost_date->format('Y-m-d') }}</td><td>{{ $c->description }}</td><td class="small">{{ $c->sourceLabel() }}</td>
                    <td class="num">{{ money($c->amount, $c->currency_code) }}</td><td class="num">{{ amount($c->amount_base) }}</td></tr>
            @endforeach
            <tr class="row-total"><td colspan="4">مجموع التكاليف @if ($inv->totalQty())<span class="small fw-normal">— <span class="num">{{ amount(\App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($inv->costs_base) / $inv->totalQty()))) }}</span> د.ل للقطعة</span>@endif</td><td class="num">{{ amount($inv->costs_base) }}</td></tr>
            </tbody>
        </table></div>
    @else
        <div class="p-3 small text-muted">لا توجد تكاليف شحن على هذه الفاتورة.</div>
    @endif

    @if ($inv->inTransit())
        @can('purchases.import')
        <form method="POST" action="{{ route('purchases.costs.store', $inv) }}" class="p-3 border-top no-print" id="costform">
            @csrf
            <div class="fw-semibold small mb-2">إضافة تكلفة (شحن، جمرك، تخليص، نقل...) — كل ما يُصرف حتى الاستلام</div>
            <div class="row g-2">
                <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="cost_date" value="{{ old('cost_date', now()->toDateString()) }}" required></div>
                <div class="col-6 col-md-3"><input class="form-control form-control-sm" name="description" value="{{ old('description') }}" placeholder="البيان" required list="costnames"></div>
                <datalist id="costnames"><option value="شحن"><option value="شحن جوي"><option value="شحن بحري"><option value="جمرك"><option value="تخليص"><option value="نقل داخلي"></datalist>
                <div class="col-4 col-md-2"><select class="form-select form-select-sm" name="currency_code" id="ccur"><option value="LYD">دينار</option><option value="USD" @selected(old('currency_code') === 'USD')>دولار</option></select></div>
                <div class="col-8 col-md-2"><input class="form-control form-control-sm num" name="amount" value="{{ old('amount') }}" placeholder="المبلغ" inputmode="decimal" required></div>
                <div class="col-12 col-md-3">
                    <select class="form-select form-select-sm" id="csrc">
                        <optgroup label="دفع نقدي" data-cur="LYD">@foreach ($lydAccounts as $a)<option value="a{{ $a->id }}" data-cur="LYD">{{ $a->name }}</option>@endforeach</optgroup>
                        @if ($usdAccounts->isNotEmpty())<optgroup label="خزنة الدولار" data-cur="USD">@foreach ($usdAccounts as $a)<option value="a{{ $a->id }}" data-cur="USD">{{ $a->name }}</option>@endforeach</optgroup>@endif
                        <optgroup label="آجل على مورد / شركة شحن">@foreach ($costSuppliers as $s)<option value="s{{ $s->id }}" data-cur="{{ $s->currency_code }}">{{ $s->name }} ({{ $s->isForeign() ? '$' : 'د.ل' }})</option>@endforeach</optgroup>
                    </select>
                    <input type="hidden" name="source"><input type="hidden" name="pay_account_id"><input type="hidden" name="supplier_id">
                </div>
                <div class="col-6 col-md-2 d-none" id="crate-box"><input class="form-control form-control-sm num" name="fx_rate" value="{{ $rate }}" placeholder="سعر الصرف"></div>
                <div class="col-12 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-plus"></i> إضافة</button></div>
            </div>
            <div class="small text-muted mt-1" id="chint"></div>
        </form>
        @push('scripts')
        <script>
        (() => {
            const cur = document.getElementById('ccur'), src = document.getElementById('csrc'), f = document.getElementById('costform');
            function sync() {
                [...src.options].forEach(o => o.hidden = o.dataset.cur !== cur.value);
                if (src.selectedOptions[0]?.hidden) src.value = [...src.options].find(o => !o.hidden)?.value || '';
                const v = src.value || '', isSup = v.startsWith('s');
                f.source.value = isSup ? 'supplier' : 'account';
                f.pay_account_id.value = isSup ? '' : v.slice(1);
                f.supplier_id.value = isSup ? v.slice(1) : '';
                document.getElementById('crate-box').classList.toggle('d-none', !(isSup && cur.value === 'USD'));
                document.getElementById('chint').textContent = cur.value === 'USD' && !isSup ? 'من خزنة الدولار: تُحسب بالدينار بمتوسط تكلفة الدولار في الخزنة.' : '';
            }
            cur.addEventListener('change', sync); src.addEventListener('change', sync); sync();
        })();
        </script>
        @endpush
        @endcan
    @endif
</div>

<div class="row g-2">
    <div class="col-md-6 ms-auto"><div class="card p-3">
        <div class="d-flex justify-content-between"><span>قيمة البضاعة بالدينار</span><b class="num">{{ money($inv->subtotal_base) }}</b></div>
        <div class="d-flex justify-content-between"><span>تكاليف الشحن</span><b class="num">{{ money($inv->costs_base) }}</b></div>
        <hr class="my-2">
        <div class="d-flex justify-content-between fs-5"><span>{{ $inv->isCancelled() ? 'ملغاة — عُكست كل قيودها' : ($inv->inTransit() ? 'التكلفة حتى الآن' : 'تكلفة البضاعة النهائية') }}</span><b class="num">{{ money(\App\Support\Money::fromMinor(\App\Support\Money::toMinor($inv->subtotal_base) + \App\Support\Money::toMinor($inv->costs_base))) }}</b></div>
    </div></div>
</div>
@if ($inv->returns->isNotEmpty())
<div class="card mt-3"><div class="card-header bg-white fw-bold"><i class="bi bi-arrow-return-left"></i> المردودات على هذه الفاتورة</div>
<div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th class="num">الكمية</th><th class="num">القيمة</th></tr></thead>
    <tbody>
    @foreach ($inv->returns as $r)
        <tr><td class="num"><a href="{{ route('purchase-returns.show', $r) }}">{{ $r->number }}</a></td><td class="num">{{ $r->return_date->format('Y-m-d') }}</td>
            <td class="num">{{ $r->lines->sum('qty') }}</td><td class="num">{{ money($r->total, $r->currency_code) }}</td></tr>
    @endforeach
    </tbody>
</table></div></div>
@endif
<div class="mt-3"><x-attachments :model="$inv" /></div>
<p class="small text-muted mt-2 no-print">الفاتورة مرحّلة ولا تُعدّل. للتصحيح: مردود مشتريات، أو إلغاء فاتورة الاستيراد قبل استلامها، أو قيد عكسي من المحاسب.</p>
@endsection
