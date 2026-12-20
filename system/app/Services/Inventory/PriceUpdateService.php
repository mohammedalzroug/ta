<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\PurchaseInvoiceLine;
use App\Models\Setting;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تحديث أسعار البيع عند تغير سعر الدولار. طريقتان: ثبات نسبة الربح (السعر × الدولار الجديد ÷ القديم)
 * أو ثبات مبلغ الربح (السعر + فرق تكلفة القطعة فقط).
 * اختيارياً: إعادة تقييم تكلفة الرصيد الموجود بنفس النسبة (تكلفة الاستبدال) حتى لا يتآكل رأس المال،
 * والفرق إلى «احتياطي المحافظة على رأس المال» ضمن حقوق الملكية (وما نزل تحت التكلفة الأصلية خسارة).
 * مخصص للهواتف الجديدة والمستوردة؛ الشواحن والكفرات والكماليات تُستبعد باختيار الأقسام.
 */
class PriceUpdateService
{
    /** @return Collection<int, array{item:Item, base_rate:float, sale:string, new_sale:string, wholesale:?string, new_wholesale:?string}> */
    public const MODES = ['percent' => 'ثبات نسبة الربح (السعر × نسبة تغير الدولار)', 'amount' => 'ثبات مبلغ الربح (السعر + زيادة التكلفة فقط)'];

