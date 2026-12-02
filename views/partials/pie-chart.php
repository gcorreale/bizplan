<?php
/**
 * @var list<array{label:string,total:float,count?:int,color?:string}> $slices
 * @var string $aria
 * @var callable|null $formatValue
 */
$slices = is_array($slices ?? null) ? $slices : [];
$aria = (string) ($aria ?? 'Grafico a torta');
$formatValue = $formatValue ?? static fn (float $v): string => money($v);
$palette = [
    '#1F5C45', '#C45C26', '#2F6FED', '#8B5CF6', '#0F766E',
    '#B45309', '#BE123C', '#0369A1', '#4D7C0F', '#7C3AED',
];

$sum = 0.0;
foreach ($slices as $slice) {
    $sum += max(0.0, (float) ($slice['total'] ?? 0));
}
if ($slices === [] || $sum <= 0) {
    echo '<p class="muted">Nessun dato da mostrare con i filtri attuali.</p>';
    return;
}

$cx = 50.0;
$cy = 50.0;
$r = 40.0;
$angle = -90.0; // start from top
$paths = [];
$legend = [];
$i = 0;
foreach ($slices as $slice) {
    $value = max(0.0, (float) ($slice['total'] ?? 0));
    if ($value <= 0) {
        continue;
    }
    $pct = $value / $sum;
    $sweep = $pct * 360.0;
    $color = trim((string) ($slice['color'] ?? ''));
    if ($color === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
        $color = $palette[$i % count($palette)];
    }
    $start = deg2rad($angle);
    $end = deg2rad($angle + $sweep);
    $x1 = $cx + $r * cos($start);
    $y1 = $cy + $r * sin($start);
    $x2 = $cx + $r * cos($end);
    $y2 = $cy + $r * sin($end);
    $large = $sweep > 180.0 ? 1 : 0;
    if ($pct >= 0.999) {
        // Full circle as two semicircles for SVG arc limits.
        $mid = deg2rad($angle + 180.0);
        $xm = $cx + $r * cos($mid);
        $ym = $cy + $r * sin($mid);
        $d = sprintf(
            'M %.3f %.3f A %.3f %.3f 0 1 1 %.3f %.3f A %.3f %.3f 0 1 1 %.3f %.3f Z',
            $x1, $y1, $r, $r, $xm, $ym, $r, $r, $x1, $y1
        );
    } else {
        $d = sprintf(
            'M %.3f %.3f L %.3f %.3f A %.3f %.3f 0 %d 1 %.3f %.3f Z',
            $cx, $cy, $x1, $y1, $r, $r, $large, $x2, $y2
        );
    }
    $paths[] = [
        'd' => $d,
        'color' => $color,
        'delay' => $i * 0.08,
    ];
    $legend[] = [
        'label' => (string) ($slice['label'] ?? ''),
        'total' => $value,
        'pct' => $pct * 100,
        'color' => $color,
        'count' => (int) ($slice['count'] ?? 0),
    ];
    $angle += $sweep;
    $i++;
}
?>
<div class="pie-chart" role="img" aria-label="<?= e($aria) ?>">
  <svg class="pie-chart-svg" viewBox="0 0 100 100" aria-hidden="true">
    <?php foreach ($paths as $path): ?>
      <path
        class="pie-slice"
        d="<?= e($path['d']) ?>"
        fill="<?= e($path['color']) ?>"
        style="--pie-delay: <?= e(number_format((float) $path['delay'], 2, '.', '')) ?>s"
      ></path>
    <?php endforeach; ?>
  </svg>
  <ul class="pie-legend">
    <?php foreach ($legend as $item): ?>
      <li>
        <span class="pie-swatch" style="background: <?= e($item['color']) ?>"></span>
        <span class="pie-legend-copy">
          <strong><?= e($item['label']) ?></strong>
          <span class="muted"><?= e($formatValue((float) $item['total'])) ?> · <?= e(number_format((float) $item['pct'], 0, ',', '.')) ?>%</span>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
