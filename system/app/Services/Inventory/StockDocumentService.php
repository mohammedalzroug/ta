<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockDocument;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** مستندات المخزون: الأرصدة الافتتاحية، تسوية الجرد، النقل بين المستودعات */
class StockDocumentService
{
    public function __construct(private InventoryService $inventory, private JournalService $journal) {}

    /**
     * @param array{doc_date:string, warehouse_id:int, notes?:string|null,
     *   lines: array<int, array{item_id:int, qty:int|string, unit_cost?:string|null, imei?:string|null}>} $data
     */
    public function postOpening(array $data): StockDocument
    {
        return $this->run('opening', $data, function (StockDocument $doc, Warehouse $wh, array $lines) {
            $total = 0;
            foreach ($lines as $l) {
                $qty = $this->positiveQty($l);
                $unit = Money::toMinor($l['unit_cost'] ?? 0);
                if ($unit < 0) {
                    throw new AccountingException("تكلفة الصنف {$l['item']->name} لا يمكن أن تكون سالبة.");
                }
                // إجمالي دقيق اختياري (الاستيراد يدمج الأسطر المكررة بمجموع قيمتها دون فروق تقريب)
                $value = isset($l['total_cost']) ? Money::toMinor($l['total_cost']) : Money::toMinor(Money::multiply(Money::fromMinor($unit), $qty));
                $this->inventory->receive($l['item'], $wh, $qty, $doc->doc_date->toDateString(), 'opening', 'stock_document', $doc->id, $value, null, $this->meta($doc));
                $l['item']->update(['last_cost' => Money::fromMinor($unit)]);
                $doc->lines()->create(['item_id' => $l['item']->id, 'qty' => $qty, 'unit_cost' => Money::fromMinor($unit), 'total_cost' => Money::fromMinor($value), 'imei' => $l['imei'] ?? null]);
                $total += $value;
            }
            $doc->update(['total_cost' => Money::fromMinor($total)]);

            return $total > 0 ? [
                ['account' => "inventory.branch.{$wh->branch_id}", 'debit' => Money::fromMinor($total)],
                ['account' => \App\Support\OpeningCounter::key(), 'credit' => Money::fromMinor($total)],
            ] : [];
        });
    }

    /** lines: item_id, counted_qty, unit_cost (اختياري — لتكلفة الفائض) */
    public function postAdjustment(array $data): StockDocument
    {
        return $this->run('adjustment', $data, function (StockDocument $doc, Warehouse $wh, array $lines) {
            $date = $doc->doc_date->toDateString();
            $surplus = 0;
            $shortage = 0;
            foreach ($lines as $l) {
                $item = $l['item'];
                $counted = $l['counted_qty'] ?? null;
                if ($counted === null || $counted === '' || ! is_numeric($counted) || (int) $counted < 0 || (int) $counted != $counted) {
                    throw new AccountingException("أدخل الكمية الفعلية للصنف {$item->name} (عدد صحيح موجب أو صفر).");
                }
                $counted = (int) $counted;
                $system = $this->inventory->qtyOf($item, $wh);
                $diff = $counted - $system;
                $unit = 0;
                $value = 0;
                if ($diff > 0) {
                    $unit = ($l['unit_cost'] ?? '') !== '' && $l['unit_cost'] !== null
                        ? Money::toMinor($l['unit_cost'])
                        : Money::toMinor($this->inventory->currentUnitCost($item, $wh));
                    $value = Money::toMinor(Money::multiply(Money::fromMinor($unit), $diff));
                    $this->inventory->receive($item, $wh, $diff, $date, 'adjustment_in', 'stock_document', $doc->id, $value, null, $this->meta($doc));
                    $surplus += $value;
                } elseif ($diff < 0) {
                    $costs = $this->inventory->issue($item, $wh, -$diff, $date, 'adjustment_out', 'stock_document', $doc->id, $this->meta($doc));
                    $value = InventoryService::official($costs, $date);
                    $unit = (int) round($value / -$diff);
                    $shortage += $value;
                }
                $doc->lines()->create([
                    'item_id' => $item->id, 'qty' => $diff, 'system_qty' => $system, 'counted_qty' => $counted,
                    'unit_cost' => Money::fromMinor($unit), 'total_cost' => Money::fromMinor($value), 'notes' => $l['notes'] ?? null,
                ]);
            }
            $doc->update([
                'surplus_cost' => Money::fromMinor($surplus),
                'shortage_cost' => Money::fromMinor($shortage),
                'total_cost' => Money::fromMinor($surplus - $shortage),
            ]);

            $inv = "inventory.branch.{$wh->branch_id}";
            $journal = [];
            if ($surplus > 0) {
                $journal[] = ['account' => $inv, 'debit' => Money::fromMinor($surplus), 'memo' => 'فائض جرد'];
                $journal[] = ['account' => 'rev_inventory_surplus', 'credit' => Money::fromMinor($surplus)];
            }
            if ($shortage > 0) {
                $journal[] = ['account' => 'exp_inventory_shortage', 'debit' => Money::fromMinor($shortage)];
                $journal[] = ['account' => $inv, 'credit' => Money::fromMinor($shortage), 'memo' => 'عجز جرد'];
            }

            return $journal;
        });
    }

