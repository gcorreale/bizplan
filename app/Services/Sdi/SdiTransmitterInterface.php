<?php

declare(strict_types=1);

namespace App\Services\Sdi;

/**
 * Punto di estensione per un futuro intermediario SDI.
 * L'implementazione attuale non invia nulla: l'utente scarica l'XML
 * e lo carica sul portale dell'Agenzia delle Entrate.
 */
interface SdiTransmitterInterface
{
    public function isAvailable(): bool;

    /**
     * @param array<string, mixed> $invoice
     * @return array{ok:bool,message:string}
     */
    public function transmit(array $invoice, string $xml): array;
}
