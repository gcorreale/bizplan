<?php
$deadline = $deadline ?? null;
$editing = $deadline !== null;
$old = is_array($old ?? null) ? $old : [];
$people = is_array($people ?? null) ? $people : [];
$currentUserId = (int) ($currentUserId ?? 0);
$current = static function (string $key, mixed $fallback = '') use ($old, $deadline) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($deadline !== null && array_key_exists($key, $deadline) && $deadline[$key] !== null) {
        return $deadline[$key];
    }
    return $fallback;
};
$paymentMethod = (string) $current('payment_method', '');
$cadence = (string) $current('installment_cadence', 'monthly');
$payerMode = (string) $current('payer_mode', 'self');
$payerUserId = (int) $current('payer_user_id', $currentUserId);
$payerOther = (string) $current('payer_other', '');
if (array_key_exists('payer_choice', $old)) {
    $payerChoice = (string) $old['payer_choice'];
} elseif ($payerMode === 'other') {
    $payerChoice = 'other';
} elseif ($payerMode === 'member' && $payerUserId > 0) {
    $payerChoice = 'member:' . $payerUserId;
} else {
    $payerChoice = 'self';
}
$isActive = (string) $current('is_active', '1') === '1';
$isCompleted = (string) $current('is_completed', '0') === '1';
$amountMode = (string) $current('amount_mode', 'repeat');
$canEditDeadline = !empty($canEditDeadline ?? true);
$readOnly = $editing && !$canEditDeadline;
$duplicating = !empty($duplicating);
$attachments = is_array($attachments ?? null) ? $attachments : [];
$sourceAttachments = (int) ($sourceAttachments ?? 0);
$backTo = safe_app_path((string) ($backTo ?? '/app/scadenze'), '/app/scadenze');
$completeReturn = $editing
    ? safe_app_path(
        '/app/scadenze/' . (int) $deadline['id'] . ($backTo !== '/app/scadenze' ? '?' . http_build_query(['to' => $backTo]) : ''),
        '/app/scadenze/' . (int) $deadline['id']
    )
    : $backTo;
$formTitle = $duplicating
    ? 'Duplica scadenza'
    : ($editing ? ($readOnly ? 'Dettaglio scadenza' : 'Modifica scadenza') : 'Nuova scadenza');
