<?php

declare(strict_types=1);

namespace App\Services\Sdi;

use App\Core\Env;

final class CurlSdiTransport implements SdiHttpTransport
{
    public function request(string $method, string $url, array $headers, string $body = '', int $timeout = 20): array
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === 'sdi.openapi.it' && Env::get('APP_ENV', 'production') !== 'production') {
            return [
                'status' => 0,
                'body' => '',
                'error' => 'Le chiamate all’ambiente di produzione OpenAPI sono disabilitate fuori dalla produzione.',
                'timeout' => false,
            ];
        }
        if (!in_array($host, ['sdi.openapi.it', 'test.sdi.openapi.it'], true)) {
            return [
                'status' => 0,
                'body' => '',
                'error' => 'Host OpenAPI non consentito.',
                'timeout' => false,
            ];
        }
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'Estensione cURL non disponibile.', 'timeout' => false];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => '', 'error' => 'Impossibile avviare la richiesta.', 'timeout' => false];
        }
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_POSTFIELDS => $body !== '' ? $body : null,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $timeoutHit = $errno === CURLE_OPERATION_TIMEDOUT;
        if ($raw === false) {
            return [
                'status' => $status,
                'body' => '',
                'error' => $timeoutHit ? 'Timeout nella chiamata a OpenAPI.' : ($error !== '' ? 'Errore di rete OpenAPI.' : 'Risposta vuota.'),
                'timeout' => $timeoutHit,
            ];
        }

        return [
            'status' => $status,
            'body' => (string) $raw,
            'error' => '',
            'timeout' => false,
        ];
    }
}
