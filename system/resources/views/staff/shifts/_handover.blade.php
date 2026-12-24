{{-- ملخص الوردية عند التسليم للموظف — ما يظهر منه يُتحكم فيه من الإعدادات --}}
@php
    $hs = fn ($k) => setting("handover_show_{$k}", '1') === '1';
    $s = $s ?? [];
@endphp
<div class="border rounded p-2 mb-2 small bg-light">
    <div class="fw-semibold mb-1"><i class="bi bi-clipboard-data"></i> ملخص ورديتك</div>
    <div class="d-flex justify-content-between"><span>عدد الفواتير</span><b class="num">{{ $s['invoices'] ?? 0 }}</b></div>
    <div class="d-flex justify-content-between"><span>صافي المبيعات</span><b class="num">{{ amount($s['sales_total'] ?? 0) }}</b></div>
    @foreach ($s['methods'] ?? [] as $mk => $m)@if ($m['n'])<div class="d-flex justify-content-between text-muted"><span>— {{ $m['label'] }} ({{ $m['n'] }})</span><span class="num">{{ ! $hs('cash') && in_array($mk, ['cash', 'usd', 'change'], true) ? '—' : amount($m['total']) }}</span></div>@endif @endforeach
    @if (($s['returns_n'] ?? 0) > 0)<div class="d-flex justify-content-between text-danger"><span>مرتجعات ({{ $s['returns_n'] }})</span><span class="num">{{ amount($s['returns_total']) }}</span></div>@endif
    @if ($hs('cash'))
        <div class="d-flex justify-content-between fs-6 fw-bold border-top mt-1 pt-1"><span>رصيد الكاش المفروض تسليمه</span><span class="num">{{ money($s['expected_cash'] ?? 0) }}</span></div>
        @if (($s['expected_usd'] ?? null) !== null)<div class="d-flex justify-content-between fw-bold"><span>الدولار المفروض تسليمه</span><span class="num">{{ number_format((float) $s['expected_usd'], 2) }} $</span></div>@endif
    @endif
    @if ($hs('services') && ! empty($s['services']))
        <div class="fw-semibold border-top mt-1 pt-1">الخدمات (صيانة / سوفت وير)</div>
        @foreach ($s['services'] as $sv)<div class="d-flex justify-content-between"><span>{{ $sv['label'] }} ({{ $sv['n'] }})</span><span class="num">{{ amount($sv['total']) }}</span></div>@endforeach
    @endif
    @if ($hs('tech') && ! empty($s['tech_shares']))
        <div class="fw-semibold border-top mt-1 pt-1">ما استلمه الفنيون</div>
        @foreach ($s['tech_shares'] as $t)<div class="d-flex justify-content-between"><span>{{ $t['name'] }} ({{ $t['n'] }})@if ((float) $t['paid'] > 0) — نقداً من الخزينة <span class="num">{{ amount($t['paid']) }}</span>@endif</span><span class="num">{{ amount($t['total']) }}</span></div>@endforeach
    @endif
    @if ($hs('items') && ! empty($s['items']))
        <details class="border-top mt-1 pt-1"><summary class="fw-semibold">الأصناف المباعة ({{ count($s['items']) }})</summary>
            <table class="table table-sm mb-0 mt-1">@foreach ($s['items'] as $it)<tr><td>{{ $it['name'] }}</td><td class="num">{{ $it['qty'] }}</td><td class="num text-end">{{ amount($it['total']) }}</td></tr>@endforeach</table>
        </details>
    @endif
</div>
