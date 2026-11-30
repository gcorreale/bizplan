<?php
use App\Models\Warehouse;

$vista = (string) ($vista ?? 'giacenze');
$products = is_array($products ?? null) ? $products : [];
$movements = is_array($movements ?? null) ? $movements : [];
$brands = is_array($brands ?? null) ? $brands : [];
$categories = is_array($categories ?? null) ? $categories : [];
$q = trim((string) ($q ?? ''));
$brandId = (int) ($brandId ?? 0);
$categoryId = (int) ($categoryId ?? 0);
$lowOnly = !empty($lowOnly);
$brandName = '';
foreach ($brands as $brand) {
    if ((int) ($brand['id'] ?? 0) === $brandId) {
        $brandName = (string) ($brand['name'] ?? '');
        break;
    }
}
$categoryName = '';
foreach ($categories as $category) {
    if ((int) ($category['id'] ?? 0) === $categoryId) {
        $categoryName = (string) ($category['name'] ?? '');
        break;
    }
}
$titles = [
    'giacenze' => 'Giacenze magazzino',
    'movimenti' => 'Movimenti magazzino',
    'prodotti' => 'Prodotti magazzino',
    'marchi' => 'Marchi magazzino',
    'categorie' => 'Categorie magazzino',
];
$valueSum = 0.0;
foreach ($products as $product) {
    if ((float) ($product['stock'] ?? 0) > 0) {
        $valueSum += (float) ($product['value'] ?? 0);
    }
}
$printHeading = $titles[$vista] ?? 'Magazzino';
$metaBits = [];
if ($q !== '') {
    $metaBits[] = 'Cerca: ' . e($q);
}
if ($brandName !== '') {
    $metaBits[] = 'Marchio: ' . e($brandName);
}
if ($categoryName !== '') {
    $metaBits[] = 'Categoria: ' . e($categoryName);
}
if ($lowOnly) {
    $metaBits[] = 'Solo sotto scorta';
}
$count = match ($vista) {
    'movimenti' => count($movements),
    'marchi' => count($brands),
    'categorie' => count($categories),
    default => count($products),
};
$metaBits[] = $count . ' risultat' . ($count === 1 ? 'o' : 'i');
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>

  <?php if ($vista === 'movimenti'): ?>
    <?php if ($movements === []): ?>
      <p class="empty">Nessun movimento.</p>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Data</th>
            <th>Tipo</th>
            <th>Prodotto</th>
            <th class="num">Quantità</th>
            <th>Fornitore</th>
            <th>Nota</th>
            <th>Chi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($movements as $move): ?>
            <tr>
              <td><?= e(date('d/m/Y', strtotime((string) ($move['happened_on'] ?? '')) ?: time())) ?></td>
              <td><?= e(Warehouse::KINDS[$move['kind']] ?? (string) ($move['kind'] ?? '')) ?></td>
              <td>
                <?= e((string) ($move['product_name'] ?? '')) ?>
                <?php if (trim((string) ($move['sku'] ?? '')) !== ''): ?>
                  <span>(<?= e((string) $move['sku']) ?>)</span>
                <?php endif; ?>
              </td>
              <td class="num"><?= e(Warehouse::formatQty((float) ($move['qty'] ?? 0))) ?> <?= e((string) ($move['unit'] ?? '')) ?></td>
              <td><?= e(trim((string) ($move['supplier'] ?? '')) !== '' ? (string) $move['supplier'] : '—') ?></td>
              <td><?= e(trim((string) ($move['note'] ?? '')) !== '' ? (string) $move['note'] : '—') ?></td>
              <td><?= e(trim((string) ($move['owner_name'] ?? '')) !== '' ? (string) $move['owner_name'] : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

  <?php elseif ($vista === 'marchi'): ?>
    <?php if ($brands === []): ?>
      <p class="empty">Nessun marchio.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Nome</th><th>Note</th></tr></thead>
        <tbody>
          <?php foreach ($brands as $brand): ?>
            <tr>
              <td><?= e((string) ($brand['name'] ?? '')) ?></td>
              <td><?= e(trim((string) ($brand['notes'] ?? '')) !== '' ? (string) $brand['notes'] : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

  <?php elseif ($vista === 'categorie'): ?>
    <?php if ($categories === []): ?>
      <p class="empty">Nessuna categoria.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Nome</th><th>Note</th></tr></thead>
        <tbody>
          <?php foreach ($categories as $category): ?>
            <tr>
              <td><?= e((string) ($category['name'] ?? '')) ?></td>
              <td><?= e(trim((string) ($category['notes'] ?? '')) !== '' ? (string) $category['notes'] : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

  <?php else: ?>
    <?php if ($products === []): ?>
      <p class="empty">Nessun prodotto con i filtri scelti.</p>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Codice</th>
            <th>Prodotto</th>
            <th>Marchio</th>
            <th>Categoria</th>
            <th>Ubicazione</th>
            <th class="num">Giacenza</th>
            <th class="num">Scorta min.</th>
            <th class="num">Valore</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($products as $product): ?>
            <tr>
              <td><?= e((string) ($product['sku'] ?? '')) ?></td>
              <td>
                <?= e((string) ($product['name'] ?? '')) ?>
                <?php if ((int) ($product['is_active'] ?? 1) !== 1): ?> <em>(non attivo)</em><?php endif; ?>
                <?php if (!empty($product['low'])): ?> <em>(sotto scorta)</em><?php endif; ?>
              </td>
              <td><?= e(trim((string) ($product['brand_name'] ?? '')) !== '' ? (string) $product['brand_name'] : '—') ?></td>
              <td><?= e(trim((string) ($product['category_name'] ?? '')) !== '' ? (string) $product['category_name'] : '—') ?></td>
              <td><?= e(trim((string) ($product['location'] ?? '')) !== '' ? (string) $product['location'] : '—') ?></td>
              <td class="num"><?= e(Warehouse::formatQty((float) ($product['stock'] ?? 0))) ?> <?= e((string) ($product['unit'] ?? '')) ?></td>
              <td class="num"><?= (float) ($product['min_qty'] ?? 0) > 0 ? e(Warehouse::formatQty((float) $product['min_qty'])) : '—' ?></td>
              <td class="num"><?= e(money((float) ($product['value'] ?? 0))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if ($vista === 'giacenze'): ?>
          <tfoot>
            <tr>
              <td colspan="7">Valore giacenze filtrate</td>
              <td class="num"><?= e(money($valueSum)) ?></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    <?php endif; ?>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
