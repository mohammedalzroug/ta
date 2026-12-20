<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Services\Finance\CustodyService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

/** العُهد النقدية: فتح حساب عهدة، صرف، تسوية بمشتريات أو مصروف، ورد الباقي */
class CustodyController extends Controller
{
    public function __construct(private CustodyService $custody) {}

    public function index(Request $request)
    {
        $accounts = $this->custody->accounts($request->user())->map(fn ($a) => ['account' => $a, 'balance' => $this->custody->balance($a)]);

        return view('finance.custody.index', [
            'rows' => $accounts,
            'total' => $accounts->sum('balance'),
            'branches' => Branch::orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'branch_id' => 'nullable|exists:branches,id']);
        $account = $this->custody->open($data['name'], $data['branch_id'] ?? null);

        return redirect()->route('custody.show', $account)->with('success', "تم فتح حساب «{$account->name}» برقم {$account->code} في دليل الحسابات.");
    }

    public function show(Request $request, Account $account, TreasuryService $treasury)
    {
        $account = $this->custody->assertCustody($account->id, $request->user());
        $expenses = Account::where('type', 'expense')->where('is_group', false)->where('is_active', true)
            // مصروفات نقدية فقط: الرواتب والنسب والإهلاك والعجز لها شاشاتها
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['cogs', 'exp_inventory_shortage', 'exp_inventory_damage', 'exp_depreciation',
                'purchase_return_diff', 'exp_salaries', 'exp_technicians', 'exp_commissions', 'exp_bonuses', 'exp_cash_short', 'exp_card_fees']))
            ->orderByRaw("CASE WHEN system_key = 'exp_misc' THEN 0 ELSE 1 END")->orderBy('code')->get();

        return view('finance.custody.show', [
            'account' => $account,
            'balance' => $this->custody->balance($account),
            'moves' => $this->custody->statement($account)->reverse()->values(),
            'boxes' => $treasury->moneyAccounts($request->user(), 'LYD'),
            'expenses' => $expenses,
        ]);
    }

    public function move(Request $request, Account $account, string $type)
    {
        abort_unless(in_array($type, ['issue', 'refund', 'expense'], true), 404);
        $account = $this->custody->assertCustody($account->id, $request->user());
        $data = $request->validate([
            'date' => 'required|date', 'amount' => 'required|string|max:30', 'account_id' => 'required|integer', 'notes' => 'nullable|string|max:255',
        ]);
        $entry = $this->custody->move($type, $account, $data, $request->user());

        return redirect()->route('custody.show', $account)->with('success', "تم الترحيل — القيد {$entry->number}.");
    }
}
