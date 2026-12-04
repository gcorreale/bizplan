<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\SafeProcess;

/**
 * Apre buste CAdES/PKCS#7 (.p7m) estraendo solo il contenuto originale.
 * Nessuna verifica della firma (equivalente a openssl -noverify).
 */
final class P7mExtractor
{
    public const MAX_BYTES = 20971520; // 20 MB
    public const MAX_DEPTH = 5;
    public const TIMEOUT_SECONDS = 20;

    /**
     * @return array{content:string,name:string,mime:string,ext:string,depth:int}
     */
    public static function extractFromFile(string $absolutePath, string $originalName = ''): array
    {
        if ($absolutePath === '' || !is_file($absolutePath)) {
            throw new \RuntimeException('File P7M non trovato.');
        }
        $size = filesize($absolutePath);
        if ($size === false || $size < 1) {
            throw new \RuntimeException('File P7M vuoto.');
        }
        if ($size > self::MAX_BYTES) {
            throw new \RuntimeException('File P7M troppo grande per l’estrazione (max 20 MB).');
        }
        $raw = (string) file_get_contents($absolutePath);
        if ($raw === '') {
            throw new \RuntimeException('Impossibile leggere il file P7M.');
        }

        return self::extractFromBytes($raw, $originalName !== '' ? $originalName : basename($absolutePath));
    }

    /**
     * @return array{content:string,name:string,mime:string,ext:string,depth:int}
     */
    public static function extractFromBytes(string $raw, string $originalName = 'documento.p7m'): array
    {
        if (strlen($raw) > self::MAX_BYTES) {
            throw new \RuntimeException('File P7M troppo grande per l’estrazione (max 20 MB).');
        }

        $name = self::guessOriginalName($originalName);
        $content = $raw;
        $depth = 0;

        while ($depth < self::MAX_DEPTH && self::looksLikeP7m($content, $name)) {
            $content = self::unwrapOnce($content);
            $depth++;
            $name = self::stripP7mExtension($name);
            if ($content === '') {
                throw new \RuntimeException('Contenuto P7M vuoto dopo l’estrazione.');
            }
            if (strlen($content) > self::MAX_BYTES) {
                throw new \RuntimeException('Contenuto estratto troppo grande (max 20 MB).');
            }
        }

        if ($depth === 0) {
            throw new \RuntimeException('Il file non sembra una busta P7M/PKCS#7 valida.');
        }
        if (self::looksLikeP7m($content, $name)) {
            throw new \RuntimeException('Troppe buste P7M annidate (max ' . self::MAX_DEPTH . ').');
        }

        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $mime = self::mimeFromExtension($ext, $content);

        return [
            'content' => $content,
            'name' => $name !== '' ? $name : ('documento.' . ($ext !== '' ? $ext : 'bin')),
            'mime' => $mime,
            'ext' => $ext,
            'depth' => $depth,
        ];
    }

    public static function guessOriginalName(string $originalName): string
    {
        $base = trim(str_replace(["\0", '/', '\\'], '', $originalName));
        if ($base === '') {
            return 'documento.p7m';
        }
        $base = basename($base);
        return mb_substr($base, 0, 240);
    }

    public static function stripP7mExtension(string $name): string
    {
        $out = $name;
        while (preg_match('/\.(p7m|p7s)$/i', $out) === 1) {
            $out = (string) preg_replace('/\.(p7m|p7s)$/i', '', $out);
        }
        $out = trim($out);
        return $out !== '' ? $out : 'documento.bin';
    }

