<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Printer;
use App\Models\PurchaseInvoice;
use Illuminate\Http\Request;

/** طباعة ملصقات الباركود للأصناف (يدوياً أو بكميات فاتورة شراء) */
class LabelController extends Controller
{
    public function create(Request $request)
    {
        $rows = collect();
        if ($pid = $request->query('purchase')) {
            $inv = PurchaseInvoice::with('lines.item')->findOrFail($pid);
            $rows = $inv->lines->groupBy('item_id')->map(fn ($ls) => ['item' => $ls->first()->item, 'qty' => (int) $ls->sum('qty')])->values();
        } elseif ($iid = $request->query('item')) {
            $rows = collect([['item' => Item::findOrFail($iid), 'qty' => max(1, min(500, (int) $request->query('qty', 1)))]]);
        }

        return view('inventory.labels.create', [
            'rows' => $rows->map(fn ($r) => ['id' => $r['item']->id, 'code' => $r['item']->code, 'name' => $r['item']->name, 'barcode' => $r['item']->barcode, 'qty' => $r['qty']])->values(),
            'printers' => Printer::where('is_active', true)->whereIn('type', ['label', 'a4'])->orderBy('name')->get(),
            'default' => Printer::for('labels', $request->user()->branch_id),
        ]);
    }

    public function print(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:items,id',
            'items.*.qty' => 'required|integer|min:0|max:500',
            'printer_id' => 'nullable|integer|exists:printers,id',
            'width' => 'nullable|integer|min:20|max:120',
            'height' => 'nullable|integer|min:10|max:120',
            'show_price' => 'nullable|boolean',
            'show_name' => 'nullable|boolean',
        ]);
        $printer = ! empty($data['printer_id']) ? Printer::find($data['printer_id']) : null;
        $items = Item::whereIn('id', collect($data['items'])->pluck('id'))->get()->keyBy('id');
        $labels = [];
        foreach ($data['items'] as $row) {
            $item = $items[$row['id']];
            for ($i = 0; $i < min((int) $row['qty'], 500); $i++) {
                $labels[] = $item;
            }
        }
        abort_if(count($labels) > 2000, 422, 'عدد الملصقات كبير جداً.');

        return view('inventory.labels.print', [
            'labels' => $labels,
            'sheet' => $printer?->type === 'a4',
            'w' => (int) ($printer?->label_width ?? $data['width'] ?? 40),
            'h' => (int) ($printer?->label_height ?? $data['height'] ?? 25),
            'showPrice' => $request->boolean('show_price'),
            'showName' => $request->boolean('show_name'),
            'company' => setting('company_name'),
        ]);
    }
}
