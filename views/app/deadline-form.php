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
?>
<section class="card">
  <p><a href="/app/scadenze">← Tutte le scadenze</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica scadenza' : 'Nuova scadenza' ?></h2>
    <?php if ($editing): ?>
      <form method="post" action="/app/scadenze/<?= (int) $deadline['id'] ?>/completa">
        <?= csrf_field() ?>
        <input type="hidden" name="to" value="/app/scadenze/<?= (int) $deadline['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">
          <?= icon('check', 'btn-icon') ?> <?= $isCompleted ? 'Riapri' : 'Completata' ?>
        </button>
      </form>
    <?php endif; ?>
  </div>
  <p class="muted">La scadenza compare nell’elenco e nel calendario. Puoi disattivarla senza eliminarla e silenziare il campanellino di allarme. Il giorno dopo la data viene segnata come completata in automatico (puoi riaprirla).</p>
  <?php if ($editing && $isCompleted): ?>
    <p class="chip" style="display:inline-flex;margin-bottom:12px">Completata</p>
  <?php endif; ?>
  <form class="form" method="post" action="<?= $editing ? '/app/scadenze/' . (int) $deadline['id'] : '/app/scadenze' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="is_active_present" value="1">
    <div class="grid-2">
      <div class="field">
        <label>Titolo</label>
        <input name="title" required maxlength="120" value="<?= e($current('title')) ?>">
        <?php if (!empty($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Data scadenza<?= $editing ? '' : ' (prima rata)' ?></label>
        <input type="date" name="due_on" required value="<?= e($current('due_on', date('Y-m-d'))) ?>">
        <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Importo<?= $editing ? ' (facoltativo)' : '' ?></label>
        <input type="number" step="0.01" min="0" name="amount" value="<?= e($current('amount')) ?>">
        <?php if (!$editing): ?>
          <p class="muted" style="margin:6px 0 0">Con le rate puoi ripetere o dividere questo importo.</p>
        <?php endif; ?>
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Destinatario</label>
        <input name="recipient" maxlength="160" value="<?= e($current('recipient')) ?>" placeholder="Es. Enel, condominio, banca…">
      </div>
      <div class="field">
        <label>Chi paga</label>
        <select name="payer_choice" data-deadline-payer>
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
      <div class="field deadline-payer-other<?= $payerChoice === 'other' ? '' : ' is-hidden' ?>" data-deadline-payer-other>
        <label>Nome chi paga</label>
        <input name="payer_other" maxlength="160" value="<?= e($payerOther) ?>" placeholder="Es. nonno, amico…">
        <?php if (!empty($errors['payer_other'])): ?><span class="field-error"><?= e($errors['payer_other']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Modalità di pagamento</label>
        <select name="payment_method" data-deadline-payment>
          <option value="">—</option>
          <?php foreach (payment_methods() as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $paymentMethod === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['payment_method'])): ?><span class="field-error"><?= e($errors['payment_method']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span deadline-installments<?= $paymentMethod === 'installments' ? '' : ' is-hidden' ?>" data-deadline-installments>
        <div class="grid-2">
          <?php if ($editing): ?>
            <div class="field" style="margin:0">
              <label>Numero rata</label>
              <input type="number" min="1" step="1" name="installment_number" value="<?= e($current('installment_number', 1)) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <?php if (!empty($errors['installment_number'])): ?><span class="field-error"><?= e($errors['installment_number']) ?></span><?php endif; ?>
            </div>
            <div class="field" style="margin:0">
              <label>Rate totali</label>
              <input type="number" min="1" max="120" step="1" name="installment_total" value="<?= e($current('installment_total')) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <?php if (!empty($errors['installment_total'])): ?><span class="field-error"><?= e($errors['installment_total']) ?></span><?php endif; ?>
            </div>
          <?php else: ?>
            <div class="field" style="margin:0">
              <label>Rate totali</label>
              <input type="number" min="1" max="120" step="1" name="installment_total" value="<?= e($current('installment_total', 1)) ?>" <?= $paymentMethod === 'installments' ? 'required' : '' ?>>
              <p class="muted" style="margin:6px 0 0">Questa scadenza sarà salvata come <strong>rata 1</strong>.</p>
              <?php if (!empty($errors['installment_total'])): ?><span class="field-error"><?= e($errors['installment_total']) ?></span><?php endif; ?>
            </div>
            <div class="field" style="margin:0">
              <label>Cadenza rate</label>
              <select name="installment_cadence">
                <?php foreach (installment_cadences() as $value => $label): ?>
                  <option value="<?= e($value) ?>" <?= $cadence === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="muted" style="margin:6px 0 0">Le altre rate vengono create automaticamente.</p>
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
        <label>Colore</label>
        <input type="color" name="color" value="<?= e($current('color', '#C45C26')) ?>">
      </div>
      <div class="field field-span">
        <label>Note</label>
        <textarea name="description"><?= e($current('description')) ?></textarea>
      </div>
      <?php
        $remindValue = $current('remind_before_minutes', 0);
        $remindFieldId = 'deadline-remind';
        require __DIR__ . '/../partials/remind-before.php';
      ?>
    </div>
    <label class="switch">
      <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
      <span class="switch-ui" aria-hidden="true"></span>
      <span class="switch-label">Attiva</span>
    </label>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= (string) $current('shared_with_family', '0') === '1' ? 'checked' : '' ?>>
      Condividi con la famiglia
    </label>
    <label class="check">
      <input type="checkbox" name="alert_muted" value="1" <?= (string) $current('alert_muted', '0') === '1' ? 'checked' : '' ?>>
      Allarme disattivato
    </label>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Crea' ?></button>
  </form>
</section>
