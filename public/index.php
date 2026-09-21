<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;
use App\Core\Router;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SecurityHeaders;
use App\Middleware\VisitLogger;

$root = dirname(__DIR__);

require $root . '/app/bootstrap.php';

App::boot($root);

$request = Request::capture();

SecurityHeaders::apply();
RateLimitMiddleware::handle($request);

$router = new Router();
require $root . '/routes/web.php';

VisitLogger::handle($request);

$router->dispatch($request);
