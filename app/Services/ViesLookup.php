<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Verifica facoltativa della partita IVA UE tramite il servizio VIES
 * della Commissione europea (gratuito, senza chiave).
 */
final class ViesLookup
{
    public const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    /** @var callable|null */
    private static $httpClient = null;

    /** @param callable(string,string):(?string)|null $client */
    public static function setHttpClient(?callable $client): void
    {
        self::$httpClient = $client;
    }

    /**
     * @return array{ok:bool,valid:?bool,name:string,address:string,message:string}
     */
    public static function check(string $country, string $vat): array
    {
        $country = strtoupper(trim($country));
        $vat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vat) ?? '');
        if (str_starts_with($vat, $country)) {
            $vat = substr($vat, strlen($country));
        }
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1 || $vat === '') {
            return [
                'ok' => false,
                'valid' => null,
                'name' => '',
                'address' => '',
                'message' => 'Indica paese UE e partita IVA da verificare.',
            ];
        }
        $payload = json_encode(['countryCode' => $country, 'vatNumber' => $vat], JSON_UNESCAPED_SLASHES) ?: '{}';
        $raw = self::post(self::ENDPOINT, $payload);
        if ($raw === null || $raw === '') {
            return [
                'ok' => false,
                'valid' => null,
                'name' => '',
                'address' => '',
                'message' => 'VIES non raggiungibile. Riprova più tardi; la verifica è facoltativa.',
            ];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [
                'ok' => false,
                'valid' => null,
                'name' => '',
                'address' => '',
                'message' => 'Risposta VIES non interpretabile.',
            ];
        }
        $valid = array_key_exists('valid', $data) ? (bool) $data['valid'] : null;
        $name = trim((string) ($data['name'] ?? ''));
        $address = trim((string) ($data['address'] ?? ''));
        if ($valid === true) {
            $message = 'Partita IVA UE valida secondo VIES.';
            if ($name !== '' && $name !== '---') {
                $message .= ' Intestatario: ' . $name . '.';
            }
        } elseif ($valid === false) {
            $message = 'Partita IVA UE non risulta valida in VIES.';
        } else {
            $message = 'VIES non ha restituito un esito certo.';
        }

        return [
            'ok' => $valid !== null,
            'valid' => $valid,
            'name' => $name === '---' ? '' : $name,
            'address' => $address === '---' ? '' : $address,
            'message' => $message,
        ];
    }

    private static function post(string $url, string $json): ?string
    {
        if (self::$httpClient !== null) {
            $result = (self::$httpClient)($url, $json);

            return is_string($result) ? $result : null;
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\nUser-Agent: BizPlan/1.0\r\n",
                'content' => $json,
                'timeout' => 12,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);

        return is_string($raw) ? $raw : null;
    }
}
