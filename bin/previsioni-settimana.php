<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

App\Core\App::boot($root);

use App\Services\ForecastWeekly;

$force = in_array('--force', $argv, true);
$result = ForecastWeekly::dispatch($force);
fwrite(STDOUT, sprintf(
    "Riepilogo previsioni: inviate %d, saltate %d, fallite %d\n",
    $result['sent'],
    $result['skipped'],
    $result['failed']
));
