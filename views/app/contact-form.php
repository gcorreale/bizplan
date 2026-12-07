<?php
$contact = $contact ?? null;
$editing = $contact !== null;
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $contact) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($contact !== null && array_key_exists($key, $contact) && $contact[$key] !== null) {
        return $contact[$key];
    }
    return $fallback;
};
$lat = (string) $current('latitude', '');
$lng = (string) $current('longitude', '');
$sharedOn = (string) $current('shared_with_family', '0') === '1';
$addressParts = \App\Services\AddressLookup::partsFromInput([
    'street' => (string) $current('address_street', ''),
    'number' => (string) $current('address_number', ''),
    'postal_code' => (string) $current('postal_code', ''),
    'city' => (string) $current('city', ''),
    'province' => (string) $current('province', ''),
    'q' => (string) $current('address', ''),
]);
if (
    $addressParts['street'] === ''
    && $addressParts['city'] === ''
    && $addressParts['postal_code'] === ''
    && trim((string) $current('address', '')) !== ''
) {
    $addressParts['street'] = trim((string) $current('address', ''));
}
$addressFormatted = \App\Services\AddressLookup::formatAddress($addressParts);
if ($addressFormatted === '') {
    $addressFormatted = trim((string) $current('address', ''));
}
?>
<section class="card">
  <p><a href="<?= $editing ? '/app/rubrica/' . (int) $contact['id'] : '/app/rubrica' ?>">← Indietro</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica contatto' : 'Nuovo contatto' ?></h2>
  </div>
  <?php if (!empty($isColleague)): ?>
    <p class="muted">Scheda collega dell'azienda: puoi aggiornare tutti i campi della Rubrica. Resta condivisa con i componenti.</p>
  <?php else: ?>
    <p class="muted">«Memorizza come» si compila da solo con nome e cognome; puoi cambiarlo. La posizione sulla mappa è facoltativa.</p>
  <?php endif; ?>

  <?php
  $attachments = is_array($attachments ?? null) ? $attachments : [];
  $storageUsed = (int) ($storageUsed ?? 0);
  $storageQuota = (int) ($storageQuota ?? 209715200);
  ?>
  <form class="form contact-form" method="post" action="<?= $editing ? '/app/rubrica/' . (int) $contact['id'] : '/app/rubrica' ?>" enctype="multipart/form-data" data-contact-form>
    <?= csrf_field() ?>
    <div class="grid-2 deadline-form-grid">
      <div class="field">
        <label for="contact-first">Nome</label>
        <input id="contact-first" name="first_name" maxlength="120" value="<?= e($current('first_name')) ?>" data-contact-first autocomplete="given-name">
      </div>
      <div class="field">
        <label for="contact-last">Cognome</label>
        <input id="contact-last" name="last_name" maxlength="120" value="<?= e($current('last_name')) ?>" data-contact-last autocomplete="family-name">
      </div>
      <div class="field field-span">
        <label for="contact-company">Ragione sociale</label>
        <input id="contact-company" name="company" maxlength="160" value="<?= e($current('company')) ?>" data-contact-company autocomplete="organization">
      </div>
      <div class="field field-span">
        <label for="contact-display">Memorizza come</label>
        <input id="contact-display" name="display_as" maxlength="200" value="<?= e($current('display_as')) ?>" data-contact-display autocomplete="nickname">
        <?php if (!empty($errors['display_as'])): ?><span class="field-error"><?= e($errors['display_as']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span">
        <label for="contact-job">Lavoro</label>
        <input id="contact-job" name="job_title" maxlength="160" value="<?= e($current('job_title')) ?>" autocomplete="organization-title">
      </div>
      <div class="field field-span">
        <label for="contact-street">Via / piazza</label>
        <input id="contact-street" name="address_street" maxlength="200" value="<?= e($addressParts['street']) ?>" data-contact-street autocomplete="address-line1" placeholder="Es. Via Roma">
      </div>
      <div class="field">
        <label for="contact-number">Civico</label>
        <input id="contact-number" name="address_number" maxlength="40" value="<?= e($addressParts['number']) ?>" data-contact-number autocomplete="address-line2" placeholder="Es. 12/A">
      </div>
      <div class="field">
        <label for="contact-cap">CAP</label>
        <input id="contact-cap" name="postal_code" maxlength="20" value="<?= e($addressParts['postal_code']) ?>" data-contact-cap autocomplete="postal-code" inputmode="numeric" placeholder="00100">
      </div>
      <div class="field">
        <label for="contact-city">Città</label>
        <input id="contact-city" name="city" maxlength="120" value="<?= e($addressParts['city']) ?>" data-contact-city autocomplete="address-level2">
      </div>
      <div class="field">
        <label for="contact-province">Provincia</label>
        <input id="contact-province" name="province" maxlength="10" value="<?= e($addressParts['province']) ?>" data-contact-province autocomplete="address-level1" placeholder="ES. RM">
      </div>
      <input type="hidden" name="address" value="<?= e($addressFormatted) ?>" data-contact-address>
      <div class="field field-span">
        <div class="contact-map-tools contact-address-tools">
          <button class="btn btn-ghost btn-sm" type="button" data-contact-geocode><?= icon('search', 'btn-icon') ?> Cerca indirizzo</button>
        </div>
        <p class="muted field-hint" data-contact-geocode-status role="status" aria-live="polite">Cerca con Nominatim (OpenStreetMap, Italia). Se non trova nulla puoi comunque compilare i campi e fissare il punto sulla mappa.</p>
      </div>
      <div class="field">
        <label for="contact-phone">Telefono</label>
        <input id="contact-phone" name="phone" maxlength="60" value="<?= e($current('phone')) ?>" inputmode="tel" autocomplete="tel">
      </div>
      <div class="field">
        <label for="contact-phone-other">Altro telefono</label>
        <input id="contact-phone-other" name="phone_other" maxlength="60" value="<?= e($current('phone_other')) ?>" inputmode="tel" autocomplete="tel">
      </div>
      <div class="field">
        <label for="contact-email">Email</label>
        <input id="contact-email" type="email" name="email" maxlength="190" value="<?= e($current('email')) ?>" autocomplete="email">
        <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="contact-pec">PEC</label>
        <input id="contact-pec" type="email" name="pec" maxlength="190" value="<?= e($current('pec')) ?>">
        <?php if (!empty($errors['pec'])): ?><span class="field-error"><?= e($errors['pec']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="contact-birth">Data di nascita</label>
        <input id="contact-birth" type="date" name="birth_date" value="<?= e((string) $current('birth_date')) ?>">
        <?php if (!empty($errors['birth_date'])): ?><span class="field-error"><?= e($errors['birth_date']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span">
        <label for="contact-notes">Note</label>
        <textarea id="contact-notes" name="notes" rows="3" maxlength="2000"><?= e($current('notes')) ?></textarea>
        <p class="muted field-hint">Queste note restano firmate a tuo nome. Sulla scheda del contatto anche l'azienda può aggiungere altre note.</p>
      </div>
      <div class="field field-span">
        <label>Posizione <span class="muted">(facoltativa)</span></label>
        <div class="contact-map-tools">
          <button class="btn btn-ghost btn-sm" type="button" data-contact-locate-me title="Geolocalizzazione del browser"><?= icon('map-pin', 'btn-icon') ?> Usa la mia posizione</button>
          <button class="btn btn-ghost btn-sm" type="button" data-contact-use-map-center title="Prende il centro attuale della mappa dopo lo spostamento">Usa posizione corrente sulla mappa</button>
          <button class="btn btn-primary btn-sm" type="button" data-contact-save-position>Salva posizione</button>
          <button class="btn btn-ghost btn-sm" type="button" data-contact-clear-map hidden>Rimuovi</button>
          <button class="btn btn-ghost btn-sm" type="button" data-contact-restore-map hidden>Ripristina</button>
        </div>
        <div
          class="contact-map"
          data-contact-map
          data-lat="<?= e($lat) ?>"
          data-lng="<?= e($lng) ?>"
        ></div>
        <input type="hidden" name="latitude" value="<?= e($lat) ?>" data-contact-lat>
        <input type="hidden" name="longitude" value="<?= e($lng) ?>" data-contact-lng>
        <?php if (!empty($errors['latitude'])): ?><span class="field-error"><?= e($errors['latitude']) ?></span><?php endif; ?>
        <p class="muted field-hint" data-contact-map-status role="status" aria-live="polite">Sposta la mappa o tocca per il pin, trascina il segnaposto. Poi «Salva posizione» per memorizzarla sul contatto. © OpenStreetMap</p>
        <p class="contact-map-coords muted" data-contact-map-coords hidden></p>
      </div>
      <?php if (empty($isColleague)): ?>
        <label class="check field-span">
          <input type="checkbox" name="shared_with_family" value="1" <?= $sharedOn ? 'checked' : '' ?>>
          Condividi con l'azienda
        </label>
      <?php else: ?>
        <input type="hidden" name="shared_with_family" value="1">
        <p class="muted field-span">Questa scheda collega resta sempre condivisa con l'azienda.</p>
      <?php endif; ?>
      <div class="field field-span">
        <label for="contact-files">Allegati</label>
        <div class="upload-dropzone" data-upload-form>
          <input
            class="upload-input"
            id="contact-files"
            type="file"
            name="attachments[]"
            accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif"
            multiple
            data-upload-input
          >
          <label class="upload-panel" for="contact-files" data-upload-panel>
            <span class="upload-icon"><?= icon('folder') ?></span>
            <strong>Trascina qui o clicca per scegliere</strong>
            <span
              class="muted"
              data-upload-hint
              data-upload-empty="PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno"
            >PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno</span>
          </label>
        </div>
        <p class="muted field-hint">Spazio file: <?= e(\App\Services\StorageQuota::formatBytes($storageUsed)) ?> / <?= e(\App\Services\StorageQuota::formatBytes($storageQuota)) ?></p>
      </div>
    </div>

    <?php if ($editing && $attachments !== []): ?>
      <h3 id="allegati">Allegati già presenti</h3>
      <ul class="board-att-list">
        <?php foreach ($attachments as $att): ?>
          <li class="board-att-row">
            <a href="<?= e((string) ($att['path'] ?? '#')) ?>" target="_blank" rel="noopener"><?= e((string) ($att['original_name'] ?? 'File')) ?></a>
            <form method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/allegati/<?= (int) $att['id'] ?>/elimina" data-confirm="Eliminare questo allegato?">
              <?= csrf_field() ?>
              <input type="hidden" name="from" value="modifica">
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Salva contatto' ?></button>
      <a class="btn btn-ghost" href="<?= $editing ? '/app/rubrica/' . (int) $contact['id'] : '/app/rubrica' ?>">Annulla</a>
    </div>
  </form>
</section>
<link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css?v=2">
<script src="/assets/vendor/leaflet/leaflet.js?v=2"></script>
