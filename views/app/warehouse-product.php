<?php
use App\Models\Warehouse;

$product = $product ?? null;
$isEdit = $product !== null;
$action = $isEdit ? '/app/magazzino/prodotti/' . (int) $product['id'] : '/app/magazzino/prodotti';
$units = Warehouse::UNITS;
$currentUnit = (string) ($product['unit'] ?? 'pz');
if (!isset($units[$currentUnit]) && $currentUnit !== '') {
    $units[$currentUnit] = $currentUnit;
}
?>
<section class="card">
  <div class="section-head">
    <h2><?= $isEdit ? 'Scheda prodotto' : 'Nuovo prodotto' ?></h2>
    <a class="btn btn-ghost btn-sm" href="/app/magazzino?vista=prodotti">Torna ai prodotti</a>
  </div>
  <?php if ($isEdit): ?>
    <p class="muted">Giacenza attuale: <strong><?= e(Warehouse::formatQty((float) ($product['stock'] ?? 0))) ?> <?= e($currentUnit) ?></strong>. Per cambiarla registra un carico, uno scarico o una rettifica dalle giacenze.</p>
  <?php endif; ?>
  <form class="form" method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input type="text" name="name" maxlength="160" required value="<?= e((string) ($product['name'] ?? '')) ?>"></div>
      <div class="field"><label>Codice</label><input type="text" name="sku" maxlength="40" value="<?= e((string) ($product['sku'] ?? '')) ?>" placeholder="Opzionale, univoco in azienda"></div>
      <div class="field">
        <label>Marchio</label>
        <select name="brand_id">
          <option value="0">Nessuno</option>
          <?php foreach ($brands as $brand): ?>
            <option value="<?= (int) $brand['id'] ?>" <?= (int) ($product['brand_id'] ?? 0) === (int) $brand['id'] ? 'selected' : '' ?>><?= e($brand['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Categoria</label>
        <select name="category_id">
          <option value="0">Nessuna</option>
          <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>" <?= (int) ($product['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Unità</label>
        <input type="text" name="unit" list="wh-units" maxlength="16" value="<?= e($currentUnit) ?>">
        <datalist id="wh-units">
          <?php foreach ($units as $unit => $label): ?><option value="<?= e($unit) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </datalist>
      </div>
      <div class="field"><label>Scorta minima</label><input type="text" inputmode="decimal" name="min_qty" value="<?= e(Warehouse::formatQty((float) ($product['min_qty'] ?? 0))) ?>"></div>
      <div class="field"><label>Costo unitario</label><input type="text" inputmode="decimal" name="unit_cost" value="<?= e(number_format((float) ($product['unit_cost'] ?? 0), 2, ',', '')) ?>"></div>
      <div class="field"><label>Ubicazione</label><input type="text" name="location" maxlength="80" value="<?= e((string) ($product['location'] ?? '')) ?>" placeholder="Scaffale, magazzino, furgone"></div>
    </div>
    <div class="field"><label>Note</label><textarea name="notes" rows="3" maxlength="1000"><?= e((string) ($product['notes'] ?? '')) ?></textarea></div>
    <label class="check">
      <input type="checkbox" name="is_active" value="1" <?= !$isEdit || (int) ($product['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
      Prodotto attivo, proposto nei nuovi movimenti
    </label>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
  </form>
</section>
