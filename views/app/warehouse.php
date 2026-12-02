<?php
use App\Models\Warehouse;

$tabs = [
    'giacenze' => 'Giacenze',
    'movimenti' => 'Movimenti',
    'prodotti' => 'Prodotti',
    'marchi' => 'Marchi',
    'categorie' => 'Categorie',
];
$choices = [];
foreach ($allProducts as $product) {
    if ((int) $product['is_active'] === 1 || abs((float) $product['stock']) > 0.0005) {
        $choices[] = $product;
    }
}
$printUrl = (string) ($printUrl ?? '/app/magazzino?stampa=1');
$chartStock = is_array($chartStock ?? null) ? $chartStock : [];
$chartMoves = is_array($chartMoves ?? null) ? $chartMoves : [];
$hasWarehouseFilters = !empty($hasWarehouseFilters);
$stockMax = 1.0;
foreach ($chartStock as $row) {
    $stockMax = max($stockMax, (float) ($row['total'] ?? 0));
}
?>
<div class="wh-tabs" role="tablist">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="<?= $vista === $key ? 'is-on' : '' ?>" href="/app/magazzino?vista=<?= e($key) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($vista === 'giacenze' || $vista === 'movimenti'): ?>
<section class="card chart-panel" data-chart-panel="magazzino" style="margin-bottom:18px">
  <div class="section-head chart-panel-head">
    <div>
      <h2>Grafici</h2>
      <p class="muted">Andamento<?= $hasWarehouseFilters ? ' sui filtri attivi' : '' ?>.</p>
    </div>
    <div class="field chart-visibility-field" style="margin:0">
      <label for="chart-vis-magazzino">Riquadro grafici</label>
      <select id="chart-vis-magazzino" data-chart-visibility data-chart-key="magazzino">
        <option value="show">Mostra</option>
        <option value="hide">Nascondi</option>
      </select>
    </div>
  </div>
  <div data-chart-body>
    <div class="grid-2 chart-panel-grid">
      <div>
        <h3 class="chart-subhead">Valore giacenze per categoria</h3>
        <?php if ($chartStock === []): ?>
          <p class="muted">Nessun prodotto con i filtri attuali.</p>
        <?php else: ?>
          <ul class="visit-rows chart-status-rows">
            <?php foreach ($chartStock as $row):
              $total = (float) ($row['total'] ?? 0);
              $pct = max(4, (int) round(($total / $stockMax) * 100));
            ?>
              <li>
                <span class="visit-day"><?= e((string) ($row['label'] ?? '')) ?></span>
                <span class="visit-track" role="img" aria-label="<?= e((string) ($row['label'] ?? '')) ?>: <?= e(money($total)) ?>">
                  <span style="width: <?= $pct ?>%"></span>
                </span>
                <b><?= e(money($total)) ?></b>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
      <div>
        <h3 class="chart-subhead">Carichi e scarichi per mese</h3>
        <?php
          $points = [];
          foreach ($chartMoves as $row) {
              $points[] = [
                  'label' => (string) ($row['label'] ?? ''),
                  'a' => (float) ($row['a'] ?? 0),
                  'b' => (float) ($row['b'] ?? 0),
              ];
          }
          $labelA = 'Carichi';
          $labelB = 'Scarichi';
          $aria = 'Andamento carichi e scarichi filtrati per mese';
          $dual = true;
          $formatValue = static fn (float $v): string => number_format($v, $v >= 100 || fmod($v, 1.0) < 0.001 ? 0 : 2, ',', '.');
          require __DIR__ . '/../partials/line-trend-chart.php';
        ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($vista === 'giacenze'): ?>
<section class="biz-tiles wh-summary">
  <article class="biz-tile">
    <span class="muted">Prodotti attivi</span>
    <strong><?= (int) $summary['active'] ?></strong>
  </article>
  <article class="biz-tile">
    <span class="muted">Sotto scorta</span>
    <strong class="<?= (int) $summary['low'] > 0 ? 'stock-low' : '' ?>"><?= (int) $summary['low'] ?></strong>
  </article>
  <article class="biz-tile">
    <span class="muted">Valore giacenze</span>
    <strong><?= e(money((float) $summary['value'])) ?></strong>
  </article>
</section>