    /** إتلاف: بضاعة تالفة/مكسورة تُخرج من المخزون بتكلفتها — مدين مصروف التالف / دائن المخزون */
    public function postDamage(array $data): StockDocument
    {
        return $this->run('damage', $data, function (StockDocument $doc, Warehouse $wh, array $lines) {
            $date = $doc->doc_date->toDateString();
            $total = 0;
            foreach ($lines as $l) {
                $qty = $this->positiveQty($l);
                $costs = $this->inventory->issue($l['item'], $wh, $qty, $date, 'damage', 'stock_document', $doc->id, $this->meta($doc));
                $value = InventoryService::official($costs, $date);
                $doc->lines()->create([
                    'item_id' => $l['item']->id, 'qty' => -$qty, 'unit_cost' => Money::fromMinor((int) round($value / $qty)),
                    'total_cost' => Money::fromMinor($value), 'imei' => $l['imei'] ?? null, 'notes' => $l['notes'] ?? null,
                ]);
                $total += $value;
            }
            $doc->update(['total_cost' => Money::fromMinor($total), 'shortage_cost' => Money::fromMinor($total)]);

            return $total > 0 ? [
                ['account' => 'exp_inventory_damage', 'debit' => Money::fromMinor($total), 'memo' => 'بضاعة تالفة'],
                ['account' => "inventory.branch.{$wh->branch_id}", 'credit' => Money::fromMinor($total)],
            ] : [];
        });
    }

    /** lines: item_id, qty — تُنقل بتكلفتها من المستودع المرسل */
    public function postTransfer(array $data): StockDocument
    {
        $to = Warehouse::findOrFail($data['to_warehouse_id'] ?? 0);

        return $this->run('transfer', $data, function (StockDocument $doc, Warehouse $from, array $lines) use ($to) {
            if ($from->id === $to->id) {
                throw new AccountingException('المستودع المرسل والمستلم يجب أن يكونا مختلفين.');
            }
            if (! $to->is_active) {
                throw new AccountingException("المستودع {$to->name} موقوف.");
            }
            $date = $doc->doc_date->toDateString();
            $total = 0;
            foreach ($lines as $l) {
                $qty = $this->positiveQty($l);
                $costs = $this->inventory->issue($l['item'], $from, $qty, $date, 'transfer_out', 'stock_document', $doc->id, $this->meta($doc, $to, 'إلى'));
                $this->inventory->receive($l['item'], $to, $qty, $date, 'transfer_in', 'stock_document', $doc->id, $costs['avg'], $costs['chunks'], $this->meta($doc, $from, 'من'));
                $value = InventoryService::official($costs, $date);
                $doc->lines()->create(['item_id' => $l['item']->id, 'qty' => $qty, 'unit_cost' => Money::fromMinor((int) round($value / $qty)), 'total_cost' => Money::fromMinor($value), 'imei' => $l['imei'] ?? null]);
                $total += $value;
            }
            $doc->update(['total_cost' => Money::fromMinor($total), 'to_warehouse_id' => $to->id]);

            // بين فرعين مختلفين: ينتقل المبلغ من حساب مخزون فرع إلى آخر. داخل نفس الفرع: لا قيد.
            if ($from->branch_id === $to->branch_id || $total === 0) {
                return [];
            }

            return [
                ['account' => "inventory.branch.{$to->branch_id}", 'debit' => Money::fromMinor($total), 'branch_id' => $to->branch_id],
                ['account' => "inventory.branch.{$from->branch_id}", 'credit' => Money::fromMinor($total), 'branch_id' => $from->branch_id],
            ];
        });
    }

