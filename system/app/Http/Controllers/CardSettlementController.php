<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CardSettlement;
use App\Services\Finance\CardSettlementService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class CardSettlementController extends Controller
{
    public function index(Request $request, CardSettlementService $service, TreasuryService $treasury)
    {
        $date = $request->query('date', now()->toDateString());
        $processor = Account::bySystemKey('card_processor');

        return view('finance.cards', [
            'date' => $date,
            'p' => $service->preview($date),
            'processor' => $processor,
            'processorBalance' => $processor ? \App\Support\Money::fromMinor($treasury->balance($processor)['base']) : '0',
            'list' => CardSettlement::with('journalEntry')->orderByDesc('settle_date')->orderByDesc('id')->paginate(per_page(20))->withQueryString(),
        ]);
    }

    public function store(Request $request, CardSettlementService $service)
    {
        $data = $request->validate(['settle_date' => 'required|date', 'gross' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:255']);
        $s = $service->post($data, $request->user());

        return redirect()->route('card-settlements.index', ['date' => $s->settle_date->toDateString()])
            ->with('success', "تمت التسوية {$s->number}: العمولة ".amount($s->fee).' والصافي '.amount($s->net).' د.ل على شركة خدمات الدفع.');
    }
}
