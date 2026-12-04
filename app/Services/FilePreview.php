<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;

/**
 * Metadati e utilità per il visualizzatore file (PDF/DOCX/XLSX/P7M/immagini/testo).
 */
final class FilePreview
{
    public const MAX_CONVERT_BYTES = 20971520;
    public const CONVERT_TIMEOUT = 60;

    /** @return 'pdf'|'docx'|'xlsx'|'image'|'text'|'p7m'|'unsupported' */
    public static function viewerFor(string $name, string $mime = '', string $content = ''): string
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $mime = strtolower(trim($mime));

        if (in_array($ext, ['p7m', 'p7s'], true)
            || str_contains($mime, 'pkcs7')
            || ($content !== '' && P7mExtractor::looksLikeP7m($content, $name))
        ) {
            return 'p7m';
        }
        if ($ext === 'pdf' || $mime === 'application/pdf' || str_starts_with($content, '%PDF')) {
            return 'pdf';
        }
        if ($ext === 'docx' || str_contains($mime, 'wordprocessingml')) {
            return 'docx';
        }
        if ($ext === 'xlsx' || str_contains($mime, 'spreadsheetml')) {
            return 'xlsx';
        }
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true) || str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (in_array($ext, ['txt', 'csv', 'log', 'json', 'xml', 'md'], true)
            || str_starts_with($mime, 'text/')
            || $mime === 'application/json'
            || $mime === 'application/xml'
        ) {
            return 'text';
        }

        return 'unsupported';
    }

    public static function isPreviewable(string $viewer): bool
    {
        return in_array($viewer, ['pdf', 'docx', 'xlsx', 'image', 'text', 'p7m'], true);
    }

    /**
     * Converte un file Office in PDF con LibreOffice se disponibile.
     *
     * @return array{ok:bool,path?:string,error?:string,engine?:string}
     */
    public static function convertToPdf(string $absolutePath, string $originalName): array
    {
        if (!is_file($absolutePath)) {
            return ['ok' => false, 'error' => 'File sorgente non trovato.'];
        }
        $size = filesize($absolutePath);
        if ($size === false || $size < 1) {
            return ['ok' => false, 'error' => 'File vuoto.'];
        }
        if ($size > self::MAX_CONVERT_BYTES) {
            return ['ok' => false, 'error' => 'File troppo grande per la conversione server (max 20 MB).'];
        }

        $soffice = self::sofficeBinary();
        if ($soffice === null) {
            return ['ok' => false, 'error' => 'LibreOffice non disponibile sul server.', 'engine' => 'none'];
        }

        $dir = App::path('storage/cache/pdf-convert/t' . bin2hex(random_bytes(8)));
        if (!@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Impossibile creare directory temporanea.'];
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($originalName)) ?: 'document.bin';
        $ext = strtolower((string) pathinfo($safeName, PATHINFO_EXTENSION));
        if ($ext === '') {
            $safeName .= '.bin';
        }
        $input = $dir . '/' . $safeName;
        if (!@copy($absolutePath, $input)) {
            self::cleanupDir($dir);
            return ['ok' => false, 'error' => 'Copia temporanea fallita.'];
        }

        $profile = $dir . '/profile';
        @mkdir($profile, 0750, true);
        $cmd = [
            $soffice,
            '--headless',
            '--nologo',
            '--nolockcheck',
            '--nodefault',
            '--norestore',
            '-env:UserInstallation=file://' . $profile,
            '--convert-to', 'pdf',
            '--outdir', $dir,
            $input,
        ];
        $errFile = $dir . '/err.txt';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $errFile, 'w'],
            2 => ['file', $errFile, 'a'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes, $dir, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            self::cleanupDir($dir);
            return ['ok' => false, 'error' => 'Impossibile avviare LibreOffice.', 'engine' => 'soffice'];
        }
        fclose($pipes[0]);
        $start = time();
        $exit = -1;
        do {
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                proc_close($proc);
                break;
            }
            if ((time() - $start) >= self::CONVERT_TIMEOUT) {
                proc_terminate($proc, 9);
                proc_close($proc);
                self::cleanupDir($dir);
                return ['ok' => false, 'error' => 'Timeout conversione PDF.', 'engine' => 'soffice'];
            }
            usleep(100000);
        } while (true);

        $pdfName = preg_replace('/\.[^.]+$/', '', $safeName) . '.pdf';
        $pdfPath = $dir . '/' . $pdfName;
        if ($exit !== 0 || !is_file($pdfPath) || filesize($pdfPath) < 1) {
            $err = is_file($errFile) ? trim((string) file_get_contents($errFile)) : '';
            self::cleanupDir($dir);
            return [
                'ok' => false,
                'error' => $err !== '' ? mb_substr($err, 0, 240) : 'Conversione PDF fallita.',
                'engine' => 'soffice',
            ];
        }

        return ['ok' => true, 'path' => $pdfPath, 'engine' => 'soffice', 'cleanup' => $dir];
    }

    public static function cleanupConvertDir(?string $dir): void
    {
        if ($dir === null || $dir === '') {
            return;
        }
        $base = realpath(App::path('storage/cache/pdf-convert'));
        $real = realpath($dir);
        if ($base === false || $real === false || !str_starts_with($real, $base)) {
            return;
        }
        self::cleanupDir($real);
    }

    public static function sofficeAvailable(): bool
    {
        return self::sofficeBinary() !== null;
    }

    private static function sofficeBinary(): ?string
    {
        foreach ([
            '/usr/bin/soffice',
            '/usr/bin/libreoffice',
            '/snap/bin/libreoffice',
            'soffice',
            'libreoffice',
        ] as $candidate) {
            if (!str_contains($candidate, '/')) {
                $which = trim((string) shell_exec('command -v ' . escapeshellarg($candidate) . ' 2>/dev/null'));
                if ($which !== '' && is_executable($which)) {
                    return $which;
                }
                continue;
            }
            if (is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                self::cleanupDir($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public static function safeResolveUpload(string $webPath): ?string
    {
        if ($webPath === '' || !str_starts_with($webPath, '/uploads/')) {
            return null;
        }
        if (str_contains($webPath, '..') || str_contains($webPath, "\0")) {
            return null;
        }
        $full = App::path('public' . $webPath);
        $uploadsRoot = realpath(App::path('public/uploads'));
        $real = realpath($full);
        if ($uploadsRoot === false || $real === false || !str_starts_with($real, $uploadsRoot)) {
            return null;
        }
        if (!is_file($real)) {
            return null;
        }
        return $real;
    }
}
