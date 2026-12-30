<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

/**
 * Cifratura autenticata AES-256-GCM. La chiave sta in APP_KEY, fuori dal database.
 */
final class SecretBox
{
    private const PREFIX = 'enc:v1:';

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || $tag === '') {
            throw new RuntimeException('Impossibile cifrare il segreto.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? '' : $plain;
    }

    public static function isEncrypted(string $stored): bool
    {
        return str_starts_with($stored, self::PREFIX);
    }

    public static function last4(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '';
        }
        $len = strlen($plain);

        return $len <= 4 ? str_repeat('•', $len) : substr($plain, -4);
    }

    public static function redact(string $text, string ...$secrets): string
    {
        foreach ($secrets as $secret) {
            $secret = trim($secret);
            if ($secret === '') {
                continue;
            }
            $text = str_replace($secret, '[redatto]', $text);
        }

        return $text;
    }

    private static function key(): string
    {
        $appKey = (string) Env::get('APP_KEY', '');
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY mancante: impossibile cifrare i segreti.');
        }

        return hash('sha256', $appKey, true);
    }
}
