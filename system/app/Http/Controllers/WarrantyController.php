<?php

namespace App\Http\Controllers;

use App\Models\Warranty;
use Illuminate\Http\Request;

/** قائمة الضمانات: للتحقق من ضمان صنف عند رجوع الزبون (بالـ IMEI أو رقم الفاتورة أو الهاتف) */
class WarrantyController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();
        $q = trim((string) $request->query('q'));
        $status = $request->query('status', 'valid');
        $rows = Warranty::allowedFor($request->user())->with(['item', 'invoice', 'customer', 'branch', 'salesReturn'])
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('imei', 'like', "%{$q}%")
                ->orWhere('customer_name', 'like', "%{$q}%")->orWhere('customer_phone', 'like', "%{$q}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('number', 'like', "%{$q}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$q}%")->orWhere('code', $q)->orWhere('barcode', $q))))
            ->when($status === 'valid', fn ($w) => $w->where('status', 'active')->where('end_date', '>=', $today))
            ->when($status === 'expired', fn ($w) => $w->where('status', 'active')->where('end_date', '<', $today))
            ->when($status === 'soon', fn ($w) => $w->where('status', 'active')->whereDateBetween('end_date', $today, now()->addDays(30)->toDateString()))
            ->when($status === 'returned', fn ($w) => $w->where('status', 'returned'))
            ->orderByDesc('start_date')->orderByDesc('id')->paginate(per_page(50))->withQueryString();
        $base = Warranty::allowedFor($request->user());
        $counts = [
            'valid' => (clone $base)->where('status', 'active')->where('end_date', '>=', $today)->count(),
            'soon' => (clone $base)->where('status', 'active')->whereDateBetween('end_date', $today, now()->addDays(30)->toDateString())->count(),
            'expired' => (clone $base)->where('status', 'active')->where('end_date', '<', $today)->count(),
            'returned' => (clone $base)->where('status', 'returned')->count(),
        ];

        return view('sales.warranties.index', compact('rows', 'counts', 'status', 'q'));
    }
}
