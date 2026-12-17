{{-- أشرطة أفقية بسلسلة واحدة: التسمية، الشريط (≤ 14px بنهاية مستديرة)، والقيمة والنسبة بلون النص --}}
@props(['rows', 'unit' => 'د.ل'])
@php $max = max(1, ...array_values($rows) ?: [1]); $total = array_sum($rows) ?: 1; @endphp
<div class="viz-bars">
    @forelse ($rows as $label => $v)
        <div class="viz-bar-row" title="{{ $label }}: {{ number_format($v / 1000, 3) }} {{ $unit }} ({{ round($v / $total * 100, 1) }}%)">
            <div class="viz-bar-label">{{ $label }}</div>
            <div class="viz-bar-track"><div class="viz-bar-fill" style="width:{{ max(0.5, $v / $max * 100) }}%"></div></div>
            <div class="viz-bar-val num">{{ amount(\App\Support\Money::fromMinor($v)) }} <span class="text-muted">{{ round($v / $total * 100) }}%</span></div>
        </div>
    @empty
        <div class="text-muted small">لا توجد بيانات</div>
    @endforelse
</div>