<section class="card">
  <div class="section-head">
    <h2>Giacenze</h2>
    <div class="row-actions">
      <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#wh-filters-giacenze"><?= icon('print', 'btn-icon') ?> Stampa</a>
      <a class="btn btn-primary" href="/app/magazzino/prodotti/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo prodotto</a>
    </div>
  </div>
  <p class="muted">Il magazzino è dell’azienda: carichi e scarichi di tutti i componenti aggiornano la stessa giacenza. La scorta minima, se è maggiore di zero, segna il prodotto quando la giacenza scende a quel livello o sotto.</p>
  <form id="wh-filters-giacenze" class="filters" method="get" action="/app/magazzino">
    <input type="hidden" name="vista" value="giacenze">
    <div class="grid-2">
      <div class="field"><label>Cerca</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, codice, marchio, ubicazione"></div>
      <div class="field">
        <label>Marchio</label>
        <select name="marchio">
          <option value="0">Tutti</option>
          <?php foreach ($brands as $brand): ?>
            <option value="<?= (int) $brand['id'] ?>" <?= (int) $brandId === (int) $brand['id'] ? 'selected' : '' ?>><?= e($brand['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Categoria</label>
        <select name="categoria">
          <option value="0">Tutte</option>
          <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>" <?= (int) $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="sotto" value="1" <?= $lowOnly ? 'checked' : '' ?>> Solo sotto scorta</label>
    </div>
    <div class="row-actions">
      <button class="btn btn-ghost" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
    </div>
  </form>
  <?php if ($products === []): ?>
    <p class="muted">Nessun prodotto in giacenza con questi filtri.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th>Codice</th><th>Prodotto</th><th>Marchio</th><th>Categoria</th><th>Ubicazione</th><th>Giacenza</th><th>Scorta min.</th><th>Valore</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($products as $product): ?>
      <tr>
        <td><?= e((string) $product['sku']) ?></td>
        <td>
          <a href="/app/magazzino/prodotti/<?= (int) $product['id'] ?>"><?= e($product['name']) ?></a>
          <?php if ((int) $product['is_active'] !== 1): ?><br><span class="muted">Non attivo</span><?php endif; ?>
          <?php if (!empty($product['low'])): ?><br><span class="stock-low">Sotto scorta</span><?php endif; ?>
        </td>
        <td><?= e((string) ($product['brand_name'] ?? '')) ?></td>
        <td><?= e((string) ($product['category_name'] ?? '')) ?></td>
        <td><?= e((string) $product['location']) ?></td>
        <td class="<?= !empty($product['low']) ? 'stock-low' : 'stock-ok' ?>"><?= e(Warehouse::formatQty((float) $product['stock'])) ?> <?= e((string) $product['unit']) ?></td>
        <td><?= (float) $product['min_qty'] > 0 ? e(Warehouse::formatQty((float) $product['min_qty'])) : '—' ?></td>
        <td><?= e(money((float) $product['value'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:18px">
  <h2>Carico, scarico o rettifica</h2>
  <?php if ($choices === []): ?>
    <p class="muted">Aggiungi prima un prodotto.</p>
  <?php else: ?>
  <form class="form" method="post" action="/app/magazzino/movimenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="kind" required>
          <?php foreach (Warehouse::KINDS as $value => $label): ?>
            <option value="<?= e($value) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Prodotto</label>
        <select name="product_id" required>
          <?php foreach ($choices as $product): ?>
            <option value="<?= (int) $product['id'] ?>">
              <?= e($product['name']) ?> — <?= e(Warehouse::formatQty((float) $product['stock'])) ?> <?= e((string) $product['unit']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Quantità</label>
        <input type="text" inputmode="decimal" name="qty" required placeholder="Per la rettifica è la giacenza rilevata">
      </div>
      <div class="field">
        <label>Data</label>
        <input type="date" name="happened_on" value="<?= e($today) ?>" required>
      </div>
      <div class="field">
        <label>Costo unitario (carico)</label>
        <input type="text" inputmode="decimal" name="unit_cost" placeholder="Opzionale, aggiorna il costo medio">
      </div>
      <div class="field">
        <label>Fornitore</label>
        <input type="text" name="supplier" maxlength="120">
      </div>
    </div>
    <div class="field"><label>Nota</label><input type="text" name="note" maxlength="300"></div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Registra</button>
  </form>
  <p class="muted">Lo scarico non può superare la giacenza. La rettifica imposta la quantità contata, al posto di sommare o togliere.</p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($vista === 'movimenti'): ?>
<section class="card">
  <div class="section-head">
    <h2>Movimenti</h2>
    <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
  </div>
  <p class="muted">Carichi, scarichi e rettifiche dell’azienda, dal più recente.</p>
  <?php if ($movements === []): ?>
    <p class="muted">Nessun movimento ancora.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr><th>Data</th><th>Tipo</th><th>Prodotto</th><th>Quantità</th><th>Fornitore</th><th>Nota</th><th>Chi</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($movements as $move): ?>
      <tr>
        <td><?= e(date('d/m/Y', strtotime((string) $move['happened_on']) ?: time())) ?></td>
        <td><?= e(Warehouse::KINDS[$move['kind']] ?? (string) $move['kind']) ?></td>
        <td><?= e((string) $move['product_name']) ?><?php if ((string) $move['sku'] !== ''): ?> <span class="muted"><?= e((string) $move['sku']) ?></span><?php endif; ?></td>
        <td><?= e(Warehouse::formatQty((float) $move['qty'])) ?> <?= e((string) $move['unit']) ?></td>
        <td><?= e((string) $move['supplier']) ?></td>
        <td><?= e((string) $move['note']) ?></td>
        <td><?= e((string) ($move['owner_name'] ?? '')) ?></td>
        <td class="row-actions">
          <form method="post" action="/app/magazzino/movimenti/<?= (int) $move['id'] ?>/elimina" data-confirm="Eliminare questo movimento? La giacenza viene ricalcolata.">
            <?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina movimento" title="Elimina"><?= icon('trash') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($vista === 'prodotti'): ?>
<section class="card">
  <div class="section-head">
    <h2>Prodotti</h2>
    <div class="row-actions">
      <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
      <a class="btn btn-primary" href="/app/magazzino/prodotti/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo prodotto</a>
    </div>
  </div>
  <?php if ($allProducts === []): ?>
    <p class="muted">Nessun prodotto. Aggiungi marchi e categorie se ti servono, poi il primo articolo.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr><th>Codice</th><th>Nome</th><th>Marchio</th><th>Categoria</th><th>Unità</th><th>Giacenza</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($allProducts as $product): ?>
      <tr>
        <td><?= e((string) $product['sku']) ?></td>
        <td>
          <?= e($product['name']) ?>
          <?php if ((int) $product['is_active'] !== 1): ?><br><span class="muted">Non attivo</span><?php endif; ?>
        </td>
        <td><?= e((string) ($product['brand_name'] ?? '')) ?></td>
        <td><?= e((string) ($product['category_name'] ?? '')) ?></td>
        <td><?= e((string) $product['unit']) ?></td>
        <td><?= e(Warehouse::formatQty((float) $product['stock'])) ?></td>
        <td class="row-actions">
          <a class="icon-action" href="/app/magazzino/prodotti/<?= (int) $product['id'] ?>" aria-label="Modifica <?= e($product['name']) ?>" title="Modifica"><?= icon('pencil') ?></a>
          <form method="post" action="/app/magazzino/prodotti/<?= (int) $product['id'] ?>/elimina" data-confirm="Eliminare il prodotto e tutti i suoi movimenti?">
            <?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($product['name']) ?>" title="Elimina"><?= icon('trash') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($vista === 'marchi' || $vista === 'categorie'): ?>
<?php
$isBrand = $vista === 'marchi';
$rows = $isBrand ? $brands : $categories;
$store = $isBrand ? '/app/magazzino/marchi' : '/app/magazzino/categorie';
$title = $isBrand ? 'Marchi' : 'Categorie';
$hint = $isBrand
    ? 'Il marchio sta sulla scheda prodotto. Non si elimina finché un prodotto lo usa.'
    : 'La categoria del magazzino è distinta da quelle di entrate e uscite. Non si elimina finché un prodotto la usa.';
?>
<section class="card">
  <div class="section-head">
    <h2><?= e($title) ?></h2>
    <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
  </div>
  <p class="muted"><?= e($hint) ?></p>
  <form class="form" method="post" action="<?= e($store) ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input type="text" name="name" maxlength="120" required></div>
      <div class="field"><label>Note</label><input type="text" name="notes" maxlength="500"></div>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> Aggiungi</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <?php if ($rows === []): ?>
    <p class="muted">Nessuna voce ancora.</p>
  <?php else: ?>
    <?php foreach ($rows as $row): ?>
      <form class="form wh-named" method="post" action="<?= e($store) ?>/<?= (int) $row['id'] ?>">
        <?= csrf_field() ?>
        <div class="grid-2">
          <div class="field"><label class="sr-only">Nome</label><input type="text" name="name" value="<?= e($row['name']) ?>" maxlength="120" required></div>
          <div class="field"><label class="sr-only">Note</label><input type="text" name="notes" value="<?= e((string) $row['notes']) ?>" maxlength="500" placeholder="Note"></div>
        </div>
        <div class="wh-named-actions">
          <button class="btn btn-ghost btn-sm" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
          <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e($store) ?>/<?= (int) $row['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare questa voce?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
        </div>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