    /** الهيكل المشترك: التحقق، الترقيم، تنفيذ الحركات، ثم القيد المحاسبي — كله في معاملة واحدة */
    private function run(string $type, array $data, callable $handler): StockDocument
    {
        $date = Carbon::parse($data['doc_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $wh = Warehouse::findOrFail($data['warehouse_id'] ?? 0);
        if (! $wh->is_active) {
            throw new AccountingException("المستودع {$wh->name} موقوف.");
        }
        $lines = $this->resolveLines($data['lines'] ?? []);

        return DB::transaction(function () use ($type, $data, $date, $year, $wh, $lines, $handler) {
            [$label, $prefix] = StockDocument::TYPES[$type];
            $seq = NumberSequence::next("stock.{$type}.{$year->id}");
            $doc = StockDocument::create([
                'number' => sprintf('%s-%s-%05d', $prefix, $year->start_date->format('Y'), $seq),
                'type' => $type,
                'doc_date' => $date,
                'warehouse_id' => $wh->id,
                'branch_id' => $wh->branch_id,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $journalLines = $handler($doc, $wh, $lines);
            if ($journalLines) {
                $entry = $this->journal->post([
                    'entry_date' => $date,
                    'description' => "{$label} رقم {$doc->number}".($doc->notes ? " — {$doc->notes}" : ''),
                    'reference' => $doc->number,
                    'branch_id' => $wh->branch_id,
                    'source_type' => 'stock_'.$type,
                    'source_id' => $doc->id,
                    'lines' => $journalLines,
                ]);
                $doc->update(['journal_entry_id' => $entry->id]);
            }
            AuditLog::record('stock.'.$type, "{$label} {$doc->number}", $doc, ['total' => $doc->total_cost]);

            return $doc->load('lines.item');
        });
    }

    /** بيانات الطرف والمستند لدفتر أستاذ الأصناف */
    private function meta(StockDocument $doc, ?Warehouse $other = null, string $direction = ''): array
    {
        return ['document_number' => $doc->number] + ($other ? [
            'party_type' => 'warehouse', 'party_id' => $other->id, 'party_name' => "{$direction} {$other->name}",
        ] : ['party_name' => $doc->notes]);
    }

    private function resolveLines(array $raw): array
    {
        $lines = [];
        $seen = [];
        foreach ($raw as $l) {
            if (empty($l['item_id'])) {
                continue;
            }
            $item = Item::find($l['item_id']) ?? throw new AccountingException('صنف غير موجود.');
            if (isset($seen[$item->id])) {
                throw new AccountingException("الصنف «{$item->name}» مكرر في المستند، اجمعه في سطر واحد.");
            }
            $seen[$item->id] = true;
            $lines[] = ['item' => $item] + $l;
        }
        if (! $lines) {
            throw new AccountingException('أضف صنفاً واحداً على الأقل.');
        }

        return $lines;
    }

    private function positiveQty(array $l): int
    {
        $q = $l['qty'] ?? null;
        if (! is_numeric($q) || (int) $q != $q || (int) $q <= 0) {
            throw new AccountingException("الكمية للصنف «{$l['item']->name}» يجب أن تكون عدداً صحيحاً أكبر من صفر.");
        }

        return (int) $q;
    }
}
