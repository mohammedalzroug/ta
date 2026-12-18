<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Services\Accounting\JournalService;
use Illuminate\Http\Request;

class JournalEntryController extends Controller
{
    public function index(Request $request)
    {
        $branchIds = auth()->user()->allowedBranchIds();
        $f = $request->only(['from', 'to', 'q', 'source', 'branch_id']);

        $entries = JournalEntry::with(['branch', 'creator'])
            ->when($branchIds, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('entry_date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('entry_date', '<=', $v))
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source_type', $v))
            ->when($f['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('description', 'like', "%{$v}%")->orWhere('reference', 'like', "%{$v}%")))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(per_page(25))->withQueryString();

        return view('journal.index', ['entries' => $entries, 'f' => $f, 'branches' => $this->branches()]);
    }

    public function create()
    {
        return view('journal.create', [
            'accounts' => Account::postable()->where('allow_manual', true)->orderBy('code')->get(),
            'branches' => $this->branches(),
            'rate' => ExchangeRate::latestFor('USD'),
        ]);
    }

    public function store(Request $request, JournalService $journal)
    {
        $data = $request->validate([
            'entry_date' => 'required|date',
            'description' => 'required|string|max:500',
            'reference' => 'nullable|string|max:100',
            'branch_id' => 'required|exists:branches,id',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.branch_id' => 'nullable|exists:branches,id',
            'lines.*.debit' => 'nullable|string|max:30',
            'lines.*.credit' => 'nullable|string|max:30',
            'lines.*.fx_debit' => 'nullable|string|max:30',
            'lines.*.fx_credit' => 'nullable|string|max:30',
            'lines.*.fx_rate' => 'nullable|string|max:20',
            'lines.*.memo' => 'nullable|string|max:255',
        ]);
        $this->authorizeBranch((int) $data['branch_id']);
        foreach ($data['lines'] as $line) {
            if (! empty($line['branch_id'])) {
                $this->authorizeBranch((int) $line['branch_id']);
            }
        }
        $data['source_type'] = 'manual';
        $entry = $journal->post($data, ['manual' => true]);

        return redirect()->route('journal.show', $entry)->with('success', "تم ترحيل القيد {$entry->number}.");
    }

    public function show(JournalEntry $journal)
    {
        $this->authorizeBranch($journal->branch_id);
        $journal->load(['lines.account', 'lines.branch', 'branch', 'creator', 'reversalOf', 'reversedBy', 'fiscalYear']);

        return view('journal.show', ['entry' => $journal]);
    }

    public function reverse(Request $request, JournalEntry $journal, JournalService $service)
    {
        $this->authorizeBranch($journal->branch_id);
        $data = $request->validate(['date' => 'required|date', 'reason' => 'required|string|max:255']);
        $reversal = $service->reverse($journal, $data['date'], $data['reason']);

        return redirect()->route('journal.show', $reversal)->with('success', "تم عكس القيد {$journal->number} بالقيد {$reversal->number}.");
    }

    private function branches()
    {
        $ids = auth()->user()->allowedBranchIds();

        return Branch::active()->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get();
    }

    private function authorizeBranch(?int $branchId): void
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids !== null && $branchId !== null && ! in_array($branchId, $ids, true), 403, 'هذا الفرع خارج صلاحياتك.');
    }
}
