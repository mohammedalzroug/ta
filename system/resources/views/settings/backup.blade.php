@extends('layouts.app')
@section('title', 'النسخ الاحتياطي')
@section('content')
<x-page-header title="النسخ الاحتياطي" />
<div class="row g-3">
    <div class="col-12 col-lg-6"><div class="card p-3 h-100">
        <h6 class="fw-bold"><i class="bi bi-moon-stars"></i> النسخة الليلية على الخادم</h6>
        @if (! $status)
            <div class="alert alert-warning small mb-2">لم تُسجَّل نسخة ليلية بعد. تبدأ تلقائياً الساعة 3 فجراً بعد تحديث الخادم (على جهاز ويندوز المحلي استعمل زر التنزيل).</div>
        @elseif ($status['status'] === 'ok' && ! $stale)
            <div class="alert alert-success small mb-2"><i class="bi bi-check-circle"></i> {{ $status['message'] }}</div>
        @else
            <div class="alert alert-danger small mb-2"><i class="bi bi-exclamation-triangle"></i>
                {{ $status['status'] !== 'ok' ? 'آخر نسخة فشلت: '.$status['message'] : 'آخر نسخة ناجحة أقدم من يومين — الجدولة لا تعمل على الخادم.' }}</div>
        @endif
        @if ($status)
            <table class="table table-sm small mb-2">
                <tr><td class="text-muted">آخر محاولة</td><td class="num">{{ $status['at'] }}</td></tr>
                @if ($status['file'])<tr><td class="text-muted">الملف</td><td class="num">{{ $status['file'] }} ({{ $status['size'] }})</td></tr>@endif
                <tr><td class="text-muted">Google Drive</td><td>
                    @switch($status['cloud'] ?? 'off')
                        @case('ok')<span class="text-success"><i class="bi bi-cloud-check"></i> {{ $status['cloud_message'] }}</span>@break
                        @case('failed')<span class="text-danger"><i class="bi bi-cloud-slash"></i> {{ $status['cloud_message'] }}</span>@break
                        @default<span class="text-muted"><i class="bi bi-cloud"></i> غير مربوط — اربطه من دليل الخادم (قسم النسخ الاحتياطية) لتُرفع كل نسخة ليلية تلقائياً.</span>
                    @endswitch
                </td></tr>
            </table>
        @endif
        <div class="small text-muted">على الخادم في <span class="num">/root/backups</span>: آخر 30 يوماً، ونسخة لكل شهر لمدة سنة، وآخر 10 نسخ قبل التحديث. كل نسخة تُفحص سلامتها قبل حفظها.
            ولسحب آخر نسخة إلى كمبيوتر المحل تلقائياً كل يوم: ملف <span class="num" dir="ltr">pull-backup.ps1</span> في مجلد المنظومة (الشرح في دليل الخادم).</div>
    </div></div>
    <div class="col-12 col-lg-6"><div class="card p-3 h-100">
        <h6 class="fw-bold"><i class="bi bi-download"></i> تنزيل نسخة الآن إلى جهازك</h6>
        <p class="small text-muted">نسخة كاملة من قاعدة البيانات (كل الحسابات والفواتير والمخزون). احفظها في مكان آمن خارج الخادم — مرة في الأسبوع على الأقل.
            الملف يحوي كل بيانات المحل: لا ترسله لأحد.</p>
        @if ($sqlite)
        <form method="POST" action="{{ route('backup.download') }}" class="row g-2 align-items-end">@csrf
            <div class="col-8"><label class="form-label small">كلمة مرورك للتأكيد</label>
                <input type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" required autocomplete="current-password">
                @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-4"><button class="btn btn-brand w-100"><i class="bi bi-download"></i> تنزيل</button></div>
        </form>
        @else
            <div class="alert alert-light border small mb-0">قاعدة البيانات ليست SQLite: استعمل أداة النسخ الخاصة بها.</div>
        @endif
    </div></div>
</div>
@endsection
