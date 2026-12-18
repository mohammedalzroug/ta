<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Services\Accounting\LedgerService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function ledger(Request $request, LedgerService $service)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request);
        $account = $request->query('account_id') ? Account::find($request->query('account_id')) : null;

        return view('reports.ledger', [
            'accounts' => Account::orderBy('code')->get(),
            'account' => $account,
            // صفحات من 300 حركة (الحسابات الكثيرة الحركة كالمبيعات والصندوق)، و«عرض الكل» للطباعة
            'result' => $account ? $service->ledger($account, $from, $to, $branchIds, $request->boolean('all') ? null : max(1, (int) $request->query('page', 1))) : null,
            'from' => $from, 'to' => $to, 'branchId' => $branchId,
            'branches' => $this->branches(),
        ]);
    }

    public function trialBalance(Request $request, LedgerService $service)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request);
        $level = (int) $request->query('level', 99);
        $hideZero = $request->query('show_zero') !== '1';
        $rootId = (int) $request->query('parent_id') ?: null;

        return view('reports.trial-balance', [
            'result' => $service->trialBalance($from, $to, $branchIds, $level ?: 99, $hideZero, $rootId),
            'from' => $from, 'to' => $to, 'branchId' => $branchId, 'level' => $level, 'hideZero' => $hideZero, 'rootId' => $rootId,
            'groups' => Account::where('is_group', true)->orderBy('code')->get(),
            'branches' => $this->branches(),
        ]);
    }

    private function filters(Request $request): array
    {
        $from = $request->query('from') ?: now()->startOfYear()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();
        $allowed = auth()->user()->allowedBranchIds();
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        if ($allowed !== null) {
            $branchId = in_array($branchId, $allowed, true) ? $branchId : $allowed[0];
        }

        return [$from, $to, $branchId ? [$branchId] : null, $branchId];
    }

    private function branches()
    {
        $ids = auth()->user()->allowedBranchIds();

        return Branch::when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get();
    }
}
