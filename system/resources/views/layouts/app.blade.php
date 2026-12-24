<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4361ee">
    <title>@yield('title', 'الرئيسية') — {{ config('app.product') }}</title>
    @include('partials.brand-head')
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
@php $focus = trim($__env->yieldContent('focus')) !== ''; @endphp
<body class="{{ $focus ? 'focus-mode' : '' }}">
<nav class="navbar navbar-brand-bar fixed-top no-print" style="height:56px">
    <div class="container-fluid">
        <button class="btn btn-link text-body {{ $focus ? '' : 'd-lg-none' }} p-0 ms-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="القائمة">
            <i class="bi bi-list fs-3"></i>
        </button>
        <a class="navbar-brand me-auto ms-2 fw-bold" href="{{ route('dashboard') }}">
            <img src="{{ asset('img/raseen-mark.svg') }}" class="brand-mark" alt="">
            <span class="brand-name">رَصين <small>ERP</small></span>
            <span class="brand-shop d-none d-md-inline">{{ company_name() }}</span>
        </a>
        <div class="dropdown">
            <button class="btn btn-sm user-chip dropdown-toggle" data-bs-toggle="dropdown">
                <i class="bi bi-person-circle"></i> <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-start">
                <li><span class="dropdown-item-text small text-muted">{{ auth()->user()->role?->name }} — {{ auth()->user()->branch?->name ?? 'كل الفروع' }}</span></li>
                @if (\App\Models\Attendance::enabled() && auth()->user()->employee)
                    <li><form method="POST" action="{{ route('attendance.punch') }}">@csrf<input type="hidden" name="type" value="in"><button class="dropdown-item"><i class="bi bi-box-arrow-in-left"></i> تسجيل حضوري</button></form></li>
                    <li><form method="POST" action="{{ route('attendance.punch') }}">@csrf<input type="hidden" name="type" value="out"><button class="dropdown-item"><i class="bi bi-box-arrow-right"></i> تسجيل انصرافي</button></form></li>
                @endif
                <li><a class="dropdown-item" href="{{ route('password.edit') }}"><i class="bi bi-key"></i> تغيير كلمة المرور</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    @php
                        $openShift = \App\Models\Shift::openFor(auth()->user());
                    @endphp
                    <form method="POST" action="{{ route('logout') }}" @if ($openShift) data-logout-shift="{{ route('shifts.show', $openShift) }}" data-shift-no="{{ $openShift->number }}" @endif>@csrf
                        <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-left"></i> تسجيل الخروج</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="{{ $focus ? 'offcanvas' : 'offcanvas-lg' }} offcanvas-end sidebar p-2 no-print" tabindex="-1" id="sidebar">
    <div class="offcanvas-header {{ $focus ? '' : 'd-lg-none' }}">
        <h5 class="offcanvas-title">القائمة</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"></button>
    </div>
    <div class="offcanvas-body d-block p-0">
        @php
            // [عنوان القسم, الأيقونة, [[عنوان فرعي|null, [[route, icon, label, perm, pattern, params]...]]...]]
            $u = auth()->user();
            $menu = [
                ['المبيعات', 'bi-cart3', [
                    [null, [
                        ['sales.create', 'bi-cart-check', 'نقطة البيع', 'sales.pos', 'sales.create:pos', ['kind' => 'pos']],
                        ['sales.create', 'bi-truck', 'فاتورة مبيعات جملة', 'sales.wholesale', 'sales.create:wholesale', ['kind' => 'wholesale']],
                        ['sales.index', 'bi-receipt-cutoff', 'فواتير المبيعات', 'sales.view', 'sales.index|sales.show'],
                        $u->can('sales.view') ? null : ($u->can('sales.browse') ? ['sales.index', 'bi-receipt-cutoff', 'تصفح فواتير المبيعات', 'sales.browse', 'sales.index|sales.show']
                            : ['sales.index', 'bi-receipt-cutoff', 'فواتيري اليوم', 'sales.review_shift', 'sales.index|sales.show']),
                        ['sales-returns.index', 'bi-arrow-return-right', 'مرتجعات المبيعات', 'sales.view', 'sales-returns.*'],
                        ['warranties.index', 'bi-shield-check', 'قائمة الضمانات', 'warranties.view', 'warranties.*'],
                        ['defective.index', 'bi-tools', 'الأجهزة المعطوبة المرتجعة', 'stock.adjust', 'defective.*'],
                        ['shifts.current', 'bi-door-closed', 'ورديتي وتسليمها', 'shifts.close', 'shifts.current'],
                        ['offline.index', 'bi-wifi-off', 'مبيعات دون إنترنت للمراجعة', 'shifts.manage', 'offline.*'],
                    ]],
                    ['التوصيل والصيانة', [
                        ['delivery.index', 'bi-truck', 'طلبات التوصيل', 'delivery.manage', 'delivery.index|delivery.show|delivery-companies.*'],
                        ['maintenance.create', 'bi-phone', 'استلام جهاز صيانة / سوفت وير', 'maintenance.receive', 'maintenance.create'],
                        ['maintenance.index', 'bi-tools', 'أجهزة الصيانة والسوفت وير', 'maintenance.view', 'maintenance.index|maintenance.show|maintenance.deliver'],
                    ]],
                    ['العملاء', [
                        ['customers.index', 'bi-people', 'العملاء', 'customers.view', 'customers.*'],
                        ['customer-receipts.index', 'bi-wallet2', 'القبض من العملاء', 'customer_receipts.create', 'customer-receipts.*'],
                    ]],
                ]],
                ['المشتريات', 'bi-bag', [
                    [null, [
                        ['purchases.create', 'bi-cart-plus', 'فاتورة مشتريات محلية', 'purchases.local', 'purchases.create:local', ['kind' => 'local']],
                        ['purchases.create', 'bi-airplane', 'فاتورة استيراد', 'purchases.import', 'purchases.create:import', ['kind' => 'import']],
                        ['purchases.index', 'bi-receipt', 'فواتير المشتريات', 'purchases.view', 'purchases.index|purchases.show|purchases.receive'],
                        ['purchase-returns.index', 'bi-arrow-return-left', 'مردودات المشتريات', 'purchases.view', 'purchase-returns.*'],
                    ]],
                    ['النواقص والطلبات', [
                        ['shortages.index', 'bi-exclamation-triangle', 'نواقص المحل', 'purchases.request', 'shortages.*'],
                        ['purchase-requests.index', 'bi-clipboard-check', 'طلبات الشراء', 'purchases.request', 'purchase-requests.*'],
                    ]],
                    ['الموردون والعملة', [
                        ['suppliers.index', 'bi-person-vcard', 'الموردون', 'suppliers.view', 'suppliers.*'],
                        ['supplier-payments.index', 'bi-cash-coin', 'سداد الموردين', 'suppliers.view', 'supplier-payments.*'],
                        ['currency.index', 'bi-safe', 'خزنة الدولار وشراء العملة', 'currency.exchange', 'currency.*'],
                    ]],
                ]],
                ['المخزون', 'bi-box-seam', [
                    [null, [
                        ['items.index', 'bi-box-seam', 'الأصناف', 'inventory.view', 'items.*'],
                        ['categories.index', 'bi-tags', 'أقسام الأصناف', 'items.manage', 'categories.*'],
                        ['stock-docs.create', 'bi-arrow-left-right', 'نقل بضاعة', 'stock.transfer', 'stock-docs.create:transfer', ['type' => 'transfer']],
                        ['stock-docs.create', 'bi-clipboard-check', 'تسوية جرد', 'stock.adjust', 'stock-docs.create:adjustment', ['type' => 'adjustment']],
                        ['stock-docs.create', 'bi-trash3', 'إتلاف بضاعة (تالف)', 'stock.adjust', 'stock-docs.create:damage', ['type' => 'damage']],
                        ['stock-docs.index', 'bi-files', 'مستندات المخزون', 'inventory.view', 'stock-docs.index|stock-docs.show'],
                    ]],
                    ['الرصيد الافتتاحي', [
                        ['stock-import.create', 'bi-file-earmark-excel', 'استيراد الرصيد الافتتاحي (إكسل)', 'stock.opening', 'stock-import.*'],
                        ['stock-docs.create', 'bi-box-arrow-in-down', 'رصيد افتتاحي يدوي', 'stock.opening', 'stock-docs.create:opening', ['type' => 'opening']],
                    ]],
                    ['الأسعار والباركود', [
                        ['labels.create', 'bi-upc-scan', 'طباعة ملصقات الباركود', 'inventory.view', 'labels.*'],
                        ['prices.index', 'bi-currency-exchange', 'تحديث الأسعار بسعر الصرف', 'items.prices', 'prices.*'],
                    ]],
                ]],
                ['المحاسبة والتقارير', 'bi-calculator', [
                    ['الورديات والتحصيل', [
                        ['shifts.index', 'bi-door-closed', 'إقفال الورديات', 'shifts.manage', 'shifts.index|shifts.show', ['status' => 'pending']],
                        ['card-settlements.index', 'bi-credit-card', 'إقفال البطاقات المصرفية', 'cards.settle', 'card-settlements.*'],
                        ['delivery.collect', 'bi-truck-flatbed', 'تحصيل شركات التوصيل', 'delivery.settle', 'delivery.collect|delivery.settlements*'],
                    ]],
                    ['السندات والخزينة', [
                        ['vouchers.create', 'bi-box-arrow-up', 'سند صرف (دفع)', 'vouchers.payment', 'vouchers.create:payment', ['type' => 'payment']],
                        ['vouchers.create', 'bi-box-arrow-in-down', 'سند قبض', 'vouchers.receipt', 'vouchers.create:receipt', ['type' => 'receipt']],
                        ['vouchers.create', 'bi-arrow-left-right', 'تحويل بين الصناديق والمصارف', 'vouchers.transfer', 'vouchers.create:transfer', ['type' => 'transfer']],
                        ['vouchers.index', 'bi-journal-check', 'السندات', 'vouchers.view', 'vouchers.index|vouchers.show'],
                        ['custody.index', 'bi-person-badge', 'العُهد النقدية', 'custody.manage', 'custody.*'],
                        ['bank-recs.index', 'bi-bank2', 'مطابقة المصرف', 'bank.reconcile', 'bank-recs.*'],
                    ]],
                    ['القيود والحسابات', [
                        ['journal.create', 'bi-plus-square', 'قيد يومية', 'journal.create', 'journal.create', []],
                        ['journal.create', 'bi-flag', 'قيد افتتاحي', 'journal.create', 'journal.create', ['opening' => 1]],
                        ['opening-import.create', 'bi-file-earmark-spreadsheet', 'قيد افتتاحي من إكسل', 'journal.create', 'opening-import.*'],
                        ['journal.index', 'bi-journal-text', 'دفتر اليومية', 'journal.view', 'journal.index|journal.show'],
                        ['accounts.index', 'bi-diagram-3', 'دليل الحسابات', 'accounts.view', 'accounts.*'],
                    ]],
                    ['الأصول الثابتة والإقفال', [
                        ['assets.index', 'bi-building', 'سجل الأصول الثابتة', 'assets.manage', 'assets.*'],
                        ['depreciation.index', 'bi-graph-down', 'الإهلاك', 'assets.depreciate', 'depreciation.*'],
                        ['closing.index', 'bi-lock', 'إعادة التقييم والإقفال', 'fx.revalue', 'closing.*'],
                        ['integrity.index', 'bi-shield-check', 'فحص سلامة المنظومة', 'reports.financial', 'integrity.*'],
                    ]],
                    ['القوائم المالية', [
                        ['reports.income', 'bi-file-earmark-bar-graph', 'قائمة الدخل', 'reports.financial', 'reports.income'],
                        ['reports.balance-sheet', 'bi-bank', 'الميزانية العمومية', 'reports.financial', 'reports.balance-sheet'],
                        ['reports.trial-balance', 'bi-scale', 'ميزان المراجعة', 'reports.trial_balance', 'reports.trial-balance'],
                        ['reports.ledger', 'bi-book', 'دفتر الأستاذ (كشف حساب)', 'reports.ledger', 'reports.ledger'],
                    ]],
                    ['التقارير', [
                        ['reports.analytics', 'bi-graph-up', 'التحليلات', 'reports.analytics', 'reports.analytics'],
                        ['reports.sales', 'bi-graph-up-arrow', 'المبيعات والأرباح', 'reports.sales', 'reports.sales'],
                        $u->can('inventory.costs') ? ['reports.profit', 'bi-cash-coin', 'الأرباح (أصناف وأقسام)', 'reports.sales', 'reports.profit'] : null,
                        ['reports.item-sales', 'bi-bar-chart-line', 'مبيعات الأصناف', 'reports.sales', 'reports.item-sales'],
                        ['reports.customer-aging', 'bi-hourglass-split', 'أعمار ديون العملاء', 'reports.sales', 'reports.customer-aging'],
                        ['reports.purchases', 'bi-bar-chart', 'المشتريات', 'reports.purchases', 'reports.purchases'],
                        ['reports.supplier-aging', 'bi-hourglass-bottom', 'أعمار ديون الموردين', 'reports.purchases', 'reports.supplier-aging'],
                        ['reports.stock', 'bi-clipboard-data', 'المخزون وقيمته', 'reports.stock', 'reports.stock'],
                        ['reports.item-ledger', 'bi-arrow-left-right', 'حركة الصنف', 'inventory.view', 'reports.item-ledger'],
                        ['reports.expenses', 'bi-pie-chart', 'المصروفات', 'reports.expenses', 'reports.expenses'],
                        ['reports.payroll', 'bi-calendar3', 'المرتبات', 'reports.payroll', 'reports.payroll'],
                        ['reports.staff', 'bi-tools', 'الفنيون والعمولات والورديات', 'reports.staff', 'reports.staff'],
                    ]],
                ]],
                ['الموارد البشرية', 'bi-person-badge', [
                    [null, [
                        ['employees.index', 'bi-person-badge', 'الموظفون', 'employees.view', 'employees.index|employees.show|employees.create|employees.edit'],
                        ['payroll.index', 'bi-people-fill', 'احتساب المرتبات', 'payroll.manage', 'payroll.*'],
                        ['vouchers.create', 'bi-wallet', 'صرف مرتب', 'payroll.pay', 'vouchers.create:salary', ['type' => 'salary']],
                        ['vouchers.create', 'bi-cash', 'سلفة موظف', 'payroll.advances', 'vouchers.create:advance', ['type' => 'advance']],
                        \App\Models\Attendance::enabled() ? ['attendance.index', 'bi-calendar-check', 'الحضور والانصراف', 'attendance.manage', 'attendance.*'] : null,
                    ]],
                ]],
                ['الإعدادات', 'bi-gear', [
                    ['النظام', [
                        ['settings.edit', 'bi-sliders2', 'الإعدادات العامة والسنوات المالية', 'settings.manage', 'settings.*'],
                        ['branches.index', 'bi-shop', 'الفروع', 'branches.manage', 'branches.*'],
                        ['warehouses.index', 'bi-buildings', 'المستودعات', 'warehouses.manage', 'warehouses.*'],
                        ['rates.index', 'bi-currency-exchange', 'أسعار الصرف', 'rates.manage', 'rates.*'],
                        ['printers.index', 'bi-printer', 'الطابعات', 'settings.manage', 'printers.*'],
                        ['web-api.edit', 'bi-globe2', 'الربط مع الموقع الإلكتروني', 'settings.manage', 'web-api.*'],
                        $u->isAdmin() ? ['backup.index', 'bi-cloud-arrow-down', 'النسخ الاحتياطي', 'settings.manage', 'backup.*'] : null,
                        $u->isAdmin() ? ['data-reset.edit', 'bi-eraser', 'تصفير البيانات لبدء العمل الرسمي', 'settings.manage', 'data-reset.*'] : null,
                    ]],
                    ['المستخدمون والصلاحيات', [
                        ['users.index', 'bi-people', 'المستخدمون', 'users.manage', 'users.*'],
                        ['roles.index', 'bi-shield-lock', 'الأدوار والصلاحيات', 'roles.manage', 'roles.*'],
                        ['audit.index', 'bi-clock-history', 'سجل العمليات', 'audit.view', 'audit.*'],
                    ]],
                    ['الفنيون والعمولات والأصول', [
                        ['employees.index', 'bi-wrench-adjustable', 'الفنيون ونسبهم', 'employees.manage', 'employees.index', ['technicians' => 1]],
                        ['commission-rules.index', 'bi-percent', 'قواعد عمولة البيع', 'employees.manage', 'commission-rules.*'],
                        ['asset-categories.index', 'bi-diagram-2', 'تصنيفات الأصول ونسب الإهلاك', 'assets.manage', 'asset-categories.*'],
                    ]],
                ]],
            ];
            $isActive = function ($mi) {
                [$pat, $typeParam] = array_pad(explode(':', $mi[4]), 2, null);
                if (! request()->routeIs(...explode('|', $pat))) {
                    return false;
                }
                if ($typeParam && ! in_array($typeParam, [request()->route('type'), request()->route('kind')], true)) {
                    return false;
                }
                // نفس المسار بمعاملات مختلفة (قيد يومية/افتتاحي، الموظفون/الفنيون)
                foreach (['opening', 'technicians'] as $k) {
                    if ((string) request()->query($k, '') !== (string) ($mi[5][$k] ?? '')) {
                        return false;
                    }
                }

                return true;
            };
        @endphp
        <nav class="nav flex-column gap-1 mb-1">
            <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2"></i> الرئيسية</a>
        </nav>
        @foreach ($menu as $si => [$title, $sicon, $groups])
            @php
                $groups = collect($groups)->map(fn ($g) => [$g[0], array_values(array_filter($g[1], fn ($i) => $i && (! $i[3] || $u->can($i[3]))))])->filter(fn ($g) => $g[1])->values();
                $open = $groups->contains(fn ($g) => collect($g[1])->contains(fn ($i) => $isActive($i)));
            @endphp
            @if ($groups->isNotEmpty())
                <div class="menu-section">
                    <button class="menu-head {{ $open ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#msec{{ $si }}" aria-expanded="{{ $open ? 'true' : 'false' }}" data-sec="{{ $si }}">
                        <i class="bi {{ $sicon }}"></i><span>{{ $title }}</span><i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="collapse {{ $open ? 'show' : '' }}" id="msec{{ $si }}" data-active="{{ $open ? 1 : 0 }}">
                        @foreach ($groups as [$sub, $items])
                            @if ($sub && $groups->count() > 1)<div class="menu-title">{{ $sub }}</div>@endif
                            <nav class="nav flex-column gap-1">
                                @foreach ($items as $mi)
                                    <a class="nav-link {{ $isActive($mi) ? 'active' : '' }}" href="{{ route($mi[0], $mi[5] ?? []) }}"><i class="bi {{ $mi[1] }}"></i> {{ $mi[2] }}</a>
                                @endforeach
                            </nav>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
        <script>
        // تذكر الأقسام المفتوحة على هذا الجهاز (القسم الحالي يبقى مفتوحاً دائماً)
        (() => {
            const KEY = 'menu-open', saved = JSON.parse(localStorage.getItem(KEY) || '[]');
            document.querySelectorAll('.menu-section .collapse').forEach(el => {
                const id = el.id;
                if (el.dataset.active !== '1' && saved.includes(id)) { el.classList.add('show'); el.previousElementSibling.classList.remove('collapsed'); el.previousElementSibling.setAttribute('aria-expanded', 'true'); }
                el.addEventListener('shown.bs.collapse', () => { const s = new Set(JSON.parse(localStorage.getItem(KEY) || '[]')); s.add(id); localStorage.setItem(KEY, JSON.stringify([...s])); });
                el.addEventListener('hidden.bs.collapse', () => { const s = new Set(JSON.parse(localStorage.getItem(KEY) || '[]')); s.delete(id); localStorage.setItem(KEY, JSON.stringify([...s])); });
            });
        })();
        </script>
    </div>
