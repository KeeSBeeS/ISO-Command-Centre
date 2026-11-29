{{--
    A small trend chart for one parameter: the values over time, with the
    caution and critical lines (or bands around the new-oil value). Plain SVG;
    the table under it has the numbers. Needs $s (one entry of TrendService::series()).
--}}
@php
    $w = 480; $h = 220; $padL = 52; $padR = 10; $padT = 14; $padB = 30;
    $pts = $s['points'];
    $vals = array_column($pts, 'value');
    $lines = array_merge(
        $s['caution'] !== null ? [[$s['caution'], 'caution']] : [],
        $s['critical'] !== null ? [[$s['critical'], 'critical']] : [],
        $s['bands'] ?? []
    );
    $levels = array_column($lines, 0);
    $min = min(array_merge($vals, $levels));
    $min = ($s['bands'] ?? []) ? $min - abs($min) * 0.03 : min($min, 0);
    $max = max(array_merge($vals, $levels));
    $max = $max == $min ? $min + 1 : $max + ($max - $min) * 0.12;
    $times = array_map(fn ($p) => strtotime($p['date']), $pts);
    $t0 = min($times); $t1 = max($times); $span = max(1, $t1 - $t0);
    $x = fn ($t) => $padL + ($t - $t0) / $span * ($w - $padL - $padR);
    $y = fn ($v) => $padT + (1 - ($v - $min) / ($max - $min)) * ($h - $padT - $padB);
    $line = implode(' ', array_map(fn ($p, $t) => round($x($t), 1).','.round($y($p['value']), 1), $pts, $times));
    $colour = fn ($status) => ['critical' => 'var(--danger)', 'caution' => 'var(--warn)'][$status] ?? 'var(--brand)';
    $fmt = fn ($v) => \App\Oil\OilEvaluator::number(round((float) $v, 2));
@endphp
<svg viewBox="0 0 {{ $w }} {{ $h }}" width="100%" role="img" aria-label="{{ $s['label'] }} over time: {{ implode(', ', array_map(fn ($p) => date('d M Y', strtotime($p['date'])).' '.$fmt($p['value']), $pts)) }}" style="display:block;max-width:100%;height:auto;font-family:inherit">
    <line x1="{{ $padL }}" y1="{{ $h - $padB }}" x2="{{ $w - $padR }}" y2="{{ $h - $padB }}" stroke="var(--line)"/>
    <text x="{{ $padL - 6 }}" y="{{ $y($max) + 5 }}" text-anchor="end" font-size="13" fill="var(--muted)">{{ $fmt($max) }}</text>
    <text x="{{ $padL - 6 }}" y="{{ $y($min) + 5 }}" text-anchor="end" font-size="13" fill="var(--muted)">{{ $fmt($min) }}</text>
    @foreach($lines as [$level, $kind])
        <line x1="{{ $padL }}" y1="{{ round($y($level), 1) }}" x2="{{ $w - $padR }}" y2="{{ round($y($level), 1) }}" stroke="{{ $colour($kind) }}" stroke-dasharray="6 4"/>
        {{-- Labels on the left: the newest points are on the right. --}}
        <text x="{{ $padL + 4 }}" y="{{ round($y($level), 1) - 5 }}" font-size="13" fill="{{ $colour($kind) }}">{{ $kind }} {{ $fmt($level) }}</text>
    @endforeach
    <polyline points="{{ $line }}" fill="none" stroke="var(--brand)" stroke-width="2.5"/>
    @foreach($pts as $i => $p)
        <circle cx="{{ round($x($times[$i]), 1) }}" cy="{{ round($y($p['value']), 1) }}" r="5" fill="{{ $colour($p['status']) }}" stroke="#fff" stroke-width="1.5"/>
    @endforeach
    <text x="{{ $padL }}" y="{{ $h - 8 }}" font-size="13" fill="var(--muted)">{{ date('d M Y', $t0) }}</text>
    <text x="{{ $w - $padR }}" y="{{ $h - 8 }}" text-anchor="end" font-size="13" fill="var(--muted)">{{ date('d M Y', $t1) }}</text>
</svg>
