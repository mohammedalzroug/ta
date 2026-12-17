<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4361ee">
    <title>@yield('title', 'الرئيسية') — {{ setting('company_name', 'محل الهواتف') }}</title>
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
            <span class="brand-logo"><i class="bi bi-phone"></i></span> {{ setting('company_name', 'محل الهواتف') }}
        </a>
        <div class="dropdown">
            <button class="btn btn-sm user-chip dropdown-toggle" data-bs-toggle="dropdown">
                <i class="bi bi-person-circle"></i> <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-start">
                <li><span class="dropdown-item-text small text-muted">{{ auth()->user()->role?->name }} — {{ auth()->user()->branch?->name ?? 'كل الفروع' }}</span></li>
                <li><a class="dropdown-item" href="{{ route('password.edit') }}"><i class="bi bi-key"></i> تغيير كلمة المرور</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">@csrf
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
            $menu = [
                [null, [['dashboard', 'bi-speedometer2', 'الرئيسية', null, 'dashboard']]],
                ['المحاسبة', [
                    ['journal.create', 'bi-plus-square', 'قيد يومية جديد', 'journal.create', 'journal.create'],
                    ['journal.index', 'bi-journal-text', 'دفتر اليومية', 'journal.view', 'journal.index|journal.show'],
                    ['accounts.index', 'bi-diagram-3', 'دليل الحسابات', 'accounts.view', 'accounts.*'],
                ]],
                ['المبيعات والعملاء', [
                    ['sales.create', 'bi-cart-check', 'نقطة البيع', 'sales.pos', 'sales.create:pos', ['kind' => 'pos']],
                    ['sales.create', 'bi-truck', 'فاتورة جملة', 'sales.wholesale', 'sales.create:wholesale', ['kind' => 'wholesale']],
                    ['sales.index', 'bi-receipt-cutoff', 'فواتير المبيعات', 'sales.view', 'sales.index|sales.show'],
                    auth()->user()->can('sales.view') ? null : ['sales.index', 'bi-receipt-cutoff', 'فواتيري اليوم', 'sales.review_shift', 'sales.index|sales.show'],
                    ['sales-returns.index', 'bi-arrow-return-right', 'مرتجعات المبيعات', 'sales.view', 'sales-returns.*'],
                    ['customers.index', 'bi-people', 'العملاء', 'customers.view', 'customers.*'],
                    ['customer-receipts.index', 'bi-wallet2', 'القبض من العملاء', 'customer_receipts.create', 'customer-receipts.*'],
                    ['reports.customer-aging', 'bi-hourglass-split', 'أعمار ديون العملاء', 'reports.sales', 'reports.customer-aging'],
                    ['reports.sales', 'bi-graph-up-arrow', 'تقرير المبيعات والأرباح', 'reports.sales', 'reports.sales'],
                ]],
                ['الموظفون والورديات', [
                    ['shifts.current', 'bi-door-closed', 'ورديتي وإقفالها', 'shifts.close', 'shifts.current'],
                    ['shifts.index', 'bi-clock-history', 'الورديات', 'shifts.manage', 'shifts.index|shifts.show'],
                    ['employees.index', 'bi-person-badge', 'الموظفون والفنيون', 'employees.view', 'employees.*'],
                    ['commission-rules.index', 'bi-percent', 'قواعد عمولة البيع', 'employees.manage', 'commission-rules.*'],
                ]],
                ['المخزون', [
                    ['items.index', 'bi-box-seam', 'الأصناف', 'inventory.view', 'items.*'],
                    ['categories.index', 'bi-tags', 'الأقسام', 'items.manage', 'categories.*'],
                    ['stock-docs.create', 'bi-arrow-left-right', 'نقل بضاعة', 'stock.transfer', 'stock-docs.create:transfer', ['type' => 'transfer']],
                    ['stock-docs.create', 'bi-clipboard-check', 'تسوية جرد', 'stock.adjust', 'stock-docs.create:adjustment', ['type' => 'adjustment']],
                    ['stock-docs.create', 'bi-box-arrow-in-down', 'أرصدة افتتاحية', 'stock.opening', 'stock-docs.create:opening', ['type' => 'opening']],
                    ['stock-docs.index', 'bi-files', 'مستندات المخزون', 'inventory.view', 'stock-docs.index|stock-docs.show'],
                    ['reports.stock', 'bi-clipboard-data', 'تقرير المخزون', 'reports.stock', 'reports.stock'],
                    ['reports.item-ledger', 'bi-arrow-left-right', 'حركة الصنف', 'inventory.view', 'reports.item-ledger'],
                    ['labels.create', 'bi-upc-scan', 'طباعة ملصقات الباركود', 'inventory.view', 'labels.*'],
                    ['prices.index', 'bi-currency-exchange', 'تحديث الأسعار بسعر الصرف', 'items.prices', 'prices.*'],
                ]],
                ['المشتريات والموردون', [
                    ['purchases.create', 'bi-cart-plus', 'فاتورة مشتريات محلية', 'purchases.local', 'purchases.create:local', ['kind' => 'local']],
                    ['purchases.create', 'bi-airplane', 'فاتورة استيراد', 'purchases.import', 'purchases.create:import', ['kind' => 'import']],
                    ['purchases.index', 'bi-receipt', 'فواتير المشتريات', 'purchases.view', 'purchases.index|purchases.show|purchases.receive'],
                    ['purchase-returns.index', 'bi-arrow-return-left', 'مردودات المشتريات', 'purchases.view', 'purchase-returns.*'],
                    ['suppliers.index', 'bi-person-vcard', 'الموردون', 'suppliers.view', 'suppliers.*'],
                    ['supplier-payments.index', 'bi-cash-coin', 'سداد الموردين', 'suppliers.view', 'supplier-payments.*'],
                    ['currency.index', 'bi-safe', 'خزنة الدولار وشراء العملة', 'currency.exchange', 'currency.*'],
                    ['reports.supplier-aging', 'bi-hourglass-split', 'أعمار ديون الموردين', 'reports.purchases', 'reports.supplier-aging'],
                    ['reports.purchases', 'bi-bar-chart', 'تقرير المشتريات', 'reports.purchases', 'reports.purchases'],
                ]],
                ['الخزينة والمصروفات', [
                    ['vouchers.create', 'bi-box-arrow-up', 'سند صرف (مصروفات)', 'vouchers.payment', 'vouchers.create:payment', ['type' => 'payment']],
                    ['vouchers.create', 'bi-box-arrow-in-down', 'سند قبض', 'vouchers.receipt', 'vouchers.create:receipt', ['type' => 'receipt']],
                    ['vouchers.create', 'bi-arrow-left-right', 'تحويل بين الصناديق', 'vouchers.transfer', 'vouchers.create:transfer', ['type' => 'transfer']],
                    ['card-settlements.index', 'bi-credit-card', 'تسوية البطاقات اليومية', 'cards.settle', 'card-settlements.*'],
                    ['bank-recs.index', 'bi-bank2', 'مطابقة المصرف', 'bank.reconcile', 'bank-recs.*'],
                    ['vouchers.index', 'bi-journal-check', 'السندات', 'vouchers.view', 'vouchers.index|vouchers.show'],
                    ['reports.expenses', 'bi-pie-chart', 'تقرير المصروفات', 'reports.expenses', 'reports.expenses'],
                ]],
                ['المرتبات', [
                    ['vouchers.create', 'bi-cash', 'سلفة موظف', 'payroll.advances', 'vouchers.create:advance', ['type' => 'advance']],
                    ['payroll.index', 'bi-people-fill', 'احتساب المرتبات', 'payroll.manage', 'payroll.*'],
                    ['vouchers.create', 'bi-wallet', 'صرف مرتب (سند دفع)', 'payroll.pay', 'vouchers.create:salary', ['type' => 'salary']],
                    ['reports.payroll', 'bi-calendar3', 'تقرير المرتبات', 'reports.payroll', 'reports.payroll'],
                    ['reports.staff', 'bi-tools', 'الفنيون والعمولات والورديات', 'reports.staff', 'reports.staff'],
                ]],
                ['الأصول الثابتة', [
                    ['assets.index', 'bi-building', 'سجل الأصول الثابتة', 'assets.manage', 'assets.index|assets.create|assets.show|assets.edit'],
                    ['depreciation.index', 'bi-graph-down', 'الإهلاك', 'assets.depreciate', 'depreciation.*'],
                    ['asset-categories.index', 'bi-sliders', 'تصنيفات ونسب الإهلاك', 'assets.manage', 'asset-categories.*'],
                ]],
                ['التقارير المالية', [
                    ['reports.analytics', 'bi-graph-up', 'التحليلات', 'reports.analytics', 'reports.analytics'],
                    ['reports.income', 'bi-file-earmark-bar-graph', 'قائمة الدخل', 'reports.financial', 'reports.income'],
                    ['reports.balance-sheet', 'bi-bank', 'الميزانية العمومية', 'reports.financial', 'reports.balance-sheet'],
                    ['reports.ledger', 'bi-book', 'دفتر الأستاذ', 'reports.ledger', 'reports.ledger'],
                    ['reports.trial-balance', 'bi-scale', 'ميزان المراجعة', 'reports.trial_balance', 'reports.trial-balance'],
                    ['closing.index', 'bi-lock', 'إعادة التقييم والإقفال', 'fx.revalue', 'closing.*'],
                ]],
                ['الإعدادات', [
                    ['rates.index', 'bi-currency-exchange', 'أسعار الصرف', 'rates.manage', 'rates.*'],
                    ['warehouses.index', 'bi-buildings', 'المستودعات', 'warehouses.manage', 'warehouses.*'],
                    ['branches.index', 'bi-shop', 'الفروع', 'branches.manage', 'branches.*'],
                    ['users.index', 'bi-people', 'المستخدمون', 'users.manage', 'users.*'],
                    ['roles.index', 'bi-shield-lock', 'الأدوار والصلاحيات', 'roles.manage', 'roles.*'],
                    ['settings.edit', 'bi-gear', 'الإعدادات والسنوات المالية', 'settings.manage', 'settings.*'],
                    ['printers.index', 'bi-printer', 'الطابعات', 'settings.manage', 'printers.*'],
                    ['offline.index', 'bi-wifi-off', 'مبيعات دون إنترنت تحتاج مراجعة', 'shifts.manage', 'offline.*'],
                    ['audit.index', 'bi-clock-history', 'سجل العمليات', 'audit.view', 'audit.*'],
                ]],
            ];
        @endphp
        @foreach ($menu as [$title, $items])
            @php $visible = array_filter($items, fn ($i) => $i && (! $i[3] || auth()->user()->can($i[3]))); @endphp
            @if ($visible)
                @if ($title)<div class="menu-title">{{ $title }}</div>@endif
                <nav class="nav flex-column gap-1">
                    @foreach ($visible as $mi)
                        @php
                            [$route, $icon, $label, $perm, $pattern] = $mi;
                            $params = $mi[5] ?? [];
                            [$pat, $typeParam] = array_pad(explode(':', $pattern), 2, null);
                            $active = request()->routeIs(...explode('|', $pat)) && (! $typeParam || in_array($typeParam, [request()->route('type'), request()->route('kind')], true));
                        @endphp
                        <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ route($route, $params) }}">
                            <i class="bi {{ $icon }}"></i> {{ $label }}
                        </a>
                    @endforeach
                </nav>
            @endif
        @endforeach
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
    document.addEventListener('contextmenu', e => {
        const el = e.target.closest('[data-item-quick]');
        if (!el) return hide();
        e.preventDefault();
        menuItem = el.dataset.itemQuick;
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
@stack('scripts')
</body>
</html>
