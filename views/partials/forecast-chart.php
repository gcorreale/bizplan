<?php
$chartSeries = is_array($chartSeries ?? null) ? $chartSeries : [];
$compare = is_array($compare ?? null) ? $compare : [];
$qBase = (string) ($qBase ?? '/app/previsioni?tab=cassa');
if ($chartSeries === []) {
    echo '<p class="muted">Nessun saldo da mostrare.</p>';
    return;
}
$values = [];
foreach ($chartSeries as $row) {
    $values[] = (float) ($row['balance'] ?? 0);
}
foreach ($compare as $row) {
    $values[] = (float) ($row['balance'] ?? 0);
}
$minV = min($values);
$maxV = max($values);
if ($minV === $maxV) {
    $maxV = $minV + 1;
}
$w = 640.0;
$h = 180.0;
$padL = 8.0;
$padR = 8.0;
$padT = 10.0;
$padB = 10.0;
$count = count($chartSeries);
$spanX = max(1.0, $count - 1);
$innerW = $w - $padL - $padR;
$innerH = $h - $padT - $padB;
$point = static function (int $index, float $value) use ($padL, $padT, $innerW, $innerH, $spanX, $minV, $maxV): array {
    $x = $padL + ($index / $spanX) * $innerW;
    $y = $padT + (1 - (($value - $minV) / ($maxV - $minV))) * $innerH;

    return [$x, $y];
};
$pathOf = static function (array $rows) use ($point): string {
    $parts = [];
    foreach ($rows as $i => $row) {
        [$x, $y] = $point($i, (float) ($row['balance'] ?? 0));
        $parts[] = ($i === 0 ? 'M' : 'L') . number_format($x, 2, '.', '') . ' ' . number_format($y, 2, '.', '');
    }

    return implode(' ', $parts);
};
?>
<div class="forecast-chart">
  <svg class="forecast-svg" viewBox="0 0 640 180" role="img" aria-label="Grafico del saldo previsto">
    <?php if ($compare !== []): ?>
      <path class="forecast-line forecast-line-base" d="<?= e($pathOf($compare)) ?>" fill="none"></path>
    <?php endif; ?>
    <path class="forecast-line" d="<?= e($pathOf($chartSeries)) ?>" fill="none"></path>
    <?php foreach ($chartSeries as $i => $row):
        [$x, $y] = $point($i, (float) ($row['balance'] ?? 0));
        $date = (string) ($row['date'] ?? '');
        $href = $qBase . '&giorno=' . rawurlencode($date);
    ?>
      <a href="<?= e($href) ?>">
        <circle class="forecast-dot" cx="<?= e(number_format($x, 2, '.', '')) ?>" cy="<?= e(number_format($y, 2, '.', '')) ?>" r="4">
          <title><?= e($date) ?> · <?= e(money((float) ($row['balance'] ?? 0))) ?></title>
        </circle>
      </a>
    <?php endforeach; ?>
  </svg>
  <p class="legend">
    <span><span class="dot dot-in"></span> <?= $compare !== [] ? 'Scenario' : 'Saldo previsto' ?></span>
    <?php if ($compare !== []): ?>
      <span><span class="dot dot-out"></span> Previsione base</span>
    <?php endif; ?>
  </p>
</div>