    public static function looksLikeP7m(string $content, string $name = ''): bool
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['p7m', 'p7s'], true)) {
            return true;
        }
        $trim = ltrim($content);
        if ($trim === '') {
            return false;
        }
        if (str_starts_with($trim, '-----BEGIN')) {
            return (bool) preg_match('/BEGIN (PKCS7|CMS|CERTIFICATE|SIGNED)/i', $trim);
        }
        // DER: SEQUENCE tag
        if ($content[0] === "\x30") {
            // Heuristic: contains signedData OID 1.2.840.113549.1.7.2
            $oid = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02";
            if (str_contains($content, $oid)) {
                return true;
            }
            // enveloping data OID 1.2.840.113549.1.7.1 (data) inside PKCS7 is common too
            $dataOid = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x01";
            if (str_contains($content, $dataOid) && strlen($content) > 64) {
                return true;
            }
        }
        // Base64 blob without headers
        if (preg_match('/^[A-Za-z0-9+\/=\\r\\n]+$/', $trim) === 1 && strlen($trim) > 64) {
            $decoded = base64_decode(preg_replace('/\\s+/', '', $trim) ?? '', true);
            if (is_string($decoded) && $decoded !== '' && $decoded[0] === "\x30") {
                return self::looksLikeP7m($decoded, 'x.p7m');
            }
        }

        return false;
    }

    private static function unwrapOnce(string $raw): string
    {
        $normalized = self::normalizeInput($raw);
        $errors = [];

        try {
            return self::extractWithOpenSslCli($normalized['bytes'], $normalized['inform']);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        $alt = $normalized['inform'] === 'PEM' ? 'DER' : 'PEM';
        try {
            return self::extractWithOpenSslCli($normalized['bytes'], $alt);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        try {
            return self::extractWithPhpOpenSsl($normalized['bytes'], $normalized['der']);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        try {
            return self::extractWithAsn1($normalized['der']);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        throw new \RuntimeException(
            'Impossibile estrarre il contenuto dal P7M. '
            . implode(' ', array_unique(array_filter($errors)))
        );
    }

    /**
     * @return array{bytes:string,der:string,inform:string}
     */
    private static function normalizeInput(string $raw): array
    {
        $trim = ltrim($raw);
        if (str_starts_with($trim, '-----BEGIN')) {
            return ['bytes' => $trim, 'der' => self::pemToDer($trim), 'inform' => 'PEM'];
        }
        if ($raw !== '' && $raw[0] === "\x30") {
            return ['bytes' => $raw, 'der' => $raw, 'inform' => 'DER'];
        }
        $compact = preg_replace('/\s+/', '', $trim) ?? '';
        if ($compact !== '' && preg_match('/^[A-Za-z0-9+\/=]+$/', $compact) === 1) {
            $decoded = base64_decode($compact, true);
            if (is_string($decoded) && $decoded !== '' && $decoded[0] === "\x30") {
                $pem = "-----BEGIN PKCS7-----\n"
                    . chunk_split(base64_encode($decoded), 64, "\n")
                    . "-----END PKCS7-----\n";
                return ['bytes' => $pem, 'der' => $decoded, 'inform' => 'PEM'];
            }
        }

        return ['bytes' => $raw, 'der' => $raw, 'inform' => 'DER'];
    }

    private static function pemToDer(string $pem): string
    {
        $body = preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $pem) ?? '';
        $der = base64_decode($body, true);
        if (!is_string($der) || $der === '') {
            throw new \RuntimeException('PEM P7M non decodificabile.');
        }
        return $der;
    }

    private static function extractWithOpenSslCli(string $bytes, string $inform): string
    {
        if (!SafeProcess::functionAllowed('proc_open')) {
            throw new \RuntimeException('proc_open non disponibile (disable_functions).');
        }
        $bin = self::opensslBinary();
        if ($bin === null) {
            throw new \RuntimeException('openssl CLI non disponibile o fuori open_basedir.');
        }

        $dir = self::tempDir();
        $in = $dir . '/in.p7m';
        $out = $dir . '/out.bin';
        if (@file_put_contents($in, $bytes) === false) {
            self::cleanupDir($dir);
            throw new \RuntimeException('Impossibile creare file temporaneo P7M.');
        }

        $inform = strtoupper($inform) === 'PEM' ? 'PEM' : 'DER';
        $commands = [
            [$bin, 'cms', '-verify', '-noverify', '-inform', $inform, '-in', $in, '-out', $out],
            [$bin, 'smime', '-verify', '-noverify', '-inform', $inform, '-in', $in, '-out', $out],
        ];

        $lastError = '';
        foreach ($commands as $cmd) {
            @unlink($out);
            $run = SafeProcess::run($cmd, $dir, self::TIMEOUT_SECONDS);
            if ($run['ok'] && is_file($out) && filesize($out) > 0) {
                $content = (string) file_get_contents($out);
                self::cleanupDir($dir);
                return $content;
            }
            $lastError = trim($run['stderr'] !== '' ? $run['stderr'] : (string) ($run['error'] ?? ('exit ' . $run['exit'])));
        }

        self::cleanupDir($dir);
        throw new \RuntimeException('openssl CLI: ' . mb_substr($lastError, 0, 240));
    }

    /**
     * Fallback con estensione PHP openssl (senza CLI), flags NOVERIFY.
     */
    private static function extractWithPhpOpenSsl(string $bytes, string $der): string
    {
        if (!\extension_loaded('openssl')) {
            throw new \RuntimeException('Estensione PHP openssl non caricata.');
        }
        $dir = self::tempDir();
        $in = $dir . '/in.p7m';
        $out = $dir . '/out.bin';
        $pem = $bytes;
        if ($bytes !== '' && $bytes[0] === "\x30") {
            $pem = "-----BEGIN PKCS7-----\n"
                . chunk_split(base64_encode($bytes), 64, "\n")
                . "-----END PKCS7-----\n";
        }
        if (@file_put_contents($in, $pem) === false) {
            self::cleanupDir($dir);
            throw new \RuntimeException('Temp P7M non scrivibile.');
        }

        $flags = defined('PKCS7_NOVERIFY') ? (int) constant('PKCS7_NOVERIFY') : 32;
        if (defined('PKCS7_NOSIGS')) {
            $flags |= (int) constant('PKCS7_NOSIGS');
        }
        $ok = false;
        try {
            // openssl_pkcs7_verify estrae il contenuto in $out anche con verifica disabilitata.
            $ok = @\openssl_pkcs7_verify($in, $flags, null, [], null, $out);
        } catch (\Throwable $e) {
            self::cleanupDir($dir);
            throw new \RuntimeException('openssl_pkcs7_verify: ' . $e->getMessage());
        }
        if ($ok === true && is_file($out) && filesize($out) > 0) {
            $content = (string) file_get_contents($out);
            self::cleanupDir($dir);
            return $content;
        }

        // Alcune build PHP accettano solo PEM; riprova con DER grezzo in file .p7b
        if ($der !== '' && $der[0] === "\x30") {
            $inDer = $dir . '/in.der.p7m';
            @file_put_contents($inDer, $der);
            @unlink($out);
            $ok2 = @\openssl_pkcs7_verify($inDer, $flags, null, [], null, $out);
            if ($ok2 === true && is_file($out) && filesize($out) > 0) {
                $content = (string) file_get_contents($out);
                self::cleanupDir($dir);
                return $content;
            }
        }

        $err = '';
        while ($msg = \openssl_error_string()) {
            $err .= $msg . ' ';
        }
        self::cleanupDir($dir);
        throw new \RuntimeException('openssl PHP: ' . mb_substr(trim($err) !== '' ? $err : 'estrazione fallita', 0, 240));
    }

    /**
     * Fallback puro PHP: cerca eContent OCTET STRING in SignedData DER.
     */
    private static function extractWithAsn1(string $der): string
    {
        if ($der === '' || $der[0] !== "\x30") {
            throw new \RuntimeException('DER PKCS#7 non valido.');
        }

        // Prefer encapsulated content after data OID 1.2.840.113549.1.7.1
        $dataOid = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x01";
        $pos = strpos($der, $dataOid);
        if ($pos !== false) {
            $cursor = $pos + strlen($dataOid);
            $extracted = self::readExplicitOctetAfter($der, $cursor);
            if ($extracted !== null && $extracted !== '') {
                return $extracted;
            }
        }

        // Fallback: largest OCTET STRING that is not an OID-sized blob
        $best = '';
        $offset = 0;
        $len = strlen($der);
        while ($offset < $len) {
            $tag = ord($der[$offset]);
            if ($tag !== 0x04 && $tag !== 0x24) { // OCTET STRING / constructed
                $offset++;
                continue;
            }
            try {
                [$content, $next] = self::readTlv($der, $offset);
                if (strlen($content) > strlen($best) && strlen($content) > 16) {
                    $best = $content;
                }
                $offset = max($offset + 1, $next);
            } catch (\Throwable) {
                $offset++;
            }
        }
        if ($best === '') {
            throw new \RuntimeException('Nessun contenuto encapsulated trovato nel PKCS#7.');
        }
        return $best;
    }

    private static function readExplicitOctetAfter(string $der, int $offset): ?string
    {
        $len = strlen($der);
        while ($offset < $len) {
            $tag = ord($der[$offset]);
            // [0] EXPLICIT context or OCTET STRING
            if ($tag === 0xA0 || $tag === 0x04 || $tag === 0x24) {
                try {
                    [$inner, $next] = self::readTlv($der, $offset);
                    if ($tag === 0xA0) {
                        // unwrap one level to OCTET STRING
                        if ($inner !== '' && (ord($inner[0]) === 0x04 || ord($inner[0]) === 0x24)) {
                            [$payload] = self::readTlv($inner, 0);
                            return $payload;
                        }
                        // some structures put raw content directly
                        if ($inner !== '') {
                            return $inner;
                        }
                    }
                    if ($tag === 0x04 || $tag === 0x24) {
                        return $inner;
                    }
                    $offset = $next;
                    continue;
                } catch (\Throwable) {
                    $offset++;
                    continue;
                }
            }
            if ($tag === 0x05) { // NULL — empty content
                return null;
            }
            // skip other TLVs
            try {
                [, $next] = self::readTlv($der, $offset);
                $offset = $next;
            } catch (\Throwable) {
                return null;
            }
            // only look immediately after OID
            break;
        }
        return null;
    }

    /**
     * @return array{0:string,1:int}
     */
    private static function readTlv(string $der, int $offset): array
    {
        $len = strlen($der);
        if ($offset >= $len) {
            throw new \RuntimeException('TLV fuori bound.');
        }
        $offset++; // skip tag
        if ($offset >= $len) {
            throw new \RuntimeException('TLV senza lunghezza.');
        }
        $first = ord($der[$offset]);
        $offset++;
        if (($first & 0x80) === 0) {
            $length = $first;
        } else {
            $count = $first & 0x7f;
            if ($count < 1 || $count > 4 || $offset + $count > $len) {
                throw new \RuntimeException('Lunghezza TLV non valida.');
            }
            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($der[$offset + $i]);
            }
            $offset += $count;
        }
        if ($length < 0 || $offset + $length > $len) {
            throw new \RuntimeException('Payload TLV non valido.');
        }
        return [substr($der, $offset, $length), $offset + $length];
    }

    public static function mimeFromExtension(string $ext, string $content = ''): string
    {
        $map = [
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'xml' => 'application/xml',
            'json' => 'application/json',
        ];
        if (isset($map[$ext])) {
            return $map[$ext];
        }
        if ($content !== '') {
            if (str_starts_with($content, '%PDF')) {
                return 'application/pdf';
            }
            if (str_starts_with($content, "\x89PNG")) {
                return 'image/png';
            }
            if (str_starts_with($content, "\xff\xd8\xff")) {
                return 'image/jpeg';
            }
            if (str_starts_with($content, 'PK')) {
                // zip-based office
                return 'application/zip';
            }
        }
        return 'application/octet-stream';
    }

    private static function opensslBinary(): ?string
    {
        return SafeProcess::findBinary([
            '/usr/bin/openssl',
            '/bin/openssl',
            '/usr/local/bin/openssl',
        ]);
    }

    private static function tempDir(): string
    {
        $candidates = [
            App::path('storage/cache/p7m'),
            rtrim((string) sys_get_temp_dir(), "/\\") . '/bizplan-p7m',
        ];
        foreach ($candidates as $base) {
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
        throw new \RuntimeException('Impossibile creare directory temporanea P7M (storage/ o /tmp).');
    }

    private static function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (@scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                self::cleanupDir($path);
            }
        }
        @rmdir($dir);
    }
}
