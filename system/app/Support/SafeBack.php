<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * الرجوع للصفحة السابقة بأمان: إن كانت الصفحة السابقة نتيجة إرسال نموذج (مثل صفحة مراجعة بعد الرفع)
 * فلا تُفتح بالرجوع إليها (405)، فنعود إلى الرئيسية مع نفس رسالة الخطأ.
 */
class SafeBack
{
    public static function to(Request $request): RedirectResponse
    {
        return redirect()->to(self::target(url()->previous()));
    }

    public static function target(string $prev): string
    {
        try {
            Route::getRoutes()->match(Request::create($prev, 'GET'));

            return $prev;
        } catch (\Throwable) {
            return url('/');
        }
    }
}
