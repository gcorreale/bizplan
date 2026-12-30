<?php

declare(strict_types=1);

namespace App\Services\Sdi;

use App\Services\SecretBox;

final class SdiOpenApiClient
{
    private static ?SdiHttpTransport $transport = null;

    public static function setTransport(?SdiHttpTransport $transport): void
    {
        self::$transport = $transport;
    }

    public static function transport(): SdiHttpTransport
    {
        return self::$transport ?? new CurlSdiTransport();
    }

    /**
     * Chiamata di sola lettura per verificare il token.
     *
     * @return array{ok:bool,status:int,message:string,timeout:bool}
     */
    public static function verifyConnection(?string $environment = null): array
    {
        $environment ??= SdiConfig::environment();
        $token = SdiConfig::token($environment);
        if ($token === '') {
            return ['ok' => false, 'status' => 0, 'message' => 'Token non configurato per questo ambiente.', 'timeout' => false];
        }
        $res = self::json('GET', '/business_registry_configurations', null, $environment, $token);
        if ($res['timeout']) {
            return ['ok' => false, 'status' => $res['status'], 'message' => 'Timeout durante la verifica.', 'timeout' => true];
        }
        if ($res['status'] === 401 || $res['status'] === 403) {
            return ['ok' => false, 'status' => $res['status'], 'message' => 'Token non valido o senza gli scope necessari.', 'timeout' => false];
        }
        if ($res['ok']) {
            return ['ok' => true, 'status' => $res['status'], 'message' => 'Connessione riuscita sull’ambiente ' . $environment . '.', 'timeout' => false];
        }

        return ['ok' => false, 'status' => $res['status'], 'message' => $res['message'] !== '' ? $res['message'] : 'Verifica non riuscita.', 'timeout' => false];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function createBusinessRegistry(array $payload, ?string $environment = null): array
    {
        return self::json('POST', '/business_registry_configurations', $payload, $environment);
    }

    /**
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function getBusinessRegistry(string $fiscalId, ?string $environment = null): array
    {
        return self::json('GET', '/business_registry_configurations/' . rawurlencode($fiscalId), null, $environment);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function createApiConfiguration(array $payload, ?string $environment = null): array
    {
        return self::json('POST', '/api_configurations', $payload, $environment);
    }

    /**
     * @return array{ok:bool,status:int,message:string,timeout:bool,uuid:string,data:mixed}
     */
    public static function sendInvoiceXml(string $xml, string $endpoint, ?string $environment = null): array
    {
        $environment ??= SdiConfig::environment();
        $token = SdiConfig::token($environment);
        $url = SdiConfig::baseUrl($environment) . $endpoint;
        $res = self::transport()->request('POST', $url, [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/xml',
            'Accept' => 'application/json',
        ], $xml, 25);
        $parsed = self::decode($res, $token);
        $uuid = '';
        if (is_array($parsed['data']) && isset($parsed['data']['uuid'])) {
            $uuid = (string) $parsed['data']['uuid'];
        }

        return $parsed + ['uuid' => $uuid];
    }

    /**
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function getInvoice(string $uuid, ?string $environment = null): array
    {
        return self::json('GET', '/invoices/' . rawurlencode($uuid), null, $environment);
    }

    /**
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function listInvoices(array $query, ?string $environment = null): array
    {
        $qs = http_build_query($query);

        return self::json('GET', '/invoices' . ($qs !== '' ? '?' . $qs : ''), null, $environment);
    }

    /**
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    public static function invoiceNotifications(string $uuid, ?string $environment = null): array
    {
        return self::json('GET', '/invoices_notifications/' . rawurlencode($uuid), null, $environment);
    }

    /**
     * @return array{ok:bool,status:int,body:string,timeout:bool,message:string}
     */
    public static function downloadInvoiceXml(string $uuid, ?string $environment = null): array
    {
        $environment ??= SdiConfig::environment();
        $token = SdiConfig::token($environment);
        $url = SdiConfig::baseUrl($environment) . '/invoices_download/' . rawurlencode($uuid);
        $res = self::transport()->request('GET', $url, [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/xml',
        ], '', 25);

        return [
            'ok' => $res['status'] >= 200 && $res['status'] < 300 && $res['body'] !== '',
            'status' => $res['status'],
            'body' => $res['body'],
            'timeout' => $res['timeout'],
            'message' => SecretBox::redact($res['error'], $token),
        ];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    private static function json(string $method, string $path, ?array $payload, ?string $environment = null, ?string $token = null): array
    {
        $environment ??= SdiConfig::environment();
        $token ??= SdiConfig::token($environment);
        $url = SdiConfig::baseUrl($environment) . $path;
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ];
        $body = '';
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        }
        $res = self::transport()->request($method, $url, $headers, $body, 20);

        return self::decode($res, $token);
    }

    /**
     * @param array{status:int,body:string,error:string,timeout:bool} $res
     * @return array{ok:bool,status:int,message:string,timeout:bool,data:mixed}
     */
    private static function decode(array $res, string $token): array
    {
        if ($res['timeout']) {
            return ['ok' => false, 'status' => $res['status'], 'message' => 'Timeout nella chiamata a OpenAPI.', 'timeout' => true, 'data' => null];
        }
        if ($res['error'] !== '') {
            return ['ok' => false, 'status' => $res['status'], 'message' => SecretBox::redact($res['error'], $token), 'timeout' => false, 'data' => null];
        }
        $decoded = json_decode($res['body'], true);
        $message = '';
        $data = null;
        $success = $res['status'] >= 200 && $res['status'] < 300;
        if (is_array($decoded)) {
            $data = $decoded['data'] ?? $decoded;
            $message = is_string($decoded['message'] ?? null) ? (string) $decoded['message'] : '';
            if (array_key_exists('success', $decoded)) {
                $success = $success && !empty($decoded['success']);
            }
            if (!$success && is_string($decoded['error'] ?? null) && $decoded['error'] !== '') {
                $message = (string) $decoded['error'];
            } elseif (!$success && is_numeric($decoded['error'] ?? null)) {
                $message = trim($message . ' (codice ' . $decoded['error'] . ')');
            }
        } elseif (!$success) {
            $message = 'Risposta OpenAPI non valida.';
        }
        if ($res['status'] === 401 || $res['status'] === 403) {
            $message = 'Token non valido o senza gli scope necessari.';
        }

        return [
            'ok' => $success,
            'status' => $res['status'],
            'message' => SecretBox::redact($message, $token),
            'timeout' => false,
            'data' => $data,
        ];
    }
}
