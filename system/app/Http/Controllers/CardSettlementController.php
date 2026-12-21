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
        // كل فرع له ماكينته: التسوية لكل ماكينة على حدة (أو مجمّعة لكل الفروع)
        $ids = $request->user()->allowedBranchIds();
        $branches = \App\Models\Branch::where('is_active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get();
        $branchId = $request->query('branch', $branches->count() > 1 ? ($request->user()->branch_id ?? $branches->first()?->id) : null);
        $branchId = $branchId === 'all' || $branches->count() <= 1 ? null : ($branches->firstWhere('id', (int) $branchId)?->id);

        return view('finance.cards', [
            'date' => $date,
            'branches' => $branches,
            'branchId' => $branchId,
            'p' => $service->preview($date, $branchId),
            'processor' => $processor,
            'processorBalance' => $processor ? \App\Support\Money::fromMinor($treasury->balance($processor)['base']) : '0',
            'list' => CardSettlement::with('journalEntry', 'branch')->orderByDesc('settle_date')->orderByDesc('id')->paginate(per_page(20))->withQueryString(),
        ]);
    }

    public function store(Request $request, CardSettlementService $service)
    {
        $data = $request->validate(['settle_date' => 'required|date', 'gross' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:255', 'branch_id' => 'nullable|integer']);
        $ids = $request->user()->allowedBranchIds();
        abort_if(! empty($data['branch_id']) && $ids && ! in_array((int) $data['branch_id'], $ids, true), 403);
        $s = $service->post($data, $request->user());

        return redirect()->route('card-settlements.index', ['date' => $s->settle_date->toDateString(), 'branch' => $s->per_branch ? $s->branch_id : 'all'])
            ->with('success', "تمت التسوية {$s->number}: العمولة ".amount($s->fee).' والصافي '.amount($s->net).' د.ل على شركة خدمات الدفع.');
    }
}
