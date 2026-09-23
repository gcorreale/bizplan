<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

App\Core\App::boot($root);

use App\Services\NewsletterDispatch;

$id = (int) ($argv[1] ?? 0);
$ids = $id > 0 ? [$id] : NewsletterDispatch::pendingIds();
if ($ids === []) {
    fwrite(STDOUT, "Nessuna newsletter in coda.\n");
    exit(0);
}

foreach ($ids as $newsletterId) {
    $guard = 0;
    do {
        $status = NewsletterDispatch::sendBatch($newsletterId);
        $guard++;
        fwrite(STDOUT, sprintf(
            "Newsletter %d: inviate %d, fallite %d, in coda %d\n",
            $newsletterId,
            $status['sent'],
            $status['failed'],
            $status['pending']
        ));
    } while ($status['pending'] > 0 && $guard < 500);
}
