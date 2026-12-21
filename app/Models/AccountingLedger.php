<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;

final class AccountingLedger extends UserScopedModel
{
    protected static string $table = 'accounting_ledgers';
    protected static array $fillable = [
        'user_id', 'subject', 'invoice_on', 'description',
        'taxable_amount', 'vat_percent', 'vat_amount', 'total_amount', 'debit_amount', 'credit_amount',
        'withholding_percent', 'withholding_amount', 'net_amount',
        'collection_days', 'paid_on', 'payment_description', 'cost_center', 'notes', 'hide_from_family',
    ];

    /**
     * Importo IVA = imponibile × %; totale fattura = imponibile + IVA.
     *
     * @return array{vat_percent:float,vat_amount:float,total_amount:float}
     */
    public static function vatParts(float $taxable, float $percent): array
    {
        $percent = round(max(0.0, min(100.0, $percent)), 2);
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
        $percent = round(max(0.0, min(100.0, $percent)), 2);
        $amount = round($taxable * $percent / 100, 2);

        return [
            'withholding_percent' => $percent,
            'withholding_amount' => $amount,
            'net_amount' => round($total - $amount, 2),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function withWithholding(array $row): array
    {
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
     * @param array{from?:string,to?:string,user_id?:int,q?:string,subject?:string,cost_center?:string,withholding?:string} $filters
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
        $costCenter = trim((string) ($filters['cost_center'] ?? ''));
        if ($costCenter !== '') {
            $sql .= ' AND LOWER(l.cost_center) = LOWER(?)';
            $params[] = $costCenter;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $sql .= ' AND (l.subject LIKE ? OR l.description LIKE ? OR l.payment_description LIKE ? OR l.cost_center LIKE ? OR l.notes LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $withholding = (string) ($filters['withholding'] ?? '');
        if ($withholding === 'con') {
            $sql .= ' AND COALESCE(l.withholding_percent, 0) > 0';
        } elseif ($withholding === 'senza') {
            $sql .= ' AND COALESCE(l.withholding_percent, 0) = 0';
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
            $key = mb_strtolower(trim((string) ($row['subject'] ?? '')));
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
