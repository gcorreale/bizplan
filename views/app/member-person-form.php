<?php
use App\Models\HouseholdPerson;

$person = is_array($person ?? null) ? $person : null;
$editing = $person !== null;
$old = is_array($old ?? null) ? $old : [];
$documents = is_array($documents ?? null) ? $documents : [];
$roleOptions = is_array($roleOptions ?? null) ? $roleOptions : [];
$flashOld = \App\Core\Session::pullFlash('old');
if (is_array($flashOld)) {
    $old = $flashOld + $old;
}
$current = static function (string $key, mixed $fallback = '') use ($old, $person) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($person !== null && array_key_exists($key, $person) && $person[$key] !== null) {
        return $person[$key];
    }
    return $fallback;
};
$addToContacts = array_key_exists('add_to_contacts', $old)
    ? !empty($old['add_to_contacts'])
    : ($editing ? (int) ($person['contact_id'] ?? 0) > 0 : true);
$hasAccess = $editing && (int) ($person['user_id'] ?? 0) > 0;
$createAccess = array_key_exists('create_access', $old)
    ? !empty($old['create_access'])
    : !$hasAccess;
$photoUrl = $editing ? HouseholdPerson::photoUrl($person) : '';
$username = (string) $current('username', (string) ($person['user_username'] ?? ''));
$action = $editing
    ? '/app/azienda/componenti/' . (int) $person['id']
    : '/app/azienda';
