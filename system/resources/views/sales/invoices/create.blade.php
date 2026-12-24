@extends('layouts.app')
@section('title', $label)
@section('focus', '1')
@section('content')
<style>.paysum{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;margin:.35rem 0;text-align:center}.paysum>div{border:1px solid var(--bs-border-color);border-radius:.5rem;padding:.25rem}.paysum span{display:block;font-size:.75rem;color:var(--bs-secondary-color)}.paysum b{font-size:1.05rem}.paysum .ps-rest.due{border-color:var(--bs-danger);background:rgba(220,53,69,.08)}.paysum .ps-rest.due b{color:var(--bs-danger);font-size:1.25rem}.paysum .ps-rest.done{border-color:var(--bs-success);background:rgba(25,135,84,.08)}.paysum .ps-rest.done b{color:var(--bs-success)}.quickpay-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(88px,1fr));gap:4px}.quickpay-grid .btn{white-space:nowrap;padding-inline:.3rem}.quickpay-grid .btn.d-none{display:none!important}</style>
@php
    $pos = $kind === 'pos';
    $canPrice = auth()->user()->can('sales.price_edit');
    $branchCash = $lydAccounts->first();
    $canDelivery = $deliveryCompanies->isNotEmpty();
    $canServices = auth()->user()->can('sales.services');
@endphp
<x-page-header :title="$pos ? 'نقطة البيع' : $label">
    <button type="button" class="btn btn-outline-danger btn-sm" id="clear-cart" title="إلغاء الفاتورة"><i class="bi bi-trash3"></i><span class="d-none d-lg-inline"> إلغاء</span></button>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="hold" title="تعليق الفاتورة"><i class="bi bi-pause-circle"></i><span class="d-none d-lg-inline"> تعليق</span></button>
    <button type="button" class="btn btn-outline-secondary btn-sm position-relative" data-bs-toggle="offcanvas" data-bs-target="#heldBox" title="الفواتير المعلقة"><i class="bi bi-hourglass"></i><span class="d-none d-lg-inline"> المعلقة</span>
        <span class="position-absolute top-0 start-0 translate-middle badge rounded-pill text-bg-warning d-none" id="held-count">0</span></button>
    @if ($recent !== null)<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="offcanvas" data-bs-target="#recentBox" title="فواتيري اليوم"><i class="bi bi-clock-history"></i><span class="d-none d-lg-inline"> فواتيري اليوم</span></button>@endif
    @can('sales.return')<a href="{{ route('sales-returns.create') }}" class="btn btn-outline-secondary btn-sm" title="مرتجع"><i class="bi bi-arrow-return-right"></i><span class="d-none d-lg-inline"> مرتجع</span></a>@endcan
    @if ($canServices)<button type="button" class="btn btn-outline-primary btn-sm" id="svc-open" data-bs-toggle="modal" data-bs-target="#svcModal" title="إضافة خدمة"><i class="bi bi-tools"></i><span class="d-none d-lg-inline"> خدمة</span></button>@endif
    @if ($pos)<button type="button" class="btn btn-sm btn-outline-success d-none" id="net-pill" title="حالة الاتصال والمزامنة"><i class="bi bi-wifi"></i> <span id="net-text"></span></button>@endif
    @can('shifts.close')<a href="{{ route('shifts.current') }}" class="btn btn-outline-secondary btn-sm" title="الوردية وإقفالها"><i class="bi bi-door-closed"></i><span class="d-none d-lg-inline"> {{ $shift ? 'الوردية '.$shift->number : 'الوردية' }}</span></a>@endcan
</x-page-header>
@if ($last)
    <div class="alert alert-success py-2 d-flex flex-wrap gap-2 align-items-center no-print">
        <span><i class="bi bi-check2-circle"></i> آخر فاتورة: <a href="{{ route('sales.show', $last) }}" class="num fw-bold">{{ $last->number }}</a> — <b class="num">{{ money($last->total, $last->currency_code) }}</b></span>
        <a href="{{ route('sales.receipt', $last) }}" target="_blank" class="btn btn-sm btn-success ms-auto"><i class="bi bi-printer"></i> طباعة الإيصال</a>
    </div>
@endif
@if ($copy)<div class="alert alert-secondary small py-2"><i class="bi bi-copy"></i> منسوخ من {{ $copy['source_label'] }} — الأسعار من أسعار البيع الحالية.</div>@endif

<form method="POST" action="{{ route('sales.store', $kind) }}" id="saleform" autocomplete="off">
@csrf
@if ($onShift ?? null)
<input type="hidden" name="shift_id" value="{{ $onShift->id }}">
<div class="alert alert-warning py-2 mb-2"><i class="bi bi-clock-history"></i> <b>فاتورة منسية</b> على الوردية <b class="num">{{ $onShift->number }}</b> ({{ $onShift->user->name }} — {{ $onShift->branch?->name }}):
    تُسجَّل باسم {{ $onShift->user->name }}، والنقد يدخل خزينته ضمن ورديته. <a href="{{ route('shifts.show', $onShift) }}">رجوع للوردية</a></div>
@endif
<input type="hidden" name="client_uuid" id="client-uuid">
<input type="hidden" name="customer_id" id="cust-id" value="{{ $customer?->id }}">

<div class="pos-grid">
{{-- 1) البحث عن الصنف: أول ما يراه الكاشير --}}
<div class="pos-search position-relative">
    <div class="input-group input-group-lg">
        <input class="form-control" id="search" placeholder="🔍 الكود أو الاسم أو الباركود" autocomplete="off" @if ($pos) autofocus @endif>
        <button type="button" class="btn btn-outline-secondary d-none" id="cam" title="مسح بالكاميرا"><i class="bi bi-camera"></i></button>
    </div>
    <div class="list-group position-absolute shadow w-100" id="results" style="z-index:20; top:100%; max-height:320px; overflow:auto"></div>
</div>

{{-- 2) الأصناف: الأكثر مبيعاً أو حسب القسم --}}
<div class="pos-products">
    <div class="pos-cats" id="cats">
        <button type="button" class="active" data-cat="">⭐ الأكثر مبيعاً</button>
        @foreach ($categories as $c)<button type="button" data-cat="{{ $c->id }}">{{ $c->name }}</button>@endforeach
    </div>
    <div class="pos-tiles" id="tiles"></div>
</div>

{{-- 3) السلة --}}
<div class="pos-cart">
    <div id="svcs"></div>
    <div id="lines"></div>
    <div id="empty" class="text-center text-muted py-3 small">السلة فارغة — اختر صنفاً أو امسح الباركود{{ $canServices ? '، أو أضف خدمة' : '' }}</div>
</div>

