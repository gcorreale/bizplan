<?php
$about = trim((string) ($about ?? ''));
if ($about !== '' && !preg_match('/<[a-z]/i', $about)) {
    $chunks = preg_split("/\n\s*\n/", $about) ?: [];
    $about = implode('', array_map(
        static fn (string $part): string => '<p>' . e(trim($part)) . '</p>',
        array_values(array_filter($chunks, static fn (string $part): bool => trim($part) !== ''))
    ));
}
?>
<section class="card prose">
  <?php if ($about === ''): ?>
    <p class="muted">La pagina About non ha ancora un testo.</p>
  <?php else: ?>
    <?= $about ?>
  <?php endif; ?>
</section>
