<?php
$job = is_array($job ?? null) ? $job : [];
$card = is_array($card ?? null) ? $card : [];
$canEdit = !empty($canEdit);
$status = \App\Models\Job::STATUSES[(string) ($job['status'] ?? '')] ?? (string) ($job['status'] ?? '');
$responsible = '';
foreach (\App\Models\Household::members((int) ($authUser['id'] ?? 0)) as $member) {
    if ((int) $member['id'] === (int) ($job['responsible_user_id'] ?? 0)) {
        $responsible = (string) $member['name'];
        break;
    }
}
$lists = [
    'Preventivi' => ['rows' => $card['quotes'] ?? [], 'path' => '/app/preventivi'],
    'Ordini' => ['rows' => $card['orders'] ?? [], 'path' => '/app/ordini'],
    'DDT' => ['rows' => $card['ddts'] ?? [], 'path' => '/app/ddt'],
    'Fatture' => ['rows' => $card['invoices'] ?? [], 'path' => '/app/fatture'],
];
?>
<section class="card">
  <p><a href="/app/commesse">← Commesse</a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow">Commessa</p>
      <h2><?= e((string) ($job['customer_name'] ?? '')) ?></h2>
      <p class="muted"><?= e((string) ($job['site_address'] ?? '')) ?> · <?= e($status) ?></p>
    </div>
    <?php if ($canEdit): ?>
      <a class="btn btn-primary" href="/app/commesse/<?= (int) $job['id'] ?>/modifica">Modifica</a>
    <?php endif; ?>
  </div>
  <dl class="report-details">
    <div><dt>Date</dt><dd><?= e(trim((string) ($job['starts_on'] ?? '') . ' – ' . (string) ($job['ends_on'] ?? ''), ' –') ?: '—') ?></dd></div>
    <div><dt>Responsabile</dt><dd><?= e($responsible !== '' ? $responsible : '—') ?></dd></div>
  </dl>
  <div class="commercial-totals job-totals">
    <div><span>Preventivato</span><strong><?= e(money((float) ($card['quoted'] ?? 0))) ?></strong></div>
    <div><span>Fatturato</span><strong><?= e(money((float) ($card['invoiced'] ?? 0))) ?></strong></div>
    <div><span>Incassato</span><strong><?= e(money((float) ($card['collected'] ?? 0))) ?></strong></div>
    <div><span>Costi</span><strong><?= e(money((float) ($card['costs'] ?? 0))) ?></strong></div>
  </div>
  <?php foreach ($lists as $listTitle => $block): ?>
    <h3><?= e($listTitle) ?></h3>
    <?php if (($block['rows'] ?? []) === []): ?>
      <p class="muted">Nessun documento collegato.</p>
    <?php else: ?>
      <ul>
        <?php foreach ($block['rows'] as $doc): ?>
          <li><a href="<?= e($block['path'] . '/' . (int) $doc['id']) ?>"><?= e(trim((string) ($doc['number'] ?? '')) ?: ('#' . (int) $doc['id'])) ?></a> · <?= e((string) ($doc['doc_date'] ?? '')) ?> · <?= e(money((float) ($doc['total_amount'] ?? 0))) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php endforeach; ?>
  <h3>Rapportini</h3>
  <?php if (($card['reports'] ?? []) === []): ?>
    <p class="muted">Nessun rapportino collegato.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($card['reports'] as $report): ?>
        <li><a href="/app/rapportini/<?= (int) $report['id'] ?>"><?= e((string) ($report['report_date'] ?? '')) ?></a> · <?= e((string) ($report['client_name'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <h3>Eventi</h3>
  <?php if (($card['events'] ?? []) === []): ?>
    <p class="muted">Nessun evento collegato.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($card['events'] as $event): ?>
        <li><a href="/app/avvenimenti/<?= (int) $event['id'] ?>"><?= e((string) ($event['title'] ?? '')) ?></a></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <h3>Spese</h3>
  <?php if (($card['expenses'] ?? []) === []): ?>
    <p class="muted">Nessuna spesa collegata.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($card['expenses'] as $tx): ?>
        <li><?= e((string) ($tx['occurred_on'] ?? '')) ?> · <?= e((string) ($tx['description'] ?? '')) ?> · <?= e(money((float) ($tx['amount'] ?? 0))) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <h3>Documenti</h3>
  <?php if (($card['documents'] ?? []) === []): ?>
    <p class="muted">Nessun documento collegato.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($card['documents'] as $doc): ?>
        <li><?= e((string) ($doc['title'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if (trim((string) ($job['notes'] ?? '')) !== ''): ?>
    <h3>Note</h3>
    <p><?= nl2br(e((string) $job['notes'])) ?></p>
  <?php endif; ?>
</section>
