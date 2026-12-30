<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

App\Core\App::boot($root);

use App\Services\Sdi\SdiConfig;
use App\Services\Sdi\SdiService;

if (!SdiConfig::enabled()) {
    fwrite(STDOUT, "Servizio SDI spento: nessuna chiamata.\n");
    exit(0);
}

$result = SdiService::syncPending();
fwrite(STDOUT, sprintf(
    "SDI sync: controllati %d invii, importate %d fatture passive.\n",
    $result['checked'],
    $result['imported']
));
foreach ($result['warnings'] as $warning) {
    fwrite(STDOUT, 'Avviso: ' . $warning . "\n");
}
