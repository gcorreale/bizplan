<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;

final class AccountingLedger extends UserScopedModel
{
    protected static string $table = 'accounting_ledgers';
    protected static array $fillable = [
        'user_id', 'subject', 'invoice_on', 'description',
        'taxable_amount', 'pension_fund_percent', 'pension_fund_amount',
        'vat_percent', 'vat_amount', 'total_amount', 'debit_amount', 'credit_amount',
        'withholding_percent', 'withholding_amount', 'net_amount',
        'collection_days', 'paid_on', 'payment_description', 'cost_center', 'notes', 'hide_from_family',
        'is_completed',
    ];

    /**
     * Importi calcolati dalle percentuali, in ordine di dipendenza, che l'utente può sovrascrivere a mano.
     *
     * @var array<string, string>
     */
    public const DERIVED_AMOUNTS = [
        'pension_fund_amount' => 'Importo cassa',
        'vat_amount' => 'Importo IVA',
        'total_amount' => 'Totale fattura',
        'withholding_amount' => 'Importo ritenuta',
        'net_amount' => 'Netto',
    ];

    /**
     * Fattura professionale: cassa = imponibile × cassa %; base IVA = imponibile + cassa;
     * IVA = base IVA × IVA %; totale = imponibile + cassa + IVA; ritenuta = imponibile × ritenuta %;
     * netto = totale − ritenuta. Un importo in $manual vale al posto del calcolo e alimenta i successivi.
     *
     * @param array<string, float> $manual
     * @return array{pension_fund_percent:float,pension_fund_amount:float,vat_percent:float,vat_amount:float,total_amount:float,withholding_percent:float,withholding_amount:float,net_amount:float}
     */
    public static function amounts(float $taxable, float $fundPercent, float $vatPercent, float $withholdingPercent, array $manual = []): array
    {
        $fundPercent = self::clampPercent($fundPercent);
        $fund = array_key_exists('pension_fund_amount', $manual)
            ? round((float) $manual['pension_fund_amount'], 2)
            : round($taxable * $fundPercent / 100, 2);
        $vat = self::vatParts($taxable + $fund, $vatPercent);
        if (array_key_exists('vat_amount', $manual)) {
            $vat['vat_amount'] = round((float) $manual['vat_amount'], 2);
        }
        $total = array_key_exists('total_amount', $manual)
            ? round((float) $manual['total_amount'], 2)
            : round($taxable + $fund + $vat['vat_amount'], 2);
        $withholding = self::withholdingParts($taxable, $total, $withholdingPercent);
        if (array_key_exists('withholding_amount', $manual)) {
            $withholding['withholding_amount'] = round((float) $manual['withholding_amount'], 2);
            $withholding['net_amount'] = round($total - $withholding['withholding_amount'], 2);
        }
        if (array_key_exists('net_amount', $manual)) {
            $withholding['net_amount'] = round((float) $manual['net_amount'], 2);
        }

        return [
            'pension_fund_percent' => $fundPercent,
            'pension_fund_amount' => $fund,
            'vat_percent' => $vat['vat_percent'],
            'vat_amount' => $vat['vat_amount'],
            'total_amount' => $total,
            'withholding_percent' => $withholding['withholding_percent'],
            'withholding_amount' => $withholding['withholding_amount'],
            'net_amount' => $withholding['net_amount'],
        ];
    }

    /**
     * Quali importi salvati differiscono dal calcolo sulle percentuali: sono stati scritti a mano
     * (o vengono da dati precedenti) e vanno conservati alla prossima modifica.
     *
     * @param array<string, mixed> $row
     * @return array<string, bool>
     */
    public static function manualFlags(array $row): array
    {
        $taxable = (float) ($row['taxable_amount'] ?? 0);
        $stored = [];
        foreach (array_keys(self::DERIVED_AMOUNTS) as $field) {
            $stored[$field] = round((float) ($row[$field] ?? 0), 2);
        }
        $flags = [];
        $manual = [];
        foreach (array_keys(self::DERIVED_AMOUNTS) as $field) {
            $computed = self::amounts(
                $taxable,
                (float) ($row['pension_fund_percent'] ?? 0),
                (float) ($row['vat_percent'] ?? 0),
                (float) ($row['withholding_percent'] ?? 0),
                $manual
            );
            $flags[$field] = ($row[$field] ?? null) !== null
                && abs($computed[$field] - $stored[$field]) >= 0.005;
            if ($flags[$field]) {
                $manual[$field] = $stored[$field];
            }
        }

        return $flags;
    }

