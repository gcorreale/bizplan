<?php
/**
 * @var list<array{label:string,a:float,b?:float}> $points
 * @var string $labelA
 * @var string $labelB
 * @var string $aria
 * @var bool $dual
 */
$points = is_array($points ?? null) ? $points : [];
$labelA = (string) ($labelA ?? 'Serie A');
$labelB = (string) ($labelB ?? 'Serie B');
$aria = (string) ($aria ?? 'Grafico andamento');
$dual = array_key_exists('dual', get_defined_vars()) ? !empty($dual) : true;
$formatValue = $formatValue ?? static fn (float $v): string => money($v);

if ($points === []) {
    echo '<p class="muted">Nessun dato da mostrare con i filtri attuali.</p>';
    return;
}

$rawMax = 0.0;
foreach ($points as $point) {
    $rawMax = max($rawMax, (float) ($point['a'] ?? 0), $dual ? (float) ($point['b'] ?? 0) : 0.0);
}
$niceMax = static function (float $value): float {
    if ($value <= 0) {
        return 1.0;
    }
    $value *= 1.05;
    $exp = (int) floor(log10($value));
    $step = 10 ** $exp;
    $scaled = $value / $step;
    $candidates = [1.0, 1.2, 1.5, 2.0, 2.5, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0];
    $nice = 10.0;
    foreach ($candidates as $candidate) {
        if ($scaled <= $candidate) {
            $nice = $candidate;
            break;
        }
    }

    return $nice * $step;
};
$scaleLabel = static function (float $value) use ($formatValue): string {
    if ($value >= 1000) {
        $thousands = $value / 1000;
        $decimals = fmod($thousands, 1.0) < 0.05 || fmod($thousands, 1.0) > 0.95 ? 0 : 1;

        return number_format($thousands, $decimals, ',', '.') . 'k';
    }

    return $formatValue($value);
};
$max = $niceMax($rawMax);
$w = 640.0;
$h = 140.0;
$padL = 4.0;
$padR = 8.0;
$padT = 8.0;
$padB = 8.0;
$count = count($points);
$spanX = max(1.0, $count - 1);
$innerW = $w - $padL - $padR;
$innerH = $h - $padT - $padB;
$ptsA = [];
$ptsB = [];
foreach ($points as $index => $point) {
    $x = $padL + ($index / $spanX) * $innerW;
    $yA = $padT + (1 - ((float) ($point['a'] ?? 0) / $max)) * $innerH;
    $ptsA[] = ['x' => $x, 'y' => $yA, 'label' => (string) ($point['label'] ?? ''), 'value' => (float) ($point['a'] ?? 0)];
    if ($dual) {
        $yB = $padT + (1 - ((float) ($point['b'] ?? 0) / $max)) * $innerH;
        $ptsB[] = ['x' => $x, 'y' => $yB, 'label' => (string) ($point['label'] ?? ''), 'value' => (float) ($point['b'] ?? 0)];
    }
}
$linePath = static function (array $pts): string {
    if ($pts === []) {
        return '';
    }
    $parts = [];
    foreach ($pts as $i => $pt) {
        $parts[] = ($i === 0 ? 'M' : 'L')
            . number_format((float) $pt['x'], 2, '.', '')
            . ' '
            . number_format((float) $pt['y'], 2, '.', '');
    }

    return implode(' ', $parts);
};
$ticks = [];
for ($g = 0; $g <= 4; $g++) {
    $ticks[] = $scaleLabel($max * (1 - $g / 4));
}
$axisStep = max(1, (int) ceil(max(1, $count) / 6));
?>
<div class="trend-chart" role="img" aria-label="<?= e($aria) ?>">
  <div class="trend-top">
    <div class="trend-y-scale" aria-hidden="true">
      <?php foreach ($ticks as $tickLabel): ?>
        <span><?= e($tickLabel) ?></span>
      <?php endforeach; ?>
    </div>
    <svg class="trend-svg" viewBox="0 0 <?= (int) $w ?> <?= (int) $h ?>" preserveAspectRatio="xMidYMid meet">
      <?php for ($g = 0; $g <= 4; $g++):
        $gy = $padT + ($g / 4) * $innerH;
      ?>
        <line class="trend-grid" x1="<?= e(number_format($padL, 2, '.', '')) ?>" y1="<?= e(number_format($gy, 2, '.', '')) ?>" x2="<?= e(number_format($w - $padR, 2, '.', '')) ?>" y2="<?= e(number_format($gy, 2, '.', '')) ?>"></line>
      <?php endfor; ?>
      <path class="trend-line trend-line-in" d="<?= e($linePath($ptsA)) ?>" fill="none"></path>
      <?php if ($dual): ?>
        <path class="trend-line trend-line-out" d="<?= e($linePath($ptsB)) ?>" fill="none"></path>
      <?php endif; ?>
      <?php foreach ($ptsA as $pt): ?>
        <circle class="trend-dot trend-dot-in" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
          <title><?= e($pt['label']) ?> · <?= e($labelA) ?> <?= e($formatValue((float) $pt['value'])) ?></title>
        </circle>
      <?php endforeach; ?>
      <?php if ($dual): ?>
        <?php foreach ($ptsB as $pt): ?>
          <circle class="trend-dot trend-dot-out" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
            <title><?= e($pt['label']) ?> · <?= e($labelB) ?> <?= e($formatValue((float) $pt['value'])) ?></title>
          </circle>
        <?php endforeach; ?>
      <?php endif; ?>
    </svg>
    <div class="trend-axis">
      <?php foreach ($points as $index => $point):
        if ($index % $axisStep !== 0 && $index !== $count - 1) {
            continue;
        }
        $pos = $count <= 1 ? 0 : ($index / ($count - 1)) * 100;
        $edge = $index === 0 ? 'is-start' : ($index === $count - 1 ? 'is-end' : '');
      ?>
        <span class="<?= e($edge) ?>" style="left: <?= e(number_format($pos, 2, '.', '')) ?>%"><?= e((string) ($point['label'] ?? '')) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
  <p class="legend">
    <span><span class="dot dot-in"></span> <?= e($labelA) ?></span>
    <?php if ($dual): ?>
      <span><span class="dot dot-out"></span> <?= e($labelB) ?></span>
    <?php endif; ?>
  </p>
</div>
