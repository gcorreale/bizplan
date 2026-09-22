<?php
use App\Core\Consent;
use App\Core\Settings;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!Consent::hasChoice() && !str_starts_with($path, '/cookie')):
?>
<aside class="cookie-bar" role="dialog" aria-label="Cookie">
  <div>
    <strong><?= e(Settings::get('cookie_title', 'Cookie')) ?></strong>
    <p><?= e(Settings::get('cookie_text', '')) ?></p>
  </div>
  <div class="cookie-actions">
    <form method="post" action="/cookie"><?= csrf_field() ?>
      <input type="hidden" name="mode" value="necessary">
      <button class="btn btn-ghost btn-sm" type="submit">Solo tecnici</button>
    </form>
    <a class="btn btn-ghost btn-sm" href="/cookie">Personalizza</a>
    <form method="post" action="/cookie"><?= csrf_field() ?>
      <input type="hidden" name="mode" value="all">
      <button class="btn btn-primary btn-sm" type="submit">Accetta</button>
    </form>
  </div>
</aside>
<?php endif; ?>