</div>

<main class="main" style="padding-top:56px">
    <div class="container-fluid py-3 px-2 px-md-4">
        @include('partials.flash')
        @yield('content')
    </div>
</main>

<div class="modal fade" id="itemQuick" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header py-2"><h5 class="modal-title fs-6"><i class="bi bi-box-seam"></i> حركة الصنف</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="itemQuickBody"></div>
        </div>
    </div>
</div>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<div class="modal fade" id="uiDialog" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px">
        <div class="modal-content border-0 shadow">
            <div class="modal-body p-4 text-center">
                <div class="ui-dlg-icon mb-2 fs-1"></div>
                <div class="fw-bold fs-5 mb-2 ui-dlg-title"></div>
                <div class="ui-dlg-msg text-muted" style="white-space:pre-line"></div>
                <div class="ui-dlg-extra alert alert-warning small text-start mt-3 mb-0 d-none" style="white-space:pre-line"></div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-light px-4 ui-dlg-cancel" data-bs-dismiss="modal">إلغاء</button>
                <button type="button" class="btn px-4 ui-dlg-ok"></button>
            </div>
        </div>
    </div>
</div>
<script>
// نوافذ المنظومة بدل نوافذ المتصفح: التأكيد قبل الحفظ، التنبيه، والحفظ بتاريخ سابق
(() => {
    const el = document.getElementById('uiDialog');
    const q = s => el.querySelector(s);
    let resolver = null, answer = false;
    el.addEventListener('shown.bs.modal', () => q('.ui-dlg-ok').focus());
    el.addEventListener('hidden.bs.modal', () => { const r = resolver; resolver = null; r && r(answer); });
    q('.ui-dlg-ok').addEventListener('click', () => { answer = true; bootstrap.Modal.getOrCreateInstance(el).hide(); });
    const DANGER = /حذف|إلغاء|إتلاف|إقفال|عكس|تصفير|استبعاد|نهائي/;
    window.uiDialog = (o) => new Promise(res => {
        const prev = resolver; resolver = null; prev && prev(false);
        const type = o.type || 'confirm';
        const msg = String(o.message ?? '').replace(/\\n/g, '\n');
        const danger = o.danger ?? (type === 'confirm' && DANGER.test(msg));
        q('.ui-dlg-icon').innerHTML = type === 'error' ? '<i class="bi bi-x-octagon text-danger"></i>' : type === 'alert' ? '<i class="bi bi-info-circle text-primary"></i>'
            : danger ? '<i class="bi bi-exclamation-triangle text-danger"></i>' : '<i class="bi bi-question-circle text-primary"></i>';
        q('.ui-dlg-title').textContent = o.title || (type === 'error' ? 'تعذر إكمال العملية' : type === 'alert' ? 'تنبيه' : 'تأكيد');
        q('.ui-dlg-msg').textContent = msg;
        const extra = q('.ui-dlg-extra');
        extra.textContent = o.extra || ''; extra.classList.toggle('d-none', !o.extra);
        q('.ui-dlg-cancel').classList.toggle('d-none', type !== 'confirm');
        q('.ui-dlg-cancel').textContent = o.cancelText || 'إلغاء';
        const ok = q('.ui-dlg-ok');
        ok.className = 'btn px-4 ui-dlg-ok ' + (danger ? 'btn-danger' : 'btn-brand');
        ok.textContent = o.okText || (type === 'confirm' ? 'نعم، متابعة' : 'حسناً');
        answer = false; resolver = res;
        bootstrap.Modal.getOrCreateInstance(el).show();
    });
    window.uiConfirm = (message, o = {}) => uiDialog({...o, message, type: 'confirm'});
    window.uiAlert = (message, o = {}) => uiDialog({...o, message, type: o.type || 'alert'});
    window.uiError = (message, o = {}) => uiDialog({...o, message, type: 'error'});
    window.alert = m => { uiAlert(m); };

    // الحفظ بتاريخ سابق لليوم: تأكيد إضافي (حقول تاريخ المستند فقط، لا تواريخ البحث والتقارير)
    const DOC_DATES = ['date', 'entry_date', 'invoice_date', 'doc_date', 'voucher_date', 'received_date', 'settle_date', 'return_date', 'receipt_date', 'payment_date', 'exchange_date', 'cost_date', 'cancel_date'];
    const pad = n => String(n).padStart(2, '0');
    const today = (() => { const d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); })();
    const backDate = f => {
        if ((f.method || '').toLowerCase() !== 'post' || f.hasAttribute('data-no-date-check')) return '';
        const inp = [...f.querySelectorAll('input[type=date]')].find(i => DOC_DATES.includes(i.name) && !i.disabled && i.value && i.value < today);
        if (!inp) return '';
        const [y, m, d] = inp.value.split('-');
        return `التاريخ المختار ${d}/${m}/${y} سابق لتاريخ اليوم. تأكد أنه التاريخ الصحيح للمستند.`;
    };
    // نموذج يحتاج تأكيداً: يتوقف الإرسال، تظهر النافذة، وعند الموافقة يُعاد الإرسال (بنفس الزر المضغوط)
    const ask = (f, submitter, message) => {
        const extra = backDate(f);
        if (!message && !extra) return true;
        if (f.dataset.uiOk === '1') { delete f.dataset.uiOk; return true; }
        uiConfirm(message || 'حفظ المستند بهذا التاريخ؟', {extra: message ? extra : '', title: !message ? 'تاريخ سابق' : undefined}).then(ok => {
            if (!ok) return;
            f.dataset.uiOk = '1';
            if (submitter && submitter.form === f && !submitter.disabled) f.requestSubmit(submitter); else f.requestSubmit();
        });
        return false;
    };
    // لاستخدامه داخل مستمع submit في الصفحة (بعد فحوصها الخاصة): if (!confirmSubmit(e, 'ترحيل...؟')) return;
    window.confirmSubmit = (e, message) => {
        const ok = ask(e.target, e.submitter, message);
        if (!ok) { e.preventDefault(); e.stopImmediatePropagation(); }
        return ok;
    };
    document.addEventListener('submit', e => {
        const f = e.target;
        if (f.dataset.logoutShift && f.dataset.uiOk !== '1') {
            // تسجيل الخروج مع وردية مفتوحة: تذكير بتسليمها
            e.preventDefault(); e.stopImmediatePropagation();
            uiDialog({type: 'confirm', title: 'ورديتك لم تُسلَّم بعد', message: `الوردية ${f.dataset.shiftNo} ما زالت مفتوحة.\nإذا انتهى دوامك سلّمها أولاً من صفحة الوردية.`,
                okText: 'تسليم الوردية', cancelText: 'خروج دون تسليم', danger: false}).then(go => {
                if (go) { location.href = f.dataset.logoutShift; return; }
                uiConfirm('الخروج دون تسليم الوردية؟', {okText: 'خروج دون تسليم'}).then(ok => { if (ok) { f.dataset.uiOk = '1'; f.requestSubmit(); } });
            });
            return;
        }
        if (f.hasAttribute('data-confirm-js')) return; // الصفحة تسأل بنفسها عبر confirmSubmit
        const b = e.submitter;
        const msg = (b && b.dataset.confirm) || f.dataset.confirm || '';
        if (!ask(f, b, msg)) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
})();
</script>
<script>
// رصيد الصنف تحت اسمه في كل الشاشات: الرصيد، أو «نفدت الكمية» عند الصفر
window.stockBadge = qty => {
    if (qty == null || qty === '') return '';
    const n = parseFloat(qty);
    return n > 0 ? `<span class="stock-ok"><i class="bi bi-box-seam"></i> الرصيد: <b class="num">${n}</b></span>`
        : '<span class="stock-out"><i class="bi bi-x-octagon"></i> نفدت الكمية</span>';
};
</script>
@can('inventory.view')
<div class="dropdown-menu shadow" id="itemMenu" style="position:fixed; z-index:2000">
    <h6 class="dropdown-header" id="itemMenuTitle"></h6>
    <button class="dropdown-item" data-act="move"><i class="bi bi-arrow-left-right"></i> حركة الصنف</button>
    <button class="dropdown-item" data-act="ledger"><i class="bi bi-arrows-fullscreen"></i> حركة الصنف في صفحة كاملة</button>
    <button class="dropdown-item" data-act="card"><i class="bi bi-card-list"></i> كرت الصنف</button>
</div>
<script>
// حركة الصنف من أي مكان في أي فاتورة أو مستند: ضغط على اسم الصنف، أو زر الفأرة الأيمن (ضغط مطوّل في الهاتف)
(() => {
    const base = @json(url('/items')), ledgerUrl = @json(\Illuminate\Support\Facades\Route::has('reports.item-ledger') ? route('reports.item-ledger') : '');
    const body = document.getElementById('itemQuickBody'), menu = document.getElementById('itemMenu');
    let menuItem = null;
    const load = async (id, qs = '') => {
        body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-secondary"></div></div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('itemQuick')).show();
        const r = await fetch(base + '/' + id + '/quick' + qs);
        body.innerHTML = r.ok ? await r.text() : '<div class="text-danger">تعذر التحميل</div>';
    };
    const hide = () => menu.classList.remove('show');
    document.addEventListener('click', e => {
        if (!menu.contains(e.target)) hide();
        const el = e.target.closest('[data-item-quick]');
        if (!el || e.target.closest('#itemMenu')) return;
        e.preventDefault();
        load(el.dataset.itemQuick);
    });
    // data-item-menu: الزر الأيمن فقط (الضغط العادي يبقى رابطاً عادياً)
    document.addEventListener('contextmenu', e => {
        const el = e.target.closest('[data-item-quick],[data-item-menu]');
        if (!el) return hide();
        e.preventDefault();
        menuItem = el.dataset.itemQuick || el.dataset.itemMenu;
        document.getElementById('itemMenuTitle').textContent = (el.dataset.itemName || el.textContent).trim().slice(0, 40);
        menu.classList.add('show');
        const w = menu.offsetWidth, h = menu.offsetHeight;
        menu.style.left = Math.max(4, Math.min(e.clientX - (document.dir === 'rtl' ? w : 0), innerWidth - w - 4)) + 'px';
        menu.style.top = Math.max(4, Math.min(e.clientY, innerHeight - h - 4)) + 'px';
    });
    menu.addEventListener('click', e => {
        const b = e.target.closest('[data-act]');
        if (!b || !menuItem) return;
        hide();
        if (b.dataset.act === 'move') load(menuItem);
        if (b.dataset.act === 'ledger') open(ledgerUrl + '?item_id=' + menuItem, '_blank');
        if (b.dataset.act === 'card') open(base + '/' + menuItem, '_blank');
    });
    addEventListener('scroll', hide, true);
    addEventListener('keydown', e => e.key === 'Escape' && hide());
    // فلتر الفرع/المستودع والفترة داخل النافذة
    body.addEventListener('submit', e => {
        const f = e.target.closest('[data-quick-form]');
        if (!f) return;
        e.preventDefault();
        load(f.dataset.quickForm, '?' + new URLSearchParams(new FormData(f)));
    });
})();
</script>
@endcan
<script>
// قائمة قابلة للبحث بالكتابة: <select data-searchable> — يبقى الـ select الأصلي للإرسال
// window.makeSearchable(sel) للقوائم التي تُضاف لاحقاً (أسطر القيد). الخيارات تُقرأ عند كل بحث فيظهر الحساب المضاف حديثاً
(() => {
    const norm = t => String(t || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[ًٌٍَُِّْـ·]/g, '').replace(/\s+/g, ' ').trim();
    const esc = s => s.replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    window.makeSearchable = sel => {
        if (sel.dataset.ssDone) return;
        sel.dataset.ssDone = 1;
        const wrap = document.createElement('div');
        wrap.className = 'ss-wrap position-relative';
        const inp = document.createElement('input');
        inp.type = 'search'; inp.className = 'form-control' + (sel.classList.contains('form-select-sm') ? ' form-control-sm' : '') + (sel.classList.contains('form-select-lg') ? ' form-control-lg' : ''); inp.autocomplete = 'off';
        inp.placeholder = sel.dataset.searchable || 'اكتب للبحث بالاسم أو الرقم...';
        const list = document.createElement('div');
        list.className = 'list-group position-absolute shadow d-none ss-list';
        list.style.cssText = 'z-index:1050;left:0;right:0;top:100%;max-height:320px;overflow:auto';
        sel.classList.add('d-none'); sel.after(wrap); wrap.append(inp, list, sel);
        const options = () => [...sel.options].filter(o => o.value !== '' && !o.hidden).map(o => ({v: o.value, t: o.textContent.replace(/^[·\s]+/, '').trim(), n: norm(o.textContent), lv: (o.textContent.match(/·/g) || []).length}));
        const label = () => sel.value ? (sel.selectedOptions[0]?.textContent.replace(/^[·\s]+/, '').trim() || '') : '';
        inp.value = label();
        let shown = [], active = -1;
        function render() {
            const q = norm(inp.value), words = q.split(' ').filter(Boolean), opts = options();
            shown = (q && q !== norm(label()) ? opts.filter(o => words.every(w => o.n.includes(w))) : opts).slice(0, 200);
            active = shown.length ? 0 : -1;
            list.innerHTML = shown.map((o, i) => `<button type="button" class="list-group-item list-group-item-action py-1 small${i === active ? ' active' : ''}" data-i="${i}" style="padding-inline-start:${.75 + o.lv * .8}rem">${esc(o.t)}</button>`).join('')
                || '<div class="list-group-item small text-muted">لا توجد نتائج</div>';
            list.classList.remove('d-none');
        }
        function pick(o) { sel.value = o.v; inp.value = o.t; list.classList.add('d-none'); sel.dispatchEvent(new Event('change', {bubbles: true})); }
        // تغيير القيمة برمجياً (حساب جديد، تعبئة سابقة) يحدّث النص الظاهر
        sel.addEventListener('change', () => { if (document.activeElement !== inp) inp.value = label(); });
        inp.addEventListener('focus', () => { inp.select(); render(); });
        inp.addEventListener('input', render);
        inp.addEventListener('keydown', e => {
            if (list.classList.contains('d-none')) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault(); active = Math.max(0, Math.min(shown.length - 1, active + (e.key === 'ArrowDown' ? 1 : -1)));
                list.querySelectorAll('[data-i]').forEach((b, i) => b.classList.toggle('active', i === active));
                list.querySelector('.active')?.scrollIntoView({block: 'nearest'});
            } else if (e.key === 'Enter') { if (shown[active]) { e.preventDefault(); pick(shown[active]); } }
            else if (e.key === 'Escape') { list.classList.add('d-none'); inp.value = label(); }
        });
        list.addEventListener('mousedown', e => { const b = e.target.closest('[data-i]'); if (b) { e.preventDefault(); pick(shown[b.dataset.i]); } });
        const req = sel.required;
        inp.addEventListener('blur', () => setTimeout(() => {
            list.classList.add('d-none');
            if (!inp.value.trim() && !req) { if (sel.value) { sel.value = ''; sel.dispatchEvent(new Event('change', {bubbles: true})); } } else { inp.value = label(); }
        }, 120));
        if (req) { inp.required = true; sel.required = false; } // الـ select المخفي لا يستقبل رسالة «مطلوب»
    };
    document.querySelectorAll('select[data-searchable]').forEach(sel => { if (!sel.closest('template')) window.makeSearchable(sel); });
})();
// مستودع واحد متاح: لا داعي لقائمة اختيار — يظهر اسمه فقط
document.querySelectorAll('select[name="warehouse_id"]').forEach(sel => {
    const opts = [...sel.options];
    if (opts.length !== 1 || opts[0].value === '') return;
    sel.classList.add('d-none');
    const t = document.createElement('div');
    t.className = 'form-control-plaintext py-1 fw-semibold';
    t.innerHTML = '<i class="bi bi-buildings text-muted"></i> ';
    t.append(opts[0].textContent.trim());
    sel.after(t);
});
</script>
@stack('modals')
@stack('scripts')
<script>
// منع الترحيل المزدوج: ضغطتان سريعتان على «حفظ/ترحيل» مع إنترنت بطيء لا تُنشئان مستندين
(() => {
    const release = f => { delete f.dataset.sending; f.querySelectorAll('[data-guard]').forEach(b => { b.classList.remove('disabled'); delete b.dataset.guard; }); };
    document.addEventListener('submit', e => {
        const f = e.target;
        if (e.defaultPrevented || (f.method || '').toLowerCase() !== 'post' || f.target === '_blank' || f.hasAttribute('data-allow-resubmit')) return;
        if (f.dataset.sending) { e.preventDefault(); return; }
        f.dataset.sending = '1';
        f.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(b => { if (!b.classList.contains('disabled')) { b.classList.add('disabled'); b.dataset.guard = '1'; } });
        // ملف يُنزَّل (لا تنتقل الصفحة): يُعاد تفعيل النموذج بعد قليل
        setTimeout(() => release(f), 8000);
    });
    // الرجوع للصفحة من ذاكرة المتصفح
    addEventListener('pageshow', () => document.querySelectorAll('form[data-sending]').forEach(release));
})();
</script>
</body>
</html>
