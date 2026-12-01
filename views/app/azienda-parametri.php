<?php
use App\Models\HouseholdParam;

$paramCatalogs = is_array($paramCatalogs ?? null) ? $paramCatalogs : HouseholdParam::catalogs();
$paramOptions = is_array($paramOptions ?? null) ? $paramOptions : [];
$canEditParams = !empty($canEditParams);
$activeCatalog = (string) ($activeCatalog ?? HouseholdParam::CATALOG_RECIPIENT_TYPES);
if (!isset($paramCatalogs[$activeCatalog])) {
    $activeCatalog = (string) array_key_first($paramCatalogs);
}
$rows = is_array($paramOptions[$activeCatalog] ?? null) ? $paramOptions[$activeCatalog] : [];
?>
<section class="card">
  <div class="section-head">
    <div>
      <h2>Parametri</h2>
      <p class="muted">Gestisci le voci dei menu a tendina usati in azienda (scadenze e altro).</p>
    </div>
  </div>

  <nav class="data-io-tabs" role="tablist" aria-label="Cataloghi parametri" style="margin-bottom:16px">
    <?php foreach ($paramCatalogs as $key => $label): ?>
      <a class="data-io-tab<?= $activeCatalog === $key ? ' is-active' : '' ?>"
         href="/app/azienda?tab=parametri&catalogo=<?= e(rawurlencode($key)) ?>"
         role="tab"
         aria-selected="<?= $activeCatalog === $key ? 'true' : 'false' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <div class="param-list">
    <?php if ($rows === []): ?>
      <p class="muted">Nessuna voce ancora.</p>
    <?php else: ?>
      <ul class="list-plain">
        <?php foreach ($rows as $row):
          $id = (int) ($row['id'] ?? 0);
          $key = (string) ($row['option_key'] ?? '');
          $label = (string) ($row['option_label'] ?? '');
          $active = (int) ($row['is_active'] ?? 0) === 1;
          $builtin = HouseholdParam::isBuiltin($activeCatalog, $key);
        ?>
          <li class="param-row<?= $active ? '' : ' is-off' ?>">
            <?php if ($canEditParams): ?>
              <form class="param-edit-form" method="post" action="/app/azienda/parametri/<?= $id ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="catalog" value="<?= e($activeCatalog) ?>">
                <div class="param-edit-grid">
                  <div class="field" style="margin:0">
                    <label class="muted" style="font-size:0.75rem">Etichetta</label>
                    <input name="label" value="<?= e($label) ?>" maxlength="120" required>
                  </div>
                  <div class="field" style="margin:0">
                    <label class="muted" style="font-size:0.75rem">Chiave</label>
                    <input value="<?= e($key) ?>" readonly>
                  </div>
                  <label class="check" style="align-self:end;margin:0 0 8px">
                    <input type="checkbox" name="is_active" value="1" <?= $active ? 'checked' : '' ?><?= in_array($key, ['altro', 'other'], true) ? ' disabled' : '' ?>>
                    Attiva
                  </label>
                  <div class="row-actions" style="align-self:end">
                    <button class="btn btn-primary btn-sm" type="submit">Salva</button>
                    <?php if (!$builtin || !in_array($key, ['altro', 'other'], true)): ?>
                      <button class="btn btn-ghost btn-sm" type="submit" formaction="/app/azienda/parametri/<?= $id ?>/elimina" formmethod="post" data-confirm="<?= $builtin ? 'Disattivare questa voce predefinita?' : 'Eliminare questa voce?' ?>"><?= icon('trash', 'btn-icon') ?></button>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if ($builtin): ?>
                  <p class="muted field-hint" style="margin:6px 0 0">Voce predefinita<?= in_array($key, ['altro', 'other'], true) ? ' (sempre disponibile)' : '' ?>.</p>
                <?php endif; ?>
              </form>
            <?php else: ?>
              <div class="param-edit-grid">
                <strong><?= e($label) ?></strong>
                <span class="muted"><?= e($key) ?></span>
                <span class="muted"><?= $active ? 'Attiva' : 'Disattiva' ?></span>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <?php if ($canEditParams): ?>
    <form class="form" method="post" action="/app/azienda/parametri" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--line)">
      <?= csrf_field() ?>
      <input type="hidden" name="catalog" value="<?= e($activeCatalog) ?>">
      <h3 style="margin:0 0 10px;font-size:1rem">Aggiungi voce</h3>
      <div class="grid-2">
        <div class="field">
          <label for="param-new-label">Etichetta</label>
          <input id="param-new-label" name="label" maxlength="120" required placeholder="Es. Assicurazione">
        </div>
        <div class="field" style="align-self:end">
          <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> Aggiungi</button>
        </div>
      </div>
    </form>
  <?php else: ?>
    <p class="muted" style="margin-top:14px">Solo il referente può modificare i parametri.</p>
  <?php endif; ?>
</section>
