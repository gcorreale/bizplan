<section class="card">
  <p class="muted">Il progresso conta le spese di tutta l'azienda che hanno la stessa categoria, anche se ognuno ha il proprio elenco. Un budget annuale usa l'intero anno, non solo il mese selezionato.</p>
  <form class="inline" method="get" action="/app/budget">
    <div class="field"><label>Anno</label><input type="number" name="year" value="<?= (int) $year ?>"></div>
    <div class="field"><label>Mese</label><input type="number" name="month" min="1" max="12" value="<?= (int) $month ?>"></div>
    <button class="btn btn-ghost" type="submit"><?= icon('sliders', 'btn-icon') ?> Filtra</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <h2>Nuovo budget</h2>
  <form class="form" method="post" action="/app/budget">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Categoria</label>
        <select name="category_id" required>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Importo</label><input type="number" step="0.01" name="amount" required></div>
      <div class="field">
        <label>Periodo</label>
        <select name="period"><option value="monthly">Mensile</option><option value="yearly">Annuale</option></select>
      </div>
      <input type="hidden" name="year" value="<?= (int) $year ?>">
      <input type="hidden" name="month" value="<?= (int) $month ?>">
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva budget</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <?php if (empty($rows)): ?>
    <p class="muted">Nessun budget in questo periodo.</p>
  <?php else: foreach ($rows as $row): ?>
    <div style="margin-bottom:16px">
      <strong><?= e($row['category']['name'] ?? 'Categoria') ?></strong>
      <span class="muted"> <?= e(money($row['spent'])) ?> / <?= e(money((float) $row['budget']['amount'])) ?></span>
      <div class="progress <?= $row['pct'] > 90 ? 'warn' : '' ?>"><span style="width:<?= (int) $row['pct'] ?>%"></span></div>
      <form method="post" action="/app/budget/<?= (int) $row['budget']['id'] ?>/elimina" data-confirm="Eliminare?"><?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
      </form>
    </div>
  <?php endforeach; endif; ?>
</section>
