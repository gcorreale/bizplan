<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Models\Contact;
use App\Models\Household;

final class SupplierInvoiceImporter
{
    public const MAX_FILES = 20;
    public const MAX_FILE_BYTES = 20971520;
    public const MAX_ZIP_ENTRIES = 40;

    /**
     * @param list<array{name:string,tmp:string,size:int,error:int}> $files
     * @return array{token:string,items:list<array<string,mixed>>}
     */
    public static function preview(int $userId, array $files): array
    {
        if ($files === []) {
            throw new \RuntimeException('Seleziona almeno un file XML, P7M o ZIP.');
        }
        if (count($files) > self::MAX_FILES) {
            throw new \RuntimeException('Puoi caricare al massimo ' . self::MAX_FILES . ' file.');
        }
        $hid = Household::ensure($userId);
        $company = Household::fiscalProfile($userId);
        $token = bin2hex(random_bytes(12));
        $dir = self::stageDir($token);
        $items = [];
        foreach ($files as $file) {
            $name = (string) ($file['name'] ?? 'file');
            $tmp = (string) ($file['tmp'] ?? '');
            $size = (int) ($file['size'] ?? 0);
            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_file($tmp)) {
                $items[] = ['filename' => $name, 'ok' => false, 'error' => 'Caricamento non riuscito.', 'invoices' => []];
                continue;
            }
            if ($size > self::MAX_FILE_BYTES) {
                $items[] = ['filename' => $name, 'ok' => false, 'error' => 'File troppo grande (max 20 MB).', 'invoices' => []];
                continue;
            }
            $bytes = (string) file_get_contents($tmp);
            $stored = $dir . '/' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($name));
            file_put_contents($stored, $bytes);
            try {
                $xmls = self::extractXmlDocuments($name, $bytes);
            } catch (\Throwable $e) {
                $items[] = ['filename' => $name, 'ok' => false, 'error' => $e->getMessage(), 'invoices' => []];
                continue;
            }
            $invoices = [];
            foreach ($xmls as $xmlDoc) {
                try {
                    foreach (FatturaPaReader::parseAll($xmlDoc['xml']) as $parsed) {
                        $invoices[] = self::enrich($userId, $hid, $company, $parsed, $xmlDoc['xml'], $xmlDoc['name'], $stored);
                    }
                } catch (\Throwable $e) {
                    $invoices[] = ['ok' => false, 'error' => $e->getMessage(), 'filename' => $xmlDoc['name']];
                }
            }
            $items[] = [
                'filename' => $name,
                'ok' => $invoices !== [],
                'error' => $invoices === [] ? 'Nessuna fattura nel file.' : '',
                'invoices' => $invoices,
                'stored' => $stored,
            ];
        }

        return ['token' => $token, 'items' => $items];
    }

    /**
     * @param array{token:string,items:list<array<string,mixed>>} $preview
     * @param array<string, mixed> $choices
     * @return list<array<string, mixed>>
     */
    public static function confirm(int $userId, array $preview, array $choices = []): array
    {
        $hid = Household::ensure($userId);
        $results = [];
        foreach ($preview['items'] as $itemIndex => $item) {
            foreach (($item['invoices'] ?? []) as $invIndex => $invoice) {
                if (empty($invoice['ok'])) {
                    $results[] = ['ok' => false, 'message' => (string) ($invoice['error'] ?? 'Fattura non valida.')];
                    continue;
                }
                $key = $itemIndex . '-' . $invIndex;
                $choice = is_array($choices[$key] ?? null) ? $choices[$key] : [];
                if (array_key_exists('skip', $choice) && !empty($choice['skip'])) {
                    $results[] = ['ok' => true, 'message' => 'Saltata.'];
                    continue;
                }
                $create = array_key_exists('create_supplier', $choice)
                    ? !empty($choice['create_supplier'])
                    : empty($invoice['contact_id']);
                $saved = SupplierInvoiceArchive::save($hid, $userId, [
                    'origin' => 'xml',
                    'document_type' => $invoice['document_type'],
                    'invoice_number' => $invoice['number'],
                    'invoice_date' => $invoice['date'],
                    'supplier_name' => $invoice['supplier_name'],
                    'supplier_vat' => $invoice['supplier_vat'],
                    'contact_id' => (int) ($choice['contact_id'] ?? $invoice['contact_id'] ?? 0),
                    'create_supplier' => $create,
                    'recipient_vat' => $invoice['recipient_vat'],
                    'recipient_tax_code' => $invoice['recipient_tax_code'],
                    'lines' => $invoice['lines'],
                    'summaries' => $invoice['summaries'],
                    'installments' => $invoice['installments'],
                    'payment_method' => $invoice['payment_method'],
                    'taxable' => $invoice['taxable'],
                    'vat' => $invoice['vat'],
                    'total' => $invoice['total'],
                    'xml_body' => $invoice['xml'],
                    'original_filename' => $invoice['filename'],
                    'original_path' => '',
                    'attachments' => $invoice['attachments'] ?? [],
                    'uuid' => 'xml-' . hash('sha256', $hid . '|' . $invoice['supplier_vat'] . '|' . $invoice['number'] . '|' . $invoice['date'] . '|' . $invoice['document_type'] . '|' . $invoice['xml']),
                    'environment' => '',
                ]);
                $results[] = [
                    'ok' => $saved['created'] || $saved['duplicate_of'] !== null,
                    'id' => $saved['id'],
                    'duplicate_of' => $saved['duplicate_of'],
                    'message' => $saved['message'],
                ];
            }
        }

        return $results;
    }

    public static function clearStage(string $token): void
    {
        $dir = self::stageDir($token, false);
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return list<array{name:string,xml:string}>
     */
    public static function extractXmlDocuments(string $name, string $bytes): array
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'zip' || str_starts_with($bytes, "PK")) {
            return self::fromZip($bytes);
        }
        if (in_array($ext, ['p7m', 'p7s'], true) || P7mExtractor::looksLikeP7m($bytes, $name)) {
            $extracted = P7mExtractor::extractFromBytes($bytes, $name);
            $innerName = $extracted['name'];
            if (str_ends_with(strtolower($innerName), '.zip') || str_starts_with($extracted['content'], 'PK')) {
                return self::fromZip($extracted['content']);
            }

            return [['name' => $innerName, 'xml' => $extracted['content']]];
        }
        if ($ext !== '' && $ext !== 'xml' && !str_contains(ltrim($bytes), '<')) {
            throw new \RuntimeException('Formato non supportato. Usa XML, P7M o ZIP.');
        }

        return [['name' => $name, 'xml' => $bytes]];
    }

    /**
     * @return list<array{name:string,xml:string}>
     */
    private static function fromZip(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ffzip');
        if ($tmp === false) {
            throw new \RuntimeException('Impossibile aprire lo ZIP.');
        }
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            throw new \RuntimeException('ZIP non valido.');
        }
        if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
            $zip->close();
            @unlink($tmp);
            throw new \RuntimeException('Lo ZIP contiene troppi file (max ' . self::MAX_ZIP_ENTRIES . ').');
        }
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entry = (string) ($stat['name'] ?? '');
            if ($entry === '' || str_ends_with($entry, '/') || str_contains($entry, '..')) {
                continue;
            }
            $size = (int) ($stat['size'] ?? 0);
            if ($size > self::MAX_FILE_BYTES) {
                continue;
            }
            $content = $zip->getFromIndex($i);
            if (!is_string($content) || $content === '') {
                continue;
            }
            $base = basename($entry);
            $ext = strtolower((string) pathinfo($base, PATHINFO_EXTENSION));
            if (!in_array($ext, ['xml', 'p7m', 'p7s'], true) && !str_contains(ltrim($content), '<')) {
                continue;
            }
            foreach (self::extractXmlDocuments($base, $content) as $doc) {
                $out[] = $doc;
            }
        }
        $zip->close();
        @unlink($tmp);
        if ($out === []) {
            throw new \RuntimeException('Nello ZIP non ci sono fatture XML o P7M.');
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $company
     * @param array<string, mixed> $parsed
     * @return array<string, mixed>
     */
    private static function enrich(int $userId, int $hid, array $company, array $parsed, string $xml, string $filename, string $stored): array
    {
        $contactId = 0;
        $vat = (string) ($parsed['supplier_vat'] ?? '');
        if ($vat !== '') {
            $match = \App\Core\Database::fetch(
                'SELECT id FROM contacts WHERE user_id = ? AND vat_number = ? LIMIT 1',
                [$userId, $vat]
            );
            $contactId = (int) ($match['id'] ?? 0);
        }
        $companyVat = ItalianFiscalId::normalizeVat((string) ($company['vat_number'] ?? ''));
        $companyTax = ItalianFiscalId::normalizeTaxCode((string) ($company['tax_code'] ?? ''));
        $recipientVat = (string) ($parsed['recipient_vat'] ?? '');
        $recipientTax = (string) ($parsed['recipient_tax_code'] ?? '');
        $mismatch = false;
        if ($recipientVat !== '' || $recipientTax !== '') {
            $okVat = $recipientVat !== '' && $companyVat !== '' && $recipientVat === $companyVat;
            $okTax = $recipientTax !== '' && $companyTax !== '' && $recipientTax === $companyTax;
            $mismatch = !($okVat || $okTax);
        }
        $dup = SupplierInvoiceArchive::findDuplicate(
            $hid,
            $contactId,
            $vat,
            (string) ($parsed['number'] ?? ''),
            (string) ($parsed['date'] ?? ''),
            (string) ($parsed['document_type'] ?? 'TD01')
        );
        $parsed['ok'] = true;
        $parsed['error'] = '';
        $parsed['filename'] = $filename;
        $parsed['xml'] = $xml;
        $parsed['stored'] = $stored;
        $parsed['contact_id'] = $contactId;
        $parsed['recipient_mismatch'] = $mismatch;
        $parsed['duplicate'] = $dup;
        $parsed['propose_create'] = $contactId < 1;
        unset($parsed['attachments']);
        $parsed['attachments'] = [];
        try {
            $full = FatturaPaReader::parseFirst($xml);
            $parsed['attachments'] = $full['attachments'] ?? [];
        } catch (\Throwable) {
        }

        return $parsed;
    }

    private static function stageDir(string $token, bool $create = true): string
    {
        $token = preg_replace('/[^a-f0-9]/', '', $token) ?: 'x';
        $dir = App::path('storage/imports/supplier-' . $token);
        if ($create && !is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossibile preparare l’anteprima.');
        }

        return $dir;
    }
}
