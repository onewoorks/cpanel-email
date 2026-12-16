<?php
declare(strict_types=1);

/**
 * Server-rendered SVG charts. No JS library and no inline style="" (strict CSP):
 * colours come from CSS classes in assets/style.css, tooltips from <title>.
 * Every label passes through e().
 */
final class Charts
{
    /**
     * Ring chart.
     * @param array<array{label:string, value:float, class:string}> $segments
     */
    public static function donut(array $segments, string $center, string $sub = '', int $size = 168): string
    {
        $r = 62;
        $c = 2 * M_PI * $r;
        $total = array_sum(array_map(static fn ($s) => max(0, $s['value']), $segments));
        $out = sprintf('<svg class="chart donut" viewBox="0 0 160 160" width="%d" height="%d" role="img" aria-label="%s">',
            $size, $size, e($center . ' ' . $sub));
        $out .= sprintf('<circle class="donut-track" cx="80" cy="80" r="%d" />', $r);
        $offset = 0.0;
        foreach ($segments as $s) {
            $value = max(0, $s['value']);
            if ($total <= 0 || $value <= 0) {
                continue;
            }
            $len = $value / $total * $c;
            $out .= sprintf(
                '<circle class="donut-seg %s" cx="80" cy="80" r="%d" stroke-dasharray="%.2f %.2f" stroke-dashoffset="%.2f" transform="rotate(-90 80 80)"><title>%s</title></circle>',
                e($s['class']), $r, $len, $c - $len, -$offset, e($s['label'])
            );
            $offset += $len;
        }
        $out .= sprintf('<text class="donut-center" x="80" y="%d" text-anchor="middle">%s</text>', $sub === '' ? 86 : 80, e($center));
        if ($sub !== '') {
            $out .= sprintf('<text class="donut-sub" x="80" y="100" text-anchor="middle">%s</text>', e($sub));
        }
        return $out . '</svg>';
    }

    /**
     * Multi-series line/area chart.
     * @param string[] $labels x labels (one per point)
     * @param array<array{label:string, values:float[], class:string, area?:bool, dashed?:bool}> $series
     * @param callable(float):string $fmt y-axis formatter
     * @param float $unit axis is rounded in this unit (1024 = tidy GB steps for MB data)
     */
    public static function trend(array $labels, array $series, callable $fmt, float $unit = 1, int $w = 640, int $h = 220): string
    {
        $n = count($labels);
        if ($n < 2) {
            return '<p class="muted chart-empty">Data belum mencukupi untuk graf. Ia direkod setiap hari oleh cron.</p>';
        }
        [$padL, $padR, $padT, $padB] = [62, 12, 12, 26];
        $pw = $w - $padL - $padR;
        $ph = $h - $padT - $padB;
        $max = 0.0;
        foreach ($series as $s) {
            $max = max($max, ...$s['values']);
        }
        $max = self::niceMax($max * 1.05 / $unit) * $unit;
        $x = static fn (int $i) => $padL + $i * $pw / ($n - 1);
        $y = static fn (float $v) => $padT + $ph - ($max > 0 ? $v / $max * $ph : 0);

        $out = sprintf('<svg class="chart trend" viewBox="0 0 %d %d" preserveAspectRatio="none" role="img" aria-label="Trend storage">', $w, $h);
        for ($g = 0; $g <= 4; $g++) {
            $v = $max * $g / 4;
            $gy = $y($v);
            $out .= sprintf('<line class="grid" x1="%d" x2="%d" y1="%.1f" y2="%.1f" />', $padL, $w - $padR, $gy, $gy);
            $out .= sprintf('<text class="axis" x="%d" y="%.1f" text-anchor="end">%s</text>', $padL - 8, $gy + 4, e($fmt($v)));
        }
        $step = max(1, (int) ceil($n / 6));
        for ($i = 0; $i < $n; $i += $step) {
            $out .= sprintf('<text class="axis" x="%.1f" y="%d" text-anchor="middle">%s</text>', $x($i), $h - 6, e($labels[$i]));
        }
        foreach ($series as $s) {
            $pts = [];
            foreach (array_values($s['values']) as $i => $v) {
                $pts[] = sprintf('%.1f,%.1f', $x($i), $y((float) $v));
            }
            if (!empty($s['area'])) {
                $out .= sprintf('<polygon class="area %s" points="%.1f,%.1f %s %.1f,%.1f" />',
                    e($s['class']), $x(0), $y(0), implode(' ', $pts), $x($n - 1), $y(0));
            }
            $out .= sprintf('<polyline class="line %s%s" points="%s"><title>%s</title></polyline>',
                e($s['class']), !empty($s['dashed']) ? ' dashed' : '', implode(' ', $pts), e($s['label']));
            $last = (float) end($s['values']);
            $out .= sprintf('<circle class="dot %s" cx="%.1f" cy="%.1f" r="3.5"><title>%s: %s</title></circle>',
                e($s['class']), $x($n - 1), $y($last), e($s['label']), e($fmt($last)));
        }
        return $out . '</svg>';
    }

