<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\DepreciationRun;
use App\Models\FixedAsset;
use App\Services\Finance\FixedAssetService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FixedAssetController extends Controller
{
    public function index(Request $request)
    {
        $assets = FixedAsset::with('category', 'branch', 'journalEntry')
            ->when($request->query('category_id'), fn ($q, $v) => $q->where('asset_category_id', $v))
            ->orderBy('code')->get();

        $depreciatedIds = \App\Models\DepreciationRun::query()->get(['lines'])->flatMap(fn ($r) => collect($r->lines)->pluck('asset_id'))->map(fn ($v) => (int) $v)->unique()->values()->all();

        return view('finance.assets.index', ['assets' => $assets, 'categories' => AssetCategory::orderBy('name')->get(), 'depreciatedIds' => $depreciatedIds]);
    }

    public function create(Request $request, TreasuryService $treasury)
    {
        return view('finance.assets.create', [
            'categories' => AssetCategory::where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::orderBy('id')->get(),
            'money' => $treasury->moneyAccounts($request->user(), 'LYD'),
        ]);
    }

    public function store(Request $request, FixedAssetService $service)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'asset_category_id' => 'required|integer',
            'branch_id' => 'nullable|exists:branches,id',
            'acquired_at' => 'required|date',
            'cost' => 'required|numeric|gt:0',
            'salvage' => 'nullable|numeric|min:0',
            'funding' => ['required', Rule::in(array_keys(FixedAsset::FUNDING))],
            'money_account_id' => 'nullable|required_if:funding,cash|integer',
            'entry_date' => 'nullable|date',
            'opening_accumulated' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);
        $a = $service->register($data, $request->user());

        return redirect()->route('assets.index')->with('success', "تم تسجيل الأصل {$a->code} {$a->name}.");
    }

    public function openingAccumulated(Request $request, FixedAsset $asset, FixedAssetService $service)
    {
        $data = $request->validate(['accumulated' => 'required|numeric|gt:0']);
        $service->setOpeningAccumulated($asset, (string) $data['accumulated'], $request->user());

        return redirect()->route('assets.index')->with('success', "سُجّل مجمع الإهلاك السابق للأصل {$asset->code} {$asset->name}.");
    }

    public function categories()
    {
        return view('finance.assets.categories', [
            'categories' => AssetCategory::with('assetAccount', 'accumAccount')->withCount('assets')->orderBy('name')->get(),
            'groupAccounts' => Account::where('parent_id', Account::bySystemKey('fixed_assets')->id)->where('is_group', false)->where('allow_manual', true)
                ->whereNotIn('id', AssetCategory::pluck('asset_account_id'))->orderBy('code')->get(),
        ]);
    }

    public function storeCategory(Request $request, FixedAssetService $service)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'rate' => 'required|numeric|gt:0|max:100', 'asset_account_id' => 'nullable|integer']);
        $c = $service->createCategory($data);

        return back()->with('success', "تمت إضافة التصنيف {$c->name}.");
    }

    public function updateCategory(Request $request, AssetCategory $category, FixedAssetService $service)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'rate' => 'required|numeric|gt:0|max:100']);
        $service->updateCategory($category, $data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'تم حفظ التصنيف.');
    }

    public function depreciation(Request $request, FixedAssetService $service)
    {
        $to = $request->query('to', now()->endOfMonth()->toDateString());

        return view('finance.assets.depreciation', [
            'to' => $to,
            'rows' => $service->preview($to),
            'runs' => DepreciationRun::with('journalEntry')->orderByDesc('id')->paginate(per_page(20)),
        ]);
    }

    public function runDepreciation(Request $request, FixedAssetService $service)
    {
        $data = $request->validate(['to' => 'required|date']);
        $run = $service->run($data['to'], $request->user());

        return redirect()->route('depreciation.index', ['to' => $data['to']])->with('success', "تم ترحيل قيد الإهلاك {$run->number} بقيمة ".amount($run->total).' د.ل.');
    }

    public function cancelRun(Request $request, DepreciationRun $run, FixedAssetService $service)
    {
        $service->cancelLast($run, $request->user());

        return back()->with('success', 'تم إلغاء قيد الإهلاك بقيد عكسي.');
    }
}
