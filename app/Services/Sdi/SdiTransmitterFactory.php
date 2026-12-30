<?php

declare(strict_types=1);

namespace App\Services\Sdi;

final class SdiTransmitterFactory
{
    public static function make(): SdiTransmitterInterface
    {
        if (SdiConfig::enabled()) {
            return new OpenApiSdiTransmitter();
        }

        return new ManualSdiTransmitter();
    }
}
