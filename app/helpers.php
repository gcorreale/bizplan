<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Csrf;
use App\Core\Totp;
use App\Core\View;

function e(mixed $value): string
{
    return View::e($value);
}

function csrf_field(): string
{
    return Csrf::field();
}

function url(string $path = '/'): string
{
    return App::url($path);
}

function money(float $amount, string $currency = 'EUR'): string
{
    $formatted = number_format($amount, 2, ',', '.');
    return $currency === 'EUR' ? $formatted . ' €' : $formatted . ' ' . $currency;
}

function setting(string $key, string $default = ''): string
{
    return \App\Core\Settings::get($key, $default);
}

function otpauth_uri(string $secret, string $account): string
{
    return Totp::uri($secret, $account, setting('site_name', 'FamilyPlan'));
}
