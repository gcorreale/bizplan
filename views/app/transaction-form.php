<?php
$transaction = $transaction ?? null;
$old = is_array($old ?? null) ? $old : [];
$duplicating = !empty($duplicating);
$editing = $transaction !== null && !$duplicating;
$planned = !$editing && !$duplicating && !empty($planned);
$piggyEnabled = !empty($piggyEnabled);
$preset = (string) ($presetType ?? '');
$defaultType = ($piggyEnabled && in_array($preset, ['savings', 'withdrawal'], true)) ? $preset : 'expense';
$current = static function (string $key, mixed $fallback = '') use ($old, $transaction) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($transaction !== null && array_key_exists($key, $transaction) && $transaction[$key] !== null) {
        return $transaction[$key];
    }
    return $fallback;
};
$selectedType = (string) $current('type', $defaultType);
$toCashSelected = (string) $current('to_cash', '0') === '1';
$cashWithdrawal = $selectedType === 'withdrawal' && $toCashSelected;
$heading = $editing ? 'Modifica movimento' : ($duplicating ? 'Duplica movimento' : ($planned ? 'Spesa futura' : 'Nuovo movimento'));
if (!$editing && !$duplicating && $defaultType === 'savings') {
    $heading = 'Nuovo versamento';
} elseif (!$editing && !$duplicating && $defaultType === 'withdrawal') {
    $heading = 'Nuovo prelievo';
}
$fallbackBack = in_array($selectedType, ['savings', 'withdrawal'], true) ? '/app/salvadanaio' : '/app/movimenti';
$backTo = safe_app_path((string) ($backTo ?? $fallbackBack), $fallbackBack);
$backLabel = str_starts_with($backTo, '/app/salvadanaio') ? '← Salvadanaio' : '← Prima nota';
$accountLabel = $selectedType === 'withdrawal' ? 'Conto di destinazione' : ($selectedType === 'savings' ? 'Conto da cui esce' : 'Conto');
$attachments = is_array($attachments ?? null) ? $attachments : [];
$sourceAttachments = (int) ($sourceAttachments ?? 0);
?>
<section class="card">
  <p><a href="<?= e($backTo) ?>"><?= e($backLabel) ?></a></p>
  <h2><?= e($heading) ?></h2>
  <?php if ($duplicating && $transaction !== null): ?>
    <p class="muted" data-tx-duplicate-note>
      Copia di <strong><?= e((string) (($transaction['description'] ?? '') !== '' ? $transaction['description'] : movement_label((string) ($transaction['type'] ?? '')))) ?></strong>
      del <?= e((string) ($transaction['occurred_on'] ?? '')) ?>.
      Modifica i campi e premi <strong>Registra</strong>: viene creato un nuovo movimento, l'originale non cambia.
      <?php if ($sourceAttachments > 0): ?>
        Gli allegati dell'originale (<?= $sourceAttachments ?>) non vengono copiati: se servono, caricali qui sotto.
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <p class="muted">Se la data è successiva a oggi, il movimento non entra nel saldo dei conti e compare nella previsione della panoramica. Un trasferimento sposta il saldo tra due conti dell'azienda e non entra in entrate, uscite o budget. Un versamento nel salvadanaio non è un’uscita: viene tolto dal saldo del conto scelto. Un prelievo lo rimette su un conto, oppure lo sposta in contanti senza farlo rientrare in nessun conto.</p>
  <form class="form" method="post" action="<?= $editing ? '/app/movimenti/' . (int) $transaction['id'] : '/app/movimenti' ?>" enctype="multipart/form-data" data-transfer-form data-transfer-account-selected="<?= e((string) $current('transfer_to_account_id')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="to" value="<?= e($backTo) ?>">
    <?php if ($duplicating && $transaction !== null): ?>
      <input type="hidden" name="duplicate_of" value="<?= (int) $transaction['id'] ?>">
    <?php endif; ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <?php
          $typeOptions = ['expense' => 'Uscita', 'income' => 'Entrata', 'transfer' => 'Trasferimento'];
          if ($piggyEnabled) {
              $typeOptions['savings'] = 'Inserisci in salvadanaio';
              $typeOptions['withdrawal'] = 'Prelievo da salvadanaio';
          } elseif ($selectedType === 'savings') {
              $typeOptions['savings'] = 'Inserisci in salvadanaio';
          } elseif ($selectedType === 'withdrawal') {
              $typeOptions['withdrawal'] = 'Prelievo da salvadanaio';
          }
          foreach ($typeOptions as $value => $label):
          ?>
            <option value="<?= e($value) ?>" <?= $selectedType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Importo</label>
        <input type="number" step="0.01" min="0" name="amount" required value="<?= e($current('amount')) ?>">
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field" data-withdrawal-only <?= $selectedType === 'withdrawal' ? '' : 'hidden' ?>>
        <label>Destinazione</label>
        <select name="to_cash" data-withdrawal-destination>
          <option value="0" <?= $toCashSelected ? '' : 'selected' ?>>Su un conto</option>
          <option value="1" <?= $toCashSelected ? 'selected' : '' ?>>In contanti</option>
        </select>
      </div>
      <div class="field" data-account-field <?= $cashWithdrawal ? 'hidden' : '' ?>>
        <label data-account-label><?= e($accountLabel) ?></label>
        <select name="account_id" <?= $cashWithdrawal ? 'disabled' : 'required' ?>>
          <option value="">Seleziona</option>
          <?php foreach ($accounts as $account): ?>
            <option value="<?= (int) $account['id'] ?>" <?= (string) $current('account_id') === (string) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['account_id'])): ?><span class="field-error"><?= e($errors['account_id']) ?></span><?php endif; ?>
      </div>
      <div class="field" data-transfer-only>
        <label>A chi</label>
        <select name="transfer_to_user_id" data-transfer-user>
          <option value="">Seleziona</option>
          <?php foreach (($peers ?? []) as $peer): ?>
            <option value="<?= (int) $peer['id'] ?>" <?= (string) $current('transfer_to_user_id') === (string) $peer['id'] ? 'selected' : '' ?>><?= e($peer['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['transfer_to_user_id'])): ?><span class="field-error"><?= e($errors['transfer_to_user_id']) ?></span><?php endif; ?>
      </div>
      <div class="field" data-transfer-only>
        <label>Conto di destinazione</label>
        <select name="transfer_to_account_id" data-transfer-account>
          <option value="">Seleziona</option>
          <?php foreach (($peerAccounts ?? []) as $account): ?>
            <option value="<?= (int) $account['id'] ?>" data-user="<?= (int) $account['user_id'] ?>" <?= (string) $current('transfer_to_account_id') === (string) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['transfer_to_account_id'])): ?><span class="field-error"><?= e($errors['transfer_to_account_id']) ?></span><?php endif; ?>
      </div>
      <div class="field" data-not-transfer <?= in_array($selectedType, ['transfer', 'withdrawal'], true) ? 'hidden' : '' ?>>
        <label>Categoria</label>
        <select name="category_id">
          <option value="">—</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= (string) $current('category_id') === (string) $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" data-payment-method <?= in_array($selectedType, ['transfer', 'savings', 'withdrawal'], true) ? 'hidden' : '' ?>>
        <label>Modalità di pagamento</label>
        <select name="payment_method">
          <option value="">—</option>
          <?php foreach (payment_methods() as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= (string) $current('payment_method') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Data</label><input type="date" name="occurred_on" required value="<?= e($current('occurred_on', $planned ? ($plannedDate ?? date('Y-m-d')) : date('Y-m-d'))) ?>"></div>
      <div class="field"><label>Descrizione</label><input name="description" value="<?= e($current('description')) ?>"></div>
      <?php $jobSelected = (int) $current('job_id', 0); $jobFieldId = 'tx-job-id'; require __DIR__ . '/../partials/job-select.php'; ?>
    </div>
    <?php if ($attachments !== []): ?>
      <ul class="report-attachments">
        <?php foreach ($attachments as $file): ?>
          <li>
            <a href="<?= e((string) ($file['path'] ?? '')) ?>" target="_blank" rel="noopener">
              <?= e((string) ($file['original_name'] ?? 'file')) ?>
            </a>
            <label class="check">
              <input type="checkbox" name="remove_attachments[]" value="<?= (int) ($file['id'] ?? 0) ?>">
              Rimuovi
            </label>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="upload-dropzone report-upload" data-upload-form>
      <input
        class="upload-input"
        id="tx-attachments"
        type="file"
        name="attachments[]"
        accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif"
        multiple
        data-upload-input
      >
      <label class="upload-panel" for="tx-attachments" data-upload-panel>
        <span class="upload-icon"><?= icon('folder') ?></span>
        <strong>Trascina qui o clicca per scegliere</strong>
        <span
          class="muted"
          data-upload-hint
          data-upload-empty="PDF, immagini, Office o ZIP · più file · anche foto da smartphone"
        >PDF, immagini, Office o ZIP · più file · anche foto da smartphone</span>
      </label>
    </div>
    <label class="check">
      <input type="checkbox" name="hide_from_family" value="1" <?= (string) $current('hide_from_family', '0') === '1' ? 'checked' : '' ?>>
      Nascondi all'azienda
    </label>
    <p class="muted">Se è attivo, questo movimento resta solo tuo: gli altri componenti non lo vedono negli elenchi né nei totali.</p>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Registra' ?></button>
  </form>
  <script type="application/json" id="fp-peer-accounts"><?= json_encode($peerAccounts ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
</section>
