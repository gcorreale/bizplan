<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\SafeProcess;

/**
 * Metadati e utilità per il visualizzatore file (PDF/DOCX/XLSX/P7M/immagini/testo).
 */
final class FilePreview
{
    public const MAX_CONVERT_BYTES = 20971520;
    public const CONVERT_TIMEOUT = 60;

    /** @return 'pdf'|'docx'|'doc'|'xlsx'|'image'|'text'|'p7m'|'unsupported' */
    public static function viewerFor(string $name, string $mime = '', string $content = ''): string
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $mime = strtolower(trim($mime));

        // Estensioni Office/PDF note: non snifare come P7M (evita falsi positivi).
        $knownOffice = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'ppt', 'odt', 'ods'];
        $p7mByName = in_array($ext, ['p7m', 'p7s'], true) || str_contains($mime, 'pkcs7');
        if ($p7mByName) {
            return 'p7m';
        }
        if ($content !== '' && !in_array($ext, $knownOffice, true) && P7mExtractor::looksLikeP7m($content, $name)) {
            return 'p7m';
        }
        if ($ext === 'pdf' || $mime === 'application/pdf' || str_starts_with($content, '%PDF')) {
            return 'pdf';
        }
        if ($ext === 'docx' || str_contains($mime, 'wordprocessingml')) {
            return 'docx';
        }
        if ($ext === 'doc' || $mime === 'application/msword') {
            return 'doc';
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

    public static function unsupportedMessage(string $viewer, string $name = ''): string
    {
        if ($viewer === 'doc') {
            return 'Il formato Word legacy (.doc) non è supportato in anteprima. Scarica il file'
                . (FilePreview::sofficeAvailable()
                    ? ' oppure convertilo in PDF sul server (LibreOffice disponibile).'
                    : ' oppure aprilo con un’applicazione desktop. Per l’anteprima usa .docx.');
        }
        if ($name !== '') {
            return 'Formato non supportato per l’anteprima (' . $name . ').';
        }
        return 'Formato non supportato per l’anteprima.';
    }

    /**
     * Converte un file Office in PDF con LibreOffice se disponibile.
     *
     * @return array{ok:bool,path?:string,error?:string,engine?:string,cleanup?:string}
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
        if (!SafeProcess::functionAllowed('proc_open')) {
            return [
                'ok' => false,
                'error' => 'proc_open disabilitato: impossibile usare LibreOffice. Usa «Salva come PDF» lato client.',
                'engine' => 'none',
            ];
        }

        $dir = self::tempConvertDir();
        if ($dir === null) {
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
        $run = SafeProcess::run($cmd, $dir, self::CONVERT_TIMEOUT);
        if (!$run['ok']) {
            $err = trim($run['stderr'] !== '' ? $run['stderr'] : (string) ($run['error'] ?? 'Conversione PDF fallita.'));
            self::cleanupDir($dir);
            return [
                'ok' => false,
                'error' => mb_substr($err, 0, 240),
                'engine' => 'soffice',
            ];
        }

        $pdfName = preg_replace('/\.[^.]+$/', '', $safeName) . '.pdf';
        $pdfPath = $dir . '/' . $pdfName;
        if (!is_file($pdfPath) || filesize($pdfPath) < 1) {
            self::cleanupDir($dir);
            return [
                'ok' => false,
                'error' => 'Conversione PDF fallita (file non prodotto).',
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
        $allowedRoots = [
            App::path('storage/cache/pdf-convert'),
            rtrim((string) sys_get_temp_dir(), "/\\") . '/bizplan-pdf-convert',
        ];
        $real = @realpath($dir);
        if ($real === false) {
            return;
        }
        foreach ($allowedRoots as $base) {
            $baseReal = @realpath($base);
            if ($baseReal !== false && str_starts_with($real, $baseReal)) {
                self::cleanupDir($real);
                return;
            }
        }
    }

    public static function sofficeAvailable(): bool
    {
        try {
            return self::sofficeBinary() !== null && SafeProcess::functionAllowed('proc_open');
        } catch (\Throwable $e) {
            SafeProcess::log('FilePreview::sofficeAvailable: ' . $e->getMessage());
            return false;
        }
    }

    private static function sofficeBinary(): ?string
    {
        return SafeProcess::findBinary([
            '/usr/bin/soffice',
            '/usr/bin/libreoffice',
            '/snap/bin/libreoffice',
            '/usr/lib/libreoffice/program/soffice',
            '/opt/libreoffice/program/soffice',
        ]);
    }

    private static function tempConvertDir(): ?string
    {
        $candidates = [
            App::path('storage/cache/pdf-convert'),
            rtrim((string) sys_get_temp_dir(), "/\\") . '/bizplan-pdf-convert',
        ];
        foreach ($candidates as $base) {
            if (!SafeProcess::pathAllowed($base) && self::openBasedirActive()) {
                // /tmp is usually allowed; storage should be under app root
                continue;
            }
            if (!is_dir($base) && !@mkdir($base, 0750, true) && !is_dir($base)) {
                continue;
            }
            if (!is_writable($base)) {
                continue;
            }
            $dir = $base . '/t' . bin2hex(random_bytes(8));
            if (@mkdir($dir, 0750, true) || is_dir($dir)) {
                return $dir;
            }
        }
        return null;
    }

    private static function openBasedirActive(): bool
    {
        return SafeProcess::openBasedir() !== null;
    }

    private static function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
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
