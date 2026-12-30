<?php
$menuEditor = $menuState ?? \App\Services\AppMenu::editorState($authUser ?? null);
$menuReturn = (string) ($_SERVER['REQUEST_URI'] ?? '/app');
?>
<dialog class="menu-customize-dialog" id="menu-customize-dialog" aria-labelledby="menu-customize-title">
  <div class="menu-customize-head">
    <h2 id="menu-customize-title">Personalizza menu</h2>
    <button class="btn btn-ghost btn-sm" type="button" data-menu-customize-cancel>Annulla</button>
  </div>
  <p class="muted menu-customize-lead">Trascina le voci, usa le frecce o mostra e nascondi. Dashboard, Profilo e Sicurezza restano sempre visibili. Nascondere una voce non cambia i permessi.</p>
  <form method="post" action="/app/menu" class="menu-customize-form" data-menu-customize-form>
    <?= csrf_field() ?>
    <input type="hidden" name="menu_return" value="<?= e($menuReturn) ?>">
    <?php if (!empty($menuEditor['grouped'])): ?>
      <div class="menu-customize-groups" data-menu-sort-groups>
        <?php foreach ($menuEditor['groups'] as $group): ?>
          <section class="menu-customize-group" data-menu-group="<?= e((string) $group['key']) ?>" draggable="true">
            <input type="hidden" name="groups[]" value="<?= e((string) $group['key']) ?>">
            <header class="menu-customize-group-head">
              <span class="menu-customize-handle" aria-hidden="true"><?= icon('list') ?></span>
              <strong><?= e((string) ($group['label'] !== '' ? $group['label'] : 'Menu')) ?></strong>
              <span class="menu-customize-move">
                <button class="icon-btn menu-customize-step" type="button" data-menu-move="up" aria-label="Sposta gruppo su"><?= icon('chevron-up') ?></button>
                <button class="icon-btn menu-customize-step" type="button" data-menu-move="down" aria-label="Sposta gruppo giù"><?= icon('chevron-down') ?></button>
              </span>
            </header>
            <ol class="menu-customize-list" data-menu-sort-list>
              <?php foreach ($group['items'] as $item) {
                  require __DIR__ . '/menu-customize-item.php';
              } ?>
            </ol>
          </section>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <ol class="menu-customize-list" data-menu-sort-list>
        <?php foreach ($menuEditor['items'] as $item) {
            require __DIR__ . '/menu-customize-item.php';
        } ?>
      </ol>
    <?php endif; ?>
    <div class="menu-customize-actions">
      <button class="btn btn-primary" type="submit">Salva</button>
      <button class="btn btn-ghost" type="button" data-menu-customize-cancel>Annulla</button>
    </div>
  </form>
  <form method="post" action="/app/menu/ripristina" class="menu-customize-reset">
    <?= csrf_field() ?>
    <input type="hidden" name="menu_return" value="<?= e($menuReturn) ?>">
    <button class="btn btn-ghost" type="submit">Ripristina predefinito</button>
  </form>
</dialog>
