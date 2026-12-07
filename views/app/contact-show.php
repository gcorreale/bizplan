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
$phone = (string) ($contact['phone'] ?? '');
$phoneOther = (string) ($contact['phone_other'] ?? '');
$phoneHref = $phone !== '' ? phone_href($phone) : '';
$phoneOtherHref = $phoneOther !== '' ? phone_href($phoneOther) : '';
$email = (string) ($contact['email'] ?? '');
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
?>
<section class="card">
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

  <dl class="contact-details">
    <?php if (trim((string) ($contact['first_name'] ?? '')) !== '' || trim((string) ($contact['last_name'] ?? '')) !== ''): ?>
      <div><dt>Nome</dt><dd><?= e(trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''))) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($contact['company'] ?? '')) !== ''): ?>
      <div><dt>Ragione sociale</dt><dd><?= e((string) $contact['company']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($contact['job_title'] ?? '')) !== ''): ?>
      <div><dt>Lavoro</dt><dd><?= e((string) $contact['job_title']) ?></dd></div>
    <?php endif; ?>
    <?php if ($showBirthdays && $birthFull !== ''): ?>
      <div>
        <dt>Compleanno</dt>
        <dd><?= icon('cake', 'btn-icon') ?> <?= e(date('d/m/Y', strtotime($birthFull) ?: time())) ?><?= $isBirthday ? ' · oggi' : '' ?></dd>
      </div>
    <?php endif; ?>
    <?php if (trim((string) ($contact['address'] ?? '')) !== ''): ?>
      <div><dt>Indirizzo</dt><dd><?= nl2br(e((string) $contact['address'])) ?></dd></div>
    <?php endif; ?>
    <?php if ($phone !== ''): ?>
      <div>
        <dt>Telefono</dt>
        <dd>
          <?php if ($phoneHref !== ''): ?>
            <a class="contact-call" href="<?= e($phoneHref) ?>"><?= icon('phone', 'btn-icon') ?> <?= e($phone) ?></a>
          <?php else: ?>
            <?= e($phone) ?>
          <?php endif; ?>
        </dd>
      </div>
    <?php endif; ?>
    <?php if ($phoneOther !== ''): ?>
      <div>
        <dt>Altro telefono</dt>
        <dd>
          <?php if ($phoneOtherHref !== ''): ?>
            <a class="contact-call" href="<?= e($phoneOtherHref) ?>"><?= icon('phone', 'btn-icon') ?> <?= e($phoneOther) ?></a>
          <?php else: ?>
            <?= e($phoneOther) ?>
          <?php endif; ?>
        </dd>
      </div>
    <?php endif; ?>
    <?php if ($email !== ''): ?>
      <div><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
    <?php endif; ?>
    <?php if ($pec !== ''): ?>
      <div><dt>PEC</dt><dd><a href="mailto:<?= e($pec) ?>"><?= e($pec) ?></a></dd></div>
    <?php endif; ?>
  </dl>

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
