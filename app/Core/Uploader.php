<?php

declare(strict_types=1);

namespace App\Core;

final class Uploader
{
    private const ALLOWED = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    /**
     * @param array<string, mixed> $file
     */
    public static function image(array $file, string $directory, int $maxBytes = 2097152): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Caricamento non riuscito.');
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            throw new \RuntimeException('File troppo grande (max ' . (int) round($maxBytes / 1048576) . ' MB).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp) && !is_file($tmp)) {
            throw new \RuntimeException('File temporaneo non valido.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';
        if (!isset(self::ALLOWED[$mime])) {
            throw new \RuntimeException('Formato non consentito. Usa PNG, JPG, WEBP, SVG o ICO.');
        }

        if ($mime === 'image/svg+xml') {
            $svg = (string) file_get_contents($tmp);
            if (preg_match('/<script|on\w+=|javascript:/i', $svg)) {
                throw new \RuntimeException('SVG non sicuro.');
            }
        }

        $dir = App::path('public/uploads/' . trim($directory, '/'));
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . self::ALLOWED[$mime];
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($tmp, $dest) && !rename($tmp, $dest)) {
            throw new \RuntimeException('Impossibile salvare il file.');
        }
        return '/uploads/' . trim($directory, '/') . '/' . $name;
    }

    /**
     * @param array<string, mixed> $file
     */
    public static function video(array $file, string $directory, int $maxBytes = 12582912): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Caricamento non riuscito.');
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            throw new \RuntimeException('Video troppo grande (max ' . (int) round($maxBytes / 1048576) . ' MB).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new \RuntimeException('File temporaneo non valido.');
        }
        $allowed = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';
        if (!isset($allowed[$mime])) {
            throw new \RuntimeException('Formato video non consentito. Usa MP4 o WebM.');
        }
        $dir = App::path('public/uploads/' . trim($directory, '/'));
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new \RuntimeException('Impossibile salvare il video.');
        }
        return '/uploads/' . trim($directory, '/') . '/' . $name;
    }

    /**
     * Carica un documento o file generico (PDF, Office, immagini, testo, zip).
     *
     * @param array<string, mixed> $file
     * @return array{path:string,mime:string,size:int,original:string,ext:string}
     */
    public static function document(array $file, string $directory, int $maxBytes = 20971520): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Caricamento non riuscito.');
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            throw new \RuntimeException('File troppo grande (max ' . (int) round($maxBytes / 1048576) . ' MB).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new \RuntimeException('File temporaneo non valido.');
        }
        $allowed = [
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/pkcs7-mime' => 'p7m',
            'application/x-pkcs7-mime' => 'p7m',
            'application/pkcs7-signature' => 'p7m',
            'application/x-pkcs7-signature' => 'p7m',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';
        $original = (string) ($file['name'] ?? 'file');
        $extFromName = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset($allowed[$mime])) {
            // Alcuni browser inviano application/octet-stream: usa l'estensione.
            $byExt = [
                'pdf' => 'pdf', 'doc' => 'doc', 'docx' => 'docx', 'xls' => 'xls', 'xlsx' => 'xlsx',
                'ppt' => 'ppt', 'pptx' => 'pptx', 'txt' => 'txt', 'csv' => 'csv', 'zip' => 'zip',
                'png' => 'png', 'jpg' => 'jpg', 'jpeg' => 'jpg', 'webp' => 'webp', 'gif' => 'gif',
                'p7m' => 'p7m', 'p7s' => 'p7m',
            ];
            if (in_array($mime, ['application/octet-stream', 'application/x-pkcs7-certificates', 'text/plain'], true)
                && isset($byExt[$extFromName])
            ) {
                $ext = $byExt[$extFromName];
                if ($ext === 'p7m' && $mime === 'text/plain') {
                    // PEM P7M a volte rilevato come text/plain
                    $mime = 'application/pkcs7-mime';
                }
            } elseif (isset($byExt[$extFromName]) && $byExt[$extFromName] === 'p7m') {
                $ext = 'p7m';
                $mime = 'application/pkcs7-mime';
            } else {
                throw new \RuntimeException('Formato non consentito. Usa PDF, Office, P7M, immagini, testo o ZIP.');
            }
        } else {
            $ext = $allowed[$mime];
        }
        $dir = App::path('public/uploads/' . trim($directory, '/'));
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new \RuntimeException('Impossibile salvare il file.');
        }

        return [
            'path' => '/uploads/' . trim($directory, '/') . '/' . $name,
            'mime' => $mime !== '' ? $mime : 'application/octet-stream',
            'size' => (int) ($file['size'] ?? filesize($dest) ?: 0),
            'original' => mb_substr($original, 0, 240),
            'ext' => $ext,
        ];
    }
}
