<?php
$job = is_array($job ?? null) ? $job : null;
$editing = $job !== null;
$contacts = is_array($contacts ?? null) ? $contacts : [];
$members = is_array($members ?? null) ? $members : [];
$current = static function (string $key, mixed $fallback = '') use ($job) {
    if ($job !== null && array_key_exists($key, $job) && $job[$key] !== null) {
        return $job[$key];
    }

    return $fallback;
};
?>
<section class="card">
  <p><a href="<?= $editing ? '/app/commesse/' . (int) $job['id'] : '/app/commesse' ?>">← Commesse</a></p>
  <h2><?= $editing ? 'Modifica commessa' : 'Nuova commessa' ?></h2>
  <form class="form" method="post" action="<?= $editing ? '/app/commesse/' . (int) $job['id'] : '/app/commesse' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Cliente</label>
        <input name="customer_name" maxlength="200" required value="<?= e((string) $current('customer_name')) ?>">
      </div>
      <div class="field">
        <label>Contatto in rubrica</label>
        <select name="contact_id">
          <option value="0">Nessuno</option>
          <?php foreach ($contacts as $contact): ?>
            <option value="<?= (int) $contact['id'] ?>" <?= (int) $current('contact_id', 0) === (int) $contact['id'] ? 'selected' : '' ?>><?= e((string) ($contact['display_as'] ?? $contact['company'] ?? '')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field field-span">
        <label>Indirizzo del cantiere</label>
        <input name="site_address" maxlength="500" value="<?= e((string) $current('site_address')) ?>">
      </div>
      <div class="field">
        <label>Stato</label>
        <select name="status">
          <?php foreach (\App\Models\Job::STATUSES as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= (string) $current('status', 'aperta') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Responsabile</label>
        <select name="responsible_user_id">
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>" <?= (int) $current('responsible_user_id', (int) ($authUser['id'] ?? 0)) === (int) $member['id'] ? 'selected' : '' ?>><?= e((string) $member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Data inizio</label>
        <input type="date" name="starts_on" value="<?= e((string) $current('starts_on')) ?>">
      </div>
      <div class="field">
        <label>Data fine</label>
        <input type="date" name="ends_on" value="<?= e((string) $current('ends_on')) ?>">
      </div>
    </div>
    <div class="field">
      <label>Note</label>
      <textarea name="notes" rows="3"><?= e((string) $current('notes')) ?></textarea>
    </div>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= (string) $current('shared_with_family', '1') === '1' ? 'checked' : '' ?>>
      Condividi con l’azienda
    </label>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit">Salva</button>
      <a class="btn btn-ghost" href="/app/commesse">Annulla</a>
    </div>
  </form>
</section>
