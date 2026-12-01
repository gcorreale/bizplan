<?php
$deadline = $deadline ?? null;
$backTo = (string) ($backTo ?? '/app/scadenze');
$old = is_array($old ?? null) ? $old : [];
$defaultDue = (string) ($old['due_on'] ?? ($deadline['due_on'] ?? date('Y-m-d')));
$paymentMethod = (string) ($deadline['payment_method'] ?? '');
$isInstallments = $paymentMethod === 'installments';
$installmentNumber = (string) ($old['installment_number'] ?? '1');
$installmentTotal = (string) ($old['installment_total'] ?? ($deadline['installment_total'] ?? '1'));
$cadence = (string) ($old['installment_cadence'] ?? 'monthly');
$amountMode = (string) ($old['amount_mode'] ?? 'repeat');
$createSeries = array_key_exists('create_series', $old)
    ? (string) $old['create_series'] === '1'
    : $isInstallments;
?>
<section class="card">
  <p><a href="<?= e($backTo) ?>">← Indietro</a></p>
  <h2>Duplica scadenza</h2>
  <p class="muted">Copia «<?= e((string) ($deadline['title'] ?? '')) ?>» su una nuova data<?= $isInstallments ? ', scegliendo rata, totale e cadenza' : '' ?>. La copia parte non completata.</p>
  <form class="form" method="post" action="/app/scadenze/<?= (int) ($deadline['id'] ?? 0) ?>/duplica">
    <?= csrf_field() ?>
    <?php if ($backTo !== '/app/scadenze'): ?>
      <input type="hidden" name="to" value="<?= e($backTo === '/app/avvenimenti' ? 'calendario' : $backTo) ?>">
    <?php endif; ?>
    <div class="grid-2 deadline-form-grid">
      <div class="field">
        <label for="deadline-dup-due">Nuova data scadenza<?= $isInstallments ? ' (prima rata)' : '' ?></label>
        <input id="deadline-dup-due" type="date" name="due_on" required value="<?= e($defaultDue) ?>">
        <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
      </div>
      <?php if ($isInstallments): ?>
        <div class="field">
          <label for="deadline-dup-number">Numero rata</label>
          <input id="deadline-dup-number" type="number" min="1" step="1" name="installment_number" value="<?= e($installmentNumber) ?>" required>
          <?php if (!empty($errors['installment_number'])): ?><span class="field-error"><?= e($errors['installment_number']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="deadline-dup-total">Rate totali</label>
          <input id="deadline-dup-total" type="number" min="1" max="200" step="1" name="installment_total" value="<?= e($installmentTotal) ?>" required>
          <?php if (!empty($errors['installment_total'])): ?><span class="field-error"><?= e($errors['installment_total']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="deadline-dup-cadence">Cadenza rate</label>
          <select id="deadline-dup-cadence" name="installment_cadence">
            <?php foreach (installment_cadences() as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $cadence === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="muted field-hint">Usata se crei tutta la serie di rate.</p>
          <?php if (!empty($errors['installment_cadence'])): ?><span class="field-error"><?= e($errors['installment_cadence']) ?></span><?php endif; ?>
        </div>
        <div class="field field-span" data-deadline-amount-mode>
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
        <div class="field field-span">
          <label class="check">
            <input type="checkbox" name="create_series" value="1" <?= $createSeries ? 'checked' : '' ?>>
            Crea tutte le rate successive con la cadenza scelta
          </label>
          <p class="muted field-hint">Se disattivi, viene creata solo la singola rata indicata.</p>
        </div>
      <?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('copy', 'btn-icon') ?> Duplica</button>
  </form>
</section>
