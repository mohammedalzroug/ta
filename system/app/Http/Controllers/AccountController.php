<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Currency;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\LedgerService;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index(Request $request, LedgerService $ledger)
    {
        $tb = $ledger->trialBalance('1900-01-01', now()->toDateString(), auth()->user()->allowedBranchIds(), 99, false);
        $balances = [];
        foreach ($tb['rows'] as $row) {
            $a = $row['account'];
            $net = \App\Support\Money::toMinor($row['close_d']) - \App\Support\Money::toMinor($row['close_c']);
            $balances[$a->id] = \App\Support\Money::fromMinor($a->isDebitNature() ? $net : -$net);
        }

        return view('accounts.index', [
            'accounts' => Account::with('branch')->orderBy('code')->get(),
            'balances' => $balances,
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request)
    {
        $parent = $request->query('parent') ? Account::find($request->query('parent')) : null;

        return view('accounts.form', $this->formData(new Account(['parent_id' => $parent?->id, 'is_active' => true, 'allow_manual' => true])));
    }

    public function store(Request $request, AccountService $service)
    {
        $data = $request->validate([
            'parent_id' => 'required|exists:accounts,id',
            'code' => 'nullable|string|max:20',
            'name' => 'required|string|max:150',
            'currency_code' => 'nullable|exists:currencies,code',
            'branch_id' => 'nullable|exists:branches,id',
            'description' => 'nullable|string|max:255',
        ]);
        $data['is_group'] = $request->boolean('is_group');
        $data['allow_manual'] = $request->boolean('allow_manual');
        $account = $service->create($data);

        return redirect()->route('accounts.index', ['q' => $account->code])->with('success', "تمت إضافة الحساب {$account->fullName()}.");
    }

    /** إضافة حساب سريعة من شاشات القيود والسندات دون مغادرتها */
    public function quick(Request $request, AccountService $service)
    {
        $data = $request->validate([
            'parent_id' => 'required|integer',
            'code' => 'nullable|string|max:20',
            'name' => 'required|string|max:150',
            'currency_code' => 'nullable|in:LYD,USD',
        ], ['name.required' => 'اكتب اسم الحساب.', 'parent_id.required' => 'اختر الحساب الرئيسي.']);
        $parent = collect(self::quickParents())->firstWhere('id', (int) $data['parent_id'])
            ?? throw new \App\Exceptions\AccountingException('اختر حساباً رئيسياً من القائمة (العملاء والموردون والمخزون لها شاشاتها).');
        $account = $service->create(['parent_id' => $parent->id, 'code' => $data['code'] ?? null, 'name' => trim($data['name']),
            'currency_code' => ($data['currency_code'] ?? '') === 'USD' ? 'USD' : null, 'allow_manual' => true]);

        return response()->json(['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type,
            'cur' => $account->isForeign() ? $account->currency_code : '', 'label' => "{$account->code} — {$account->name}".($account->isForeign() ? ' ($)' : '')]);
    }

    /** الحسابات التجميعية التي يُضاف تحتها حساب سريع: عدا العملاء والموردين والمخزون (لها شاشاتها) */
    public static function quickParents(?array $types = null)
    {
        $all = Account::query()->get(['id', 'parent_id']);
        $exclude = [];
        foreach (['inventory', 'customers', 'local_suppliers', 'foreign_suppliers'] as $k) {
            if ($acc = Account::where('system_key', $k)->first()) {
                $exclude = array_merge($exclude, $acc->descendantIds($all));
            }
        }

        return Account::where('is_group', true)->where('is_active', true)->whereNotIn('id', $exclude)
            ->when($types, fn ($q) => $q->whereIn('type', $types))->orderBy('code')->get();
    }

    public function edit(Account $account)
    {
        return view('accounts.form', $this->formData($account));
    }

    public function update(Request $request, Account $account, AccountService $service)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'currency_code' => 'nullable|exists:currencies,code',
            'description' => 'nullable|string|max:255',
        ]);
        $data['is_group'] = $request->boolean('is_group');
        $data['is_active'] = $request->boolean('is_active');
        $data['allow_manual'] = $request->boolean('allow_manual');
        $service->update($account, $data);

        return redirect()->route('accounts.index', ['q' => $account->code])->with('success', 'تم حفظ الحساب.');
    }

    public function destroy(Account $account, AccountService $service)
    {
        $name = $account->fullName();
        $service->delete($account);

        return redirect()->route('accounts.index')->with('success', "تم حذف الحساب {$name}.");
    }

    private function formData(Account $account): array
    {
        return [
            'account' => $account,
            'groups' => Account::where('is_group', true)->orderBy('code')->get(),
            'currencies' => Currency::all(),
            'branches' => Branch::orderBy('code')->get(),
        ];
    }
}
