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
$mailingOn = (string) $current('is_mailing_address', '1') === '1';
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
$fileAsMode = (string) $current('file_as_mode', 'last_first');
$fileAsModes = \App\Models\Contact::fileAsModes();
if (!isset($fileAsModes[$fileAsMode])) {
    $fileAsMode = 'last_first';
}
$fileAsOptions = \App\Models\Contact::fileAsOptionLabels(
    (string) $current('first_name'),
    (string) $current('last_name'),
    (string) $current('company')
);
$displayPreview = (string) $current('display_as');
if ($displayPreview === '' || $fileAsMode !== 'custom') {
    $displayPreview = \App\Models\Contact::computeDisplayAs(
        $fileAsMode,
        (string) $current('first_name'),
        (string) $current('last_name'),
        (string) $current('company'),
        (string) $current('display_as')
    );
}
$nameTogether = trim(trim((string) $current('first_name')) . ' ' . trim((string) $current('last_name')));
$phoneTypes = \App\Models\Contact::phoneTypeLabels();
$addressTypes = \App\Models\Contact::addressTypes();
$addressType = (string) $current('address_type', 'business');
if (!isset($addressTypes[$addressType])) {
    $addressType = 'business';
}
$phoneRows = \App\Models\Contact::phoneRows([
    'phone' => (string) $current('phone'),
    'phone_other' => (string) $current('phone_other'),
    'phone_business' => (string) $current('phone_business'),
    'phone_home' => (string) $current('phone_home'),
    'phone_business_fax' => (string) $current('phone_business_fax'),
    'phone_mobile' => (string) $current('phone_mobile'),
    'phone_row1_type' => (string) $current('phone_row1_type', 'business'),
    'phone_row2_type' => (string) $current('phone_row2_type', 'home'),
    'phone_row3_type' => (string) $current('phone_row3_type', 'business_fax'),
    'phone_row4_type' => (string) $current('phone_row4_type', 'mobile'),
]);
if (isset($old['phone_rows']) && is_array($old['phone_rows'])) {
    $phoneRows = [];
    foreach (array_values($old['phone_rows']) as $i => $row) {
        if ($i > 3 || !is_array($row)) {
            continue;
        }
        $type = (string) ($row['type'] ?? 'business');
        if (!isset($phoneTypes[$type])) {
            $type = 'business';
        }
        $phoneRows[] = ['type' => $type, 'value' => (string) ($row['value'] ?? '')];
    }
    while (count($phoneRows) < 4) {
        $phoneRows[] = ['type' => ['business', 'home', 'business_fax', 'mobile'][count($phoneRows)], 'value' => ''];
    }
}
$photoUrl = '';
if ($editing) {
    $photoUrl = \App\Models\Contact::photoUrl(is_array($contact) ? $contact : []);
}
if (array_key_exists('photo_path', $old) && is_string($old['photo_path'])) {
    $photoUrl = str_starts_with($old['photo_path'], '/uploads/') ? $old['photo_path'] : $photoUrl;
}
$emailSlot = (string) ($old['email_slot'] ?? '1');
if (!in_array($emailSlot, ['1', '2', '3'], true)) {
    $emailSlot = '1';
}
$attachments = is_array($attachments ?? null) ? $attachments : [];
$storageUsed = (int) ($storageUsed ?? 0);
$storageQuota = (int) ($storageQuota ?? 209715200);
$nameTitles = ['', 'Sig.', 'Sig.ra', 'Dott.', 'Dott.ssa', 'Ing.', 'Avv.', 'Prof.', 'Prof.ssa', 'Geom.', 'Rag.'];
?>
<section class="card">
  <p><a href="<?= $editing ? '/app/rubrica/' . (int) $contact['id'] : '/app/rubrica' ?>">← Indietro</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica contatto' : 'Nuovo contatto' ?></h2>
  </div>
  <?php if (!empty($isColleague)): ?>
    <p class="muted">Scheda collega dell'azienda: puoi aggiornare tutti i campi della Rubrica. Resta condivisa con i componenti.</p>
  <?php else: ?>
    <p class="muted">Scheda stile Outlook: Nome e Cognome separati; «Memorizza come» decide come compare in elenco.</p>
  <?php endif; ?>

  <form class="form contact-form contact-outlook-form" method="post" action="<?= $editing ? '/app/rubrica/' . (int) $contact['id'] : '/app/rubrica' ?>" enctype="multipart/form-data" data-contact-form>
    <?= csrf_field() ?>

    <div class="contact-outlook-panel contact-outlook-top">
      <div class="contact-outlook-identity">
        <div class="contact-outlook-row contact-outlook-row-title">
          <label class="contact-outlook-label" for="contact-title">Titolo</label>
          <select id="contact-title" class="contact-title-select" name="name_title" data-contact-title>
            <?php foreach ($nameTitles as $titleOpt): ?>
              <option value="<?= e($titleOpt) ?>" <?= (string) $current('name_title') === $titleOpt ? 'selected' : '' ?>><?= e($titleOpt !== '' ? $titleOpt : '—') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-first">Nome</label>
          <input id="contact-first" name="first_name" maxlength="120" value="<?= e($current('first_name')) ?>" data-contact-first autocomplete="given-name">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-last">Cognome</label>
          <input id="contact-last" name="last_name" maxlength="120" value="<?= e($current('last_name')) ?>" data-contact-last autocomplete="family-name">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-middle">Secondo nome</label>
          <input id="contact-middle" name="middle_name" maxlength="120" value="<?= e($current('middle_name')) ?>" data-contact-middle autocomplete="additional-name">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-company">Società</label>
          <input id="contact-company" name="company" maxlength="160" value="<?= e($current('company')) ?>" data-contact-company autocomplete="organization">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-job">Posizione</label>
          <input id="contact-job" name="job_title" maxlength="160" value="<?= e($current('job_title')) ?>" autocomplete="organization-title">
        </div>
        <div class="contact-outlook-row contact-outlook-row-top">
          <label class="contact-outlook-label" for="contact-file-as">Memorizza come</label>
          <div class="contact-outlook-control contact-file-as-block">
            <select id="contact-file-as" name="file_as_mode" data-contact-file-as-mode aria-describedby="contact-file-as-preview">
              <?php foreach ($fileAsOptions as $mode => $label): ?>
                <option value="<?= e($mode) ?>" <?= $fileAsMode === $mode ? 'selected' : '' ?> data-file-as-base="<?= e($fileAsModes[$mode] ?? $mode) ?>"><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <input id="contact-display" name="display_as" maxlength="200" value="<?= e($displayPreview) ?>" data-contact-display autocomplete="nickname" <?= $fileAsMode === 'custom' ? '' : 'readonly' ?> title="Valore memorizzato in rubrica">
            <p class="contact-file-as-preview muted" id="contact-file-as-preview" data-contact-file-as-preview role="status" aria-live="polite">
              In rubrica: <strong data-contact-file-as-value><?= e($displayPreview !== '' ? $displayPreview : '—') ?></strong>
              <span class="contact-name-together" data-contact-name-together><?= $nameTogether !== '' ? ' · Nome e cognome: ' . e($nameTogether) : '' ?></span>
            </p>
            <?php if (!empty($errors['display_as'])): ?><span class="field-error"><?= e($errors['display_as']) ?></span><?php endif; ?>
          </div>
        </div>
      </div>
      <div class="contact-outlook-photo" data-contact-photo>
        <?php if ($photoUrl !== ''): ?>
          <img class="contact-photo-preview" src="<?= e($photoUrl) ?>" alt="" data-contact-photo-preview>
        <?php else: ?>
          <div class="contact-photo-placeholder" data-contact-photo-placeholder aria-hidden="true"><?= icon('user') ?></div>
          <img class="contact-photo-preview" src="" alt="" data-contact-photo-preview hidden>
        <?php endif; ?>
        <input id="contact-photo" class="contact-photo-input" type="file" name="photo" accept="image/png,image/jpeg,image/webp" data-contact-photo-input tabindex="-1" aria-hidden="true">
        <label class="btn btn-ghost btn-sm contact-photo-btn" for="contact-photo"><?= $photoUrl !== '' ? 'Cambia foto' : 'Carica foto' ?></label>
        <?php if ($photoUrl !== ''): ?>
          <label class="check contact-photo-remove"><input type="checkbox" name="remove_photo" value="1"> Rimuovi</label>
        <?php endif; ?>
      </div>
    </div>

    <div class="contact-outlook-mid">
      <fieldset class="contact-outlook-panel contact-outlook-section">
        <legend>Internet</legend>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-email-slot">Posta elettronica</label>
          <div class="contact-outlook-control contact-email-wrap">
            <select id="contact-email-slot" data-contact-email-slot aria-label="Tipo email">
              <option value="1" <?= $emailSlot === '1' ? 'selected' : '' ?>>Email</option>
              <option value="2" <?= $emailSlot === '2' ? 'selected' : '' ?>>Email 2</option>
              <option value="3" <?= $emailSlot === '3' ? 'selected' : '' ?>>Email 3</option>
            </select>
            <input id="contact-email-visible" type="email" maxlength="190" value="<?= e($emailSlot === '2' ? $current('email2', $current('pec')) : ($emailSlot === '3' ? $current('email3') : $current('email'))) ?>" data-contact-email-visible autocomplete="email">
            <input type="hidden" name="email" value="<?= e($current('email')) ?>" data-contact-email-1>
            <input type="hidden" name="email2" value="<?= e($current('email2', $current('pec'))) ?>" data-contact-email-2>
            <input type="hidden" name="email3" value="<?= e($current('email3')) ?>" data-contact-email-3>
            <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
            <?php if (!empty($errors['pec'])): ?><span class="field-error"><?= e($errors['pec']) ?></span><?php endif; ?>
          </div>
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-email-display">Visualizza come</label>
          <input id="contact-email-display" name="email_display" maxlength="200" value="<?= e($current('email_display')) ?>" data-contact-email-display>
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-website">Indirizzo pagina Web</label>
          <input id="contact-website" name="website" maxlength="255" value="<?= e($current('website')) ?>" inputmode="url" placeholder="https://">
          <?php if (!empty($errors['website'])): ?><span class="field-error"><?= e($errors['website']) ?></span><?php endif; ?>
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-im">Indirizzo IM</label>
          <input id="contact-im" name="im_address" maxlength="190" value="<?= e($current('im_address')) ?>">
        </div>
      </fieldset>

      <fieldset class="contact-outlook-panel contact-outlook-section">
        <legend>Numeri di telefono</legend>
        <div class="contact-phone-stack">
          <?php foreach ($phoneRows as $idx => $row): ?>
            <div class="contact-outlook-row contact-phone-row" data-contact-phone-row>
              <label class="contact-outlook-label" for="contact-phone-type-<?= (int) $idx ?>">
                <select id="contact-phone-type-<?= (int) $idx ?>" name="phone_rows[<?= (int) $idx ?>][type]" data-contact-phone-type aria-label="Tipo telefono <?= (int) $idx + 1 ?>">
                  <?php foreach ($phoneTypes as $type => $label): ?>
                    <option value="<?= e($type) ?>" <?= $row['type'] === $type ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <input name="phone_rows[<?= (int) $idx ?>][value]" maxlength="60" value="<?= e($row['value']) ?>" inputmode="tel" data-contact-phone-value autocomplete="tel">
            </div>
          <?php endforeach; ?>
        </div>
      </fieldset>
    </div>

    <fieldset class="contact-outlook-panel contact-outlook-section">
      <legend>Dati fiscali</legend>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-subject">Tipo soggetto</label>
        <select id="contact-subject" name="subject_type">
          <?php
            $subjectType = (string) $current('subject_type', 'company');
            foreach (['company' => 'Azienda', 'private' => 'Privato', 'pa' => 'Pubblica amministrazione'] as $value => $label):
          ?>
            <option value="<?= e($value) ?>" <?= $subjectType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-vat">Partita IVA</label>
        <input id="contact-vat" name="vat_number" maxlength="28" value="<?= e((string) $current('vat_number')) ?>">
        <?php if (!empty($errors['vat_number'])): ?><span class="field-error"><?= e($errors['vat_number']) ?></span><?php endif; ?>
      </div>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-cf">Codice fiscale</label>
        <input id="contact-cf" name="tax_code" maxlength="16" value="<?= e((string) $current('tax_code')) ?>">
        <?php if (!empty($errors['tax_code'])): ?><span class="field-error"><?= e($errors['tax_code']) ?></span><?php endif; ?>
      </div>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-sdi">Codice destinatario SDI</label>
        <input id="contact-sdi" name="sdi_code" maxlength="7" value="<?= e((string) $current('sdi_code')) ?>" placeholder="0000000">
      </div>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-country">Nazione</label>
        <input id="contact-country" name="country" maxlength="2" value="<?= e((string) $current('country', 'IT')) ?>">
      </div>
    </fieldset>

    <fieldset class="contact-outlook-panel contact-outlook-section">
      <legend>Indirizzi</legend>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-address-type">Tipo</label>
        <div class="contact-outlook-control contact-address-type-wrap">
          <select id="contact-address-type" name="address_type">
            <?php foreach ($addressTypes as $type => $label): ?>
              <option value="<?= e($type) ?>" <?= $addressType === $type ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="check"><input type="checkbox" name="is_mailing_address" value="1" <?= $mailingOn ? 'checked' : '' ?>> Indirizzo postale</label>
        </div>
      </div>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-street">Via / piazza</label>
        <input id="contact-street" name="address_street" maxlength="200" value="<?= e($addressParts['street']) ?>" data-contact-street autocomplete="address-line1" placeholder="Es. Via Roma">
      </div>
      <div class="contact-address-grid">
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-number">Civico</label>
          <input id="contact-number" name="address_number" maxlength="40" value="<?= e($addressParts['number']) ?>" data-contact-number autocomplete="address-line2" placeholder="Es. 12/A">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-cap">CAP</label>
          <input id="contact-cap" name="postal_code" maxlength="20" value="<?= e($addressParts['postal_code']) ?>" data-contact-cap autocomplete="postal-code" inputmode="numeric" placeholder="00100">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-city">Città</label>
          <input id="contact-city" name="city" maxlength="120" value="<?= e($addressParts['city']) ?>" data-contact-city autocomplete="address-level2">
        </div>
        <div class="contact-outlook-row">
          <label class="contact-outlook-label" for="contact-province">Provincia</label>
          <input id="contact-province" name="province" maxlength="10" value="<?= e($addressParts['province']) ?>" data-contact-province autocomplete="address-level1" placeholder="ES. RM">
        </div>
      </div>
      <input type="hidden" name="address" value="<?= e($addressFormatted) ?>" data-contact-address>
      <div class="contact-map-tools contact-address-tools">
        <button class="btn btn-ghost btn-sm" type="button" data-contact-geocode><?= icon('search', 'btn-icon') ?> Cerca indirizzo</button>
      </div>
      <p class="muted field-hint" data-contact-geocode-status role="status" aria-live="polite">Cerca con Nominatim (OpenStreetMap, Italia). Se non trova nulla puoi comunque compilare i campi e fissare il punto sulla mappa.</p>
      <div class="contact-outlook-row contact-outlook-row-top">
        <span class="contact-outlook-label">Mappa <span class="muted">(facoltativa)</span></span>
        <div class="contact-outlook-control">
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
          <p class="muted field-hint" data-contact-map-status role="status" aria-live="polite">Sposta la mappa o tocca per il pin, trascina il segnaposto. Poi «Salva posizione». © OpenStreetMap</p>
          <p class="contact-map-coords muted" data-contact-map-coords hidden></p>
        </div>
      </div>
    </fieldset>

    <fieldset class="contact-outlook-panel contact-outlook-section">
      <legend>Note</legend>
      <div class="contact-outlook-row">
        <label class="contact-outlook-label" for="contact-birth">Data di nascita</label>
        <input id="contact-birth" type="date" name="birth_date" value="<?= e((string) $current('birth_date')) ?>">
        <?php if (!empty($errors['birth_date'])): ?><span class="field-error"><?= e($errors['birth_date']) ?></span><?php endif; ?>
      </div>
      <div class="contact-outlook-row contact-outlook-row-top">
        <label class="contact-outlook-label" for="contact-notes">Note</label>
        <textarea id="contact-notes" name="notes" rows="4" maxlength="2000"><?= e($current('notes')) ?></textarea>
      </div>
      <p class="muted field-hint">Queste note restano firmate a tuo nome. Sulla scheda del contatto anche l'azienda può aggiungere altre note.</p>
      <?php if (empty($isColleague)): ?>
        <label class="check">
          <input type="checkbox" name="shared_with_family" value="1" <?= $sharedOn ? 'checked' : '' ?>>
          Condividi con l'azienda
        </label>
      <?php else: ?>
        <input type="hidden" name="shared_with_family" value="1">
        <p class="muted">Questa scheda collega resta sempre condivisa con l'azienda.</p>
      <?php endif; ?>
      <div class="contact-outlook-row contact-outlook-row-top">
        <label class="contact-outlook-label" for="contact-files">Allegati</label>
        <div class="contact-outlook-control">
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
    </fieldset>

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
