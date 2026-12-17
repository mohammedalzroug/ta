{{--
    مخطط أعمدة بسلسلة واحدة (SVG من الخادم، بلا مكتبات).
    $rows: [التسمية => القيمة بالوحدات الصغرى]. القيم السالبة تنزل تحت خط الصفر.
    الأعمدة ≤ 24px بنهاية مستديرة 4px وقاعدة مستقيمة، شبكة باهتة، تلميح عند المرور، وجدول للقراءة.
--}}
@props(['rows', 'labels' => null, 'height' => 220, 'unit' => 'د.ل', 'name' => 'القيمة'])
@php
    $vals = array_values($rows); $keys = array_keys($rows); $n = max(count($vals), 1);
    $labels = $labels ?? $keys;
    $max = max(0, ...$vals ?: [0]); $min = min(0, ...$vals ?: [0]);
    $span = ($max - $min) ?: 1;
    // تدريج أنيق: 1 أو 2 أو 5 × قوة العشرة
    $raw = $span / 1000 / 4; $pow = $raw > 0 ? 10 ** floor(log10($raw)) : 1;
    $step = collect([1, 2, 5, 10])->map(fn ($f) => $f * $pow)->first(fn ($s) => $s >= $raw) ?: 1;
    $top = ceil($max / 1000 / $step) * $step; $bottom = floor($min / 1000 / $step) * $step;
    if ($top == $bottom) { $top = $bottom + $step; }
    $W = 640; $H = $height; $padL = 52; $padR = 8; $padT = 10; $padB = 26;
    $plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
    $y = fn ($v) => $padT + ($top - $v) / ($top - $bottom) * $plotH;
    $slot = $plotW / $n; $bw = min(24, max(3, $slot - 2));
    $every = max(1, (int) ceil($n / 8));
    $fmt = fn ($v) => number_format($v, abs($v) < 10 && $v != (int) $v ? 1 : 0);
    $uid = 'cc'.substr(md5(json_encode($rows)), 0, 6);
@endphp
<div class="viz" id="{{ $uid }}">
<svg viewBox="0 0 {{ $W }} {{ $H }}" class="w-100" style="direction:ltr; max-height:{{ $H }}px" role="img" aria-label="{{ $name }}">
    @for ($g = $bottom; $g <= $top + 1e-9; $g += $step)
        <line x1="{{ $padL }}" x2="{{ $W - $padR }}" y1="{{ $y($g) }}" y2="{{ $y($g) }}" class="{{ abs($g) < 1e-9 ? 'viz-base' : 'viz-grid' }}"/>
        <text x="{{ $padL - 6 }}" y="{{ $y($g) + 4 }}" text-anchor="end" class="viz-tick">{{ $fmt($g) }}</text>
    @endfor
    @foreach ($vals as $i => $v)
        @php
            $cx = $padL + $slot * $i + $slot / 2; $x0 = $cx - $bw / 2; $y0 = $y(0); $y1 = $y($v / 1000);
            $h = abs($y0 - $y1); $r = min(4, $h, $bw / 2); $neg = $v < 0;
            // نهاية البيانات مستديرة، القاعدة على خط الصفر مستقيمة
            $d = $h < 0.5 ? '' : ($neg
                ? "M{$x0},{$y0} H".($x0 + $bw)." V".($y1 - $r)." Q".($x0 + $bw).",{$y1} ".($x0 + $bw - $r).",{$y1} H".($x0 + $r)." Q{$x0},{$y1} {$x0},".($y1 - $r)." Z"
                : "M{$x0},{$y0} V".($y1 + $r)." Q{$x0},{$y1} ".($x0 + $r).",{$y1} H".($x0 + $bw - $r)." Q".($x0 + $bw).",{$y1} ".($x0 + $bw).",".($y1 + $r)." V{$y0} Z");
        @endphp
        <g class="viz-hit" tabindex="0">
            <title>{{ $labels[$i] }}: {{ number_format($v / 1000, 3) }} {{ $unit }}</title>
            <rect x="{{ $padL + $slot * $i }}" y="{{ $padT }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"/>
            @if ($d)<path d="{{ $d }}" class="{{ $neg ? 'viz-neg' : 'viz-s1' }}"/>@endif
        </g>
        @if ($i % $every === 0 || ($i === $n - 1 && $i % $every >= $every / 2))
            <text x="{{ $cx }}" y="{{ $H - 8 }}" text-anchor="middle" class="viz-tick">{{ $labels[$i] }}</text>
        @endif
    @endforeach
</svg>
<details class="small mt-1"><summary class="text-muted">عرض كجدول</summary>
    <table class="table table-sm mb-0"><thead><tr><th></th><th class="num">{{ $name }} ({{ $unit }})</th></tr></thead>
        @foreach ($vals as $i => $v)<tr><td>{{ $keys[$i] }}</td><td class="num">{{ amount(\App\Support\Money::fromMinor($v)) }}</td></tr>@endforeach</table>
</details>
</div>