    /**
     * Vertical bars.
     * @param array<string, float> $data label => value
     */
    public static function columns(array $data, int $w = 320, int $h = 150): string
    {
        $n = count($data);
        if ($n === 0) {
            return '';
        }
        [$padT, $padB] = [14, 22];
        $ph = $h - $padT - $padB;
        $max = max(1, max($data));
        $slot = $w / $n;
        $bw = max(4, $slot * 0.62);
        $out = sprintf('<svg class="chart columns" viewBox="0 0 %d %d" preserveAspectRatio="none" role="img" aria-label="Aktiviti harian">', $w, $h);
        $out .= sprintf('<line class="grid" x1="0" x2="%d" y1="%d" y2="%d" />', $w, $padT + $ph, $padT + $ph);
        $i = 0;
        foreach ($data as $label => $v) {
            $bh = $v / $max * $ph;
            $bx = $i * $slot + ($slot - $bw) / 2;
            $out .= sprintf('<rect class="col%s" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3"><title>%s: %d tindakan</title></rect>',
                $i === $n - 1 ? ' col-today' : '', $bx, $padT + $ph - $bh, $bw, max(1.5, $bh), e((string) $label), (int) $v);
            if ($v > 0) {
                $out .= sprintf('<text class="col-val" x="%.1f" y="%.1f" text-anchor="middle">%d</text>', $bx + $bw / 2, $padT + $ph - $bh - 3, (int) $v);
            }
            if ($i % 2 === ($n - 1) % 2) {
                $out .= sprintf('<text class="axis" x="%.1f" y="%d" text-anchor="middle">%s</text>', $bx + $bw / 2, $h - 6, e(substr((string) $label, -2)));
            }
            $i++;
        }
        return $out . '</svg>';
    }

    /** Tiny trend line for KPI tiles. @param float[] $values */
    public static function spark(array $values, string $class = 's-used', int $w = 120, int $h = 32): string
    {
        $values = array_values($values);
        $n = count($values);
        if ($n < 2) {
            return '';
        }
        $min = min($values);
        $range = max(1e-9, max($values) - $min);
        $pts = [];
        foreach ($values as $i => $v) {
            $pts[] = sprintf('%.1f,%.1f', $i * $w / ($n - 1), $h - 3 - ($v - $min) / $range * ($h - 6));
        }
        return sprintf('<svg class="chart spark" viewBox="0 0 %d %d" preserveAspectRatio="none" aria-hidden="true"><polygon class="area %s" points="0,%d %s %d,%d" /><polyline class="line %s" points="%s" /></svg>',
            $w, $h, e($class), $h, implode(' ', $pts), $w, $h, e($class), implode(' ', $pts));
    }

    /** Smallest 4 × tidy-step (1, 1.5, 2, 2.5, 3, 4, 5 × 10^n) that covers $v, so grid labels are round. */
    private static function niceMax(float $v): float
    {
        if ($v <= 0) {
            return 4;
        }
        $raw = $v / 4;
        $exp = 10 ** floor(log10($raw));
        foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 10] as $m) {
            if ($raw <= $m * $exp) {
                return 4 * $m * $exp;
            }
        }
        return 40 * $exp;
    }
}
