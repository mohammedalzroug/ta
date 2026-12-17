<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\FxRevaluation;
use App\Models\Setting;
use App\Services\Finance\ClosingService;
use Illuminate\Http\Request;

class ClosingController extends Controller
{
    public function index(Request $request, ClosingService $service)
    {
        $user = $request->user();
        abort_unless($user->canAny(['fx.revalue', 'period.close']), 403);
        $date = $request->query('date', now()->toDateString());
        $rate = $request->query('rate', ExchangeRate::rateFor('USD', $date));

        return view('finance.closing', [
            'years' => FiscalYear::orderBy('start_date')->get(),
            'lockedUntil' => Setting::get('locked_until'),
            'revaluations' => $user->can('fx.revalue') ? FxRevaluation::latest('reval_date')->latest('id')->limit(12)->get() : collect(),
            'date' => $date, 'rate' => $rate,
            'preview' => $user->can('fx.revalue') && $rate ? $service->revaluationPreview($date, number_format((float) $rate, 4, '.', '')) : [],
        ]);
    }

    public function revalue(Request $request, ClosingService $service)
    {
        $data = $request->validate(['date' => 'required|date', 'rate' => 'required|numeric|gt:0']);
        $rev = $service->revalue($data['date'], $data['rate'], $request->user());

        return redirect()->route('closing.index')->with('success', "تم ترحيل إعادة التقييم {$rev->number}.");
    }

    public function lock(Request $request, ClosingService $service)
    {
        $data = $request->validate(['locked_until' => 'nullable|date']);
        $service->lockUntil($data['locked_until'] ?? null, $request->user());

        return back()->with('success', ($data['locked_until'] ?? null) ? 'تم إقفال الفترات حتى '.$data['locked_until'].'.' : 'تم إلغاء إقفال الفترات.');
    }

    public function closeYear(Request $request, FiscalYear $year, ClosingService $service)
    {
        $service->closeYear($year, $request->user());

        return back()->with('success', "تم إقفال السنة المالية {$year->name} وترحيل صافي الربح إلى الأرباح المرحلة.");
    }
}
