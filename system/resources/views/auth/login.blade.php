<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#4361ee">
    <title>تسجيل الدخول — {{ setting('company_name', 'محل الهواتف') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="login-wrap p-3">
    <div class="card p-4 p-md-5 w-100 login-card" style="max-width:400px">
        <div class="text-center mb-3">
            <span class="brand-logo" style="width:64px;height:64px;border-radius:20px;font-size:1.9rem"><i class="bi bi-phone"></i></span>
            <h1 class="h4 fw-bold mt-3 mb-0">{{ setting('company_name', 'محل الهواتف') }}</h1>
            <div class="text-muted small">المنظومة المحاسبية</div>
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
</div>
</body>
</html>
