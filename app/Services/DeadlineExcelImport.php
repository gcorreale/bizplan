<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Xlsx;
use App\Models\Deadline;
use App\Models\HouseholdAccess;
use RuntimeException;

final class DeadlineExcelImport
{
    public const MAX_ROWS = 500;

    /** @return list<string> */
    public static function templateHeaders(): array
    {
        return [
            'data scad.',
            'restano gg',
            'a favore di',
            'descrizione',
            'importo',
            'restano s/do',
        ];
    }

    public static function templateBinary(): string
    {
        return Xlsx::build(
            self::templateHeaders(),
            [
                ['15/05/2025', '', 'Fornitore Esempio', 'Canone software', '1.234,56', ''],
            ],
            'Scadenze'
        );
    }

    /**
     * @return array{imported:int, skipped:int, duplicates:int, errors:list<string>}
     */
    public static function importFromUpload(int $userId, array $file, bool $shareWithCompany = false): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Carica un file Excel (.xlsx).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new RuntimeException('File temporaneo non valido.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Il file deve essere un Excel .xlsx entro 5 MB.');
        }
        $name = mb_strtolower((string) ($file['name'] ?? ''));
        if (!str_ends_with($name, '.xlsx')) {
            throw new RuntimeException('Usa un file .xlsx (modello Excel).');
        }

        $rows = Xlsx::read($tmp);
        return self::importRows($userId, $rows, $shareWithCompany);
    }

    /**
     * @param list<list<string>> $rows
     * @return array{imported:int, skipped:int, duplicates:int, errors:list<string>}
     */
    public static function importRows(int $userId, array $rows, bool $shareWithCompany = false): array
    {
        [$headerIndex, $map] = self::detectHeader($rows);
        if ($headerIndex < 0 || $map === []) {
            throw new RuntimeException(
                'Intestazione non riconosciuta. Serve almeno «data scad.» e «descrizione» (o «importo» / «a favore di»).'
            );
        }

        $imported = 0;
        $skipped = 0;
        $duplicates = 0;
        $errors = [];
        $shared = HouseholdAccess::sharedFlag($userId, 'deadlines', $shareWithCompany);
        $seen = self::existingFingerprints($userId);
        $dataRows = array_slice($rows, $headerIndex + 1);
        if (count($dataRows) > self::MAX_ROWS) {
            throw new RuntimeException('Troppe righe: massimo ' . self::MAX_ROWS . ' scadenze per importazione.');
        }

        foreach ($dataRows as $offset => $row) {
            $line = $headerIndex + 2 + $offset;
            $parsed = self::parseRow($row, $map);
            if ($parsed === null) {
                $skipped++;
                continue;
            }
            if ($parsed['due_on'] === '') {
                $errors[] = 'Riga ' . $line . ': data scad. mancante o non valida.';
                $skipped++;
                continue;
            }
            if ($parsed['title'] === '') {
                $errors[] = 'Riga ' . $line . ': descrizione/titolo mancante.';
                $skipped++;
                continue;
            }
            if ($parsed['amount_invalid']) {
                $errors[] = 'Riga ' . $line . ': importo non valido.';
                $skipped++;
                continue;
            }

            $title = mb_substr($parsed['title'], 0, 120);
            $recipient = mb_substr($parsed['recipient'], 0, 160);
            $fp = self::fingerprint($parsed['due_on'], $title, $recipient, $parsed['amount']);
            if (isset($seen[$fp])) {
                $duplicates++;
                continue;
            }

            Deadline::create([
                'user_id' => $userId,
                'title' => $title,
                'description' => '',
                'due_on' => $parsed['due_on'],
                'amount' => $parsed['amount'],
                'color' => '#C45C26',
                'is_active' => 1,
                'alert_muted' => 0,
                'shared_with_family' => $shared,
                'remind_before_minutes' => 0,
                'remind_all_day' => 1,
                'is_archived' => 0,
                'payment_method' => '',
                'installment_number' => null,
                'installment_total' => null,
                'installment_group_id' => '',
                'recipient' => $recipient,
                'recipient_type' => '',
                'cost_center' => '',
                'payer_mode' => 'self',
                'payer_user_id' => $userId,
                'payer_other' => '',
                'is_completed' => 0,
                'prevent_auto_complete' => 0,
            ]);
            $seen[$fp] = true;
            $imported++;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    /**
     * Chiave di uguaglianza: data + titolo + destinatario + importo (stesso utente).
     *
     * @return array<string, true>
     */
    private static function existingFingerprints(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT due_on, title, recipient, amount FROM deadlines WHERE user_id = ?',
            [$userId]
        );
        $seen = [];
        foreach ($rows as $row) {
            $amount = $row['amount'] ?? null;
            $fp = self::fingerprint(
                (string) ($row['due_on'] ?? ''),
                (string) ($row['title'] ?? ''),
                (string) ($row['recipient'] ?? ''),
                $amount === null || $amount === '' ? null : (float) $amount
            );
            $seen[$fp] = true;
        }

        return $seen;
    }

    private static function fingerprint(string $dueOn, string $title, string $recipient, ?float $amount): string
    {
        $amt = $amount === null ? '' : number_format(round($amount, 2), 2, '.', '');

        return mb_strtolower(trim($dueOn))
            . '|' . mb_strtolower(trim($title))
            . '|' . mb_strtolower(trim($recipient))
            . '|' . $amt;
    }

    /**
     * @param list<list<string>> $rows
     * @return array{0:int,1:array<string,int>}
     */
    private static function detectHeader(array $rows): array
    {
        foreach ($rows as $i => $row) {
            $map = [];
            foreach ($row as $col => $label) {
                $field = self::mapHeader((string) $label);
                if ($field !== null && !isset($map[$field])) {
                    $map[$field] = (int) $col;
                }
            }
            if (isset($map['due_on']) && (isset($map['title']) || isset($map['amount']) || isset($map['recipient']))) {
                return [$i, $map];
            }
        }

        return [-1, []];
    }

    private static function mapHeader(string $label): ?string
    {
        $n = self::normalizeHeader($label);
        if ($n === '') {
            return null;
        }
        if (
            str_contains($n, 'restano gg')
            || str_contains($n, 'restano s')
            || $n === 'gg'
            || str_starts_with($n, 'restano')
        ) {
            return null;
        }
        if (
            str_contains($n, 'data scad')
            || $n === 'data'
            || $n === 'scadenza'
            || $n === 'due on'
            || $n === 'due_on'
        ) {
            return 'due_on';
        }
        if (
            str_contains($n, 'a favore')
            || str_contains($n, 'destinatario')
            || $n === 'recipient'
            || $n === 'beneficiario'
        ) {
            return 'recipient';
        }
        if (
            str_contains($n, 'descrizione')
            || $n === 'titolo'
            || $n === 'title'
            || $n === 'oggetto'
        ) {
            return 'title';
        }
        if (
            str_contains($n, 'importo')
            || $n === 'amount'
            || $n === 'euro'
            || $n === 'totale'
        ) {
            return 'amount';
        }

        return null;
    }

    private static function normalizeHeader(string $label): string
    {
        $label = mb_strtolower(trim($label));
        $label = str_replace(["\u{00A0}", '…', '...', '’', "'", '“', '”', '"'], [' ', '', '', '', '', '', '', ''], $label);
        $label = preg_replace('/[^\p{L}\p{N}\s\/\-]+/u', ' ', $label) ?? $label;
        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;

        return trim($label);
    }

    /**
     * @param list<string> $row
     * @param array<string,int> $map
     * @return array{due_on:string,title:string,recipient:string,amount:?float,amount_invalid:bool}|null
     */
    private static function parseRow(array $row, array $map): ?array
    {
        $dueRaw = self::cell($row, $map['due_on'] ?? -1);
        $title = self::cell($row, $map['title'] ?? -1);
        $recipient = self::cell($row, $map['recipient'] ?? -1);
        $amountRaw = self::cell($row, $map['amount'] ?? -1);

        if ($dueRaw === '' && $title === '' && $recipient === '' && $amountRaw === '') {
            return null;
        }

        $dueOn = self::parseDate($dueRaw);
        $amount = null;
        $amountInvalid = false;
        if ($amountRaw !== '') {
            $amount = parse_amount_it($amountRaw);
            if ($amount === null) {
                $amountInvalid = true;
            }
        }
        if ($title === '') {
            $title = $recipient !== '' ? $recipient : ($dueOn !== '' ? 'Scadenza ' . $dueOn : '');
        }

        return [
            'due_on' => $dueOn,
            'title' => $title,
            'recipient' => $recipient,
            'amount' => $amount,
            'amount_invalid' => $amountInvalid,
        ];
    }

    /** @param list<string> $row */
    private static function cell(array $row, int $index): string
    {
        if ($index < 0 || !array_key_exists($index, $row)) {
            return '';
        }

        return trim((string) $row[$index]);
    }

    private static function parseDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})$/', $raw, $m) === 1) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        // Seriale Excel (giorni dal 1899-12-30).
        if (preg_match('/^\d+(\.\d+)?$/', $raw) === 1) {
            $serial = (float) $raw;
            if ($serial >= 20000 && $serial <= 80000) {
                $unix = (int) round(($serial - 25569) * 86400);
                if ($unix > 0) {
                    return gmdate('Y-m-d', $unix);
                }
            }
        }
        $ts = strtotime($raw);

        return $ts ? date('Y-m-d', $ts) : '';
    }
}
