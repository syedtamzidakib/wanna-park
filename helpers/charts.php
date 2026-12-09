<?php
/**
 * Dependency-free SVG charts rendered on the server from real database figures.
 */
declare(strict_types=1);

/**
 * Vertical bar chart.
 * @param array $series  label => value
 * @param array $opts    height, money(bool), color('ink'|'brand'), every(int: label every N bars)
 */
function bar_chart(array $series, array $opts = []): string
{
    $w = 640;
    $h = (int) ($opts['height'] ?? 220);
    $padL = 46; $padB = 26; $padT = 10; $padR = 6;
    $values = array_values($series);
    $labels = array_keys($series);
    $n = max(1, count($values));
    $max = max(1, max($values ?: [0]));
    // nice rounded max
    $mag = 10 ** floor(log10($max));
    $niceMax = ceil($max / $mag) * $mag;
    if ($niceMax / 2 >= $max) {
        $niceMax /= 2;
    }
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;
    $slot = $plotW / $n;
    $barW = max(3, $slot * 0.62);
    $class = ($opts['color'] ?? 'ink') === 'brand' ? 'bar-brand' : 'bar';
    $money = !empty($opts['money']);
    $every = (int) ($opts['every'] ?? ($n > 16 ? 3 : 1));

    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($opts['label'] ?? 'Chart') . '">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - ($plotH * $i / 4);
        $val = $niceMax * $i / 4;
        $svg .= '<line class="gridline" x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . $y . '" y2="' . $y . '"/>';
        $svg .= '<text x="' . ($padL - 8) . '" y="' . ($y + 4) . '" text-anchor="end">' . e($money ? compact_money($val) : (string) round($val)) . '</text>';
    }
    foreach ($values as $i => $v) {
        $bh = $plotH * ($v / $niceMax);
        $x = $padL + $slot * $i + ($slot - $barW) / 2;
        $y = $padT + $plotH - $bh;
        $title = e((string) $labels[$i]) . ': ' . e($money ? money($v) : (string) $v);
        $svg .= '<rect class="' . $class . '" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($barW, 1) . '" height="' . round(max(0, $bh), 1) . '" rx="3"><title>' . $title . '</title></rect>';
        if ($i % $every === 0) {
            $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="' . ($h - 8) . '" text-anchor="middle">' . e((string) ($opts['format_label'] ?? null ? ($opts['format_label'])($labels[$i]) : $labels[$i])) . '</text>';
        }
    }
    return $svg . '</svg>';
}

function compact_money(float $v): string
{
    if ($v >= 100000) {
        return config('currency') . round($v / 100000, 1) . 'L';
    }
    if ($v >= 1000) {
        return config('currency') . round($v / 1000, 1) . 'k';
    }
    return config('currency') . round($v);
}

/** Horizontal stacked bar of booking statuses. */
function status_bars(array $counts): string
{
    $total = max(1, array_sum($counts));
    $tones = ['pending' => 'var(--amber)', 'confirmed' => 'var(--blue)', 'active' => 'var(--brand)', 'completed' => 'var(--ink)', 'cancelled' => 'var(--line-2)', 'expired' => '#c4c4ca', 'no_show' => 'var(--red)'];
    $html = '<div class="meter" style="height:12px">';
    foreach ($counts as $k => $v) {
        if ($v > 0) {
            $html .= '<span style="width:' . round($v / $total * 100, 2) . '%;background:' . $tones[$k] . '" title="' . e(label($k)) . ': ' . (int) $v . '"></span>';
        }
    }
    $html .= '</div><div class="legend mt-1">';
    foreach ($counts as $k => $v) {
        $html .= '<span><i style="background:' . $tones[$k] . '"></i>' . e($k === 'no_show' ? 'No-show' : label($k)) . ' · ' . (int) $v . '</span>';
    }
    return $html . '</div>';
}
