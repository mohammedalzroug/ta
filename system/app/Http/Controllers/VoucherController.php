<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\Voucher;
use App\Services\Finance\VoucherService;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->allowedBranchIds();
        $vouchers = Voucher::with('moneyAccount', 'counterAccount', 'employee')
            ->when($ids, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('voucher_date', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('voucher_date', '<=', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('party', 'like', "%{$v}%")->orWhere('notes', 'like', "%{$v}%")))
            ->orderByDesc('voucher_date')->orderByDesc('id')->paginate(per_page(30))->withQueryString();

        return view('finance.vouchers.index', compact('vouchers'));
    }

    public function create(Request $request, string $type, VoucherService $service)
    {
        abort_unless(isset(Voucher::TYPES[$type]), 404);
        abort_unless($request->user()->can(Voucher::TYPES[$type][2]), 403);

        return view('finance.vouchers.create', [
            'type' => $type, 'label' => Voucher::TYPES[$type][0],
            'money' => $service->moneyAccounts($request->user()),
            'counters' => in_array($type, ['payment', 'receipt'], true) ? VoucherService::counterOptions($type) : collect(),
            'employees' => match ($type) {
                'advance' => Employee::active()->orderBy('name')->get(),
                // صرف المرتب: الموظفون الذين لهم رصيد مستحق، مع الرصيد للاقتراح
                'salary' => Employee::with('payableAccount')->orderBy('name')->get()
                    ->map(fn ($e) => tap($e, fn ($e) => $e->due = \App\Support\Money::fromMinor(app(\App\Services\Purchasing\TreasuryService::class)->balance($e->payableAccount)['base'])))
                    ->filter(fn ($e) => (float) $e->due > 0 || (int) request('employee_id') === $e->id)->values(),
                default => collect(),
            },
            'processor' => $type === 'transfer' ? \App\Models\Account::bySystemKey('card_processor') : null,
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'shift' => ($sid = $request->query('shift_id') ?: $request->old('shift_id')) && $request->user()->can('shifts.manage')
                ? \App\Models\Shift::with('cashAccount', 'user')->where('status', '!=', 'closed')->findOrFail($sid) : null,
        ]);
    }

    public function store(Request $request, string $type, VoucherService $service)
    {
        abort_unless(isset(Voucher::TYPES[$type]), 404);
        $data = $request->validate([
            'voucher_date' => 'required|date',
            'money_account_id' => 'required|integer',
            'counter_account_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
            'amount' => 'required|numeric|gt:0',
            'fx_rate' => 'nullable|numeric|min:0',
            'party' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
            'shift_id' => 'nullable|integer',
            'installment' => 'nullable|numeric|min:0',
        ]);
        $v = $service->post(['type' => $type] + $data, $request->user());
        if ($type === 'advance' && filled($data['installment'] ?? null)) {
            // قسط السلفة الشهري: يُستقطع من المرتب كل شهر حتى تنتهي
            \App\Models\Employee::whereKey($data['employee_id'])->update(['advance_installment' => \App\Support\Money::normalize($data['installment'])]);
        }
        if (! empty($data['shift_id'])) {
            return redirect()->route('shifts.show', $data['shift_id'])->with('success', "تم ترحيل {$v->typeLabel()} {$v->number} على الوردية.");
        }

        return redirect()->route('vouchers.show', $v)->with('success', "تم ترحيل {$v->typeLabel()} {$v->number}.");
    }

    public function show(Request $request, Voucher $voucher)
    {
        $ids = $request->user()->allowedBranchIds();
        abort_if($ids && $voucher->branch_id && ! in_array($voucher->branch_id, $ids, true), 403);

        return view('finance.vouchers.show', ['v' => $voucher->load('moneyAccount', 'counterAccount', 'employee', 'journalEntry', 'creator', 'branch')]);
    }
}