{{-- 4) الدفع --}}
<div class="pos-pay card p-2 p-md-3">
    <div class="position-relative mb-2">
        <div id="cust-chip" class="{{ $customer ? '' : 'd-none' }} form-control d-flex justify-content-between align-items-center">
            <span><i class="bi bi-person-check text-success"></i> <b id="cust-name">{{ $customer?->name }}</b> <span class="small text-muted" id="cust-bal"></span></span>
            <button type="button" class="btn btn-sm btn-link text-danger p-0" id="cust-clear"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="input-group {{ $customer ? 'd-none' : '' }}" id="cust-search-box">
            <span class="input-group-text"><i class="bi bi-person"></i></span>
            <input class="form-control" id="cust-q" placeholder="{{ $pos ? 'زبون نقدي — أو ابحث عن عميل' : 'ابحث عن العميل بالاسم أو الهاتف' }}">
            @can('customers.manage')<button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#newCust" title="عميل جديد"><i class="bi bi-person-plus"></i></button>@endcan
        </div>
        <div class="list-group position-absolute shadow w-100" id="cust-results" style="z-index:30"></div>
    </div>
    @if (! $pos || $canUsd)
        <div class="row g-2 mb-2 {{ $canUsd ? '' : 'd-none' }}">
            <div class="col-6"><select class="form-select" name="currency_code" id="cur"><option value="LYD">بالدينار</option><option value="USD" @selected(old('currency_code') === 'USD')>بالدولار $</option></select></div>
            <div class="col-6 d-none" id="rate-box"><div class="input-group"><span class="input-group-text small">السعر</span><input class="form-control num" name="fx_rate" id="rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal"></div></div>
        </div>
    @endif

    <div class="d-flex justify-content-between small text-muted d-none" id="sub-row"><span>قبل الخصم</span><span class="num" id="subtotal">0</span></div>
    @if ($canPrice)
        <div class="d-flex justify-content-between align-items-center"><span class="small text-muted">خصم</span><input class="form-control form-control-sm num text-end" style="max-width:120px" name="discount" id="discount" value="{{ old('discount') }}" inputmode="decimal" placeholder="0"></div>
    @endif
    <div class="d-flex justify-content-between fs-5 my-1"><span>الصافي</span><b class="num" id="total">0</b></div>

    <div class="quickpay-grid mb-1" id="quickpay">
        <button type="button" class="btn btn-outline-success" data-all="cash"><i class="bi bi-cash"></i> نقداً</button>
        <button type="button" class="btn btn-outline-primary lyd-only" data-all="card"><i class="bi bi-credit-card"></i> بطاقة</button>
        <button type="button" class="btn btn-outline-info lyd-only" data-all="transfer"><i class="bi bi-phone"></i> تحويل</button>
        @if ($canUsd)<button type="button" class="btn btn-outline-success lyd-only" data-all="usd"><i class="bi bi-currency-dollar"></i> دولار</button>@endif
        <button type="button" class="btn btn-outline-warning" data-all="credit"><i class="bi bi-hourglass-split"></i> آجل</button>
        @if ($canDelivery)<button type="button" class="btn btn-outline-dark lyd-only" data-all="delivery"><i class="bi bi-truck"></i> توصيل</button>@endif
    </div>
    @if ($canDelivery)
    <div class="border rounded p-2 my-1 d-none" id="delivery-box">
        <div class="small fw-semibold mb-1"><i class="bi bi-truck"></i> بيانات التوصيل</div>
        <div class="row g-1">
            <div class="col-12"><select class="form-select form-select-sm" name="delivery[company_id]" id="dcompany">
                @foreach ($deliveryCompanies as $c)<option value="{{ $c->id }}" data-fee="{{ (float) $c->default_fee }}" @selected(old('delivery.company_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-6"><input class="form-control form-control-sm" name="delivery[recipient_name]" value="{{ old('delivery.recipient_name') }}" placeholder="اسم المستلم" maxlength="120"></div>
            <div class="col-6"><input class="form-control form-control-sm num" name="delivery[recipient_phone]" value="{{ old('delivery.recipient_phone') }}" placeholder="هاتف المستلم" maxlength="30"></div>
            <div class="col-12"><input class="form-control form-control-sm" name="delivery[address]" value="{{ old('delivery.address') }}" placeholder="العنوان" maxlength="255"></div>
            <div class="col-6"><input class="form-control form-control-sm num" name="delivery[tracking]" value="{{ old('delivery.tracking') }}" placeholder="رقم الشحنة" maxlength="60"></div>
            <div class="col-6"><input class="form-control form-control-sm num" name="delivery[fee]" id="dfee" value="{{ old('delivery.fee') }}" placeholder="عمولة التوصيل" inputmode="decimal"></div>
        </div>
        <div class="small text-muted mt-1">تخرج البضاعة من المخزون، وتبقى القيمة على شركة التوصيل حتى التحصيل.</div>
    </div>
    @endif
    <div id="payments" class="mt-1"></div>
    <div class="d-flex justify-content-between align-items-center">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="addpay"><i class="bi bi-plus-lg"></i> دفع متعدد</button>
        <div class="d-flex gap-1 align-items-center cash-tender" id="tender-box"><span class="small text-muted">المستلم</span><input class="form-control form-control-sm num" style="max-width:95px" id="tendered" inputmode="decimal"></div>
    </div>
    <div class="small text-end" id="change"></div>
    <div class="paysum d-none" id="paysum">
        <div><span>المطلوب</span><b class="num" id="ps-total"></b></div>
        <div><span>المدفوع</span><b class="num" id="ps-paid"></b></div>
        <div class="ps-rest"><span id="ps-rest-label">المتبقي</span><b class="num" id="ps-rest"></b></div>
    </div>
    <div class="small" id="paystate"></div>
    <input type="hidden" name="usd_rate" id="usd-rate">

    <a class="small text-decoration-none text-muted" data-bs-toggle="collapse" href="#more-box"><i class="bi bi-sliders"></i> المزيد: التاريخ{{ $warehouses->count() > 1 ? '، المستودع' : '' }}، اسم الزبون، ملاحظات</a>
    <div class="collapse {{ old('customer_name') || old('notes') ? 'show' : '' }}" id="more-box"><div class="row g-2 mt-1">
        <div class="col-6"><input type="date" class="form-control form-control-sm" name="invoice_date" value="{{ old('invoice_date', ($onShift ?? null)?->opened_at?->toDateString() ?? now()->toDateString()) }}" @unless($canPrice) readonly @endunless></div>
        <div class="col-6 {{ $warehouses->count() > 1 ? '' : 'd-none' }}"><select class="form-select form-select-sm" name="warehouse_id" id="wh">@foreach ($warehouses as $w)<option value="{{ $w->id }}" data-branch="{{ $w->branch_id }}" @selected(old('warehouse_id', $defaultWarehouse?->id) == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
        <div class="col-6" id="walkin"><input class="form-control form-control-sm" name="customer_name" value="{{ old('customer_name') }}" placeholder="اسم الزبون" maxlength="150"></div>
        <div class="col-6 walkin2"><input class="form-control form-control-sm num" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="هاتف الزبون" maxlength="30"></div>
        <div class="col-12"><input class="form-control form-control-sm" name="notes" value="{{ old('notes') }}" placeholder="ملاحظات" maxlength="500"></div>
    </div></div>
</div>

</div>{{-- /pos-grid --}}

<div class="totals-bar card p-2 px-3">
    <div class="d-flex align-items-center gap-3">
        <div class="small text-muted">القطع <b class="num text-body" id="cnt">0</b></div>
        <div class="fs-5 fw-bold num" id="total2">0</div>
        <button class="btn btn-brand btn-lg ms-auto" id="submit" disabled><i class="bi bi-check2-circle"></i> {{ $pos ? 'دفع' : 'حفظ الفاتورة' }}</button>
    </div>
</div>
</form>

<template id="tpl">
    <div class="jline cart-line">
        <input type="hidden" data-name="item_id">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="flex-grow-1 lh-sm"><div class="fw-semibold item-name"></div><div class="small text-muted"><span class="item-code"></span> <span class="avail"></span></div></div>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 remove"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="d-flex gap-2 mt-1 align-items-center">
            <div class="input-group input-group-sm" style="max-width:120px">
                <button type="button" class="btn btn-outline-secondary minus">−</button>
                <input class="form-control num text-center qty" data-name="qty" inputmode="numeric">
                <button type="button" class="btn btn-outline-secondary plus">+</button>
            </div>
            <span class="small text-muted">×</span>
            <input class="num price {{ $canPrice ? 'form-control form-control-sm' : 'form-control-plaintext form-control-sm p-0' }}" style="max-width:100px" data-name="unit_price" inputmode="decimal" @unless($canPrice) readonly tabindex="-1" @endunless>
            <div class="fw-bold num line-total ms-auto">0</div>
        </div>
        <div class="imei-box d-none mt-1"><input class="form-control form-control-sm num" data-name="imei" placeholder="IMEI (اختياري)"></div>
    </div>
</template>
<template id="svctpl">
    <div class="jline cart-line svc-line">
        <input type="hidden" data-sname="type"><input type="hidden" data-sname="description"><input type="hidden" data-sname="amount"><input type="hidden" data-sname="employee_id"><input type="hidden" data-sname="pay_share">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="flex-grow-1 lh-sm"><div class="fw-semibold"><i class="bi bi-tools text-brand"></i> <span class="svc-desc"></span></div><div class="small text-muted svc-meta"></div></div>
            <div class="fw-bold num svc-amount"></div>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 svc-remove"><i class="bi bi-x-lg"></i></button>
        </div>
    </div>
</template>
<template id="paytpl">
    <div class="mb-1 pay-row">
        <select class="form-select form-select-sm pmethod" data-pname="method" style="max-width:120px">
            <option value="cash">نقداً</option><option value="card" class="lyd-only">بطاقة</option><option value="transfer" class="lyd-only">تحويل</option>@if ($canUsd)<option value="usd" class="lyd-only">دولار $</option>@endif<option value="credit">آجل</option>@if ($canDelivery)<option value="delivery" class="lyd-only">توصيل</option>@endif
        </select>
        <input class="form-control form-control-sm num pamount" data-pname="amount" inputmode="decimal" placeholder="المبلغ" style="max-width:120px">
        <select class="form-select form-select-sm pacc" data-pname="account_id">
            @foreach ($lydAccounts as $a)<option value="{{ $a->id }}" data-cur="LYD" @selected($branchCash?->id === $a->id)>{{ $a->name }}</option>@endforeach
            @foreach ($usdAccounts as $a)<option value="{{ $a->id }}" data-cur="USD">{{ $a->name }}</option>@endforeach
        </select>
        @if ($machineBranches->count() > 1)
        <select class="form-select form-select-sm pbranch d-none" data-pname="machine_branch_id" style="max-width:170px" title="عند تعطل ماكينة الفرع: ادفع على ماكينة فرع آخر، فتدخل القيمة حسابه وتبقى الفاتورة هنا">
            <option value="">ماكينة هذا الفرع</option>
            @foreach ($machineBranches as $b)<option value="{{ $b->id }}">ماكينة {{ $b->name }}</option>@endforeach
        </select>
        @endif
        <span class="small text-muted num pfx d-none"></span>
        <button type="button" class="btn btn-sm btn-outline-danger premove"><i class="bi bi-x"></i></button>
        <input class="form-control form-control-sm pref d-none" data-pname="reference" maxlength="60">
    </div>
</template>

<div class="offcanvas offcanvas-start" tabindex="-1" id="heldBox">
    <div class="offcanvas-header"><h6 class="offcanvas-title"><i class="bi bi-hourglass"></i> الفواتير المعلقة</h6><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
    <div class="offcanvas-body p-0"><div class="list-group list-group-flush" id="held-list"></div>
        <div class="small text-muted p-3">الفاتورة المعلقة تُحفظ على هذا الجهاز فقط ولا تُرحَّل ولا تخصم من المخزون حتى تستعيدها وترحّلها.</div></div>
</div>
@if ($recent !== null)
<div class="offcanvas offcanvas-start" tabindex="-1" id="recentBox">
    <div class="offcanvas-header"><h6 class="offcanvas-title"><i class="bi bi-clock-history"></i> فواتيري اليوم <span class="badge text-bg-light num">{{ $recent->count() }} · {{ money($recent->sum('total_base')) }}</span></h6><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
    <div class="offcanvas-body p-0"><div class="list-group list-group-flush">
        @forelse ($recent as $r)
            <div class="list-group-item d-flex justify-content-between align-items-center">
                <a href="{{ route('sales.show', $r) }}" class="text-decoration-none"><b class="num">{{ $r->number }}</b><div class="small text-muted">{{ $r->created_at?->format('m-d H:i') }} · {{ $r->partyName() }}</div></a>
                <div class="text-end"><div class="num fw-bold">{{ money($r->total, $r->currency_code) }}</div><a href="{{ route('sales.receipt', $r) }}" target="_blank" class="small"><i class="bi bi-printer"></i> إيصال</a></div>
            </div>
        @empty
            <div class="p-3 text-muted small">لا توجد فواتير اليوم بعد.</div>
        @endforelse
    </div></div>
</div>
@endif

@can('customers.manage')
<div class="modal fade" id="newCust" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">عميل جديد</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">الاسم</label><input class="form-control" id="nc-name"></div>
        <div class="mb-2"><label class="form-label">الهاتف <span class="text-danger">*</span></label><input class="form-control num" id="nc-phone" inputmode="tel"></div>
        @unless ($pos)<div class="mb-2"><label class="form-label">عملة الحساب</label><select class="form-select" id="nc-cur"><option value="LYD">دينار</option><option value="USD">دولار</option></select></div>@endunless
        <div class="small text-danger" id="nc-err"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-brand" id="nc-save">حفظ واختيار</button></div>
</div></div></div>
@endcan

@if ($canServices)
<div class="modal fade" id="svcModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title"><i class="bi bi-tools"></i> إضافة خدمة</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="btn-group w-100 mb-2" role="group" id="svc-types">
            @foreach (\App\Models\SalesInvoiceService::TYPES as $t => [$tl, $acc, $hasTech])
                <input type="radio" class="btn-check" name="svc_type_pick" id="svc-{{ $t }}" value="{{ $t }}" data-tech="{{ $hasTech ? 1 : 0 }}" @checked($loop->first)>
                <label class="btn btn-outline-primary" for="svc-{{ $t }}">{{ $tl }}</label>
            @endforeach
        </div>
        <div class="mb-2"><label class="form-label">الوصف</label><input class="form-control" id="svc-desc" maxlength="200" placeholder="مثال: تركيب شاشة — تفليش — تبديل سوكت شحن"></div>
        <div class="mb-2 position-relative" id="svc-part-box"><label class="form-label">قطعة الغيار المركّبة <span class="text-muted small">(اختياري — من المخزون، مثل الشاشة)</span></label>
            <input class="form-control" id="svc-part-q" placeholder="ابحث باسم القطعة أو امسح الباركود" autocomplete="off">
            <div class="list-group position-absolute shadow d-none" id="svc-part-results" style="z-index:30;left:0;right:0;max-height:220px;overflow:auto"></div>
            <div class="d-none align-items-center gap-2 mt-1 p-2 border rounded" id="svc-part-picked">
                <div class="flex-grow-1 small"><b id="svc-part-name"></b><div class="text-muted" id="svc-part-stock"></div></div>
                <input class="form-control form-control-sm num" id="svc-part-price" style="max-width:110px" inputmode="decimal" @unless($canPrice) readonly @endunless>
                <button type="button" class="btn btn-sm btn-outline-danger" id="svc-part-clear"><i class="bi bi-x"></i></button>
            </div></div>
        <div class="mb-2"><label class="form-label" id="svc-amount-label">أجرة التركيب / الخدمة (د.ل)</label><input class="form-control num" id="svc-amount" inputmode="decimal"></div>
        <div class="small mb-2 fw-semibold" id="svc-total"></div>
        <div class="mb-2" id="svc-tech-box"><label class="form-label">الفني</label>
            <select class="form-select" id="svc-tech"><option value="">— اختر الفني —</option>
                @foreach ($technicians as $t)<option value="{{ $t->id }}" data-rate="{{ (float) $t->technician_rate }}">{{ $t->name }} ({{ (float) $t->technician_rate }}%)</option>@endforeach
            </select>
            <div class="form-text" id="svc-share"></div>
            <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="svc-pay" checked><label class="form-check-label small" for="svc-pay">صرف نصيب الفني <b>نقداً الآن</b> من خزينتي (حتى لو دفع الزبون بالبطاقة)</label></div></div>
        <div class="small text-danger" id="svc-err"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-brand" id="svc-add"><i class="bi bi-plus-lg"></i> إضافة للفاتورة</button></div>
</div></div></div>
@endif

<div class="modal fade" id="camModal" tabindex="-1"><div class="modal-dialog modal-fullscreen-sm-down"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">مسح الباركود</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-0 bg-black"><video id="camvideo" playsinline muted style="width:100%;max-height:70vh"></video></div>
</div></div></div>
@push('scripts')
@if ($pos)
<script>window.POS_OFFLINE_CONFIG = {user: @json(auth()->id()), data: @json(route('offline.data')), sync: @json(route('offline.sync')), ping: @json(url('/up')), sw: @json(asset('sw.js')), csrf: @json(csrf_token())};</script>
<script src="{{ asset('js/pos-offline.js') }}" defer></script>
@endif
<script>
(() => {
    const POS = @json($pos), CAN_PRICE = @json($canPrice), SEARCH = @json(route('items.search')), CUST = @json(route('customers.search'));
    const old = @json($oldLines), oldPays = @json(old('payments', [])), oldSvcs = @json(array_values(old('services', [])));
    const svcBox = document.getElementById('svcs'), TECHS = @json($technicians->pluck('name', 'id')), SVC_TYPES = @json(collect(\App\Models\SalesInvoiceService::TYPES)->map(fn ($t) => $t[0]));
    const box = document.getElementById('lines'), tpl = document.getElementById('tpl'), wh = document.getElementById('wh');
    const search = document.getElementById('search'), results = document.getElementById('results'), payBox = document.getElementById('payments');
    const curSel = document.getElementById('cur');
    let customer = @json($customer ? ['id' => $customer->id, 'name' => $customer->name, 'currency' => $customer->currency_code] : null);
    let autoPay = true;
    const cur = () => curSel?.value || 'LYD';
    const dec = () => cur() === 'USD' ? 2 : 3;
    const toNum = v => { const n = parseFloat(String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫]/g, '.').replace(/[,\s]/g, '')); return isNaN(n) ? 0 : n; };
    const fmt = n => n.toLocaleString('en-US', {minimumFractionDigits: dec(), maximumFractionDigits: dec()});
    const round = n => Math.round(n * 1000) / 1000;
    // الدفع بالدولار داخل فاتورة الدينار: المبلغ بالدولار × سعر اليوم
    const dayRate = () => toNum(document.getElementById('rate')?.value);
    const isUsdRow = r => r.querySelector('.pmethod').value === 'usd' && cur() !== 'USD';
    const payVal = r => { const v = toNum(r.querySelector('.pamount').value); return isUsdRow(r) ? round(v * dayRate()) : v; };
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const priceOf = it => (!POS && it.wholesale_price && toNum(it.wholesale_price) > 0 ? toNum(it.wholesale_price) : toNum(it.sale_price));
    // بالدولار: سعر الدينار ÷ سعر الصرف (نفس حساب الخادم)
    const usdPrice = it => { const r = toNum(document.getElementById('rate')?.value); return r > 0 ? Math.round(priceOf(it) / r * 100) / 100 : ''; };
    const repriceAll = () => box.querySelectorAll('[data-item]').forEach(el => { const it = JSON.parse(el.dataset.item); el.querySelector('.price').value = cur() === 'USD' ? usdPrice(it) : priceOf(it); });

    // ===== السلة =====
    function renumber() {
        [...box.children].forEach((el, i) => el.querySelectorAll('[data-name]').forEach(inp => inp.name = `lines[${i}][${inp.dataset.name}]`));
        [...svcBox.children].forEach((el, i) => el.querySelectorAll('[data-sname]').forEach(inp => inp.name = `services[${i}][${inp.dataset.sname}]`));
        document.getElementById('empty').style.display = box.children.length || svcBox.children.length ? 'none' : '';
        update();
    }
    function addService(d) {
        const el = document.getElementById('svctpl').content.firstElementChild.cloneNode(true);
        for (const k of ['type', 'description', 'amount', 'employee_id', 'pay_share']) el.querySelector(`[data-sname=${k}]`).value = d[k] ?? '';
        el.dataset.svc = JSON.stringify(d);
        el.querySelector('.svc-desc').textContent = d.description || SVC_TYPES[d.type];
        el.querySelector('.svc-meta').textContent = SVC_TYPES[d.type] + (d.employee_id ? ' · الفني: ' + (TECHS[d.employee_id] || '') + (d.pay_share == 1 ? ' · نصيبه يُصرف نقداً' : ' · نصيبه مع المرتب') : '');
        el.querySelector('.svc-amount').textContent = fmt(toNum(d.amount));
        el.querySelector('.svc-remove').onclick = () => { el.remove(); renumber(); };
        svcBox.append(el); renumber(); flash(el);
    }
    const svcData = () => [...svcBox.children].map(el => JSON.parse(el.dataset.svc));
    if (document.getElementById('svcModal')) {
        const typeOf = () => document.querySelector('[name=svc_type_pick]:checked');
        let part = null; // قطعة الغيار المختارة من المخزون
        const partPrice = () => part ? toNum(document.getElementById('svc-part-price').value) : 0;
        const syncSvc = () => {
            const t = typeOf(), tech = document.getElementById('svc-tech'), hasTech = t.dataset.tech === '1';
            document.getElementById('svc-tech-box').classList.toggle('d-none', !hasTech);
            document.getElementById('svc-part-box').classList.toggle('d-none', t.value === 'software');
            document.getElementById('svc-amount-label').textContent = t.value === 'installation' ? 'أجرة التركيب (د.ل)' : t.value === 'maintenance' ? 'أجرة الصيانة (د.ل)' : 'قيمة الخدمة (د.ل)';
            const rate = parseFloat(tech.selectedOptions[0]?.dataset.rate || 0), amt = toNum(document.getElementById('svc-amount').value);
            const pay = document.getElementById('svc-pay').checked;
            document.getElementById('svc-share').innerHTML = hasTech && tech.value && amt
                ? `نصيب الفني <b>${rate}%</b> من الأجرة فقط = <b class="num">${fmt(Math.round(amt * rate * 10) / 1000)}</b> د.ل` + (part ? ' <span class="text-muted">(قطعة الغيار لا تدخل في النسبة)</span>' : '') + (pay ? '' : ' — يُضاف لمستحقاته ويُصرف مع المرتب') : '';
            document.getElementById('svc-total').innerHTML = part && amt ? `الزبون يدفع: القطعة <span class="num">${fmt(partPrice())}</span> + الأجرة <span class="num">${fmt(amt)}</span> = <span class="num text-brand">${fmt(partPrice() + amt)}</span> د.ل` : '';
        };
        const partQ = document.getElementById('svc-part-q'), partRes = document.getElementById('svc-part-results');
        let partTimer, partList = [];
        const pickPart = it => {
            part = it; partRes.classList.add('d-none'); partQ.value = ''; partQ.classList.add('d-none');
            document.getElementById('svc-part-name').textContent = it.name;
            document.getElementById('svc-part-stock').innerHTML = stockBadge(it.qty);
            document.getElementById('svc-part-price').value = priceOf(it);
            document.getElementById('svc-part-picked').classList.replace('d-none', 'd-flex');
            if (!document.getElementById('svc-desc').value.trim()) document.getElementById('svc-desc').value = (typeOf().value === 'installation' ? 'تركيب ' : 'صيانة — ') + it.name;
            syncSvc(); document.getElementById('svc-amount').focus();
        };
        const clearPart = () => { part = null; partQ.classList.remove('d-none'); document.getElementById('svc-part-picked').classList.replace('d-flex', 'd-none'); syncSvc(); };
        document.getElementById('svc-part-clear').onclick = clearPart;
        partQ.addEventListener('input', () => {
            clearTimeout(partTimer);
            partTimer = setTimeout(async () => {
                const q = partQ.value.trim(); if (!q) { partRes.classList.add('d-none'); return; }
                partList = await fetchItems({q});
                partRes.innerHTML = partList.map((it, i) => `<button type="button" class="list-group-item list-group-item-action small" data-i="${i}"><b>${esc(it.name)}</b> <span class="num">${fmt(priceOf(it))}</span> ${stockBadge(it.qty)}</button>`).join('') || '<div class="list-group-item small text-muted">لا توجد نتائج</div>';
                partRes.classList.remove('d-none');
            }, 250);
        });
        partQ.addEventListener('keydown', async e => { if (e.key === 'Enter') { e.preventDefault(); const l = await fetchItems({q: partQ.value.trim()}); if (l.length === 1) pickPart(l[0]); } });
        partRes.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) pickPart(partList[b.dataset.i]); });
        document.getElementById('svcModal').addEventListener('input', syncSvc);
        document.getElementById('svcModal').addEventListener('change', syncSvc);
        document.getElementById('svcModal').addEventListener('shown.bs.modal', () => { syncSvc(); document.getElementById('svc-desc').focus(); });
        document.getElementById('svc-add').onclick = () => {
            const t = typeOf(), amt = toNum(document.getElementById('svc-amount').value), tech = document.getElementById('svc-tech').value, err = document.getElementById('svc-err');
            if (!(amt > 0)) { err.textContent = 'أدخل قيمة الخدمة.'; return; }
            if (t.dataset.tech === '1' && !tech && Object.keys(TECHS).length) { err.textContent = 'اختر الفني.'; return; }
            err.textContent = '';
            if (part && t.value !== 'software') addItem(part, {unit_price: partPrice()});
            addService({type: t.value, description: document.getElementById('svc-desc').value.trim(), amount: amt, employee_id: t.dataset.tech === '1' ? tech : '',
                pay_share: t.dataset.tech === '1' && tech && document.getElementById('svc-pay').checked ? 1 : 0});
            document.getElementById('svc-desc').value = ''; document.getElementById('svc-amount').value = ''; clearPart();
            bootstrap.Modal.getInstance(document.getElementById('svcModal')).hide();
        };
    }
    function addItem(it, data = {}) {
        const same = [...box.children].find(el => el.querySelector('[data-name=item_id]').value == it.id);
        if (same && !data.force) { const q = same.querySelector('.qty'); q.value = (parseInt(q.value) || 0) + 1; update(); flash(same); return; }
        const el = tpl.content.firstElementChild.cloneNode(true);
        el.querySelector('[data-name=item_id]').value = it.id;
        el.dataset.item = JSON.stringify({id: it.id, name: it.name, code: it.code, sale_price: it.sale_price, wholesale_price: it.wholesale_price, track_imei: it.track_imei, image: it.image, warranty: it.warranty});
        el.querySelector('.item-name').textContent = it.name;
        el.querySelector('.item-name').dataset.itemQuick = it.id;
        el.querySelector('.item-code').textContent = it.code;
        el.dataset.stock = it.qty ?? '';
        el.querySelector('.avail').innerHTML = stockBadge(it.qty) + (it.warranty ? ` <span class="badge text-bg-success fw-normal"><i class="bi bi-shield-check"></i> ضمان ${esc(it.warranty)}</span>` : '');
        el.querySelector('.qty').value = data.qty || 1;
        const p = el.querySelector('.price');
        p.value = data.unit_price != null && data.unit_price !== '' ? toNum(data.unit_price) : (cur() === 'USD' ? usdPrice(it) : priceOf(it));
        if (it.track_imei || data.imei) { el.querySelector('.imei-box').classList.remove('d-none'); if (data.imei) el.querySelector('[data-name=imei]').value = data.imei; }
        el.querySelector('.remove').onclick = () => { el.remove(); renumber(); };
        el.querySelector('.minus').onclick = () => { const q = el.querySelector('.qty'); q.value = Math.max(1, (parseInt(q.value) || 1) - 1); update(); };
        el.querySelector('.plus').onclick = () => { const q = el.querySelector('.qty'); q.value = (parseInt(q.value) || 0) + 1; update(); };
        el.addEventListener('input', update);
        box.prepend(el); renumber(); flash(el);
    }
    const flash = el => { el.classList.add('flash'); setTimeout(() => el.classList.remove('flash'), 400); };

    function totals() {
        let sub = 0, qty = 0;
        for (const el of box.children) {
            const q = parseInt(el.querySelector('.qty').value) || 0, p = toNum(el.querySelector('.price').value);
            el.querySelector('.qty').classList.toggle('is-invalid', q <= 0);
            el.querySelector('.line-total').textContent = fmt(q * p);
            sub += q * p; qty += q;
        }
        for (const el of svcBox.children) sub += toNum(el.querySelector('[data-sname=amount]').value);
        const disc = toNum(document.getElementById('discount')?.value);
        return {sub: round(sub), qty, disc, total: round(sub - disc)};
    }
    function update() {
        const t = totals();
        document.getElementById('subtotal').textContent = fmt(t.sub);
        document.getElementById('sub-row').classList.toggle('d-none', !(t.disc > 0));
        document.getElementById('total').textContent = document.getElementById('total2').textContent = fmt(t.total) + (cur() === 'USD' ? ' $' : ' د.ل');
        document.getElementById('cnt').textContent = t.qty;
        if (autoPay && payBox.children.length === 1) {
            const r0 = payBox.children[0];
            r0.querySelector('.pamount').value = t.total > 0 ? (isUsdRow(r0) && dayRate() > 0 ? Math.ceil(t.total / dayRate() * 100) / 100 : t.total) : '';
        }
        const rows = [...payBox.children];
        // دفع متعدد: السطر الأخير المضاف يأخذ المتبقي تلقائياً حتى يعدّله الكاشير
        const autoRow = rows.length > 1 ? rows.find(r => r.dataset.auto === '1') : null;
        if (autoRow) {
            const rest = round(t.total - rows.filter(r => r !== autoRow).reduce((s, r) => s + payVal(r), 0));
            autoRow.querySelector('.pamount').value = rest > 0 ? (isUsdRow(autoRow) && dayRate() > 0 ? Math.ceil(rest / dayRate() * 100) / 100 : rest) : '';
        }
        rows.forEach(r => { const fx = r.querySelector('.pfx'); fx.classList.toggle('d-none', !isUsdRow(r)); if (isUsdRow(r)) fx.textContent = toNum(r.querySelector('.pamount').value) + ' $ × ' + dayRate() + ' = ' + fmt(payVal(r)) + ' د.ل'; });
        const usdRate = document.getElementById('usd-rate'); if (usdRate) usdRate.value = dayRate() || '';
        const paid = round(rows.reduce((s, r) => s + payVal(r), 0));
        const usdVal = round(rows.filter(isUsdRow).reduce((s, r) => s + payVal(r), 0));
        const credit = [...payBox.children].some(r => r.querySelector('.pmethod').value === 'credit' && toNum(r.querySelector('.pamount').value) > 0);
        let diff = round(t.total - paid);
        // زيادة من الدولار = باقٍ يُرد بالدينار
        const usdChange = diff < 0 && usdVal > 0 && -diff < usdVal && !credit ? -diff : 0;
        if (usdChange) diff = 0;
        const st = document.getElementById('paystate');
        let ok = (box.children.length > 0 || svcBox.children.length > 0) && t.total > 0 && diff === 0 && t.disc >= 0 && t.disc <= t.sub && ![...box.querySelectorAll('.qty')].some(q => !(parseInt(q.value) > 0));
        const ps = document.getElementById('paysum');
        ps.classList.toggle('d-none', rows.length < 2);
        if (rows.length > 1) {
            document.getElementById('ps-total').textContent = fmt(t.total);
            document.getElementById('ps-paid').textContent = fmt(paid);
            const restBox = ps.querySelector('.ps-rest');
            restBox.classList.toggle('due', diff > 0); restBox.classList.toggle('done', diff <= 0 && t.total > 0);
            document.getElementById('ps-rest-label').textContent = usdChange ? 'الباقي للزبون' : diff < 0 ? 'زيادة' : 'المتبقي';
            document.getElementById('ps-rest').textContent = usdChange ? fmt(usdChange) : diff === 0 ? '✓ مكتمل' : fmt(Math.abs(diff));
        }
        st.innerHTML = rows.length > 1 ? '' : usdChange ? `<span class="text-success">الباقي للزبون بالدينار: <b class="num">${fmt(usdChange)}</b></span>` : diff > 0 ? `<span class="text-danger">متبقٍ <b class="num">${fmt(diff)}</b> — أضفه لطريقة دفع</span>` : diff < 0 ? `<span class="text-danger">الدفعات تزيد عن الفاتورة بـ <b class="num">${fmt(-diff)}</b></span>` : '';
        const over = [...box.children].filter(el => el.dataset.stock !== '' && el.dataset.stock != null && (parseInt(el.querySelector('.qty').value) || 0) > parseFloat(el.dataset.stock));
        box.querySelectorAll('.jline').forEach(el => el.classList.toggle('over-stock', over.includes(el)));
        if (over.length) { ok = false; st.innerHTML += `<div class="text-danger"><i class="bi bi-exclamation-triangle"></i> الكمية المطلوبة أكبر من الرصيد: ${over.map(el => esc(el.querySelector('.item-name').textContent)).join('، ')}</div>`; }
        if (credit && !customer) { ok = false; st.innerHTML += '<div class="text-danger">البيع الآجل يتطلب اختيار العميل.</div>'; }
        if (credit && customer && customer.currency !== cur()) { ok = false; st.innerHTML += '<div class="text-danger">عملة حساب العميل تختلف عن عملة الفاتورة.</div>'; }
        const cashPay = [...payBox.children].filter(r => r.querySelector('.pmethod').value === 'cash').reduce((s, r) => s + toNum(r.querySelector('.pamount').value), 0);
        const tend = toNum(document.getElementById('tendered').value);
        document.getElementById('change').innerHTML = tend > 0 && cashPay > 0 ? (tend >= cashPay ? `الباقي للزبون: <b class="num text-success">${fmt(tend - cashPay)}</b>` : '<span class="text-danger">أقل من المبلغ النقدي</span>') : '';
        const dBox = document.getElementById('delivery-box');
        if (dBox) {
            const dRows = [...payBox.children].filter(r => r.querySelector('.pmethod').value === 'delivery');
            dBox.classList.toggle('d-none', !dRows.length);
            if (dRows.length && payBox.children.length > 1) { ok = false; st.innerHTML += '<div class="text-danger">فاتورة التوصيل: اجعل «توصيل» طريقة الدفع الوحيدة.</div>'; }
        }
        document.getElementById('submit').disabled = !ok;
        payUI();
    }
    // دفع واحد: تكفي أزرار الطريقة. التقسيم يُظهر صفوف الدفع
    function payUI() {
        const rows = [...payBox.children], multi = rows.length > 1;
        const single = !multi && rows[0] ? rows[0].querySelector('.pmethod').value : null;
        payBox.classList.toggle('single', !multi && single !== 'usd'); // الدولار يُظهر خانة المبلغ المستلم بالدولار
        document.querySelectorAll('#quickpay [data-all]').forEach(b => b.classList.toggle('active', b.dataset.all === single));
        document.getElementById('tender-box').classList.toggle('invisible', !rows.some(r => r.querySelector('.pmethod').value === 'cash'));
    }
    document.getElementById('discount')?.addEventListener('input', update);
    document.getElementById('tendered').addEventListener('input', update);

    // ===== الدفع =====
    function syncPayRow(r) {
        const m = r.querySelector('.pmethod').value, acc = r.querySelector('.pacc'), ref = r.querySelector('.pref');
        ref.classList.toggle('d-none', !['card', 'transfer'].includes(m));
        ref.placeholder = m === 'card' ? 'رقم التفويض (اختياري)' : 'المصرف المحوِّل منه (اختياري)';
        acc.classList.toggle('d-none', m !== 'cash');
        const mb = r.querySelector('.pbranch');
        if (mb) {
            const here = document.getElementById('wh')?.selectedOptions[0]?.dataset.branch;
            [...mb.options].forEach(o => o.hidden = o.value !== '' && o.value === here);
            if (mb.selectedOptions[0]?.hidden || m !== 'card') mb.value = '';
            mb.classList.toggle('d-none', m !== 'card');
            mb.classList.toggle('border-warning', !!mb.value);
        }
        [...acc.options].forEach(o => o.hidden = o.dataset.cur !== cur());
        if (acc.selectedOptions[0]?.hidden) acc.value = [...acc.options].find(o => !o.hidden)?.value || '';
        r.querySelectorAll('.lyd-only').forEach(o => o.hidden = cur() === 'USD');
        if (cur() === 'USD' && ['card', 'transfer', 'usd'].includes(m)) r.querySelector('.pmethod').value = 'cash';
        r.querySelector('.pamount').placeholder = m === 'usd' ? 'المبلغ $' : 'المبلغ';
    }
    function renamePays() { [...payBox.children].forEach((r, i) => { r.querySelectorAll('[data-pname]').forEach(x => x.name = `payments[${i}][${x.dataset.pname}]`); syncPayRow(r); }); update(); }
    function addPay(data = {}) {
        const r = document.getElementById('paytpl').content.firstElementChild.cloneNode(true);
        if (data.method) r.querySelector('.pmethod').value = data.method;
        if (data.amount != null) r.querySelector('.pamount').value = data.amount;
        if (data.account_id) r.querySelector('.pacc').value = data.account_id;
        if (data.reference) r.querySelector('.pref').value = data.reference;
        if (data.machine_branch_id && r.querySelector('.pbranch')) r.querySelector('.pbranch').value = data.machine_branch_id;
        r.querySelector('.pbranch')?.addEventListener('change', () => syncPayRow(r));
        r.querySelector('.premove').onclick = () => {
            const wasAuto = r.dataset.auto === '1'; r.remove();
            if (!payBox.children.length) addPay();
            if (payBox.children.length === 1) { autoPay = true; payBox.children[0].dataset.auto = '0'; }
            else if (wasAuto) payBox.lastElementChild.dataset.auto = '1';
            renamePays();
        };
        r.querySelector('.pmethod').addEventListener('change', () => { syncPayRow(r); update(); });
        if (data.auto) r.dataset.auto = '1';
        r.querySelector('.pamount').addEventListener('input', () => { autoPay = false; r.dataset.auto = '0'; update(); });
        payBox.append(r); renamePays();
    }
    // دفع متعدد: الكاشير يكتب ما دفعه الزبون في الطريقة الأولى، والمتبقي ينتقل للطريقة الجديدة تلقائياً
    document.getElementById('addpay').onclick = () => {
        autoPay = false;
        [...payBox.children].forEach(r => r.dataset.auto = '0');
        const used = [...payBox.children].map(r => r.querySelector('.pmethod').value);
        const next = ['cash', 'card', 'transfer', 'usd'].find(m => !used.includes(m) && (cur() === 'LYD' || m === 'cash')
            && [...document.getElementById('paytpl').content.querySelectorAll('.pmethod option')].some(o => o.value === m)) || 'cash';
        addPay({method: next, auto: true});
        update();
        const first = payBox.children[0]?.querySelector('.pamount');
        if (first) { first.focus(); first.select(); }
    };
    document.querySelectorAll('#quickpay [data-all]').forEach(b => b.onclick = () => {
        payBox.innerHTML = ''; autoPay = true; addPay({method: b.dataset.all}); update();
    });

    // ===== التوصيل =====
    const dComp = document.getElementById('dcompany'), dFee = document.getElementById('dfee');
    const dHint = () => { if (dComp && dFee) dFee.placeholder = 'العمولة (افتراضي ' + (dComp.selectedOptions[0]?.dataset.fee || 0) + ')'; };
    dComp?.addEventListener('change', dHint); dHint();

    // ===== العملة =====
    curSel?.addEventListener('change', () => {
        document.getElementById('rate-box').classList.toggle('d-none', cur() !== 'USD');
        document.querySelectorAll('#quickpay .lyd-only').forEach(b => b.classList.toggle('d-none', cur() === 'USD'));
        document.getElementById('svc-open')?.classList.toggle('d-none', cur() === 'USD');
        repriceAll(); renamePays();
    });
    document.getElementById('rate')?.addEventListener('change', () => { if (cur() === 'USD') repriceAll(); update(); });

    // ===== العميل =====
    const cq = document.getElementById('cust-q'), cres = document.getElementById('cust-results');
    let ctimer, clist = [];
    function setCustomer(c) {
        customer = c;
        document.getElementById('cust-id').value = c ? c.id : '';
        document.getElementById('cust-chip').classList.toggle('d-none', !c);
        document.getElementById('cust-search-box').classList.toggle('d-none', !!c);
        document.querySelectorAll('#walkin, .walkin2').forEach(x => x.classList.toggle('d-none', !!c));
        if (c) {
            document.getElementById('cust-name').textContent = c.name;
            document.getElementById('cust-bal').textContent = c.balance != null ? '· الرصيد ' + toNum(c.balance).toLocaleString('en-US') + (c.currency === 'USD' ? ' $' : '') : '';
            if (curSel && c.currency !== cur()) { curSel.value = c.currency; curSel.dispatchEvent(new Event('change')); }
        }
        cres.innerHTML = ''; cq.value = ''; update();
    }
    cq.addEventListener('input', () => { clearTimeout(ctimer); ctimer = setTimeout(async () => {
        if (!cq.value.trim()) { cres.innerHTML = ''; return; }
        clist = await (await fetch(CUST + '?q=' + encodeURIComponent(cq.value.trim()), {headers: {Accept: 'application/json'}})).json();
        cres.innerHTML = clist.map((c, i) => `<button type="button" class="list-group-item list-group-item-action small" data-c="${i}">${esc(c.name)} <span class="text-muted num">${esc(c.phone)}</span>${c.currency === 'USD' ? ' ($)' : ''}</button>`).join('') || '<div class="list-group-item small text-muted">لا يوجد</div>';
    }, 250); });
    cres.addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (b) setCustomer(clist[b.dataset.c]); });
    document.getElementById('cust-clear').onclick = () => setCustomer(null);
    document.getElementById('nc-save')?.addEventListener('click', async () => {
        const r = await fetch(@json(route('customers.store')), {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('[name=_token]').value},
            body: JSON.stringify({name: document.getElementById('nc-name').value || document.getElementById('nc-phone').value, phone: document.getElementById('nc-phone').value, currency_code: document.getElementById('nc-cur')?.value || 'LYD'})});
        const d = await r.json();
        if (!r.ok) { document.getElementById('nc-err').textContent = d.message || 'تعذر الحفظ'; return; }
        setCustomer(d); bootstrap.Modal.getInstance(document.getElementById('newCust')).hide();
    });

    // ===== البحث والاختصارات =====
    async function fetchItems(params) {
        try {
            const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), 4000);
            const r = await fetch(SEARCH + '?' + new URLSearchParams({...params, warehouse_id: wh.value}), {headers: {Accept: 'application/json'}, signal: ctl.signal});
            clearTimeout(t);
            if (r.ok) return r.json();
            if (!window.POS_OFFLINE) return [];
        } catch (e) { if (!window.POS_OFFLINE) return []; }
        return window.POS_OFFLINE.search(params, wh.value); // دون اتصال: البحث في النسخة المحفوظة على الجهاز
    }
    let timer, last = [];
    function show(list) {
        last = list;
        results.innerHTML = list.map((it, i) => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-i="${i}">
            <span><span class="fw-semibold">${esc(it.name)}</span> <small class="text-muted">${esc(it.code)}</small><div class="small">${stockBadge(it.qty)}</div></span><span class="num fw-bold text-brand">${fmt(priceOf(it))}</span></button>`).join('')
            || (search.value.trim() ? '<div class="list-group-item text-muted small">لا توجد نتائج</div>' : '');
    }
    const pick = it => { addItem(it); search.value = ''; show([]); if (POS) search.focus(); };
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => show(search.value.trim() ? await fetchItems({q: search.value.trim()}) : []), 250); });
    search.addEventListener('keydown', async e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); clearTimeout(timer);
        if (!search.value.trim()) return;
        const list = await fetchItems({q: search.value.trim()});
        list.length === 1 ? pick(list[0]) : show(list);
    });
    results.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) pick(last[b.dataset.i]); });
    // ===== لوحة الأصناف والأقسام =====
    const TOP = @json($tiles), tilesBox = document.getElementById('tiles');
    let tileList = [];
    function renderTiles(list) {
        tileList = list;
        tilesBox.innerHTML = list.map((t, i) => `<button type="button" class="pos-tile" data-t="${i}">
            ${t.image ? `<img src="${esc(t.image)}" alt="">` : ''}<span class="t-name">${esc(t.name)}</span><span class="t-price num">${fmt(priceOf(t))}</span>
            <span class="t-qty">${stockBadge(t.qty)}</span></button>`).join('')
            || '<div class="text-muted small p-2">لا توجد أصناف في هذا القسم</div>';
    }
    tilesBox.addEventListener('click', e => { const b = e.target.closest('[data-t]'); if (b) addItem(tileList[b.dataset.t]); });
    document.getElementById('cats').addEventListener('click', async e => {
        const b = e.target.closest('[data-cat]'); if (!b) return;
        document.querySelectorAll('#cats [data-cat]').forEach(x => x.classList.toggle('active', x === b));
        renderTiles(b.dataset.cat ? await fetchItems({category_id: b.dataset.cat}) : TOP);
    });
    // أرصدة «الأكثر مبيعاً» في المستودع الحالي
    async function refreshTop() {
        if (!TOP.length) return;
        const info = new Map((await fetchItems({ids: TOP.map(t => t.id).join(',')})).map(i => [i.id, i.qty]));
        TOP.forEach(t => t.qty = info.get(t.id) ?? 0);
        if (document.querySelector('#cats .active')?.dataset.cat === '') renderTiles(TOP);
    }
    renderTiles(TOP); refreshTop();

    // ===== إلغاء وتعليق الفاتورة (يُحفظ على الجهاز) =====
    const HOLD_KEY = 'pos-held-{{ auth()->id() }}-{{ $kind }}';
    const held = () => JSON.parse(localStorage.getItem(HOLD_KEY) || '[]');
    const saveHeld = list => { localStorage.setItem(HOLD_KEY, JSON.stringify(list)); drawHeld(); };
    function cartData() {
        return [...box.children].map(el => ({item: JSON.parse(el.dataset.item), qty: el.querySelector('.qty').value, unit_price: el.querySelector('.price').value, imei: el.querySelector('[data-name=imei]').value}));
    }
    function resetCart() {
        box.innerHTML = ''; svcBox.innerHTML = ''; payBox.innerHTML = ''; autoPay = true; addPay({method: 'cash'});
        setCustomer(null); document.getElementById('tendered').value = '';
        if (document.getElementById('discount')) document.getElementById('discount').value = '';
        renumber();
    }
    function drawHeld() {
        const list = held(), cnt = document.getElementById('held-count');
        cnt.textContent = list.length; cnt.classList.toggle('d-none', !list.length);
        document.getElementById('held-list').innerHTML = list.map((h, i) => `<div class="list-group-item d-flex justify-content-between align-items-center gap-2">
            <div><b>${esc(h.customer?.name || 'زبون نقدي')}</b><div class="small text-muted">${esc(h.at)} · ${h.lines.length} صنف · <span class="num">${fmt(h.total)}</span></div></div>
            <div class="d-flex gap-1"><button type="button" class="btn btn-sm btn-brand" data-restore="${i}">استعادة</button><button type="button" class="btn btn-sm btn-outline-danger" data-drop="${i}"><i class="bi bi-x"></i></button></div></div>`).join('')
            || '<div class="p-3 text-muted small">لا توجد فواتير معلقة.</div>';
    }
    document.getElementById('hold').onclick = () => {
        if (!box.children.length && !svcBox.children.length) { uiAlert('السلة فارغة.'); return; }
        const list = held();
        list.unshift({at: new Date().toLocaleString('en-GB', {hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit'}), customer, lines: cartData(), services: svcData(), total: totals().total});
        saveHeld(list); resetCart();
    };
    document.getElementById('clear-cart').onclick = async () => { if ((box.children.length || svcBox.children.length) && await uiConfirm('إلغاء الفاتورة الحالية وتفريغ السلة؟')) resetCart(); };
    document.getElementById('held-list').addEventListener('click', async e => {
        const r = e.target.closest('[data-restore]'), d = e.target.closest('[data-drop]');
        if (d && await uiConfirm('حذف الفاتورة المعلقة؟')) { const list = held(); list.splice(+d.dataset.drop, 1); saveHeld(list); }
        if (r) {
            if (box.children.length && !(await uiConfirm('السلة الحالية ستُستبدل. متابعة؟'))) return;
            const list = held();
            const h = list.splice(+r.dataset.restore, 1)[0]; saveHeld(list); resetCart();
            if (h.customer) setCustomer(h.customer);
            h.lines.slice().reverse().forEach(l => addItem(l.item, {...l, force: true}));
            (h.services || []).forEach(addService);
            bootstrap.Offcanvas.getInstance(document.getElementById('heldBox'))?.hide();
        }
    });
    drawHeld();

    // ===== الكاميرا =====
    if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
        const camBtn = document.getElementById('cam'), modalEl = document.getElementById('camModal'), video = document.getElementById('camvideo');
        camBtn.classList.remove('d-none');
        let stream, running = false;
        const detector = new BarcodeDetector();
        camBtn.onclick = async () => {
            try { stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}}); } catch (e) { uiError('تعذر فتح الكاميرا: ' + e.message); return; }
            video.srcObject = stream; await video.play(); running = true;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            const loop = async () => {
                if (!running) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length) {
                        running = false; bootstrap.Modal.getInstance(modalEl).hide();
                        const list = await fetchItems({q: codes[0].rawValue});
                        list.length === 1 ? pick(list[0]) : (search.value = codes[0].rawValue, show(list));
                        return;
                    }
                } catch (e) {}
                requestAnimationFrame(loop);
            };
            loop();
        };
        modalEl.addEventListener('hidden.bs.modal', () => { running = false; stream?.getTracks().forEach(t => t.stop()); });
    }

    wh.addEventListener('change', async () => {
        [...payBox.children].forEach(syncPayRow);
        if (!box.children.length) return;
        const info = new Map((await fetchItems({ids: [...box.querySelectorAll('[data-name=item_id]')].map(i => i.value).join(',')})).map(i => [String(i.id), i]));
        for (const el of box.children) { const it = info.get(el.querySelector('[data-name=item_id]').value); if (it) { el.dataset.stock = it.qty; el.querySelector('.avail').innerHTML = stockBadge(it.qty); } }
        refreshTop();
    });
    const newUuid = () => { const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        const h = [...b].map(x => x.toString(16).padStart(2, '0')).join(''); return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`; };
    document.getElementById('client-uuid').value = newUuid();
    document.getElementById('saleform').setAttribute('data-confirm-js', '');
    document.getElementById('saleform').addEventListener('submit', async e => {
        if (!confirmSubmit(e, POS ? '' : 'حفظ فاتورة الجملة؟ لا يمكن تعديلها بعد الحفظ.')) return;
        document.getElementById('submit').disabled = true;
        if (!POS || !window.POS_OFFLINE) return;
        // نقطة البيع: إذا لم يتوفر اتصال بالخادم تُحفظ الفاتورة على الجهاز وتُرسل لاحقاً
        e.preventDefault();
        const form = e.target;
        if (await window.POS_OFFLINE.online()) { HTMLFormElement.prototype.submit.call(form); return; }
        window.POS_OFFLINE.queue(form, totals().total);
        resetCart();
        document.getElementById('client-uuid').value = newUuid();
        search.focus();
    });

    (async () => {
        if (old.length) {
            const info = new Map((await fetchItems({ids: old.map(l => l.item_id).join(',')})).map(i => [i.id, i]));
            old.slice().reverse().forEach(l => addItem(info.get(+l.item_id) || l.item, {...l, force: true}));
        }
        oldSvcs.forEach(addService);
        if (oldPays.length) { autoPay = false; oldPays.forEach(p => addPay(p)); } else addPay({method: 'cash'});
        curSel?.dispatchEvent(new Event('change'));
        renumber();
    })();
})();
</script>
@endpush
@endsection
