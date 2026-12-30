<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$doc = is_array($doc ?? null) ? $doc : [];
$destKind = (string) ($destKind ?? '');
$lines = is_array($lines ?? null) ? $lines : [];
$number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) ($doc['id'] ?? 0));
$destLabel = \App\Models\CommercialDoc::KINDS[$destKind] ?? 'documento';
?>
<section class="card">
  <p><a href="<?= e($basePath . '/' . (int) ($doc['id'] ?? 0)) ?>">← Documento</a></p>
  <h2>Converti <?= e($number) ?> in <?= e($destLabel) ?></h2>
  <p class="muted">Indica le quantità da convertire. Il residuo resta sul documento di origine e non si può fatturare due volte la stessa riga.</p>
  <form class="form" method="post" action="<?= e($basePath . '/' . (int) ($doc['id'] ?? 0) . '/converti') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="verso" value="<?= e($destKind) ?>">
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Descrizione</th><th>Quantità</th><th>Già convertita</th><th>Residuo</th><th>Da convertire</th></tr>
        </thead>
        <tbody>
          <?php foreach ($lines as $row): ?>
            <?php $left = (float) ($row['qty_remaining'] ?? 0); ?>
            <tr>
              <td><?= e((string) ($row['description'] ?? '')) ?></td>
              <td><?= e(format_amount_it((float) ($row['qty'] ?? 0))) ?></td>
              <td><?= e(format_amount_it((float) ($row['qty_used'] ?? 0))) ?></td>
              <td><?= e(format_amount_it($left)) ?></td>
              <td>
                <input type="hidden" name="line_key[]" value="<?= e((string) ($row['line_key'] ?? '')) ?>">
                <input name="convert_qty[]" inputmode="decimal" value="<?= e(format_amount_it($left)) ?>" <?= $left <= 0 ? 'readonly' : '' ?>>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit">Crea <?= e($destLabel) ?></button>
      <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) ($doc['id'] ?? 0)) ?>">Annulla</a>
    </div>
  </form>
</section>
