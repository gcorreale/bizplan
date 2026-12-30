<?php
$contact = is_array($contact ?? null) ? $contact : [];
$notes = is_array($notes ?? null) ? $notes : [];
$canEdit = !empty($canEdit);
$isColleague = !empty($isColleague);
$canWriteNotes = !empty($canWriteNotes);
$currentUserId = (int) ($currentUserId ?? 0);
$errors = is_array($errors ?? null) ? $errors : [];
$old = is_array($old ?? null) ? $old : [];
$label = (string) ($contact['display_as'] !== '' ? $contact['display_as'] : ($contact['company'] ?: trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''))));
$fullName = \App\Models\Contact::fullName($contact);
$phoneRows = \App\Models\Contact::phoneRows($contact);
$phoneTypes = \App\Models\Contact::phoneTypeLabels();
$addressTypes = \App\Models\Contact::addressTypes();
$fileAsModes = \App\Models\Contact::fileAsModes();
$fileAsMode = (string) ($contact['file_as_mode'] ?? 'last_first');
$addressType = (string) ($contact['address_type'] ?? 'business');
$email = (string) ($contact['email'] ?? '');
$email2 = trim((string) ($contact['email2'] ?? '')) !== '' ? (string) $contact['email2'] : (string) ($contact['pec'] ?? '');
$email3 = (string) ($contact['email3'] ?? '');
$pec = (string) ($contact['pec'] ?? '');
$ownerName = (string) ($contact['owner_name'] ?? 'Familiare');
$ownerNote = trim((string) ($contact['notes'] ?? ''));
$lat = $contact['latitude'] ?? null;
$lng = $contact['longitude'] ?? null;
$hasPos = $lat !== null && $lat !== '' && $lng !== null && $lng !== '';
$latStr = $hasPos ? (string) $lat : '';
$lngStr = $hasPos ? (string) $lng : '';
$coordQuery = $hasPos ? rawurlencode($latStr . ',' . $lngStr) : '';
$placeLabel = rawurlencode($label !== '' ? $label : 'Destinazione');
$mapUrl = $hasPos
    ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode($latStr) . '&mlon=' . rawurlencode($lngStr) . '#map=16/' . rawurlencode($latStr) . '/' . rawurlencode($lngStr)
    : '';
$googleNavUrl = $hasPos
    ? 'https://www.google.com/maps/dir/?api=1&destination=' . $coordQuery . '&travelmode=driving'
    : '';
$appleNavUrl = $hasPos
    ? 'https://maps.apple.com/?daddr=' . $coordQuery . '&q=' . $placeLabel . '&dirflg=d'
    : '';
$wazeNavUrl = $hasPos
    ? 'https://waze.com/ul?ll=' . rawurlencode($latStr) . '%2C' . rawurlencode($lngStr) . '&navigate=yes'
    : '';
$geoNavUrl = $hasPos
    ? 'geo:' . $latStr . ',' . $lngStr . '?q=' . $coordQuery . '(' . $placeLabel . ')'
    : '';
