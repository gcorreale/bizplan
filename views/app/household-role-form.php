<?php
$role = is_array($role ?? null) ? $role : null;
$editing = $role !== null;
$old = is_array($old ?? null) ? $old : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $role) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($role !== null && array_key_exists($key, $role) && $role[$key] !== null) {
        return $role[$key];
    }
    return $fallback;
};
$active = array_key_exists('is_active', $old)
    ? !empty($old['is_active'])
    : ($editing ? (int) ($role['is_active'] ?? 1) === 1 : true);
$action = $editing ? '/app/azienda/ruoli/' . (int) $role['id'] : '/app/azienda/ruoli';
?>
<section class="card">
  <p><a href="/app/azienda?tab=ruoli">← Ruoli</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica ruolo' : 'Nuovo ruolo' ?></h2>
  </div>
  <form class="form" method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <div class="grid-2 deadline-form-grid">
      <div class="field">
        <label for="role-name">Nome</label>
        <input id="role-name" name="name" maxlength="120" required value="<?= e((string) $current('name')) ?>">
      </div>
      <div class="field">
        <label for="role-code">Codice <span class="muted">(facoltativo)</span></label>
        <input id="role-code" name="code" maxlength="80" value="<?= e((string) $current('code')) ?>" placeholder="es. tecnico">
      </div>
      <div class="field">
        <label for="role-order">Ordine</label>
        <input id="role-order" type="number" name="sort_order" value="<?= e((string) $current('sort_order', '0')) ?>">
      </div>
      <div class="field field-span">
        <label for="role-desc">Descrizione</label>
        <textarea id="role-desc" name="description" rows="3" maxlength="500"><?= e((string) $current('description')) ?></textarea>
      </div>
      <label class="check field-span">
        <input type="checkbox" name="is_active" value="1" <?= $active ? 'checked' : '' ?>>
        Ruolo attivo
      </label>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Crea ruolo' ?></button>
      <a class="btn btn-ghost" href="/app/azienda?tab=ruoli">Annulla</a>
    </div>
  </form>
</section>
