<?php

declare(strict_types=1);

namespace App\Services\Sdi;

final class OpenApiSdiTransmitter implements SdiTransmitterInterface
{
    public function isAvailable(): bool
    {
        return SdiService::globallyReady();
    }

    public function transmit(array $invoice, string $xml): array
    {
        $userId = (int) ($invoice['_user_id'] ?? $invoice['user_id'] ?? 0);
        $result = SdiService::sendIssuedInvoice($invoice, $xml, $userId);

        return [
            'ok' => !empty($result['ok']),
            'message' => (string) ($result['message'] ?? ''),
        ];
    }
}
