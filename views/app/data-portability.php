<?php
/** @var array<string, array{label:string, hint:string}> $sections */
/** @var array{sections: array<string, array{label:string, hint:string, count:int}>, notes: list<string>, exported_at: string, token: string}|null $preview */
/** @var string $tab */
$tab = match ($tab ?? 'esporta') {
    'importa' => 'importa',
    'cancella' => 'cancella',
    default => 'esporta',
};
$when = '';
if (!empty($preview['exported_at'])) {
    $ts = strtotime((string) $preview['exported_at']);
    $when = $ts ? date('d/m/Y H:i', $ts) : '';
}
?>
<?php
$dataBase = '/app/azienda?tab=dati';
$dataHref = static fn (string $sezione): string => $dataBase . '&sezione=' . rawurlencode($sezione);
?>
<div class="stack data-io">
  <nav class="data-io-tabs" role="tablist" aria-label="Gestione dati">
    <a
      class="data-io-tab<?= $tab === 'esporta' ? ' is-active' : '' ?>"
      href="<?= e($dataHref('esporta')) ?>"
      role="tab"
      aria-selected="<?= $tab === 'esporta' ? 'true' : 'false' ?>"
    >Esporta</a>
    <a
      class="data-io-tab<?= $tab === 'importa' ? ' is-active' : '' ?>"
      href="<?= e($dataHref('importa')) ?>"
      role="tab"
      aria-selected="<?= $tab === 'importa' ? 'true' : 'false' ?>"
    >Importa</a>
    <a
      class="data-io-tab<?= $tab === 'cancella' ? ' is-active' : '' ?>"
      href="<?= e($dataHref('cancella')) ?>"
      role="tab"
      aria-selected="<?= $tab === 'cancella' ? 'true' : 'false' ?>"
    >Cancella dati</a>
  </nav>

  <?php if ($tab === 'esporta'): ?>
    <section class="card" role="tabpanel" aria-label="Esporta">
      <h2>Esporta</h2>
      <p class="muted">Scarichi un file JSON con le sezioni che scegli. Servono il profilo e i dati che hai inserito tu: conti, movimenti, calendario, rubrica, rapportini, magazzino, documenti e file. La password, la verifica in due passaggi e l’appartenenza all’azienda non entrano nel file. Documenti e file ci stanno fino a 24 MB in totale; oltre, il file li nomina ma senza contenuto. Per portare i dati in FamilyPlan attiva il flag dedicato.</p>
      <form class="form data-io-form" method="post" action="/app/dati/esporta" data-export-form>
        <?= csrf_field() ?>
        <div class="data-picks">
          <label class="check"><input type="checkbox" data-check-all checked> <span>Tutte le sezioni</span></label>
          <?php
            $familyplanOnlySkip = ['work_reports', 'documents', 'files', 'warehouse'];
            foreach ($sections as $key => $section):
          ?>
            <label class="check">
              <input type="checkbox" name="sections[]" value="<?= e($key) ?>" data-section-item<?= in_array($key, $familyplanOnlySkip, true) ? ' data-familyplan-skip' : '' ?> checked>
              <span class="pick-copy"><?= e($section['label']) ?> <span class="muted"><?= e($section['hint']) ?></span></span>
            </label>
          <?php endforeach; ?>
        </div>
        <label class="check">
          <input type="checkbox" name="familyplan_compatible" value="1" data-familyplan-compatible>
          <span class="pick-copy">Compatibile con FamilyPlan <span class="muted">— file importabile in FamilyPlan (senza rapportini, documenti, file e magazzino; salvadanaio mappato su piggy)</span></span>
        </label>
        <div class="form-actions data-io-actions">
          <button class="btn btn-primary" type="submit"><?= icon('download', 'btn-icon') ?> Scarica il file</button>
        </div>
      </form>
    </section>
  <?php elseif ($tab === 'importa'): ?>
    <section class="card" role="tabpanel" aria-label="Importa">
      <h2>Importa</h2>
      <?php if ($preview === null): ?>
        <p class="muted">Carica un file esportato da BizPlan, oppure da FamilyPlan con il flag «Compatibile con BizPlan». Al passo successivo scegli le sezioni e se aggiungerle o sostituire quelle che hai già.</p>
        <form class="form data-io-form" method="post" action="/app/dati/anteprima" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <div class="field data-io-file">
            <label for="backup">File JSON</label>
            <input id="backup" type="file" name="backup" accept=".json,application/json" required>
          </div>
          <div class="form-actions data-io-actions">
            <button class="btn btn-primary" type="submit">Leggi il file</button>
          </div>
        </form>
      <?php else: ?>
        <p class="muted">File<?= $when !== '' ? ' del ' . e($when) : '' ?>. Scegli cosa importare in questo account. Aggiungere crea delle copie. Sostituire cancella, nelle sezioni scelte, i dati che hai già.</p>
        <?php if ($preview['notes'] !== []): ?>
          <div class="flash flash-warn">
            <ul>
              <?php foreach ($preview['notes'] as $note): ?><li><?= e($note) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        <div class="warn-banner">Sostituire i conti cancella anche i movimenti collegati, se non li reimporti. Sostituire le categorie cancella i budget che le usano, se non li reimporti. I movimenti e i budget usano conti e categorie: se non le selezioni, vengono agganciati a quelli già presenti con lo stesso nome e, se non ci sono, creati. Sostituire il magazzino toglie marchi, categorie, prodotti e movimenti che hai registrato tu.</div>
        <form class="form data-io-form" method="post" action="/app/dati/importa">
          <?= csrf_field() ?>
          <input type="hidden" name="token" value="<?= e($preview['token']) ?>">
          <div class="data-picks">
            <label class="check"><input type="checkbox" data-check-all checked> <span>Tutte le sezioni del file</span></label>
            <?php foreach ($preview['sections'] as $key => $section): ?>
              <?php $count = (int) $section['count']; ?>
              <label class="check">
                <input type="checkbox" name="sections[]" value="<?= e($key) ?>" checked>
                <span class="pick-copy">
                  <?= e($section['label']) ?>
                  <span class="muted">
                    <?php if ($key === 'profile'): ?>
                      aggiorna nome, email e preferenze di questo account
                    <?php else: ?>
                      <?= $count === 1 ? '1 elemento' : $count . ' elementi' ?>
                      <?php if ($count === 0): ?> · sostituire cancella quelli già presenti e non ne aggiunge<?php endif; ?>
                    <?php endif; ?>
                  </span>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <label class="check">
            <input type="radio" name="mode" value="add" checked>
            Aggiungi ai dati già presenti
          </label>
          <label class="check">
            <input type="radio" name="mode" value="replace">
            Sostituisci i dati già presenti nelle sezioni scelte
          </label>
          <label class="check">
            <input type="checkbox" name="confirm_replace" value="1">
            Confermo la cancellazione dei dati già presenti, se scelgo Sostituisci
          </label>
          <div class="form-actions data-io-actions">
            <button class="btn btn-primary" type="submit">Importa</button>
            <button class="btn btn-ghost" type="submit" form="data-io-cancel">Annulla</button>
          </div>
        </form>
        <form id="data-io-cancel" method="post" action="/app/dati/annulla" hidden>
          <?= csrf_field() ?>
        </form>
      <?php endif; ?>
    </section>
  <?php elseif ($tab === 'cancella'): ?>
    <section class="card" role="tabpanel" aria-label="Cancella dati">
      <h2>Cancella dati</h2>
      <p class="muted">Elimina i dati della tua azienda in BizPlan: calendario, prima nota, schede contabili, scadenze, documenti, file, magazzino, rapportini, rubrica, conti, categorie e budget. Restano il tuo account utente (login, password e profilo) e l’appartenenza all’azienda.</p>
      <div class="warn-banner">L’operazione non si può annullare. Esporta prima un backup se ti serve.</div>
      <form
        class="form data-io-form"
        method="post"
        action="/app/dati/cancella"
        data-wipe-double-confirm
        data-wipe-confirm-1="Eliminare tutti i dati aziendali? L'account utente resta."
        data-wipe-confirm-2="Confermi di nuovo? L'operazione non si può annullare."
      >
        <?= csrf_field() ?>
        <label class="check">
          <input type="checkbox" name="confirm_wipe" value="1" required>
          Capisco che verranno eliminati i dati elencati sopra e che il mio account resta attivo.
        </label>
        <div class="field">
          <label for="wipe-confirm-text">Scrivi CANCELLA per confermare</label>
          <input id="wipe-confirm-text" name="confirm_text" required autocomplete="off" placeholder="CANCELLA">
        </div>
        <div class="form-actions data-io-actions">
          <button class="btn btn-danger" type="submit" name="azione" value="elimina"><?= icon('trash', 'btn-icon') ?> Elimina</button>
        </div>
      </form>
    </section>
  <?php endif; ?>
</div>
