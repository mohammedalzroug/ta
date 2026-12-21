<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\SalesReturnService;
use Illuminate\Http\Request;

class SalesReturnController extends Controller
{
    public function index(Request $request)
    {
        $returns = SalesReturn::with(['customer', 'invoice'])->allowedFor($request->user())
            ->when($request->query('q'), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"))
            ->orderByDesc('return_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('sales.returns.index', compact('returns'));
    }

    /** مرتجع حر، أو من فاتورة (?invoice=رقم الفاتورة أو معرّفها) */
    public function create(Request $request, TreasuryService $treasury)
    {
        $user = $request->user();
        $preload = null;
        if ($ref = $request->query('invoice') ?: $request->old('sales_invoice_id')) {
            $inv = $this->findInvoice((string) $ref, $request, byId: true);
            abort_unless($inv, 404);
            $preload = $this->payload($inv);
        }

        return view('returns.form', [
            'side' => 'sale',
            'title' => 'مرتجع مبيعات',
            'action' => route('sales-returns.store'),
            'lookupUrl' => route('sales-returns.lookup'),
            'parties' => Customer::active()->orderBy('name')->get(['id', 'name', 'phone', 'currency_code']),
            'warehouses' => Warehouse::active()->allowedFor($user)->with('branch')->orderBy('branch_id')->get(),
            'moneyAccounts' => $accounts = $treasury->moneyAccounts($user, 'LYD'),
            // المحاسب يختار خزينة الرد؛ موظف المبيعات يرد من خزينته فقط
            'canPickAccount' => $user->can('shifts.manage'),
            'shiftLabels' => $user->can('shifts.manage') ? \App\Models\Shift::with('user')->whereIn('cash_account_id', $accounts->pluck('id'))
                ->whereIn('status', ['open', 'submitted'])->get()->groupBy('cash_account_id')
                ->map(fn ($g) => 'وردية '.$g->sortBy(fn ($s) => $s->status === 'open' ? 0 : 1)->first()->user->name.' لم تُقفل')->all() : [],
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'preload' => $preload,
            'shift' => $this->shiftFor($request),
        ]);
    }

    /** مرتجع على وردية (المحاسب أثناء المراجعة قبل الإقفال) */
    private function shiftFor(Request $request): ?\App\Models\Shift
    {
        $id = $request->query('shift_id') ?: $request->old('shift_id');
        if (! $id) {
            return null;
        }
        abort_unless($request->user()->can('shifts.manage'), 403);
        $shift = \App\Models\Shift::with('cashAccount', 'user')->findOrFail($id);
        abort_unless($shift->isPending(), 404);

        return $shift;
    }

    public function lookup(Request $request)
    {
        $inv = $this->findInvoice((string) $request->query('number'), $request);

        return $inv ? response()->json($this->payload($inv)) : response()->json(['message' => 'لا توجد فاتورة مبيعات بهذا الرقم ضمن صلاحياتك.'], 404);
    }

    public function store(Request $request, SalesReturnService $service)
    {
        $data = $request->validate([
            'return_date' => 'required|date',
            'sales_invoice_id' => 'nullable|integer',
            'customer_id' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:150',
            'warehouse_id' => 'required|integer',
            'refund_type' => 'required|in:cash,credit',
            'refund_account_id' => 'nullable|integer',
            'fx_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'nullable|integer',
            'lines.*.invoice_line_id' => 'nullable|integer',
            'lines.*.qty' => 'nullable',
            'lines.*.unit_price' => 'nullable|string|max:30',
            'lines.*.imei' => 'nullable|string|max:1000',
            'lines.*.defective' => 'nullable|boolean',
            'shift_id' => 'nullable|integer',
        ]);
        $ret = $service->post($data, $request->user());
        if ($ret->shift_id && ! empty($data['shift_id'])) {
            return redirect()->route('shifts.show', $ret->shift_id)->with('success', "تم ترحيل المرتجع {$ret->number} على الوردية.");
        }

        return redirect()->route('sales-returns.show', $ret)->with('success', "تم ترحيل مرتجع المبيعات {$ret->number}.");
    }

    public function show(SalesReturn $return)
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && ! in_array($return->branch_id, $ids, true), 403);

        return view('sales.returns.show', ['ret' => $return->load('lines.item', 'invoice', 'customer', 'warehouse', 'refundAccount', 'journalEntry', 'creator')]);
    }

    private function findInvoice(string $ref, Request $request, bool $byId = false): ?SalesInvoice
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }
        $q = SalesInvoice::with('lines.item', 'customer')->allowedFor($request->user());

        if ($byId) {
            return ctype_digit($ref) ? (clone $q)->whereKey((int) $ref)->first() : null;
        }

        return (clone $q)->where('number', $ref)->first()
            ?? (clone $q)->where('number', 'like', '%'.$ref)->latest('id')->first()
            ?? (clone $q)->whereHas('lines', fn ($l) => $l->where('imei', 'like', "%{$ref}%"))->latest('id')->first();
    }

    private function payload(SalesInvoice $inv): array
    {
        $returned = $inv->returnedQty();

        return [
            'id' => $inv->id, 'number' => $inv->number, 'date' => $inv->invoice_date->toDateString(), 'party_id' => $inv->customer_id,
            'party_name' => $inv->partyName(), 'currency' => $inv->currency_code, 'fx_rate' => $inv->fx_rate, 'warehouse_id' => $inv->warehouse_id,
            'cash' => (float) $inv->credit_amount == 0.0, 'pay_account_id' => $inv->payments->firstWhere('method', 'cash')?->account_id,
            'lines' => $inv->lines->map(fn ($l) => [
                'invoice_line_id' => $l->id, 'item_id' => $l->item_id, 'name' => $l->item->name, 'code' => $l->item->code, 'track_imei' => $l->item->track_imei,
                'sold' => $l->qty, 'available' => $l->qty - ($returned[$l->id] ?? 0), 'unit_price' => $l->netUnit(), 'imei' => $l->imei,
                'warranty_until' => $l->warranty_until?->toDateString(), 'warranty_valid' => $l->warranty_until ? $l->warranty_until->toDateString() >= now()->toDateString() : null,
            ])->values(),
        ];
    }
}
