<?php
$people = $people ?? [];
$currentUserId = (int) ($currentUserId ?? 0);
$selectedPerson = (int) ($selectedPerson ?? $currentUserId);
$sharedOn = !empty($sharedOn);
$personFieldId = (string) ($personFieldId ?? 'interested-user');
$shareFieldId = (string) ($shareFieldId ?? 'share-event');
$me = null;
$others = [];
foreach ($people as $person) {
    if ((int) $person['id'] === $currentUserId) {
        $me = $person;
        continue;
    }
    $others[] = $person;
}
if ($selectedPerson < 1) {
    $selectedPerson = $currentUserId;
}
?>
<div class="field">
  <label for="<?= e($personFieldId) ?>">Persona interessata</label>
  <select id="<?= e($personFieldId) ?>" name="interested_user_id">
    <option value="<?= (int) ($me['id'] ?? $currentUserId) ?>" <?= $selectedPerson === (int) ($me['id'] ?? $currentUserId) ? 'selected' : '' ?>>Io</option>
    <?php foreach ($others as $person): ?>
      <option value="<?= (int) $person['id'] ?>" <?= $selectedPerson === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($others === []): ?>
    <p class="muted">Gli altri componenti comparono qui dopo che accettano l'invito in Famiglia.</p>
  <?php endif; ?>
</div>
<div class="field">
  <label class="check" for="<?= e($shareFieldId) ?>">
    <input id="<?= e($shareFieldId) ?>" type="checkbox" name="shared_with_family" value="1" <?= $sharedOn ? 'checked' : '' ?>>
    Condividi avvenimento con la famiglia
  </label>
</div>
