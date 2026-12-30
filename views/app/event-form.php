<?php
$event = $event ?? null;
$duplicating = !empty($duplicating);
$sourceAttachments = (int) ($sourceAttachments ?? 0);
$start = '';
if (!empty($event['start_at'])) {
    $stamp = strtotime((string) $event['start_at']);
    $start = $stamp ? date('Y-m-d\TH:i', $stamp) : '';
}
$end = '';
if (!empty($event['end_at'])) {
    $stamp = strtotime((string) $event['end_at']);
    $end = $stamp ? date('Y-m-d\TH:i', $stamp) : '';
}
$currentUserId = (int) ($authUser['id'] ?? 0);
$people = $people ?? [];
$hasOld = ($old ?? []) !== [];
$selectedPerson = (int) ($hasOld ? ($old['interested_user_id'] ?? 0) : ($event['interested_user_id'] ?? 0));
if ($selectedPerson < 1) {
    $selectedPerson = $currentUserId;
}
$sharedOn = $hasOld
    ? !empty($old['shared_with_family'])
    : (int) ($event['shared_with_family'] ?? 0) === 1;
$personFieldId = $duplicating ? 'dup-interested' : 'edit-interested';
$shareFieldId = $duplicating ? 'dup-share' : 'edit-share';
$returnVista = (string) ($returnVista ?? 'griglia');
if (!in_array($returnVista, ['griglia', 'elenco', 'settimanale'], true)) {
    $returnVista = 'griglia';
}
$returnSettimana = (string) ($returnSettimana ?? '');
$attachments = is_array($attachments ?? null) ? $attachments : [];
$canEditEvent = !empty($canEditEvent ?? true);
$readOnly = !$duplicating && !$canEditEvent;
$backQuery = ['chi' => 'io'];
if ($returnVista !== 'griglia') {
    $backQuery['vista'] = $returnVista;
}
if ($returnVista === 'settimanale' && $returnSettimana !== '') {
    $backQuery['settimana'] = $returnSettimana;
    $backQuery['year'] = (int) substr($returnSettimana, 0, 4);
    $backQuery['month'] = (int) substr($returnSettimana, 5, 2);
}
if (!empty($event['start_at'])) {
    $backWhen = strtotime((string) $event['start_at']) ?: time();
    $backQuery['year'] = $backQuery['year'] ?? (int) date('Y', $backWhen);
    $backQuery['month'] = $backQuery['month'] ?? (int) date('n', $backWhen);
    $backQuery['day'] = (int) date('j', $backWhen);
}
$startValue = (string) ($old['start_at'] ?? $start);
$endValue = (string) ($old['end_at'] ?? $end);
$startValue = str_replace(' ', 'T', $startValue);
$endValue = str_replace(' ', 'T', $endValue);
if ($duplicating) {
    $formTitle = 'Duplica evento';
    $formAction = '/app/avvenimenti/' . (int) ($event['id'] ?? 0) . '/duplica';
    $submitLabel = 'Crea duplicato';
} else {
    $formTitle = $readOnly ? 'Dettaglio avvenimento' : 'Modifica avvenimento';
    $formAction = '/app/avvenimenti/' . (int) ($event['id'] ?? 0);
    $submitLabel = 'Salva';
}
$costFieldId = $duplicating ? 'dup-cost-center' : 'edit-cost-center';
$remindFieldId = $duplicating ? 'dup-remind' : 'edit-remind';
?>
<section class="card">
  <p><a href="/app/avvenimenti?<?= e(http_build_query($backQuery)) ?>">← Calendario</a></p>
  <h2><?= e($formTitle) ?></h2>
  <?php if ($duplicating): ?>
    <p class="muted">Modifica pure tutti i campi: verrà creato un nuovo avvenimento. L'originale non cambia.<?php if ($sourceAttachments > 0): ?> Gli allegati dell'originale (<?= $sourceAttachments ?>) non vengono copiati: se servono, caricali qui sotto.<?php endif; ?></p>
  <?php endif; ?>
  <form class="form" method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data"<?= $readOnly ? ' onsubmit="return false;"' : '' ?>>
    <?= csrf_field() ?>
    <?php if ($returnVista !== 'griglia'): ?>
      <input type="hidden" name="vista" value="<?= e($returnVista) ?>">
    <?php endif; ?>
    <?php if ($returnVista === 'settimanale' && $returnSettimana !== ''): ?>
      <input type="hidden" name="settimana" value="<?= e($returnSettimana) ?>">
    <?php endif; ?>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required maxlength="<?= (int) \App\Models\Event::TITLE_MAX ?>" value="<?= e($old['title'] ?? ($event['title'] ?? '')) ?>"<?= $readOnly ? ' readonly' : '' ?>></div>
      <div class="field"><label>Luogo</label><input name="location" value="<?= e($old['location'] ?? ($event['location'] ?? '')) ?>"<?= $readOnly ? ' readonly' : '' ?>></div>
      <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required value="<?= e($startValue) ?>"></div>
      <div class="field"><label>Fine</label><input type="datetime-local" name="end_at" value="<?= e($endValue) ?>"></div>
      <?php require __DIR__ . '/../partials/event-person.php'; ?>
      <div class="field"><label>Colore</label><input type="color" name="color" value="<?= e($old['color'] ?? ($event['color'] ?? '#1F5C45')) ?>"></div>
      <div class="field"><label><input type="checkbox" name="all_day" <?= !empty($old['all_day']) || (!$hasOld && (int) ($event['all_day'] ?? 0) === 1) ? 'checked' : '' ?>> Tutto il giorno</label></div>
      <div class="field"><label for="<?= e($costFieldId) ?>">Centro di costo</label><input id="<?= e($costFieldId) ?>" name="cost_center" maxlength="120" value="<?= e($old['cost_center'] ?? ($event['cost_center'] ?? '')) ?>" placeholder="Es. sede, progetto, reparto…"></div>
      <?php
        $jobSelected = (int) ($old['job_id'] ?? ($event['job_id'] ?? 0));
        $jobFieldId = $duplicating ? 'dup-job-id' : 'edit-job-id';
        require __DIR__ . '/../partials/job-select.php';
      ?>
      <div class="field field-span"><label>Note</label><textarea name="description"<?= $readOnly ? ' readonly' : '' ?>><?= e($old['description'] ?? ($event['description'] ?? '')) ?></textarea></div>
      <?php
        $urlFieldId = $duplicating ? 'dup-url' : 'edit-url';
        $urlValue = (string) ($hasOld ? ($old['url'] ?? '') : ($event['url'] ?? ''));
        $urlReadOnly = $readOnly;
        $urlError = (string) ((is_array($errors ?? null) ? ($errors['url'] ?? '') : ''));
        require __DIR__ . '/../partials/record-url.php';
      ?>
      <?php
        $remindState = event_remind_form_state(is_array($old ?? null) ? $old : [], is_array($event) ? $event : null, $hasOld);
        $remindValue = $remindState['remindValue'];
        $remindFrom = $remindState['remindFrom'];
        $remindTo = $remindState['remindTo'];
        $remindAllDay = $remindState['remindAllDay'];
        $remindAllowRange = true;
        $showRemindAllDay = true;
        require __DIR__ . '/../partials/remind-before.php';
      ?>
      <?php
        $attachmentInputId = $duplicating ? 'dup-event-attachments' : 'edit-event-attachments';
        $attachmentCanEdit = !$readOnly;
        $eventIdForAtt = $duplicating ? 0 : (int) ($event['id'] ?? 0);
        $attachmentHref = $eventIdForAtt > 0
            ? static fn (array $file): string => '/app/avvenimenti/' . $eventIdForAtt . '/allegati/' . (int) ($file['id'] ?? 0)
            : null;
        require __DIR__ . '/../partials/record-attachments.php';
      ?>
    </div>
    <?php if (!$readOnly): ?>
      <button class="btn btn-primary" type="submit"><?= icon($duplicating ? 'copy' : 'check', 'btn-icon') ?> <?= e($submitLabel) ?></button>
    <?php else: ?>
      <p class="muted">Hai solo permesso di visualizzazione su questo avvenimento condiviso.</p>
    <?php endif; ?>
  </form>
</section>
