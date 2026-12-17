<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f5e6e">
    <title>@yield('title', 'الرئيسية') — {{ setting('company_name', 'محل الهواتف') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
<nav class="navbar navbar-dark navbar-brand-bar fixed-top no-print" style="height:56px">
    <div class="container-fluid">
        <button class="btn btn-link text-white d-lg-none p-0 ms-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="القائمة">
            <i class="bi bi-list fs-3"></i>
        </button>
        <a class="navbar-brand me-auto ms-2 fw-bold" href="{{ route('dashboard') }}">
            <i class="bi bi-phone"></i> {{ setting('company_name', 'محل الهواتف') }}
        </a>
        <div class="dropdown">
            <button class="btn btn-sm btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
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

<div class="offcanvas-lg offcanvas-end sidebar p-2 no-print" tabindex="-1" id="sidebar">
    <div class="offcanvas-header d-lg-none">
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
                ['المخزون', [
                    ['items.index', 'bi-box-seam', 'الأصناف', 'inventory.view', 'items.*'],
                    ['categories.index', 'bi-tags', 'الأقسام', 'items.manage', 'categories.*'],
                    ['stock-docs.create', 'bi-arrow-left-right', 'نقل بضاعة', 'stock.transfer', 'stock-docs.create:transfer', ['type' => 'transfer']],
                    ['stock-docs.create', 'bi-clipboard-check', 'تسوية جرد', 'stock.adjust', 'stock-docs.create:adjustment', ['type' => 'adjustment']],
                    ['stock-docs.create', 'bi-box-arrow-in-down', 'أرصدة افتتاحية', 'stock.opening', 'stock-docs.create:opening', ['type' => 'opening']],
                    ['stock-docs.index', 'bi-files', 'مستندات المخزون', 'inventory.view', 'stock-docs.index|stock-docs.show'],
                    ['reports.stock', 'bi-clipboard-data', 'تقرير المخزون', 'reports.stock', 'reports.stock'],
                    ['reports.item-ledger', 'bi-journal-bookmark', 'دفتر أستاذ الأصناف', 'reports.stock', 'reports.item-ledger'],
                ]],
                ['التقارير', [
                    ['reports.ledger', 'bi-book', 'دفتر الأستاذ', 'reports.ledger', 'reports.ledger'],
                    ['reports.trial-balance', 'bi-scale', 'ميزان المراجعة', 'reports.trial_balance', 'reports.trial-balance'],
                ]],
                ['الإعدادات', [
                    ['rates.index', 'bi-currency-exchange', 'أسعار الصرف', 'rates.manage', 'rates.*'],
                    ['warehouses.index', 'bi-buildings', 'المستودعات', 'warehouses.manage', 'warehouses.*'],
                    ['branches.index', 'bi-shop', 'الفروع', 'branches.manage', 'branches.*'],
                    ['users.index', 'bi-people', 'المستخدمون', 'users.manage', 'users.*'],
                    ['roles.index', 'bi-shield-lock', 'الأدوار والصلاحيات', 'roles.manage', 'roles.*'],
                    ['settings.edit', 'bi-gear', 'الإعدادات والسنوات المالية', 'settings.manage', 'settings.*'],
                    ['audit.index', 'bi-clock-history', 'سجل العمليات', 'audit.view', 'audit.*'],
                ]],
            ];
        @endphp
        @foreach ($menu as [$title, $items])
            @php $visible = array_filter($items, fn ($i) => ! $i[3] || auth()->user()->can($i[3])); @endphp
            @if ($visible)
                @if ($title)<div class="menu-title">{{ $title }}</div>@endif
                <nav class="nav flex-column gap-1">
                    @foreach ($visible as $mi)
                        @php
                            [$route, $icon, $label, $perm, $pattern] = $mi;
                            $params = $mi[5] ?? [];
                            [$pat, $typeParam] = array_pad(explode(':', $pattern), 2, null);
                            $active = request()->routeIs(...explode('|', $pat)) && (! $typeParam || request()->route('type') === $typeParam);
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
@can('inventory.view')
<script>
// الضغط على اسم أي صنف في أي مستند يفتح حركته بدون مغادرة الصفحة
document.addEventListener('click', async e => {
    const el = e.target.closest('[data-item-quick]');
    if (!el) return;
    e.preventDefault();
    const body = document.getElementById('itemQuickBody');
    body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-secondary"></div></div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('itemQuick')).show();
    const r = await fetch(@json(url('/items')) + '/' + el.dataset.itemQuick + '/quick');
    body.innerHTML = r.ok ? await r.text() : '<div class="text-danger">تعذر التحميل</div>';
});
</script>
@endcan
@stack('scripts')
</body>
</html>