    public function preview(array $categoryIds, bool $importedOnly, string $newRate, ?string $fallbackRate, ?float $step = null, string $mode = 'percent'): Collection
    {
        if ((float) $newRate <= 0) {
            throw new AccountingException('أدخل سعر الدولار الجديد.');
        }
        $step ??= (float) (Setting::get('price_round') ?: 0);
        $q = Item::with('category')->where('is_active', true)->where('sale_price', '>', 0);
        if ($categoryIds) {
            $q->whereIn('category_id', $categoryIds);
        }
        if ($importedOnly) {
            $q->whereIn('id', PurchaseInvoiceLine::query()->join('purchase_invoices as p', 'p.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
                ->where('p.kind', 'import')->select('purchase_invoice_lines.item_id'));
        }

        return $q->orderBy('category_id')->orderBy('name')->get()->map(function (Item $i) use ($newRate, $fallbackRate, $step, $mode) {
            $base = (float) ($i->price_rate ?: $fallbackRate);
            if ($base <= 0) {
                return null;
            }
            $factor = (float) $newRate / $base;

            $stock = StockBalance::where('item_id', $i->id)->where('qty', '>', 0)->selectRaw('COALESCE(SUM(qty),0) q, COALESCE(SUM(avg_value),0) v')->first();
            $value = Money::toMinor($stock->v ?? 0);
            // التكلفة تُعاد بسعر الدولار المرجّح الذي تمثله (يتحدث مع كل شراء)، وإلا بسعر البيع
            $costBase = (float) ($i->cost_rate ?: $base);
            $costFactor = (float) $newRate / $costBase;
            // تكلفة القطعة: متوسط الرصيد الحالي، وإلا آخر تكلفة شراء
            $unit = ($stock->q ?? 0) > 0 ? $value / 1000 / $stock->q : (float) $i->last_cost;
            $newUnit = $unit * $costFactor;
            // ثبات مبلغ الربح: يُضاف للسعر فرق تكلفة الاستبدال منذ سعر الدولار الذي بُني عليه السعر
            // (وليس منذ سعر التكلفة، حتى لا تتكرر الزيادة إن لم تُعَد قيمة التكلفة سابقاً). بدون تكلفة معروفة: ثبات النسبة.
            $byAmount = $mode === 'amount' && $unit > 0;
            $priceDelta = $unit * ((float) $newRate - $base) / $costBase;
            $calc = fn ($p) => $p === null || (float) $p <= 0 ? null : number_format($this->round(
                $byAmount ? (float) $p + $priceDelta : (float) $p * $factor, $step), 3, '.', '');

            return ['item' => $i, 'base_rate' => $base, 'cost_rate' => $costBase, 'factor' => $factor, 'cost_factor' => $costFactor, 'sale' => $i->sale_price, 'new_sale' => $calc($i->sale_price),
                'wholesale' => $i->wholesale_price, 'new_wholesale' => $calc($i->wholesale_price),
                'unit_cost' => round($unit, 3), 'new_unit_cost' => round($newUnit, 3), 'by_amount' => $byAmount,
                'stock_qty' => (int) ($stock->q ?? 0), 'stock_value' => Money::fromMinor($value), 'new_stock_value' => Money::fromMinor((int) round($value * $costFactor))];
        })->filter()->values();
    }

    /** يطبق التحديث على الأصناف المختارة فقط */
    /**
     * @return array{items:int, revaluation:int} عدد الأصناف وصافي فرق إعادة التقييم بالدرهم (موجب = زيادة الاحتياطي)
     */
    public function apply(array $itemIds, array $categoryIds, bool $importedOnly, string $newRate, ?string $fallbackRate, ?float $step = null,
        bool $revalueCost = false, ?User $user = null, string $mode = 'percent'): array
    {
        $rows = $this->preview($categoryIds, $importedOnly, $newRate, $fallbackRate, $step, $mode)->whereIn('item.id', array_map('intval', $itemIds));
        if ($revalueCost && ! ($user && ($user->isAdmin() || $user->can('journal.create')))) {
            throw new AccountingException('إعادة تقييم تكلفة المخزون تحتاج صلاحية القيود (المدير أو المحاسب).');
        }
        $date = now()->toDateString();
        $net = DB::transaction(function () use ($rows, $newRate, $revalueCost, $date) {
            $byBranch = [];
            foreach ($rows as $r) {
                $r['item']->update(['sale_price' => $r['new_sale'], 'wholesale_price' => $r['new_wholesale'] ?? $r['item']->wholesale_price, 'price_rate' => $newRate]
                    + ($revalueCost ? ['cost_rate' => $newRate] : []));
                if (! $revalueCost || abs($r['cost_factor'] - 1) < 1e-9) {
                    continue;
                }
                foreach (StockBalance::where('item_id', $r['item']->id)->where('qty', '>', 0)->pluck('warehouse_id') as $whId) {
                    $wh = Warehouse::find($whId);
                    $d = app(InventoryService::class)->revalue($r['item'], $wh, $r['cost_factor'], $date, 'price_update', 0,
                        ['document_number' => 'دولار '.rtrim(rtrim(number_format((float) $newRate, 4, '.', ''), '0'), '.')]);
                    $byBranch[$wh->branch_id] = ($byBranch[$wh->branch_id] ?? 0) + InventoryService::official($d, $date);
                }
            }
            // المحافظة على رأس المال: فرق ارتفاع الدولار ليس ربحاً، يُحفظ في احتياطي ضمن حقوق الملكية.
            // النزول يُخصم من الاحتياطي، وما زاد عن رصيده (التكلفة تحت الأصلية) خسارة في المصروفات.
            $reserve = Account::bySystemKey('capital_reserve');
            $available = max(0, Money::toMinor(app(LedgerService::class)->balance($reserve)));
            // خسارة نزول سابقة هذه السنة تُستردّ أولاً (IAS 2: عكس التخفيض حتى التكلفة الأصلية)
            $recoverable = max(0, Money::toMinor(app(LedgerService::class)->balance(Account::bySystemKey('exp_inventory_fx_loss'))));
            $lines = [];
            foreach (array_filter($byBranch) as $branchId => $diff) {
                $amt = abs($diff);
                $lines[] = ['account' => "inventory.branch.{$branchId}", $diff > 0 ? 'debit' : 'credit' => Money::fromMinor($amt), 'branch_id' => $branchId,
                    'memo' => 'إعادة تقييم المخزون بسعر الدولار '.$newRate];
                if ($diff > 0) {
                    $recover = min($amt, $recoverable);
                    $recoverable -= $recover;
                    if ($recover > 0) {
                        $lines[] = ['account' => 'exp_inventory_fx_loss', 'credit' => Money::fromMinor($recover), 'branch_id' => $branchId,
                            'memo' => 'ارتفاع الدولار: عكس خسارة انخفاض سابقة'];
                    }
                    if ($amt > $recover) {
                        $lines[] = ['account' => 'capital_reserve', 'credit' => Money::fromMinor($amt - $recover), 'branch_id' => $branchId,
                            'memo' => 'ارتفاع الدولار: زيادة احتياطي المحافظة على رأس المال'];
                        $available += $amt - $recover;
                    }

                    continue;
                }
                $fromReserve = min($amt, $available);
                $available -= $fromReserve;
                if ($fromReserve > 0) {
                    $lines[] = ['account' => 'capital_reserve', 'debit' => Money::fromMinor($fromReserve), 'branch_id' => $branchId,
                        'memo' => 'نزول الدولار: تخفيض احتياطي المحافظة على رأس المال'];
                }
                if ($amt > $fromReserve) {
                    $recoverable += $amt - $fromReserve;
                    $lines[] = ['account' => 'exp_inventory_fx_loss', 'debit' => Money::fromMinor($amt - $fromReserve), 'branch_id' => $branchId,
                        'memo' => 'نزول الدولار بأكثر من رصيد الاحتياطي'];
                }
            }
            if ($lines) {
                $entry = app(JournalService::class)->post(['entry_date' => $date, 'description' => 'إعادة تقييم تكلفة المخزون بسعر الدولار '.$newRate,
                    'source_type' => 'price_update', 'lines' => $lines]);
                StockMovement::where('source_type', 'price_update')->where('source_id', 0)->update(['source_id' => $entry->id]);
            }

            return array_sum($byBranch);
        });
        AuditLog::record('prices.update', 'تحديث أسعار '.$rows->count().' صنف بسعر الدولار '.$newRate.($revalueCost ? ' مع إعادة تقييم التكلفة '.Money::fromMinor($net) : ''), null,
            ['rate' => $newRate, 'revaluation' => Money::fromMinor($net), 'items' => $rows->map(fn ($r) => [$r['item']->code, $r['sale'], $r['new_sale']])->values()->all()]);

        return ['items' => $rows->count(), 'revaluation' => $net];
    }

    /**
     * سعر الدولار المرجّح لتكلفة الصنف بعد إضافة شراء جديد (قبل إدخاله للمخزون):
     * القيمة الكلية ÷ ما تعادله بالدولار. الرصيد الحالي بسعره السابق والوارد بسعر يوم شرائه.
     */
    public static function blendCostRate(Item $item, int $newValue, float $newRate): ?string
    {
        if ($newRate <= 0) {
            return null;
        }
        $oldValue = Money::toMinor(StockBalance::where('item_id', $item->id)->where('qty', '>', 0)->sum('avg_value'));
        $oldRate = (float) ($item->cost_rate ?: $item->price_rate);
        if ($oldValue <= 0 || $oldRate <= 0) {
            return number_format($newRate, 4, '.', '');
        }
        $usd = $oldValue / $oldRate + $newValue / $newRate;

        return $usd > 0 ? number_format(($oldValue + $newValue) / $usd, 4, '.', '') : null;
    }

    private function round(float $v, float $step): float
    {
        return $step > 0 ? round($v / $step) * $step : round($v, 3);
    }
}
