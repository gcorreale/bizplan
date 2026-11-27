<?php
$contact = is_array($contact ?? null) ? $contact : [];
$canEdit = !empty($canEdit);
$label = (string) ($contact['display_as'] !== '' ? $contact['display_as'] : ($contact['company'] ?: trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''))));
$phone = (string) ($contact['phone'] ?? '');
$phoneOther = (string) ($contact['phone_other'] ?? '');
$phoneHref = $phone !== '' ? phone_href($phone) : '';
$phoneOtherHref = $phoneOther !== '' ? phone_href($phoneOther) : '';
$email = (string) ($contact['email'] ?? '');
$pec = (string) ($contact['pec'] ?? '');
$lat = $contact['latitude'] ?? null;
$lng = $contact['longitude'] ?? null;
$hasPos = $lat !== null && $lat !== '' && $lng !== null && $lng !== '';
$mapUrl = $hasPos
    ? 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string) $lat) . '&mlon=' . rawurlencode((string) $lng) . '#map=16/' . rawurlencode((string) $lat) . '/' . rawurlencode((string) $lng)
    : '';
?>
<section class="card">
  <p><a href="/app/rubrica">← Rubrica</a></p>
  <div class="section-head">
    <div>
      <h2><?= e($label !== '' ? $label : 'Contatto') ?></h2>
      <?php if ((int) ($contact['shared_with_family'] ?? 0) === 1): ?>
        <p class="muted">Condiviso con la famiglia<?= !$canEdit ? ' · di ' . e((string) ($contact['owner_name'] ?? '')) : '' ?></p>
      <?php elseif (!$canEdit): ?>
        <p class="muted">di <?= e((string) ($contact['owner_name'] ?? 'Familiare')) ?></p>
      <?php endif; ?>
    </div>
    <?php if ($canEdit): ?>
      <div class="row-actions">
        <a class="btn btn-primary btn-sm" href="/app/rubrica/<?= (int) $contact['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
        <form method="post" action="/app/rubrica/<?= (int) $contact['id'] ?>/elimina" data-confirm="Eliminare questo contatto?">
          <?= csrf_field() ?>
          <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
        </form>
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
    <?php if (trim((string) ($contact['notes'] ?? '')) !== ''): ?>
      <div><dt>Note</dt><dd><?= nl2br(e((string) $contact['notes'])) ?></dd></div>
    <?php endif; ?>
  </dl>

  <?php if ($hasPos): ?>
    <div class="contact-map-block">
      <div class="section-head">
        <h3><?= icon('map-pin', 'btn-icon') ?> Posizione</h3>
        <a class="btn btn-ghost btn-sm" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener">Apri in OpenStreetMap</a>
      </div>
      <div
        class="contact-map"
        data-contact-map-view
        data-lat="<?= e((string) $lat) ?>"
        data-lng="<?= e((string) $lng) ?>"
      ></div>
    </div>
  <?php endif; ?>
</section>
<?php if ($hasPos): ?>
  <link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css">
  <script src="/assets/vendor/leaflet/leaflet.js"></script>
<?php endif; ?>
