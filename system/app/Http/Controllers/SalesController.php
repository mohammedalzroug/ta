<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Services\Inventory\DocumentCopier;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\SalesService;
use Illuminate\Http\Request;

class SalesController extends Controller
{
    private const PERMS = ['pos' => 'sales.pos', 'wholesale' => 'sales.wholesale'];

    public function index(Request $request)
    {
        $user = $request->user();
        $shiftOnly = ! $user->canAny(['sales.view', 'sales.browse']);
        abort_if($shiftOnly && ! $user->can('sales.review_shift'), 403);
        $invoices = SalesInvoice::with(['customer', 'payments', 'seller'])->allowedFor($user)
            ->when($shiftOnly, fn ($q) => ($shift = Shift::openFor($user))
                ? $q->where('shift_id', $shift->id)
                : $q->where('created_by', $user->id)->whereDate('invoice_date', now()->toDateString()))
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('customer_id'), fn ($q, $v) => $q->where('customer_id', $v))
            ->when($request->query('date'), fn ($q, $v) => $q->whereDate('invoice_date', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")
                ->orWhere('customer_name', 'like', "%{$v}%")->orWhere('customer_phone', 'like', "%{$v}%")
                ->orWhereHas('customer', fn ($c) => $c->search($v))
                ->orWhereHas('lines', fn ($l) => $l->where('imei', 'like', "%{$v}%"))
                ->orWhereHas('payments', fn ($p) => $p->where('reference', 'like', "%{$v}%"))))
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('sales.invoices.index', compact('invoices', 'shiftOnly'));
    }

    public function create(Request $request, string $kind, TreasuryService $treasury, DocumentCopier $copier)
    {
        $this->authorizeKind($kind);
        $user = $request->user();
        // الوردية متوقفة منذ ساعات (أُغلق الجهاز دون تسليم): تُسلَّم أولاً ثم تبدأ وردية جديدة
        if (! $request->query('shift_id') && ($stale = Shift::openFor($user)) && $stale->isStale()) {
            return view('staff.shifts.stale', ['shift' => $stale, 'kind' => $kind, 'summary' => app(\App\Services\Staff\ShiftService::class)->summary($stale)]);
        }
        $warehouses = Warehouse::active()->allowedFor($user)->with('branch')->orderBy('branch_id')->get();
        // فاتورة منسية على وردية كاشير (المحاسب قبل إقفالها)
        $onShift = null;
        if ($sid = $request->query('shift_id') ?: $request->old('shift_id')) {
            abort_unless($user->can('shifts.manage'), 403);
            $onShift = Shift::with('user', 'branch')->findOrFail($sid);
            abort_unless($onShift->isPending(), 404);
            $warehouses = $warehouses->where('branch_id', $onShift->branch_id)->values();
        }
        $default = $warehouses->first(fn ($w) => $w->branch_id === ($onShift?->branch_id ?? $user->branch_id) && $w->is_default) ?? $warehouses->first();
        $copy = $request->old('lines') ? null : $copier->fromRef($request->query('copy'), $user);
        $old = collect($request->old('lines', $copy['lines'] ?? []))->map(fn ($l) => array_diff_key($l, ['unit_price' => 1, 'unit_cost' => 1]));
        $items = Item::whereIn('id', $old->pluck('item_id')->filter())->get()->keyBy('id');

        return view('sales.invoices.create', [
            'kind' => $kind,
            'label' => SalesInvoice::KINDS[$kind][0],
            'warehouses' => $warehouses,
            'defaultWarehouse' => $default,
            // النقد يدخل خزينة البائع المستقلة؛ والمصارف للدفع بإيداع مباشر
            'lydAccounts' => $onShift ? collect([$onShift->cashAccount]) : collect([app(\App\Services\Finance\CashBoxService::class)->boxFor($user)])
                ->concat($treasury->moneyAccounts($user, 'LYD')->reject(fn ($a) => \App\Services\Finance\CashBoxService::isCashBox($a))),
            // ماكينات البطاقات: عند تعطل ماكينة الفرع يُدفع على ماكينة فرع آخر
            'machineBranches' => \App\Models\Branch::where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'deliveryCompanies' => $user->can('delivery.manage') ? \App\Models\DeliveryCompany::active()->orderBy('name')->get() : collect(),
            // الدولار النقدي يدخل خزينة دولار البائع؛ المحاسب والمدير يختاران الخزنة
            'canUsd' => $user->can('sales.usd'),
            'usdAccounts' => ! $user->can('sales.usd') ? collect() : ($onShift ? collect([(object) ['id' => '', 'name' => 'خزينة دولار '.$onShift->user->name]])
                : ($user->can('shifts.manage') ? $treasury->moneyAccounts($user, 'USD')
                    : collect([(object) ['id' => '', 'name' => 'خزينتي بالدولار']]))),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'tiles' => $this->tiles($user),
            'categories' => \App\Models\ItemCategory::where('is_active', true)->whereHas('items', fn ($q) => $q->where('is_active', true))->orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'recent' => $user->canAny(['sales.view', 'sales.browse', 'sales.review_shift'])
                ? SalesInvoice::where('created_by', $user->id)->where('kind', $kind)->whereDate('invoice_date', now()->toDateString())->latest('id')->limit(20)->get()
                : null,
            'customer' => ($id = $request->old('customer_id', $request->query('customer_id'))) ? Customer::find($id) : null,
            'copy' => $copy,
            'oldLines' => $old->map(fn ($l) => isset($items[$l['item_id'] ?? 0]) ? $l + ['item' => $this->itemJson($items[$l['item_id']])] : null)->filter()->values(),
            'last' => session('last_invoice') ? SalesInvoice::find(session('last_invoice')) : null,
            'technicians' => $user->can('sales.services') ? Employee::technicians()->when($user->allowedBranchIds(), fn ($q, $ids) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)))->orderBy('name')->get(['id', 'name', 'technician_rate']) : collect(),
            'shift' => Shift::openFor($user),
            'onShift' => $onShift,
        ]);
    }

    public function store(Request $request, string $kind, SalesService $service)
    {
        $this->authorizeKind($kind);
        $data = $request->validate(self::rules());
        if (empty($data['shift_id']) && ($stale = Shift::openFor($request->user())) && $stale->isStale()) {
            return back()->withInput()->withErrors(['shift' => "ورديتك {$stale->number} لم تُسلَّم وآخر عملية عليها قبل {$stale->idleFor()} ساعة. سلّمها أولاً ثم ابدأ وردية جديدة."]);
        }
        $data['services'] = array_values(array_filter($data['services'] ?? [], fn ($sv) => ($sv['amount'] ?? '') !== '' || ($sv['description'] ?? '') !== ''));
        abort_if($data['services'] && ! $request->user()->can('sales.services'), 403);
        $inv = $service->post($kind, $data, $request->user());
        if (! empty($data['shift_id'])) {
            return redirect()->route('shifts.show', $inv->shift_id)->with('success', "أُضيفت الفاتورة المنسية {$inv->number} على الوردية: ".money($inv->total, $inv->currency_code));
        }

        if ($kind === 'pos') {
            return redirect()->route('sales.create', 'pos')->with('success', "تم الدفع — الفاتورة {$inv->number}: ".money($inv->total, $inv->currency_code))->with('last_invoice', $inv->id);
        }

        return redirect()->route('sales.show', $inv)->with('success', "تم ترحيل فاتورة الجملة {$inv->number}.");
    }

    /** قواعد التحقق لفاتورة البيع (تُستخدم أيضاً في مزامنة البيع دون إنترنت) */
    public static function rules(): array
    {
        return [
            'invoice_date' => 'required|date',
            'warehouse_id' => 'required|integer',
            'customer_id' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:30',
            'currency_code' => 'nullable|in:LYD,USD',
            'fx_rate' => 'nullable|numeric|min:0',
            'discount' => 'nullable|string|max:30',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'lines' => 'nullable|array',
            'lines.*.item_id' => 'nullable|integer',
            'services' => 'nullable|array',
            'services.*.type' => 'nullable|in:installation,maintenance,software',
            'services.*.description' => 'nullable|string|max:200',
            'services.*.amount' => 'nullable|string|max:30',
            'services.*.employee_id' => 'nullable|integer',
            'services.*.pay_share' => 'nullable|boolean',
            'lines.*.qty' => 'nullable',
            'lines.*.unit_price' => 'nullable|string|max:30',
            'lines.*.imei' => 'nullable|string|max:1000',
            'payments' => 'required|array|min:1',
            'payments.*.method' => 'required|in:cash,card,transfer,credit,delivery,usd',
            'payments.*.amount' => 'nullable|string|max:30',
            'payments.*.account_id' => 'nullable|integer',
            'payments.*.reference' => 'nullable|string|max:60',
            'payments.*.machine_branch_id' => 'nullable|integer',
            'shift_id' => 'nullable|integer',
            'client_uuid' => 'nullable|string|max:40',
            'delivery' => 'nullable|array',
            'delivery.company_id' => 'nullable|integer',
            'delivery.recipient_name' => 'nullable|string|max:120',
            'delivery.recipient_phone' => 'nullable|string|max:30',
            'delivery.address' => 'nullable|string|max:255',
            'delivery.tracking' => 'nullable|string|max:60',
            'delivery.fee' => 'nullable|numeric|min:0',
        ];
    }

    public function show(Request $request, SalesInvoice $sale)
    {
        $this->authorizeView($sale);

        return view('sales.invoices.show', ['inv' => $sale->load(['lines.item', 'payments.account', 'payments.machineBranch', 'customer', 'warehouse.branch', 'seller', 'journalEntry', 'returns.lines', 'services.employee', 'shift'])]);
    }

    /** إيصال حراري 80 ملم */
    public function receipt(SalesInvoice $sale)
    {
        $this->authorizeView($sale);

        return view('sales.invoices.receipt', ['printer' => \App\Models\Printer::for('receipt', $sale->branch_id), 'inv' => $sale->load(['lines.item', 'payments', 'customer', 'branch', 'seller', 'services']),
            'company' => company_name(), 'phone' => Setting::get('company_phone')]);
    }

    /** الأصناف الأكثر مبيعاً في فروع المستخدم خلال 60 يوماً (شاشة الاختصارات) */
    private function tiles($user)
    {
        $ids = $user->allowedBranchIds();
        $top = SalesInvoiceLine::query()->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('sales_invoices.invoice_date', '>=', now()->subDays(60)->toDateString())
            ->when($ids, fn ($q) => $q->whereIn('sales_invoices.branch_id', $ids))
            ->groupBy('item_id')->selectRaw('item_id, SUM(qty) q')->orderByDesc('q')->limit(12)->pluck('item_id');
        $items = Item::whereIn('id', $top)->where('is_active', true)->get()->sortBy(fn ($i) => $top->search($i->id))->values();
        if ($items->count() < 12) {
            $items = $items->concat(Item::where('is_active', true)->whereNotIn('id', $items->pluck('id'))->where('sale_price', '>', 0)
                ->orderBy('name')->limit(12 - $items->count())->get());
        }

        return $items->map(fn ($i) => $this->itemJson($i));
    }

    private function itemJson(Item $i): array
    {
        return ['id' => $i->id, 'name' => $i->name, 'code' => $i->code, 'sale_price' => $i->sale_price, 'wholesale_price' => $i->wholesale_price,
            'image' => $i->imageUrl(), 'track_imei' => $i->track_imei];
    }

    private function authorizeKind(string $kind): void
    {
        abort_unless(isset(self::PERMS[$kind]), 404);
        abort_unless(auth()->user()->can(self::PERMS[$kind]), 403);
    }

    /**
     * من يرى الفاتورة: صاحب صلاحية «كل الفواتير»، أو منشئها في نفس اليوم
     * (لطباعة الإيصال بعد البيع، ولمراجعة فواتير الوردية).
     */
    private function authorizeView(SalesInvoice $inv): void
    {
        $user = auth()->user();
        abort_unless($user->canAny(['sales.view', 'sales.browse'])
            || ($inv->created_by === $user->id && ($inv->created_at?->isToday() || ($inv->shift_id && $inv->shift_id === Shift::openFor($user)?->id))), 403);
        $this->authorizeBranch($inv);
    }

    private function authorizeBranch(SalesInvoice $inv): void
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && ! in_array($inv->branch_id, $ids, true), 403);
    }
}
