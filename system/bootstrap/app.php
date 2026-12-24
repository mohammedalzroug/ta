<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', \App\Http\Middleware\ExportPage::class);
        $middleware->alias(['active' => \App\Http\Middleware\EnsureUserIsActive::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // رسائل القواعد المحاسبية ليست أعطالاً: لا تُكتب في سجل الأخطاء
        $exceptions->dontReport(\App\Exceptions\AccountingException::class);
        // أخطاء القواعد المحاسبية تُعرض للمستخدم كرسالة في نفس الصفحة
        $exceptions->render(function (\App\Exceptions\AccountingException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return \App\Support\SafeBack::to($request)->withInput()->withErrors(['accounting' => $e->getMessage()]);
        });
        // مبلغ مكتوب خطأً (حروف بدل أرقام): رسالة واضحة بدل صفحة خطأ في الخادم
        $exceptions->render(function (\InvalidArgumentException $e, \Illuminate\Http\Request $request) {
            if (! str_starts_with($e->getMessage(), 'مبلغ غير صالح')) {
                return null;
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return \App\Support\SafeBack::to($request)->withInput()->withErrors(['amount' => $e->getMessage().' — اكتب المبلغ بالأرقام.']);
        });
    })->create();
