<?php
$about = trim((string) ($about ?? ''));
$paragraphs = $about === '' ? [] : preg_split("/\n\s*\n/", $about);
?>
<section class="card prose">
  <?php if ($paragraphs === [] || $paragraphs === false): ?>
    <p class="muted">La pagina About non ha ancora un testo.</p>
  <?php else: ?>
    <?php foreach ($paragraphs as $paragraph): ?>
      <p><?= nl2br(e(trim($paragraph))) ?></p>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