    private static function clampPercent(float $percent): float
    {
        return round(max(0.0, min(100.0, $percent)), 2);
    }

    /**
     * Importo IVA = base × %; totale = base + IVA (la base è imponibile + cassa).
     *
     * @return array{vat_percent:float,vat_amount:float,total_amount:float}
     */
    public static function vatParts(float $taxable, float $percent): array
    {
        $percent = self::clampPercent($percent);
        $vat = round($taxable * $percent / 100, 2);

        return [
            'vat_percent' => $percent,
            'vat_amount' => $vat,
            'total_amount' => round($taxable + $vat, 2),
        ];
    }

    /** Percentuale IVA ricavata dagli importi già salvati, senza modificarli. */
    public static function vatPercentFromAmounts(float $taxable, float $vatAmount): float
    {
        if (abs($taxable) < 0.0000001) {
            return 0.0;
        }

        return round(($vatAmount / $taxable) * 100, 2);
    }

    /**
     * Importo ritenuta = imponibile × %; netto = totale fattura − ritenuta.
     *
     * @return array{withholding_percent:float,withholding_amount:float,net_amount:float}
     */
    public static function withholdingParts(float $taxable, float $total, float $percent): array
    {
        $percent = self::clampPercent($percent);
        $amount = round($taxable * $percent / 100, 2);

        return [
            'withholding_percent' => $percent,
            'withholding_amount' => $amount,
            'net_amount' => round($total - $amount, 2),
        ];
    }

    /**
     * Completa ritenuta e netto solo se mancano: gli importi salvati (anche scritti a mano) restano quelli.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function withWithholding(array $row): array
    {
        if (($row['withholding_amount'] ?? null) !== null && ($row['net_amount'] ?? null) !== null) {
            return $row;
        }
        $parts = self::withholdingParts(
            (float) ($row['taxable_amount'] ?? 0),
            (float) ($row['total_amount'] ?? 0),
            (float) ($row['withholding_percent'] ?? 0)
        );
        $row['withholding_percent'] = $parts['withholding_percent'];
        $row['withholding_amount'] = $parts['withholding_amount'];
        $row['net_amount'] = $parts['net_amount'];

        return $row;
    }

    /**
     * @param list<int> $ids
     * @param array{from?:string,to?:string,user_id?:int,q?:string,subject?:string,cost_center?:string,cost_centers?:list<string>,supplier?:string,withholding?:string,status?:string} $filters
     * @return list<array<string, mixed>>
     */
    public static function filtered(array $ids, array $filters, int $limit = 5000, int $viewerId = 0): array
    {
        if ($ids === []) {
            return [];
        }
        $sql = 'SELECT l.*, u.name AS owner_name
                FROM accounting_ledgers l
                LEFT JOIN users u ON u.id = l.user_id
                WHERE l.user_id IN (' . self::inClause($ids) . ')';
        $params = $ids;
        [$visible, $visibleParams] = self::familyVisible('l.', $viewerId);
        $sql .= $visible;
        array_push($params, ...$visibleParams);
        if (($filters['from'] ?? '') !== '') {
            $sql .= ' AND l.invoice_on >= ?';
            $params[] = $filters['from'];
        }
        if (($filters['to'] ?? '') !== '') {
            $sql .= ' AND l.invoice_on <= ?';
            $params[] = $filters['to'];
        }
        $member = (int) ($filters['user_id'] ?? 0);
        if ($member > 0 && in_array($member, $ids, true)) {
            $sql .= ' AND l.user_id = ?';
            $params[] = $member;
        }
        $subject = trim((string) ($filters['subject'] ?? ''));
        if ($subject !== '') {
            $sql .= ' AND LOWER(l.subject) = LOWER(?)';
            $params[] = $subject;
        }
        $supplier = trim((string) ($filters['supplier'] ?? ''));
        if ($supplier !== '') {
            $sql .= ' AND LOWER(l.subject) = LOWER(?)';
            $params[] = $supplier;
        }
        $costCenters = is_array($filters['cost_centers'] ?? null) ? $filters['cost_centers'] : [];
        $costCenters[] = $filters['cost_center'] ?? '';
        $costCenters = array_values(array_filter(
            array_map(static fn ($name): string => trim((string) $name), $costCenters),
            static fn (string $name): bool => $name !== ''
        ));
        if ($costCenters !== []) {
            $sql .= ' AND LOWER(l.cost_center) IN (' . implode(', ', array_fill(0, count($costCenters), 'LOWER(?)')) . ')';
            array_push($params, ...$costCenters);
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $amountSql = '';
            $amount = self::searchAmount($q);
            if ($amount !== null) {
                $match = $amount < 0
                    ? 'ABS(COALESCE(l.%s, 0) - ?) < 0.005'
                    : 'ABS(ABS(COALESCE(l.%s, 0)) - ?) < 0.005';
                foreach (self::SUM_AMOUNTS as $column) {
                    $amountSql .= ' OR ' . sprintf($match, $column);
                }
            }
            $sql .= ' AND (l.subject LIKE ? OR l.description LIKE ? OR l.payment_description LIKE ? OR l.cost_center LIKE ? OR l.notes LIKE ?' . $amountSql . ')';
            array_push($params, $like, $like, $like, $like, $like);
            if ($amount !== null) {
                array_push($params, ...array_fill(0, count(self::SUM_AMOUNTS), $amount));
            }
        }
        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open') {
            $sql .= ' AND COALESCE(l.is_completed, 0) = 0';
        } elseif ($status === 'completed') {
            $sql .= ' AND COALESCE(l.is_completed, 0) = 1';
        }
        $sql .= ' ORDER BY l.subject COLLATE NOCASE ASC, l.invoice_on ASC, l.id ASC LIMIT ' . (int) $limit;

