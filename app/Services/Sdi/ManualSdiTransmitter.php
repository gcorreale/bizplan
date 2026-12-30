<?php

declare(strict_types=1);

namespace App\Services\Sdi;

final class ManualSdiTransmitter implements SdiTransmitterInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function transmit(array $invoice, string $xml): array
    {
        return [
            'ok' => false,
            'message' => 'Nessun intermediario SDI è collegato. Scarica l’XML e caricalo sul portale Fatture e Corrispettivi dell’Agenzia delle Entrate.',
        ];
    }
}
