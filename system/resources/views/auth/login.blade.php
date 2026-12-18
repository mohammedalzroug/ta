<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4361ee">
    <title>تسجيل الدخول — {{ config('app.product') }}</title>
    @include('partials.brand-head')
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="login-wrap p-3">
    <div class="card p-4 p-md-5 w-100 login-card" style="max-width:400px">
        <div class="text-center mb-3">
            <img src="{{ asset('img/raseen-mark.svg') }}" alt="" width="72" height="72" style="filter: drop-shadow(0 8px 16px rgba(67,97,238,.35))">
            <h1 class="h3 fw-bold mt-3 mb-0 brand-name">رَصين <small>ERP</small></h1>
            <div class="text-muted small">المحاسبة والمبيعات والمخزون — {{ setting('company_name', 'محل الهواتف') }}</div>
        </div>
        @include('partials.flash')
        <form method="POST" action="{{ url('/login') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="username">اسم المستخدم</label>
                <input class="form-control form-control-lg" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">كلمة المرور</label>
                <input class="form-control form-control-lg" id="password" type="password" name="password" autocomplete="current-password" required>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                <label class="form-check-label" for="remember">تذكرني على هذا الجهاز</label>
            </div>
            <button class="btn btn-brand btn-lg w-100">دخول</button>
        </form>
    </div>
    <div class="text-center small mt-3" style="color:rgba(255,255,255,.8)">منظومة رصين ERP · نظام إدارة المحلات</div>
</div>
</body>
</html>
