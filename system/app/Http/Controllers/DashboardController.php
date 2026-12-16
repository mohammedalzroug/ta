<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Services\Accounting\LedgerService;

class DashboardController extends Controller
{
    public function __invoke(LedgerService $ledger)
    {
        $user = auth()->user();
        $branchIds = $user->allowedBranchIds();
        $today = now()->toDateString();

        $branches = Branch::active()->when($branchIds, fn ($q) => $q->whereIn('id', $branchIds))->orderBy('code')->get();
        $cash = [];
        if ($user->hasPermission('reports.ledger')) {
            foreach ($branches as $b) {
                $acc = Account::where('system_key', "cash_lyd.branch.{$b->id}")->first();
                if ($acc) {
                    $cash[] = ['branch' => $b, 'account' => $acc, 'balance' => $ledger->balance($acc)];
                }
            }
        }
        $usdSafe = null;
        if ($user->hasPermission('reports.ledger') && $user->canAccessAllBranches()) {
            $acc = Account::where('system_key', 'usd_safe')->first();
            if ($acc) {
                $l = $ledger->ledger($acc, '1900-01-01', $today);
                $usdSafe = ['account' => $acc, 'lyd' => $l['closing'], 'usd' => $l['closing_fx']];
            }
        }

        return view('dashboard', [
            'todayRate' => ExchangeRate::where('currency_code', 'USD')->whereDate('rate_date', $today)->first(),
            'lastRate' => ExchangeRate::latestFor('USD'),
            'fiscalYear' => FiscalYear::current(),
            'cash' => $cash,
            'usdSafe' => $usdSafe,
            'recent' => $user->hasPermission('journal.view')
                ? JournalEntry::with('branch')->when($branchIds, fn ($q) => $q->whereIn('branch_id', $branchIds))->latest('id')->limit(6)->get()
                : collect(),
        ]);
    }
}
