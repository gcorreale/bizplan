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
}