$hasThread = $ownerNote !== '' || $notes !== [];
$showBirthdays = !empty($showBirthdays);
$birthLabel = $showBirthdays ? \App\Models\Contact::birthDayLabel($contact) : '';
$birthFull = \App\Models\Contact::birthDateOf($contact);
$isBirthday = $showBirthdays && \App\Models\Contact::isBirthdayToday($contact);
$attachments = is_array($attachments ?? null) ? $attachments : [];
$storageUsed = (int) ($storageUsed ?? 0);
$storageQuota = (int) ($storageQuota ?? 209715200);
$photoUrl = \App\Models\Contact::photoUrl($contact);
$website = trim((string) ($contact['website'] ?? ''));
$imAddress = trim((string) ($contact['im_address'] ?? ''));
$emailDisplay = trim((string) ($contact['email_display'] ?? ''));
$websiteHref = $website !== '' ? (preg_match('#^https?://#i', $website) ? $website : 'https://' . $website) : '';
?>
<section class="card contact-outlook-show">
  <p><a href="/app/rubrica">← Rubrica</a></p>
  <div class="section-head">
    <div>
      <h2>
        <?= e($label !== '' ? $label : 'Contatto') ?>
        <?php if ($birthLabel !== ''): ?>
          <span class="birthday-chip<?= $isBirthday ? ' is-today' : '' ?>" title="<?= $isBirthday ? 'Compleanno oggi' : 'Compleanno' ?>">
            <?= icon('cake', 'btn-icon') ?><?= e($birthLabel) ?>
          </span>
        <?php endif; ?>
      </h2>
      <?php $nameTogether = \App\Models\Contact::givenAndFamily($contact); ?>
      <?php if ($nameTogether !== ''): ?>
        <p class="contact-show-name-line" data-contact-show-name-together><?= e($nameTogether) ?></p>
      <?php endif; ?>
      <?php if ($isColleague): ?>
        <p class="muted">Collega dell'azienda · scheda Rubrica condivisa</p>
      <?php elseif ((int) ($contact['shared_with_family'] ?? 0) === 1): ?>
        <p class="muted">Condiviso con l'azienda<?= !$canEdit ? ' · Rubrica di ' . e($ownerName) : '' ?></p>
      <?php elseif (!$canEdit): ?>
        <p class="muted">Rubrica di <?= e($ownerName) ?></p>
      <?php endif; ?>
    </div>
    <?php if ($canEdit): ?>
      <div class="row-actions">
        <a class="btn btn-primary btn-sm" href="/app/rubrica/<?= (int) $contact['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
        <?php if (!$isColleague): ?>
          <form method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/elimina" data-confirm="Eliminare questo contatto?">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="contact-outlook-panel contact-outlook-top contact-outlook-top-readonly">
    <dl class="contact-outlook-identity contact-details contact-outlook-details">
      <?php if (trim((string) ($contact['name_title'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Titolo</dt><dd><?= e((string) $contact['name_title']) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['first_name'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Nome</dt><dd><?= e((string) $contact['first_name']) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['last_name'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Cognome</dt><dd><?= e((string) $contact['last_name']) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['middle_name'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Secondo nome</dt><dd><?= e((string) $contact['middle_name']) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['first_name'] ?? '')) === '' && trim((string) ($contact['last_name'] ?? '')) === '' && $fullName !== ''): ?>
        <div class="contact-outlook-row"><dt>Nome</dt><dd><?= e($fullName) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['company'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Società</dt><dd><?= e((string) $contact['company']) ?></dd></div>
      <?php endif; ?>
      <?php if (trim((string) ($contact['job_title'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Posizione</dt><dd><?= e((string) $contact['job_title']) ?></dd></div>
      <?php endif; ?>
      <div class="contact-outlook-row">
        <dt>Memorizza come</dt>
        <dd><?= e($label) ?><?php if (isset($fileAsModes[$fileAsMode])): ?> <span class="muted">(<?= e($fileAsModes[$fileAsMode]) ?>)</span><?php endif; ?></dd>
      </div>
      <?php if ($showBirthdays && $birthFull !== ''): ?>
        <div class="contact-outlook-row">
          <dt>Compleanno</dt>
          <dd><?= icon('cake', 'btn-icon') ?> <?= e(date('d/m/Y', strtotime($birthFull) ?: time())) ?><?= $isBirthday ? ' · oggi' : '' ?></dd>
        </div>
      <?php endif; ?>
    </dl>
    <div class="contact-outlook-photo is-readonly">
      <?php if ($photoUrl !== ''): ?>
        <img class="contact-photo-preview" src="<?= e($photoUrl) ?>" alt="">
      <?php else: ?>
        <div class="contact-photo-placeholder" aria-hidden="true"><?= icon('user') ?></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="contact-outlook-mid">
    <section class="contact-outlook-panel contact-outlook-section">
      <h3>Internet</h3>
      <dl class="contact-outlook-details">
        <?php if ($email !== ''): ?>
          <div class="contact-outlook-row"><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
        <?php endif; ?>
        <?php if ($email2 !== ''): ?>
          <div class="contact-outlook-row"><dt>Email 2<?= $pec !== '' && $pec === $email2 ? ' / PEC' : '' ?></dt><dd><a href="mailto:<?= e($email2) ?>"><?= e($email2) ?></a></dd></div>
        <?php elseif ($pec !== ''): ?>
          <div class="contact-outlook-row"><dt>PEC</dt><dd><a href="mailto:<?= e($pec) ?>"><?= e($pec) ?></a></dd></div>
        <?php endif; ?>
        <?php if ($email3 !== ''): ?>
          <div class="contact-outlook-row"><dt>Email 3</dt><dd><a href="mailto:<?= e($email3) ?>"><?= e($email3) ?></a></dd></div>
        <?php endif; ?>
        <?php if ($emailDisplay !== ''): ?>
          <div class="contact-outlook-row"><dt>Visualizza come</dt><dd><?= e($emailDisplay) ?></dd></div>
        <?php endif; ?>
        <?php if ($website !== ''): ?>
          <div class="contact-outlook-row"><dt>Indirizzo pagina Web</dt><dd><a href="<?= e($websiteHref) ?>" target="_blank" rel="noopener"><?= e($website) ?></a></dd></div>
        <?php endif; ?>
        <?php if ($imAddress !== ''): ?>
          <div class="contact-outlook-row"><dt>Indirizzo IM</dt><dd><?= e($imAddress) ?></dd></div>
        <?php endif; ?>
      </dl>
    </section>

    <section class="contact-outlook-panel contact-outlook-section">
      <h3>Numeri di telefono</h3>
      <dl class="contact-outlook-details contact-phone-stack">
        <?php
        $shownPhones = false;
        foreach ($phoneRows as $row):
          $value = trim((string) ($row['value'] ?? ''));
          if ($value === '') {
              continue;
          }
          $shownPhones = true;
          $typeLabel = $phoneTypes[$row['type']] ?? 'Telefono';
          $href = phone_href($value);
        ?>
          <div class="contact-outlook-row">
            <dt><?= e($typeLabel) ?></dt>
            <dd>
              <?php if ($href !== ''): ?>
                <a class="contact-call" href="<?= e($href) ?>"><?= icon('phone', 'btn-icon') ?> <?= e($value) ?></a>
              <?php else: ?>
                <?= e($value) ?>
              <?php endif; ?>
            </dd>
          </div>
        <?php endforeach; ?>
        <?php if (!$shownPhones): ?>
          <p class="muted">Nessun numero.</p>
        <?php endif; ?>
      </dl>
    </section>
  </div>

  <section class="contact-outlook-panel contact-outlook-section">
    <h3>Indirizzi</h3>
    <dl class="contact-outlook-details">
      <div class="contact-outlook-row">
        <dt>Tipo</dt>
        <dd>
          <?= e($addressTypes[$addressType] ?? 'Ufficio') ?>
          <?php if ((int) ($contact['is_mailing_address'] ?? 1) === 1): ?>
            <span class="muted">· Indirizzo postale</span>
          <?php endif; ?>
        </dd>
      </div>
      <?php if (trim((string) ($contact['address'] ?? '')) !== ''): ?>
        <div class="contact-outlook-row"><dt>Indirizzo</dt><dd><?= nl2br(e((string) $contact['address'])) ?></dd></div>
      <?php else: ?>
        <p class="muted">Nessun indirizzo.</p>
      <?php endif; ?>
    </dl>
  </section>

  <div class="contact-attachments" id="allegati">
    <div class="section-head">
      <h3>Allegati</h3>
    </div>
    <?php if ($attachments === []): ?>
      <p class="muted">Nessun allegato.</p>
    <?php else: ?>
      <ul class="board-att-list">
        <?php foreach ($attachments as $att):
          $path = (string) ($att['path'] ?? '#');
          $name = (string) ($att['original_name'] ?? 'File');
          $mime = (string) ($att['mime'] ?? '');
          $isImage = str_starts_with($mime, 'image/');
        ?>
          <li class="board-att-row">
            <div class="contact-att-preview">
              <?php if ($isImage): ?>
                <a href="<?= e($path) ?>" target="_blank" rel="noopener" class="contact-att-thumb" title="Apri <?= e($name) ?>">
                  <img src="<?= e($path) ?>" alt="<?= e($name) ?>" loading="lazy">
                </a>
              <?php endif; ?>
              <a href="<?= e($path) ?>" target="_blank" rel="noopener">
                <?= icon('page', 'btn-icon') ?> <?= e($name) ?>
              </a>
            </div>
            <div class="row-actions">
              <a class="btn btn-ghost btn-sm" href="<?= e($path) ?>" target="_blank" rel="noopener"><?= icon('eye', 'btn-icon') ?> Apri</a>
              <?php if ($canEdit): ?>
                <form method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/allegati/<?= (int) $att['id'] ?>/elimina" data-confirm="Eliminare questo allegato?">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </form>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($canEdit): ?>
      <form class="form" method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/allegati" enctype="multipart/form-data" style="margin-top:12px">
        <?= csrf_field() ?>
        <div class="upload-dropzone" data-upload-form>
          <input
            class="upload-input"
            id="contact-show-files"
            type="file"
            name="attachments[]"
            accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif"
            multiple
            data-upload-input
          >
          <label class="upload-panel" for="contact-show-files" data-upload-panel>
            <span class="upload-icon"><?= icon('folder') ?></span>
            <strong>Trascina qui o clicca per caricare</strong>
            <span
              class="muted"
              data-upload-hint
              data-upload-empty="PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno"
            >PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno</span>
          </label>
        </div>
        <p class="muted field-hint">Spazio file: <?= e(\App\Services\StorageQuota::formatBytes($storageUsed)) ?> / <?= e(\App\Services\StorageQuota::formatBytes($storageQuota)) ?></p>
        <button class="btn btn-primary" type="submit" style="margin-top:8px">Carica allegati</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="contact-notes" id="note">
    <div class="section-head">
      <h3>Note</h3>
    </div>
    <p class="muted">Ogni nota mostra chi l’ha scritta. I familiari possono aggiungere note sui contatti condivisi.</p>

    <?php if (!$hasThread): ?>
      <p class="muted">Nessuna nota ancora.</p>
    <?php else: ?>
      <div class="contact-note-list">
        <?php if ($ownerNote !== ''): ?>
          <article class="contact-note">
            <header>
              <strong><?= e($ownerName) ?></strong>
              <span class="muted">Nota del contatto</span>
            </header>
            <p><?= nl2br(e($ownerNote)) ?></p>
          </article>
        <?php endif; ?>
        <?php foreach ($notes as $note):
          $authorId = (int) ($note['user_id'] ?? 0);
          $canDeleteNote = $authorId === $currentUserId || $canEdit;
          $when = (string) ($note['created_at'] ?? '');
        ?>
          <article class="contact-note">
            <header>
              <strong><?= e((string) ($note['author_name'] ?? 'Familiare')) ?></strong>
              <?php if ($when !== ''): ?><span class="muted"><?= e($when) ?></span><?php endif; ?>
            </header>
            <p><?= nl2br(e((string) ($note['body'] ?? ''))) ?></p>
            <?php if ($canDeleteNote): ?>
              <form method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/note/<?= (int) $note['id'] ?>/elimina" data-confirm="Eliminare questa nota?">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($canWriteNotes): ?>
      <form class="form contact-note-form" method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/note">
        <?= csrf_field() ?>
        <div class="field">
          <label for="contact-note-body">Aggiungi una nota</label>
          <textarea id="contact-note-body" name="body" rows="3" maxlength="2000" required placeholder="Scrivi qui…"><?= e((string) ($old['body'] ?? '')) ?></textarea>
          <?php if (!empty($errors['body'])): ?><span class="field-error"><?= e($errors['body']) ?></span><?php endif; ?>
        </div>
        <button class="btn btn-primary" type="submit">Salva nota</button>
      </form>
    <?php endif; ?>
  </div>

  <?php
    $supplierInvoices = is_array($supplierInvoices ?? null) ? $supplierInvoices : [];
    $supplierBalance = (string) ($supplierBalance ?? '0.00');
  ?>
  <?php if ($supplierInvoices !== []): ?>
    <div class="contact-supplier-invoices">
      <h3>Fatture fornitore</h3>
      <p>Saldo da pagare: <strong><?= e($supplierBalance) ?></strong></p>
      <ul>
        <?php foreach ($supplierInvoices as $inv): ?>
          <?php if ((int) ($inv['duplicate_of_id'] ?? 0) > 0) { continue; } ?>
          <li>
            <a href="/app/fatture-fornitori/<?= (int) $inv['id'] ?>"><?= e((string) ($inv['invoice_number'] ?? '')) ?></a>
            · <?= e((string) ($inv['invoice_date'] ?? '')) ?>
            · <?= e((string) ($inv['total_amount'] ?? '')) ?>
            · residuo <?= e((string) ($inv['remaining_amount'] ?? '')) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($hasPos): ?>
    <div class="contact-map-block">
      <div class="section-head">
        <h3><?= icon('map-pin', 'btn-icon') ?> Posizione</h3>
      </div>
      <div class="contact-nav-actions">
        <a class="btn btn-primary btn-sm" href="<?= e($googleNavUrl) ?>" target="_blank" rel="noopener"><?= icon('map-pin', 'btn-icon') ?> Naviga</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($appleNavUrl) ?>" target="_blank" rel="noopener">Apple Maps</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($wazeNavUrl) ?>" target="_blank" rel="noopener">Waze</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($geoNavUrl) ?>" rel="noopener">App mappe</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener">OpenStreetMap</a>
      </div>
      <p class="muted contact-map-coords">Coordinate salvate: <?= e(number_format((float) $latStr, 6, '.', '')) ?>, <?= e(number_format((float) $lngStr, 6, '.', '')) ?></p>
      <div
        class="contact-map"
        data-contact-map-view
        data-lat="<?= e($latStr) ?>"
        data-lng="<?= e($lngStr) ?>"
      ></div>
      <?php if ($canEdit): ?>
        <p class="muted field-hint">Per spostare o aggiornare il punto apri <a href="/app/rubrica/<?= (int) $contact['id'] ?>/modifica">Modifica</a> e usa Salva posizione.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php if ($hasPos): ?>
  <link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css?v=2">
  <script src="/assets/vendor/leaflet/leaflet.js?v=2"></script>
<?php endif; ?>
