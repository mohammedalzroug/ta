<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\ItemCategory;
use App\Services\Inventory\PriceUpdateService;
use Illuminate\Http\Request;

class PriceUpdateController extends Controller
{
    public function index(Request $request, PriceUpdateService $service)
    {
        $categories = ItemCategory::orderBy('sort')->orderBy('name')->get();
        // افتراضياً: أقسام الهواتف فقط
        $selected = $request->has('rate') ? array_map('intval', (array) $request->query('categories', []))
            : $categories->filter(fn ($c) => str_contains($c->name, 'هواتف') || str_contains($c->name, 'جوال'))->pluck('id')->all();
        $imported = $request->has('rate') ? $request->boolean('imported') : false;
        $rate = $request->query('rate', ExchangeRate::rateFor('USD', now()->toDateString()));
        $fallback = $request->query('fallback');
        $step = $request->query('step') !== null && $request->query('step') !== '' ? (float) $request->query('step') : null;

        return view('inventory.prices', [
            'categories' => $categories, 'selected' => $selected, 'imported' => $imported, 'rate' => $rate, 'fallback' => $fallback, 'step' => $step ?? (float) setting('price_round', 0),
            'rows' => $request->has('rate') ? $service->preview($selected, $imported, (string) $rate, $fallback, $step) : collect(),
        ]);
    }

    public function apply(Request $request, PriceUpdateService $service)
    {
        $data = $request->validate([
            'rate' => 'required|numeric|gt:0', 'fallback' => 'nullable|numeric|gt:0', 'step' => 'nullable|numeric|min:0',
            'categories' => 'nullable|array', 'imported' => 'nullable|boolean', 'items' => 'required|array|min:1', 'revalue' => 'nullable|boolean',
        ]);
        $r = $service->apply($data['items'], array_map('intval', $data['categories'] ?? []), $request->boolean('imported'), (string) $data['rate'], $data['fallback'] ?? null,
            isset($data['step']) ? (float) $data['step'] : null, $request->boolean('revalue'), $request->user());
        $msg = "تم تحديث أسعار {$r['items']} صنف بسعر الدولار {$data['rate']}.";
        if ($request->boolean('revalue')) {
            $msg .= $r['revaluation'] === 0 ? ' لا يوجد رصيد لإعادة تقييمه.'
                : ' أُعيد تقييم تكلفة المخزون: '.($r['revaluation'] > 0 ? 'ربح ' : 'خسارة ').\App\Support\Money::fromMinor(abs($r['revaluation'])).' د.ل.';
        }

        return redirect()->route('prices.index')->with('success', $msg);
    }
}