$submitLabel = $duplicating ? 'Crea duplicato' : ($editing ? 'Salva' : 'Crea');
?>
<section class="card">
  <p><a href="<?= e($backTo) ?>">← Tutte le scadenze</a></p>
  <div class="section-head">
    <h2><?= e($formTitle) ?></h2>
    <?php if ($editing && $canEditDeadline): ?>
      <form method="post" action="/app/scadenze/<?= (int) $deadline['id'] ?>/completa">
        <?= csrf_field() ?>
        <input type="hidden" name="to" value="<?= e($completeReturn) ?>">
        <button class="btn btn-ghost btn-sm" type="submit">
          <?= icon('check', 'btn-icon') ?> <?= $isCompleted ? 'Riapri' : 'Completata' ?>
        </button>
      </form>
    <?php endif; ?>
  </div>
  <?php if ($duplicating): ?>
    <p class="muted">Modifica pure tutti i campi: verrà creata una nuova scadenza (non completata). Il giorno dopo la data viene segnata come completata in automatico.<?php if ($sourceAttachments > 0): ?> Gli allegati dell'originale (<?= $sourceAttachments ?>) non vengono copiati: se servono, caricali qui sotto.<?php endif; ?></p>
  <?php else: ?>
    <p class="muted">La scadenza compare nell’elenco e nel calendario. Puoi disattivarla senza eliminarla e silenziare il campanellino di allarme. Il giorno dopo la data viene segnata come completata in automatico (puoi riaprirla).</p>
  <?php endif; ?>
  <?php if ($editing && $isCompleted): ?>
    <p class="chip" style="display:inline-flex;margin-bottom:12px">Completata</p>
  <?php endif; ?>
  <form class="form deadline-form" method="post" action="<?= $editing ? '/app/scadenze/' . (int) $deadline['id'] : '/app/scadenze' ?>" enctype="multipart/form-data"<?= $readOnly ? ' onsubmit="return false;"' : '' ?>>
    <?= csrf_field() ?>
    <?php if ($backTo !== '/app/scadenze'): ?>
      <input type="hidden" name="to" value="<?= e($backTo === '/app/avvenimenti' ? 'calendario' : $backTo) ?>">
    <?php endif; ?>
    <input type="hidden" name="is_active_present" value="1">
    <div class="grid-2 deadline-form-grid">
      <div class="field">
        <label for="deadline-title">Titolo</label>
        <input id="deadline-title" name="title" required maxlength="120" value="<?= e($current('title')) ?>"<?= $readOnly ? ' readonly' : '' ?>>
        <?php if (!empty($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="deadline-due-on">Data scadenza<?= $editing ? '' : ' (prima rata)' ?></label>
        <input id="deadline-due-on" type="date" name="due_on" required value="<?= e($current('due_on', date('Y-m-d'))) ?>">
        <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
      </div>
      <?php
        $amountRaw = $current('amount');
        $amountParsed = ($amountRaw === '' || $amountRaw === null) ? null : parse_amount_it($amountRaw);
        $amountDisplay = $amountParsed !== null ? format_amount_it($amountParsed) : (string) ($amountRaw ?? '');
      ?>
      <div class="field">
        <label for="deadline-amount">Importo<?= $editing ? ' (facoltativo)' : '' ?></label>
        <input id="deadline-amount" type="text" inputmode="decimal" name="amount" data-amount-it value="<?= e($amountDisplay) ?>" placeholder="Es. 1.234,56" autocomplete="off">
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="deadline-recipient">Destinatario</label>
        <input id="deadline-recipient" name="recipient" maxlength="160" value="<?= e($current('recipient')) ?>" placeholder="Es. Enel, condominio, banca…">
      </div>
      <div class="field">
        <label for="deadline-recipient-type">Tipo destinatario</label>
        <?php
          $recipientType = (string) $current('recipient_type');
          $recipientTypeOther = (string) $current('recipient_type_other', '');
          $knownTypes = deadline_recipient_types();
          $recipientTypeIsOther = $recipientType === 'altro' || ($recipientType !== '' && !array_key_exists($recipientType, $knownTypes));
          if ($recipientTypeIsOther && $recipientType !== 'altro' && $recipientTypeOther === '') {
              $recipientTypeOther = deadline_recipient_type_label($recipientType) ?: $recipientType;
              $recipientType = 'altro';
          }
        ?>
        <select id="deadline-recipient-type" name="recipient_type" data-deadline-recipient-type<?= $readOnly ? ' disabled' : '' ?>>
          <option value="">—</option>
          <?php foreach ($knownTypes as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $recipientType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field deadline-recipient-type-other<?= $recipientType === 'altro' ? '' : ' is-hidden' ?>" data-deadline-recipient-type-other>
        <label for="deadline-recipient-type-other">Specifica tipo destinatario</label>
        <input id="deadline-recipient-type-other" name="recipient_type_other" maxlength="120" value="<?= e($recipientTypeOther) ?>" placeholder="Es. Assicurazione, condominio…"<?= $readOnly ? ' readonly' : '' ?>>
        <p class="muted field-hint">Verrà aggiunto anche in Azienda → Parametri.</p>
      </div>
      <div class="field">
        <label for="deadline-cost-center">Centro di costo <span class="muted">(opzionale)</span></label>
        <input id="deadline-cost-center" name="cost_center" maxlength="120" value="<?= e($current('cost_center')) ?>" placeholder="Es. sede, progetto, reparto…">
      </div>
      <?php if (!$editing): ?>
        <p class="muted field-span field-hint">Con le rate puoi ripetere o dividere questo importo.</p>
      <?php endif; ?>
      <div class="field">
        <label for="deadline-payer">Chi paga</label>
        <select id="deadline-payer" name="payer_choice" data-deadline-payer>
          <option value="self" <?= $payerChoice === 'self' ? 'selected' : '' ?>>Io</option>
          <?php foreach ($people as $person):
            if ((int) $person['id'] === $currentUserId) {
                continue;
            }
            $value = 'member:' . (int) $person['id'];
          ?>
            <option value="<?= e($value) ?>" <?= $payerChoice === $value ? 'selected' : '' ?>><?= e((string) $person['name']) ?></option>
          <?php endforeach; ?>
          <option value="other" <?= $payerChoice === 'other' ? 'selected' : '' ?>>Altro</option>
        </select>
        <?php if (!empty($errors['payer_choice'])): ?><span class="field-error"><?= e($errors['payer_choice']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="deadline-payment">Modalità di pagamento</label>
        <select id="deadline-payment" name="payment_method" data-deadline-payment>
          <option value="">—</option>
          <?php foreach (payment_methods() as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $paymentMethod === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['payment_method'])): ?><span class="field-error"><?= e($errors['payment_method']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span deadline-payer-other<?= $payerChoice === 'other' ? '' : ' is-hidden' ?>" data-deadline-payer-other>
        <label for="deadline-payer-other">Nome chi paga</label>
        <input id="deadline-payer-other" name="payer_other" maxlength="160" value="<?= e($payerOther) ?>" placeholder="Es. nonno, amico…">
        <?php if (!empty($errors['payer_other'])): ?><span class="field-error"><?= e($errors['payer_other']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span deadline-installments<?= $paymentMethod === 'installments' ? '' : ' is-hidden' ?>" data-deadline-installments>
        <div class="grid-2 deadline-form-grid">
          <?php if ($editing): ?>
            <div class="field" style="margin:0">
              <label for="deadline-installment-number">Numero rata</label>
              <input id="deadline-installment-number" type="number" min="1" step="1" name="installment_number" value="<?= e($current('installment_number', 1)) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <?php if (!empty($errors['installment_number'])): ?><span class="field-error"><?= e($errors['installment_number']) ?></span><?php endif; ?>
            </div>
            <div class="field" style="margin:0">
              <label for="deadline-installment-total">Rate totali</label>
              <input id="deadline-installment-total" type="number" min="1" max="200" step="1" name="installment_total" value="<?= e($current('installment_total')) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <?php if (!empty($errors['installment_total'])): ?><span class="field-error"><?= e($errors['installment_total']) ?></span><?php endif; ?>
            </div>
          <?php else: ?>
            <div class="field" style="margin:0">
              <label for="deadline-installment-total">Rate totali</label>
              <input id="deadline-installment-total" type="number" min="1" max="200" step="1" name="installment_total" value="<?= e($current('installment_total', 1)) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <p class="muted field-hint">Questa scadenza sarà salvata come <strong>rata 1</strong>.</p>
              <?php if (!empty($errors['installment_total'])): ?><span class="field-error"><?= e($errors['installment_total']) ?></span><?php endif; ?>
            </div>
            <div class="field" style="margin:0">
              <label for="deadline-installment-cadence">Cadenza rate</label>
              <select id="deadline-installment-cadence" name="installment_cadence">
                <?php foreach (installment_cadences() as $value => $label): ?>
                  <option value="<?= e($value) ?>" <?= $cadence === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="muted field-hint">Le altre rate vengono create automaticamente.</p>
              <?php if (!empty($errors['installment_cadence'])): ?><span class="field-error"><?= e($errors['installment_cadence']) ?></span><?php endif; ?>
            </div>
            <div class="field field-span" style="margin:0" data-deadline-amount-mode>
              <label>Importo sulle rate</label>
              <div class="deadline-amount-mode">
                <label class="check">
                  <input type="radio" name="amount_mode" value="repeat" <?= $amountMode !== 'divide' ? 'checked' : '' ?>>
                  Ripeti l’importo su ogni rata
                </label>
                <label class="check">
                  <input type="radio" name="amount_mode" value="divide" <?= $amountMode === 'divide' ? 'checked' : '' ?>>
                  Dividi l’importo per il numero di rate
                </label>
              </div>
              <?php if (!empty($errors['amount_mode'])): ?><span class="field-error"><?= e($errors['amount_mode']) ?></span><?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="field">
        <label for="deadline-color">Colore</label>
        <input id="deadline-color" type="color" name="color" value="<?= e($current('color', '#C45C26')) ?>">
      </div>
      <div class="field field-empty" aria-hidden="true"></div>
      <div class="field field-span">
        <label for="deadline-description">Note</label>
        <textarea id="deadline-description" name="description"><?= e($current('description')) ?></textarea>
      </div>
      <?php
        $urlFieldId = 'deadline-url';
        $urlValue = (string) $current('url');
        $urlReadOnly = $readOnly;
        $urlError = (string) ((is_array($errors ?? null) ? ($errors['url'] ?? '') : ''));
        require __DIR__ . '/../partials/record-url.php';
      ?>
      <?php
        $remindValue = $current('remind_before_minutes', 0);
        $remindFieldId = 'deadline-remind';
        $remindAllowRange = true;
        $showRemindAllDay = true;
        $remindAllDay = (string) $current('remind_all_day', '1') === '1';
        $remindFrom = (string) $current('remind_from', '');
        $remindTo = (string) $current('remind_to', '');
        require __DIR__ . '/../partials/remind-before.php';
      ?>
      <?php
        $attachmentInputId = 'deadline-attachments';
        $attachmentCanEdit = !$readOnly;
        $deadlineIdForAtt = $editing ? (int) $deadline['id'] : 0;
        $attachmentHref = $deadlineIdForAtt > 0
            ? static fn (array $file): string => '/app/scadenze/' . $deadlineIdForAtt . '/allegati/' . (int) ($file['id'] ?? 0)
            : null;
        require __DIR__ . '/../partials/record-attachments.php';
      ?>
    </div>
    <div class="deadline-form-flags">
      <label class="switch">
        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
        <span class="switch-ui" aria-hidden="true"></span>
        <span class="switch-label">Attiva</span>
      </label>
      <label class="check">
        <input type="checkbox" name="shared_with_family" value="1" <?= (string) $current('shared_with_family', '1') === '1' ? 'checked' : '' ?>>
        Condividi con l'azienda
      </label>
      <label class="check">
        <input type="checkbox" name="alert_muted" value="1" <?= (string) $current('alert_muted', '0') === '1' ? 'checked' : '' ?>>
        Allarme disattivato
      </label>
    </div>
    <?php if (!$readOnly): ?>
      <button class="btn btn-primary" type="submit"><?= icon($duplicating ? 'copy' : 'check', 'btn-icon') ?> <?= e($submitLabel) ?></button>
    <?php else: ?>
      <p class="muted">Hai solo permesso di visualizzazione su questa scadenza condivisa.</p>
    <?php endif; ?>
  </form>
</section>