        return self::withBalances(Database::fetchAll($sql, $params));
    }

    /**
     * Saldo progressivo per soggetto: dare − avere, in ordine di data fattura.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withBalances(array $rows): array
    {
        $running = [];
        foreach ($rows as &$row) {
            $row = self::withWithholding($row);
            $key = self::subjectKey((string) ($row['subject'] ?? ''));
            $running[$key] = ($running[$key] ?? 0.0)
                + (float) ($row['debit_amount'] ?? 0)
                - (float) ($row['credit_amount'] ?? 0);
            $row['balance'] = round($running[$key], 2);
            $days = $row['collection_days'] ?? null;
            if (($days === null || $days === '') && ($row['paid_on'] ?? '') !== '' && ($row['invoice_on'] ?? '') !== '') {
                $row['collection_days'] = self::daysBetween((string) $row['invoice_on'], (string) $row['paid_on']);
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Importo cercato nel campo Cerca, in scrittura italiana (122, 122,00, 1.220,00, -500, € 1.220).
     * Senza segno trova l'importo con qualsiasi segno; con il meno solo quello negativo. Lo zero non conta come importo.
     */
    public static function searchAmount(string $q): ?float
    {
        if (preg_match('/^[+\-\x{2212}]?\s*(€\s*)?\d[\d.\s\x{00A0}]*(,\d+)?\s*(€)?$/u', trim($q)) !== 1) {
            return null;
        }
        $amount = parse_signed_amount_it($q);
        if ($amount === null || abs($amount) < 0.005) {
            return null;
        }

        return str_starts_with(str_replace("\u{2212}", '-', trim($q)), '-') ? $amount : abs($amount);
    }

    public const SUM_AMOUNTS = [
        'taxable_amount', 'pension_fund_amount', 'vat_amount', 'total_amount',
        'withholding_amount', 'net_amount', 'debit_amount', 'credit_amount',
    ];

    /**
     * Somme degli importi (anche negativi) più il saldo dare − avere.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, float>
     */
    public static function totals(array $rows): array
    {
        $sum = array_fill_keys(self::SUM_AMOUNTS, 0.0);
        foreach ($rows as $row) {
            foreach (self::SUM_AMOUNTS as $key) {
                $sum[$key] += (float) ($row[$key] ?? 0);
            }
        }
        foreach ($sum as $key => $value) {
            $sum[$key] = round($value, 2);
        }
        $sum['balance'] = round($sum['debit_amount'] - $sum['credit_amount'], 2);

        return $sum;
    }

    /** Chiave di raggruppamento del soggetto, uguale al saldo progressivo. */
    public static function subjectKey(string $subject): string
    {
        return mb_strtolower(trim($subject));
    }

    /**
     * Subtotali delle righe filtrate, un gruppo per soggetto.
     * Il saldo è dare − avere di quel soggetto.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, float>>
     */
    public static function totalsBySubject(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[self::subjectKey((string) ($row['subject'] ?? ''))][] = $row;
        }
        $out = [];
        foreach ($groups as $key => $group) {
            $out[$key] = self::totals($group);
        }

        return $out;
    }

    /**
     * Ultimo id di ogni soggetto nell'elenco filtrato, per chiudere il subtotale anche se la pagina spezza il gruppo.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function lastIdsBySubject(array $rows): array
    {
        $last = [];
        foreach ($rows as $row) {
            $last[self::subjectKey((string) ($row['subject'] ?? ''))] = (int) ($row['id'] ?? 0);
        }

        return $last;
    }

    /**
     * Stessa validazione e stessi calcoli del form Nuova scheda / modifica.
     * La descrizione è facoltativa. Cassa % e ritenuta vuote valgono 0.
     *
     * @param array<string, mixed> $input
     * @return array{ok:true,data:array<string,mixed>}|array{ok:false,errors:array<string,string>,message:string}
     */
    public static function validatedPayload(array $input): array
    {
        $errors = Validator::validate($input, [
            'subject' => 'required',
            'invoice_on' => 'required',
            'taxable_amount' => 'required',
            'vat_percent' => 'required',
            'debit_amount' => 'required',
            'credit_amount' => 'required',
            'payment_description' => 'required',
            'cost_center' => 'required',
        ]);
        $invoiceOn = parse_date_ymd(self::inputText($input, 'invoice_on'));
        if ($invoiceOn === '') {
            $errors['invoice_on'] = 'Indica la data fattura.';
        }
        $amounts = [];
        foreach ([
            'taxable_amount' => 'Imponibile',
            'debit_amount' => 'Dare',
            'credit_amount' => 'Avere',
        ] as $field => $label) {
            $parsed = parse_signed_amount_it($input[$field] ?? null);
            if ($parsed === null) {
                $errors[$field] = $label . ' non valido.';
            } else {
                $amounts[$field] = round($parsed, 2);
            }
        }
        if (trim(self::inputText($input, 'vat_percent')) === '') {
            $errors['vat_percent'] = 'Indica l\'IVA in percentuale.';
        }
        $percents = [];
        foreach ([
            'pension_fund_percent' => 'La cassa',
            'vat_percent' => 'L\'IVA',
            'withholding_percent' => 'La ritenuta d\'acconto',
        ] as $field => $label) {
            $raw = trim(self::inputText($input, $field));
            $percents[$field] = 0.0;
            if ($raw === '' || isset($errors[$field])) {
                continue;
            }
            $parsed = parse_signed_amount_it($raw);
            if ($parsed === null || $parsed < 0 || $parsed > 100) {
                $errors[$field] = $label . ' deve essere una percentuale tra 0 e 100.';
            } else {
                $percents[$field] = round($parsed, 2);
            }
        }
        $manual = [];
        foreach (self::DERIVED_AMOUNTS as $field => $label) {
            if (self::inputText($input, $field . '_manual') !== '1') {
                continue;
            }
            $parsed = parse_signed_amount_it($input[$field] ?? null);
            if ($parsed === null) {
                $errors[$field] = $label . ' non valido.';
            } else {
                $manual[$field] = round($parsed, 2);
            }
        }
        $paidOn = parse_date_ymd(self::inputText($input, 'paid_on'));
        $daysRaw = trim(self::inputText($input, 'collection_days'));
        $days = null;
        if ($daysRaw !== '') {
            if (!preg_match('/^-?\d+$/', $daysRaw)) {
                $errors['collection_days'] = 'I giorni di incasso devono essere un numero intero.';
            } else {
                $days = (int) $daysRaw;
            }
        } elseif ($paidOn !== '' && $invoiceOn !== '') {
            $days = self::daysBetween($invoiceOn, $paidOn);
        }
        if ($errors !== []) {
            return [
                'ok' => false,
                'errors' => $errors,
                'message' => implode(' ', array_values($errors)),
            ];
        }

        $calc = self::amounts(
            $amounts['taxable_amount'],
            $percents['pension_fund_percent'],
            $percents['vat_percent'],
            $percents['withholding_percent'],
            $manual
        );

        return [
            'ok' => true,
            'data' => [
                'subject' => mb_substr(trim(self::inputText($input, 'subject')), 0, 160),
                'invoice_on' => $invoiceOn,
                'description' => mb_substr(trim(self::inputText($input, 'description')), 0, 240),
                'taxable_amount' => $amounts['taxable_amount'],
                ...$calc,
                'debit_amount' => $amounts['debit_amount'],
                'credit_amount' => $amounts['credit_amount'],
                'collection_days' => $days,
                'paid_on' => $paidOn,
                'payment_description' => mb_substr(trim(self::inputText($input, 'payment_description')), 0, 240),
                'cost_center' => mb_substr(trim(self::inputText($input, 'cost_center')), 0, 120),
                'notes' => mb_substr(trim(self::inputText($input, 'notes')), 0, 4000),
                'hide_from_family' => self::inputFlag($input, 'hide_from_family') ? 1 : 0,
            ],
        ];
    }

    /** @param array<string, mixed> $input */
    private static function inputText(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return is_string($value) ? $value : '';
    }

    /** @param array<string, mixed> $input */
    private static function inputFlag(array $input, string $key): bool
    {
        $value = $input[$key] ?? null;

        return $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'yes';
    }

    public static function daysBetween(string $from, string $to): ?int
    {
        try {
            $start = new \DateTimeImmutable($from);
            $end = new \DateTimeImmutable($to);
        } catch (\Throwable) {
            return null;
        }

        return (int) $start->diff($end)->format('%r%a');
    }

    /**
     * @param list<int> $ids
     * @return list<string>
     */
    public static function subjects(array $ids, int $viewerId): array
    {
        return self::distinctValues($ids, $viewerId, 'subject');
    }

    /**
     * @param list<int> $ids
     * @return list<string>
     */
    public static function costCenters(array $ids, int $viewerId): array
    {
        return self::distinctValues($ids, $viewerId, 'cost_center');
    }

    /**
     * @param list<int> $ids
     * @return list<string>
     */
    private static function distinctValues(array $ids, int $viewerId, string $column): array
    {
        if ($ids === [] || !in_array($column, ['subject', 'cost_center'], true)) {
            return [];
        }
        [$visible, $visibleParams] = self::familyVisible('', $viewerId);
        $rows = Database::fetchAll(
            'SELECT DISTINCT TRIM(' . $column . ') AS value
             FROM accounting_ledgers
             WHERE user_id IN (' . self::inClause($ids) . ')' . $visible . '
               AND TRIM(COALESCE(' . $column . ', \'\')) <> \'\'',
            [...$ids, ...$visibleParams]
        );
        $names = [];
        foreach ($rows as $row) {
            $value = trim((string) ($row['value'] ?? ''));
            if ($value !== '') {
                $names[$value] = $value;
            }
        }
        $list = array_values($names);
        usort($list, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return $list;
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $ledgerId): array
    {
        return Database::fetchAll(
            'SELECT * FROM accounting_ledger_attachments WHERE ledger_id = ? ORDER BY id ASC',
            [$ledgerId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $ledgerId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO accounting_ledger_attachments (ledger_id, user_id, original_name, path, mime, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $ledgerId,
                $userId,
                mb_substr((string) ($file['original'] ?? 'file'), 0, 240),
                (string) $file['path'],
                mb_substr((string) ($file['mime'] ?? ''), 0, 120),
                (int) ($file['size'] ?? 0),
            ]
        );
    }

    public static function deleteAttachmentOwned(int $attachmentId, int $userId): void
    {
        $row = Database::fetch(
            'SELECT a.id, a.path, a.user_id AS uploader_id, l.user_id AS ledger_owner
             FROM accounting_ledger_attachments a
             INNER JOIN accounting_ledgers l ON l.id = a.ledger_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $owner = (int) ($row['ledger_owner'] ?? 0);
        $uploader = (int) ($row['uploader_id'] ?? 0);
        if ($owner !== $userId
            && $uploader !== $userId
            && !HouseholdAccess::isPrincipalOf($userId, $owner)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM accounting_ledger_attachments WHERE id = ?', [$attachmentId]);
        self::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForLedger(int $ledgerId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM accounting_ledger_attachments WHERE ledger_id = ?',
            [$ledgerId]
        );
        Database::execute('DELETE FROM accounting_ledger_attachments WHERE ledger_id = ?', [$ledgerId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteAttachmentsForUser(int $userId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM accounting_ledger_attachments WHERE user_id = ?',
            [$userId]
        );
        Database::execute('DELETE FROM accounting_ledger_attachments WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    /**
     * Un record nascosto resta visibile solo a chi lo ha registrato.
     * Il referente vede anche i record nascosti dei sottoutenti.
     *
     * @return array{0:string,1:list<int>}
     */
    private static function familyVisible(string $alias, int $viewerId): array
    {
        if ($viewerId <= 0) {
            return ['', []];
        }
        if (Household::isOwner($viewerId)) {
            return ['', []];
        }

        return [' AND (' . $alias . 'hide_from_family = 0 OR ' . $alias . 'user_id = ?)', [$viewerId]];
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    private static function unlinkUpload(string $path): void
    {
        if (!str_starts_with($path, '/uploads/')) {
            return;
        }
        $full = App::path('public' . $path);
        $real = realpath($full);
        $root = realpath(App::path('public/uploads'));
        if ($real === false || $root === false || !is_file($real) || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return;
        }
        @unlink($real);
    }
}
