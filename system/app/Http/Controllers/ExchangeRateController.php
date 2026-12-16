<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;

class ExchangeRateController extends Controller
{
    public function index()
    {
        $rates = ExchangeRate::with('creator')->where('currency_code', 'USD')->orderByDesc('rate_date')->limit(90)->get();

        return view('rates.index', compact('rates'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'rate_date' => 'required|date|before_or_equal:today',
            'rate' => 'required|numeric|gt:0|lt:1000',
            'note' => 'nullable|string|max:255',
        ]);
        $rate = ExchangeRate::updateOrCreate(
            ['currency_code' => 'USD', 'rate_date' => $data['rate_date']],
            ['rate' => $data['rate'], 'note' => $data['note'] ?? null, 'created_by' => auth()->id()]
        );
        AuditLog::record('rate.save', "سعر الدولار بتاريخ {$data['rate_date']}: {$data['rate']}", $rate);

        return redirect()->back()->with('success', "تم حفظ سعر الدولار {$data['rate']} د.ل بتاريخ {$data['rate_date']}.");
    }

    /** يُستخدم في شاشة القيد لجلب سعر تاريخ القيد */
    public function lookup(Request $request)
    {
        $rate = ExchangeRate::latestFor('USD', $request->query('date'));

        return response()->json(['rate' => $rate?->rate, 'date' => $rate?->rate_date?->toDateString()]);
    }
}
