<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CurrencyExchange;
use App\Models\ExchangeRate;
use App\Services\Purchasing\CurrencyExchangeService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

/** خزنة الدولار وشراء العملة */
class CurrencyExchangeController extends Controller
{
    public function index(Request $request, TreasuryService $treasury)
    {
        $safes = $treasury->moneyAccounts($request->user(), 'USD')->map(function ($a) use ($treasury) {
            $b = $treasury->balance($a);

            return ['account' => $a, 'fx' => $b['fx'], 'base' => $b['base'], 'rate' => $treasury->averageRate($a)];
        });

        return view('purchasing.currency.index', [
            'safes' => $safes,
            'clearing' => $treasury->balance(Account::bySystemKey('fx_purchase_clearing'))['base'],
            'exchanges' => CurrencyExchange::with(['payAccount', 'safeAccount'])->orderByDesc('exchange_date')->orderByDesc('id')->paginate(per_page(25)),
            'todayRate' => ExchangeRate::rateFor('USD', now()->toDateString()),
        ]);
    }

    public function create(Request $request, TreasuryService $treasury)
    {
        return view('purchasing.currency.create', [
            'lydAccounts' => $treasury->moneyAccounts($request->user(), 'LYD'),
            'usdAccounts' => $treasury->moneyAccounts($request->user(), 'USD'),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
        ]);
    }

    public function store(Request $request, CurrencyExchangeService $service)
    {
        $data = $request->validate([
            'exchange_date' => 'required|date', 'exchanger' => 'nullable|string|max:150',
            'pay_account_id' => 'required|integer', 'safe_account_id' => 'required|integer',
            'usd_amount' => 'required|numeric|min:0.01', 'rate' => 'required|numeric|min:0.0001',
            'receive_now' => 'nullable|boolean', 'notes' => 'nullable|string|max:500',
        ]);
        $ex = $service->create($data, $request->user());

        return redirect()->route('currency.show', $ex)->with('success', $ex->status === 'received'
            ? "تم شراء {$ex->usd_amount}$ وإضافتها لخزنة الدولار."
            : "تم دفع الدينار للصراف — بانتظار استلام الدولار ({$ex->number}).");
    }

    public function show(CurrencyExchange $exchange)
    {
        return view('purchasing.currency.show', ['ex' => $exchange->load('payAccount', 'safeAccount', 'payEntry', 'receiveEntry', 'creator')]);
    }

    public function receive(Request $request, CurrencyExchange $exchange, CurrencyExchangeService $service)
    {
        $data = $request->validate(['received_date' => 'required|date', 'usd_received' => 'nullable|numeric|min:0.01']);
        $service->receive($exchange, $data, $request->user());

        return redirect()->route('currency.show', $exchange)->with('success', 'تم استلام الدولار في الخزنة.');
    }
}
