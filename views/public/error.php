<section class="page-simple">
  <div class="wrap prose">
    <p class="eyebrow"><?= e($code ?? 500) ?></p>
    <h1><?= e($title ?? 'Errore') ?></h1>
    <p class="lede"><?= e($message ?? '') ?></p>
    <p><a class="btn btn-primary" href="/">Torna alla home</a></p>
  </div>
</section>
