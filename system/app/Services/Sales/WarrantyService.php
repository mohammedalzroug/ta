<?php

namespace App\Services\Sales;

use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesReturn;
use App\Models\Warranty;
use Illuminate\Support\Carbon;

/** تسجيل الضمان عند البيع، وإنهاؤه عند إرجاع الصنف */
class WarrantyService
{
    /** يُستدعى بعد إنشاء سطر الفاتورة: يحسب نهاية الضمان ويسجّل ضماناً لكل IMEI (أو سطراً واحداً بالكمية) */
    public function register(SalesInvoice $inv, SalesInvoiceLine $line, Item $item): void
    {
        if (! $item->hasWarranty()) {
            return;
        }
        $start = Carbon::parse($inv->invoice_date);
        $end = $item->warrantyEnd($start);
        $line->update(['warranty_until' => $end->toDateString()]);
        $base = [
            'item_id' => $item->id, 'sales_invoice_id' => $inv->id, 'sales_invoice_line_id' => $line->id, 'branch_id' => $inv->branch_id,
            'customer_id' => $inv->customer_id, 'customer_name' => $inv->customer_name, 'customer_phone' => $inv->customer_phone,
            'period_label' => $item->warrantyLabel(), 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'status' => 'active',
        ];
        $imeis = self::splitImei($line->imei);
        if ($imeis && count($imeis) <= $line->qty) {
            foreach ($imeis as $imei) {
                Warranty::create($base + ['imei' => $imei, 'qty' => 1]);
            }
            if ($line->qty > count($imeis)) {
                Warranty::create($base + ['imei' => null, 'qty' => $line->qty - count($imeis)]);
            }
        } else {
            Warranty::create($base + ['imei' => $line->imei ? mb_substr($line->imei, 0, 64) : null, 'qty' => $line->qty]);
        }
    }

    /** عند المرتجع: الضمان المطابق للـ IMEI أولاً، وإلا ضمانات السطر بالترتيب حتى تغطي الكمية المرتجعة */
    public function release(SalesInvoiceLine $line, int $qty, ?string $imei, SalesReturn $ret): void
    {
        $active = Warranty::where('sales_invoice_line_id', $line->id)->where('status', 'active')->orderByRaw('imei IS NULL')->orderBy('id')->get();
        if ($active->isEmpty()) {
            return;
        }
        $wanted = self::splitImei($imei);
        $ordered = $active->sortBy(fn ($w) => in_array($w->imei, $wanted, true) ? 0 : 1)->values();
        $left = $qty;
        foreach ($ordered as $w) {
            if ($left <= 0) {
                break;
            }
            if ($w->qty <= $left) {
                $left -= $w->qty;
                $w->update(['status' => 'returned', 'sales_return_id' => $ret->id, 'returned_at' => $ret->return_date]);
            } else {
                // جزء من الكمية: يبقى الباقي تحت الضمان ويُسجل المرتجع منفصلاً
                $w->update(['qty' => $w->qty - $left]);
                $w->replicate()->fill(['qty' => $left, 'status' => 'returned', 'sales_return_id' => $ret->id, 'returned_at' => $ret->return_date])->save();
                $left = 0;
            }
        }
    }

    /** @return list<string> */
    public static function splitImei(?string $imei): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,،;]+/u', (string) $imei)))));
    }
}
