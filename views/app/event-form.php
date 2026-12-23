<?php
$event = $event ?? null;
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
$personFieldId = 'edit-interested';
$shareFieldId = 'edit-share';
$returnVista = (string) ($returnVista ?? 'griglia');
if (!in_array($returnVista, ['griglia', 'elenco', 'settimanale'], true)) {
    $returnVista = 'griglia';
}
$returnSettimana = (string) ($returnSettimana ?? '');
$attachments = is_array($attachments ?? null) ? $attachments : [];
$canEditEvent = !empty($canEditEvent ?? true);
$readOnly = !$canEditEvent;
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
?>
<section class="card">
  <p><a href="/app/avvenimenti?<?= e(http_build_query($backQuery)) ?>">← Calendario</a></p>
  <h2><?= $readOnly ? 'Dettaglio avvenimento' : 'Modifica avvenimento' ?></h2>
  <form class="form" method="post" action="/app/avvenimenti/<?= (int) ($event['id'] ?? 0) ?>" enctype="multipart/form-data"<?= $readOnly ? ' onsubmit="return false;"' : '' ?>>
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
      <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required value="<?= e($old['start_at'] ?? $start) ?>"></div>
      <div class="field"><label>Fine</label><input type="datetime-local" name="end_at" value="<?= e($old['end_at'] ?? $end) ?>"></div>
      <?php require __DIR__ . '/../partials/event-person.php'; ?>
      <div class="field"><label>Colore</label><input type="color" name="color" value="<?= e($old['color'] ?? ($event['color'] ?? '#1F5C45')) ?>"></div>
      <div class="field"><label><input type="checkbox" name="all_day" <?= !empty($old['all_day']) || (int) ($event['all_day'] ?? 0) === 1 ? 'checked' : '' ?>> Tutto il giorno</label></div>
      <div class="field"><label for="edit-cost-center">Centro di costo</label><input id="edit-cost-center" name="cost_center" maxlength="120" value="<?= e($old['cost_center'] ?? ($event['cost_center'] ?? '')) ?>" placeholder="Es. sede, progetto, reparto…"></div>
      <div class="field field-span"><label>Note</label><textarea name="description"<?= $readOnly ? ' readonly' : '' ?>><?= e($old['description'] ?? ($event['description'] ?? '')) ?></textarea></div>
      <?php
        $remindValue = $hasOld ? ($old['remind_before_minutes'] ?? 0) : ($event['remind_before_minutes'] ?? 0);
        $remindFieldId = 'edit-remind';
        require __DIR__ . '/../partials/remind-before.php';
      ?>
      <?php
        $attachmentInputId = 'edit-event-attachments';
        $attachmentCanEdit = !$readOnly;
        $eventIdForAtt = (int) ($event['id'] ?? 0);
        $attachmentHref = $eventIdForAtt > 0
            ? static fn (array $file): string => '/app/avvenimenti/' . $eventIdForAtt . '/allegati/' . (int) ($file['id'] ?? 0)
            : null;
        require __DIR__ . '/../partials/record-attachments.php';
      ?>
    </div>
    <?php if (!$readOnly): ?>
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
    <?php else: ?>
      <p class="muted">Hai solo permesso di visualizzazione su questo avvenimento condiviso.</p>
    <?php endif; ?>
  </form>
</section>
