<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Inventory\DocumentCopier;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class PurchaseController extends Controller
{
    private const PERMS = ['local' => 'purchases.local', 'import' => 'purchases.import'];

    public function index(Request $request)
    {
        $invoices = PurchaseInvoice::with(['supplier', 'warehouse'])->allowedFor($request->user())
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('supplier_ref', 'like', "%{$v}%")))
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('purchasing.purchases.index', ['invoices' => $invoices, 'inTransit' => PurchaseInvoice::allowedFor($request->user())->where('status', 'in_transit')->count()]);
    }

    public function create(Request $request, string $kind, TreasuryService $treasury, DocumentCopier $copier)
    {
        $this->authorizeKind($kind);
        $user = $request->user();
        $copy = $request->old('lines') ? null : $copier->fromRef($request->query('copy'), $user);
        $old = collect($request->old('lines', $copy['lines'] ?? []));
        // السعر يُنسخ فقط إن كان بنفس العملة
        if ($copy && ($copy['currency'] ?? 'LYD') !== ($kind === 'import' ? 'USD' : 'LYD')) {
            $old = $old->map(fn ($l) => array_diff_key($l, ['unit_price' => 1]));
        }
        $items = Item::whereIn('id', $old->pluck('item_id')->filter())->get()->keyBy('id');

        return view('purchasing.purchases.create', [
            'kind' => $kind,
            'label' => PurchaseInvoice::KINDS[$kind][0],
            'warehouses' => Warehouse::active()->allowedFor($user)->with('branch')->orderBy('branch_id')->get(),
            'suppliers' => Supplier::active()->where('currency_code', $kind === 'import' ? 'USD' : 'LYD')->orderBy('name')->get(),
            'moneyAccounts' => $treasury->moneyAccounts($user, 'LYD'),
            'bankIds' => $treasury->bankAccountIds(),
            'custodies' => app(\App\Services\Finance\CustodyService::class)->accounts($user)
                ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name.' (الرصيد '.amount(\App\Support\Money::fromMinor($treasury->balance($a)['base'])).')'])->values(),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'copy' => $copy,
            'categories' => $user->can('items.manage') ? \App\Models\ItemCategory::where('is_active', true)->orderBy('sort')->get() : collect(),
            'oldLines' => $old->map(fn ($l) => isset($items[$l['item_id'] ?? 0]) ? $l + ['name' => $items[$l['item_id']]->name, 'code' => $items[$l['item_id']]->code, 'track_imei' => $items[$l['item_id']]->track_imei] : null)->filter()->values(),
        ]);
    }

    public function store(Request $request, string $kind, PurchaseService $service)
    {
        $this->authorizeKind($kind);
        $data = $request->validate([
            'invoice_date' => 'required|date',
            'warehouse_id' => 'required|integer',
            'payment_type' => 'nullable|in:cash,credit',
            'supplier_id' => 'nullable|integer',
            'pay_account_id' => 'nullable|integer',
            'payments' => 'nullable|array|max:6',
            'payments.*.method' => 'nullable|in:cash,card,transfer,custody',
            'payments.*.account_id' => 'nullable|integer',
            'payments.*.amount' => 'nullable|string|max:30',
            'payments.*.reference' => 'nullable|string|max:100',
            'due_date' => 'nullable|date',
            'fx_rate' => 'nullable|numeric|min:0',
            'supplier_ref' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'required|integer',
            'lines.*.qty' => 'nullable',
            'lines.*.unit_price' => 'nullable|string|max:30',
            'lines.*.sale_price' => 'nullable|string|max:30',
            'lines.*.imei' => 'nullable|string|max:1000',
            'costs' => 'nullable|array',
            'costs.*.description' => 'nullable|string|max:150',
            'costs.*.amount' => 'nullable|string|max:30',
            'costs.*.pay_account_id' => 'nullable|integer',
            'purchase_request_id' => 'nullable|integer',
        ]);
        $inv = $kind === 'import' ? $service->createImport($data, $request->user()) : $service->postLocal($data, $request->user());
        // فاتورة منشأة من طلب شراء: يُغلق الطلب ويُربط بها
        if (! empty($data['purchase_request_id']) && $request->user()->can('purchases.request')
            && ($pr = \App\Models\PurchaseRequest::allowedFor($request->user())->find($data['purchase_request_id'])) && $pr->isOpen()) {
            $pr->update(['status' => 'received', 'purchase_invoice_id' => $inv->id]);
        }

        return redirect()->route('purchases.show', $inv)->with('success', $kind === 'import'
            ? "تم تسجيل فاتورة الاستيراد {$inv->number} — البضاعة في الطريق حتى الاستلام."
            : "تم ترحيل فاتورة المشتريات {$inv->number}.")->with('labels_hint', true);
    }

    public function show(Request $request, PurchaseInvoice $purchase, TreasuryService $treasury)
    {
        $this->authorizeBranch($purchase);
        $user = $request->user();

        return view('purchasing.purchases.show', [
            'inv' => $purchase->load(['lines.item', 'costs.payAccount', 'costs.supplier', 'costs.journalEntry', 'supplier', 'warehouse.branch', 'payAccount', 'payments.account', 'journalEntry', 'receiveEntry', 'creator', 'returns.lines']),
            'lydAccounts' => $treasury->moneyAccounts($user, 'LYD'),
            'usdAccounts' => $user->can('currency.exchange') ? $treasury->moneyAccounts($user, 'USD') : collect(),
            'costSuppliers' => Supplier::active()->orderBy('name')->get(),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
        ]);
    }

    public function storeCost(Request $request, PurchaseInvoice $purchase, PurchaseService $service)
    {
        $this->authorizeBranch($purchase);
        $data = $request->validate([
            'cost_date' => 'required|date',
            'description' => 'required|string|max:150',
            'currency_code' => 'required|in:LYD,USD',
            'amount' => 'required|string|max:30',
            'source' => 'required|in:account,supplier',
            'pay_account_id' => 'nullable|integer',
            'supplier_id' => 'nullable|integer',
            'fx_rate' => 'nullable|numeric|min:0',
        ]);
        if ($data['source'] === 'account') {
            unset($data['supplier_id']);
            if ($data['currency_code'] === 'USD') {
                abort_unless($request->user()->can('currency.exchange'), 403, 'الصرف من خزنة الدولار يحتاج صلاحية خزنة الدولار.');
            }
        } else {
            unset($data['pay_account_id']);
        }
        $service->addCost($purchase, $data, $request->user());

        return redirect()->route('purchases.show', $purchase)->with('success', "تمت إضافة «{$data['description']}» إلى تكاليف الشحن.");
    }

    public function receiveForm(Request $request, PurchaseInvoice $purchase)
    {
        $this->authorizeBranch($purchase);
        abort_unless($purchase->inTransit(), 404);
        $purchase->load('lines.item', 'costs', 'supplier');

        return view('purchasing.purchases.receive', [
            'inv' => $purchase,
            'shares' => PurchaseService::allocateByQty($purchase->lines->pluck('qty')->all(), \App\Support\Money::toMinor($purchase->costs_base)),
            'warehouses' => Warehouse::active()->allowedFor($request->user())->with('branch')->orderBy('branch_id')->get(),
        ]);
    }

    public function receive(Request $request, PurchaseInvoice $purchase, PurchaseService $service)
    {
        $this->authorizeBranch($purchase);
        $data = $request->validate(['received_date' => 'required|date', 'warehouse_id' => 'required|integer', 'sale_prices' => 'nullable|array', 'sale_prices.*' => 'nullable|string|max:30']);
        $service->receive($purchase, $data, $request->user());

        return redirect()->route('purchases.show', $purchase)->with('success', "تم استلام البضاعة وإدخالها للمخزون — {$purchase->number}.");
    }

    private function authorizeKind(string $kind): void
    {
        abort_unless(isset(self::PERMS[$kind]), 404);
        abort_unless(auth()->user()->can(self::PERMS[$kind]), 403);
    }

    private function authorizeBranch(PurchaseInvoice $inv): void
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && ! in_array($inv->branch_id, $ids, true), 403);
    }
}