?>
<section class="card">
  <p><a href="/app/azienda">← Azienda</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica componente' : 'Nuovo componente' ?></h2>
  </div>
  <p class="muted">Compila l’anagrafica, eventualmente la foto e l’accesso alla piattaforma.</p>

  <form class="form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid-2 deadline-form-grid">
      <div class="field field-span person-photo-field">
        <label for="person-photo">Foto</label>
        <div class="person-photo-row">
          <?php if ($photoUrl !== ''): ?>
            <img class="avatar avatar-img person-photo-preview" src="<?= e($photoUrl) ?>" alt="">
          <?php else: ?>
            <span class="avatar person-photo-preview" aria-hidden="true">?</span>
          <?php endif; ?>
          <div>
            <input id="person-photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp">
            <p class="muted field-hint">PNG, JPG o WEBP, max 3 MB. Compare come miniatura in elenco.</p>
            <?php if ($photoUrl !== ''): ?>
              <label class="check"><input type="checkbox" name="remove_photo" value="1"> Rimuovi foto</label>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="person-first">Nome</label>
        <input id="person-first" name="first_name" maxlength="120" value="<?= e((string) $current('first_name')) ?>" autocomplete="given-name" required>
      </div>
      <div class="field">
        <label for="person-last">Cognome</label>
        <input id="person-last" name="last_name" maxlength="120" value="<?= e((string) $current('last_name')) ?>" autocomplete="family-name">
      </div>
      <div class="field">
        <label for="person-birth">Data di nascita</label>
        <input id="person-birth" type="date" name="birth_date" value="<?= e((string) $current('birth_date')) ?>">
      </div>
      <div class="field">
        <label for="person-role">Ruolo</label>
        <select id="person-role" name="role_id">
          <option value="0">— Nessuno —</option>
          <?php foreach ($roleOptions as $opt): ?>
            <option value="<?= (int) $opt['id'] ?>" <?= (int) $current('role_id', 0) === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field field-span">
        <label for="person-address">Indirizzo</label>
        <input id="person-address" name="address" maxlength="500" value="<?= e((string) $current('address')) ?>" autocomplete="street-address">
      </div>
      <div class="field">
        <label for="person-cap">CAP</label>
        <input id="person-cap" name="postal_code" maxlength="20" value="<?= e((string) $current('postal_code')) ?>" autocomplete="postal-code">
      </div>
      <div class="field">
        <label for="person-city">Città</label>
        <input id="person-city" name="city" maxlength="120" value="<?= e((string) $current('city')) ?>" autocomplete="address-level2">
      </div>
      <div class="field">
        <label for="person-province">Provincia</label>
        <input id="person-province" name="province" maxlength="10" value="<?= e((string) $current('province')) ?>" autocomplete="address-level1" placeholder="ES. RM">
      </div>
      <div class="field">
        <label for="person-email">Email</label>
        <input id="person-email" type="email" name="email" maxlength="190" value="<?= e((string) $current('email')) ?>" autocomplete="email">
      </div>
      <div class="field">
        <label for="person-phone">Telefono</label>
        <input id="person-phone" name="phone" maxlength="60" value="<?= e((string) $current('phone')) ?>" inputmode="tel" autocomplete="tel">
      </div>
      <div class="field field-span">
        <label for="person-notes">Note</label>
        <textarea id="person-notes" name="notes" rows="3" maxlength="2000"><?= e((string) $current('notes')) ?></textarea>
      </div>
      <div class="field field-span">
        <label for="person-docs">Documenti</label>
        <div class="upload-dropzone" data-upload-form>
          <input
            class="upload-input"
            id="person-docs"
            type="file"
            name="documents[]"
            multiple
            accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.webp,.gif,.txt,.csv,.zip"
            data-upload-input
          >
          <label class="upload-panel" for="person-docs" data-upload-panel>
            <span class="upload-icon"><?= icon('folder') ?></span>
            <strong>Trascina qui o clicca per scegliere</strong>
            <span
              class="muted"
              data-upload-hint
              data-upload-empty="PDF, Office, immagini, testo o ZIP · più file"
            >PDF, Office, immagini, testo o ZIP · più file</span>
          </label>
        </div>
      </div>
      <label class="check field-span">
        <input type="checkbox" name="add_to_contacts" value="1" <?= $addToContacts ? 'checked' : '' ?>>
        Aggiungi in Rubrica
      </label>
    </div>

    <h3 class="family-subhead">Accesso alla piattaforma</h3>
    <p class="muted">
      <?= $hasAccess
        ? 'Questo componente ha già un account. Puoi aggiornare nome utente o impostare una nuova password (al primo accesso dovrà cambiarla).'
        : 'Compila nome utente e password per farlo collegare subito. Userà email o nome utente per accedere.' ?>
    </p>
    <div class="grid-2 deadline-form-grid">
      <?php if (!$hasAccess): ?>
        <label class="check field-span">
          <input type="checkbox" name="create_access" value="1" <?= $createAccess ? 'checked' : '' ?>>
          Crea accesso (account)
        </label>
      <?php endif; ?>
      <div class="field">
        <label for="person-username">Nome utente</label>
        <input id="person-username" name="username" maxlength="60" value="<?= e($username) ?>" autocomplete="username" placeholder="es. mario.rossi">
      </div>
      <div class="field">
        <label for="person-email-hint">Email di accesso</label>
        <input id="person-email-hint" type="text" value="<?= e((string) $current('email')) ?>" disabled>
        <p class="muted field-hint">Coincide con l’email anagrafica sopra.</p>
      </div>
      <div class="field">
        <label for="person-password"><?= $hasAccess ? 'Nuova password (opzionale)' : 'Password' ?></label>
        <input id="person-password" type="password" name="password" minlength="10" autocomplete="new-password">
      </div>
      <div class="field">
        <label for="person-password2">Conferma password</label>
        <input id="person-password2" type="password" name="password_confirmation" minlength="10" autocomplete="new-password">
      </div>
    </div>

    <?php if ($editing && $documents !== []): ?>
      <h3 class="family-subhead">Documenti caricati</h3>
      <ul class="family-list">
        <?php foreach ($documents as $doc): ?>
          <li class="family-card">
            <div class="family-main">
              <strong><?= e((string) ($doc['original_name'] ?? $doc['title'] ?? 'Documento')) ?></strong>
              <p class="muted"><?= e((string) ($doc['mime'] ?? '')) ?> · <?= number_format((int) ($doc['size_bytes'] ?? 0) / 1024, 1) ?> KB</p>
            </div>
            <div class="family-actions">
              <a class="btn btn-ghost btn-sm" href="<?= e((string) $doc['path']) ?>" target="_blank" rel="noopener">Apri</a>
              <form method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/documenti/<?= (int) $doc['id'] ?>/elimina" data-confirm="Eliminare questo documento?">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Salva componente' ?></button>
      <a class="btn btn-ghost" href="/app/azienda">Annulla</a>
    </div>
  </form>
</section>
