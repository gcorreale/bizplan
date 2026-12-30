<?php
$items = is_array($items ?? null) ? $items : [];
?>
<section class="card">
  <p><a href="/app/ddt">← DDT</a></p>
  <h2>Accorpa DDT in fattura</h2>
  <p class="muted">Seleziona più DDT dello stesso cliente. Entrano solo le quantità residue, così le stesse righe non si fatturano due volte.</p>
  <form class="form" method="post" action="/app/ddt/accorpa">
    <?= csrf_field() ?>
    <?php if ($items === []): ?>
      <p class="muted">Nessun DDT.</p>
    <?php else: ?>
      <ul class="report-list">
        <?php foreach ($items as $row): ?>
          <?php if ((string) ($row['status'] ?? '') === 'annullato') { continue; } ?>
          <li>
            <label class="check">
              <input type="checkbox" name="ddt_ids[]" value="<?= (int) $row['id'] ?>">
              <?= e(trim((string) ($row['number'] ?? '')) ?: ('#' . (int) $row['id'])) ?>
              · <?= e((string) ($row['customer_name'] ?? '')) ?>
              · <?= e((string) ($row['doc_date'] ?? '')) ?>
            </label>
          </li>
        <?php endforeach; ?>
      </ul>
      <button class="btn btn-primary" type="submit">Crea fattura</button>
    <?php endif; ?>
  </form>
</section>
