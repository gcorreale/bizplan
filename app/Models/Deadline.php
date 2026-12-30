<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;
use App\Services\RecordAttachments;

final class Deadline extends UserScopedModel
{
    protected static string $table = 'deadlines';
    protected static array $fillable = [
        'user_id', 'title', 'description', 'due_on', 'amount', 'color',
        'is_active', 'alert_muted', 'shared_with_family', 'remind_before_minutes',
        'remind_from', 'remind_to', 'remind_all_day',
        'payment_method', 'installment_number', 'installment_total', 'installment_group_id',
        'recipient', 'recipient_type', 'cost_center', 'url', 'payer_mode', 'payer_user_id', 'payer_other',
        'is_completed', 'prevent_auto_complete',
        'is_archived', 'archive_folder_id', 'archived_at',
        'commercial_doc_id', 'invoice_installment', 'supplier_invoice_id',
    ];

    /**
     * Propria oppure condivisa in azienda con permesso view/edit sul ruolo.
     *
     * @return array<string, mixed>
     */
    public static function findAccessible(int $id, int $userId, string $action = HouseholdAccess::ACTION_VIEW): array
    {
        $row = Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            Response::abort(404, 'Scadenza non trovata.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        $ok = $action === HouseholdAccess::ACTION_EDIT
            ? HouseholdAccess::canEditRecord($userId, $ownerId, 'deadlines', $shared)
            : HouseholdAccess::canViewRecord($userId, $ownerId, 'deadlines', $shared);
        if ($ok) {
            return $row;
        }
        if (HouseholdAccess::canViewRecord($userId, $ownerId, 'deadlines', $shared)) {
            Response::abort(403, 'Non hai il permesso su questa scadenza.');
        }
        Response::abort(404, 'Scadenza non trovata.');
    }

    /**
     * @param list<int> $userIds
     * @param array{recipient?:string,recipient_type?:string,cost_center?:string,cost_centers?:list<string>,payer?:string,amount?:float|null,amount_raw?:string,month?:string,date_from?:string,date_to?:string,include_inactive?:bool,status?:string,title?:string,archive_folder_id?:int|null,include_archived?:bool} $filters
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, bool $includeInactive = true, array $filters = []): array
    {
        if ($userIds === []) {
            return [];
        }
        $active = ($filters['include_inactive'] ?? $includeInactive) ? '' : ' AND d.is_active = 1';
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('d.user_id', 'd.shared_with_family', $viewerId);
        $sql = 'SELECT d.*, u.name AS owner_name, af.name AS archive_folder_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             LEFT JOIN users pu ON pu.id = d.payer_user_id
             LEFT JOIN deadline_archive_folders af ON af.id = d.archive_folder_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')' . $visSql . $active;
        $params = [...$userIds, ...$visParams];
        $status = (string) ($filters['status'] ?? '');
        $includeArchived = !empty($filters['include_archived']) || $status === 'archived';
        if ($status === 'archived') {
            $sql .= ' AND COALESCE(d.is_archived, 0) = 1';
        } elseif (!$includeArchived) {
            $sql .= ' AND COALESCE(d.is_archived, 0) = 0';
        }
        $archiveFolderId = $filters['archive_folder_id'] ?? null;
        if ($archiveFolderId !== null && (int) $archiveFolderId > 0) {
            $sql .= ' AND d.archive_folder_id = ?';
            $params[] = (int) $archiveFolderId;
        }
        $title = trim((string) ($filters['title'] ?? ''));
        if ($title !== '') {
            $sql .= ' AND LOWER(COALESCE(d.title, \'\')) LIKE ?';
            $params[] = '%' . mb_strtolower($title) . '%';
        }
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            $sql .= ' AND d.due_on >= ?';
            $params[] = $dateFrom;
        }
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $sql .= ' AND d.due_on <= ?';
            $params[] = $dateTo;
        }
        $recipient = trim((string) ($filters['recipient'] ?? ''));
        if ($recipient !== '') {
            $sql .= ' AND LOWER(COALESCE(d.recipient, \'\')) LIKE ?';
            $params[] = '%' . mb_strtolower($recipient) . '%';
        }
        $recipientType = trim((string) ($filters['recipient_type'] ?? ''));
        if ($recipientType !== '') {
            $sql .= ' AND LOWER(COALESCE(d.recipient_type, \'\')) = ?';
            $params[] = mb_strtolower($recipientType);
        }
        $costCenters = is_array($filters['cost_centers'] ?? null) ? $filters['cost_centers'] : [];
        $costCenters[] = $filters['cost_center'] ?? '';
        $costCenters = array_values(array_filter(
            array_map(static fn ($name): string => mb_strtolower(trim((string) $name)), $costCenters),
            static fn (string $name): bool => $name !== ''
        ));
        if ($costCenters !== []) {
            $sql .= ' AND LOWER(TRIM(COALESCE(d.cost_center, \'\'))) IN (' . self::inClause($costCenters) . ')';
            array_push($params, ...$costCenters);
        }
        $payer = trim((string) ($filters['payer'] ?? ''));
        if ($payer !== '') {
            $needle = mb_strtolower($payer);
            if ($needle === 'altro') {
                $sql .= ' AND d.payer_mode = \'other\'';
            } elseif (in_array($needle, ['io', 'me'], true)) {
                $sql .= ' AND d.payer_mode = \'self\'';
            } else {
                $like = '%' . $needle . '%';
                $sql .= ' AND (
                    (d.payer_mode = \'other\' AND LOWER(COALESCE(d.payer_other, \'\')) LIKE ?)
                    OR (d.payer_mode = \'self\' AND LOWER(COALESCE(u.name, \'\')) LIKE ?)
                    OR (d.payer_mode = \'member\' AND LOWER(COALESCE(pu.name, \'\')) LIKE ?)
                )';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
        }
        $amountRaw = trim((string) ($filters['amount_raw'] ?? ''));
        if ($amountRaw !== '') {
            $amount = array_key_exists('amount', $filters) ? $filters['amount'] : null;
            if (!is_float($amount) && !is_int($amount)) {
                $sql .= ' AND 1 = 0';
            } else {
                $sql .= ' AND d.amount IS NOT NULL AND ABS(d.amount - ?) < 0.005';
                $params[] = (float) $amount;
            }
        }
        $month = (string) ($filters['month'] ?? '');
        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            $from = $month . '-01';
            $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
            $sql .= ' AND d.due_on >= ? AND d.due_on <= ?';
            $params[] = $from;
            $params[] = $to;
        }
        if ($status === 'open') {
            $sql .= ' AND d.is_completed = 0 AND d.is_active = 1';
        } elseif ($status === 'completed') {
            $sql .= ' AND d.is_completed = 1';
        } elseif ($status === 'inactive') {
            $sql .= ' AND d.is_active = 0';
        }
        if ($status === 'archived') {
            $sql .= ' ORDER BY LOWER(COALESCE(af.name, \'\')) ASC, d.archived_at DESC, d.due_on ASC, d.id ASC';
        } else {
            $sql .= ' ORDER BY d.is_completed ASC, d.is_active DESC, d.due_on ASC, d.id ASC';
        }

        return self::withInstallmentProgress(Database::fetchAll($sql, $params));
    }

    /**
     * Centri di costo già usati nelle scadenze visibili all’utente.
     *
     * @param list<int> $userIds
     * @return list<string>
     */
    public static function costCenters(array $userIds, int $viewerId): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('d.user_id', 'd.shared_with_family', $viewerId);
        $rows = Database::fetchAll(
            'SELECT DISTINCT TRIM(d.cost_center) AS cost_center
             FROM deadlines d
             WHERE d.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND TRIM(COALESCE(d.cost_center, \'\')) <> \'\'',
            [...$userIds, ...$visParams]
        );
        $names = [];
        foreach ($rows as $row) {
            $value = trim((string) ($row['cost_center'] ?? ''));
            if ($value !== '') {
                $names[$value] = $value;
            }
        }
        $list = array_values($names);
        usort($list, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return $list;
    }

    /**
     * Aggiunge a ogni rata i conteggi della serie: _series_paid, _series_open, _series_total.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withInstallmentProgress(array $rows): array
    {
        $groupIds = [];
        foreach ($rows as $row) {
            $gid = trim((string) ($row['installment_group_id'] ?? ''));
            if ($gid !== '') {
                $groupIds[$gid] = true;
            }
        }
        if ($groupIds === []) {
            return $rows;
        }
        $ids = array_keys($groupIds);
        $stats = [];
        $chunks = array_chunk($ids, 40);
        foreach ($chunks as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $found = Database::fetchAll(
                "SELECT installment_group_id AS gid,
                        COUNT(*) AS total,
                        SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) AS paid
                 FROM deadlines
                 WHERE installment_group_id IN ($placeholders)
                 GROUP BY installment_group_id",
                $chunk
            );
            foreach ($found as $stat) {
                $gid = (string) $stat['gid'];
                $total = (int) $stat['total'];
                $paid = (int) $stat['paid'];
                $stats[$gid] = [
                    'total' => $total,
                    'paid' => $paid,
                    'open' => max(0, $total - $paid),
                ];
            }
        }
        foreach ($rows as &$row) {
            $gid = trim((string) ($row['installment_group_id'] ?? ''));
            if ($gid === '' || !isset($stats[$gid])) {
                continue;
            }
            $row['_series_total'] = $stats[$gid]['total'];
            $row['_series_paid'] = $stats[$gid]['paid'];
            $row['_series_open'] = $stats[$gid]['open'];
        }
        unset($row);

        return $rows;
    }

    /**
     * Il giorno dopo la scadenza, marca come completata (se non riaperta a mano).
     *
     * @param list<int> $userIds
     */
    public static function autoCompletePast(array $userIds, string $today): int
    {
        if ($userIds === []) {
            return 0;
        }

        return Database::execute(
            'UPDATE deadlines
             SET is_completed = 1, alert_muted = 1, updated_at = ?
             WHERE user_id IN (' . self::inClause($userIds) . ')
               AND is_completed = 0
               AND prevent_auto_complete = 0
               AND is_active = 1
               AND COALESCE(is_archived, 0) = 0
               AND due_on < ?',
            [date('Y-m-d H:i:s'), ...$userIds, $today]
        );
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function inRange(array $userIds, string $from, string $to, int $viewerId): array
    {
        if ($userIds === []) {
            return [];
        }

        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('d.user_id', 'd.shared_with_family', $viewerId);
        $rangeMinutes = remind_before_range_minutes();

        // Scadenze con due_on nel periodo, oppure con Ricorda «Dal..al» che si sovrappone al periodo.
        return self::withInstallmentProgress(Database::fetchAll(
            'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND d.is_active = 1
               AND d.is_completed = 0
               AND COALESCE(d.is_archived, 0) = 0
               AND (
                 (d.due_on >= ? AND d.due_on <= ?)
                 OR (
                   d.remind_before_minutes = ?
                   AND d.remind_from IS NOT NULL AND TRIM(d.remind_from) <> \'\'
                   AND d.remind_to IS NOT NULL AND TRIM(d.remind_to) <> \'\'
                   AND SUBSTR(d.remind_from, 1, 10) <= ?
                   AND SUBSTR(d.remind_to, 1, 10) >= ?
                 )
               )
             ORDER BY d.due_on ASC, d.id ASC',
            [...$userIds, ...$visParams, $from, $to, $rangeMinutes, $to, $from]
        ));
    }

    /**
     * True se il promemoria della scadenza è attivo in questo momento.
     *
     * @param array<string, mixed> $row
     */
    public static function isRemindingNow(array $row, ?int $nowTs = null): bool
    {
        if ((int) ($row['is_active'] ?? 0) !== 1
            || (int) ($row['is_completed'] ?? 0) === 1
            || (int) ($row['alert_muted'] ?? 0) === 1
            || (int) ($row['is_archived'] ?? 0) === 1
        ) {
            return false;
        }
        $now = $nowTs ?? time();
        $minutes = remind_before_normalize($row['remind_before_minutes'] ?? 0);
        $allDay = (int) ($row['remind_all_day'] ?? 1) === 1;

        if ($minutes === remind_before_range_minutes()) {
            $fromTs = remind_datetime_to_ts(
                isset($row['remind_from']) ? (string) $row['remind_from'] : null,
                false
            );
            $toTs = remind_datetime_to_ts(
                isset($row['remind_to']) ? (string) $row['remind_to'] : null,
                true
            );
            if ($fromTs === null || $toTs === null) {
                return false;
            }

            return $now >= $fromTs && $now <= $toTs;
        }

        $due = strtotime((string) ($row['due_on'] ?? '') . ' 00:00:00') ?: 0;
        if ($due < 1) {
            return false;
        }
        $remindAt = $due - ($minutes * 60);
        if ($allDay) {
            // Giorno di attivazione del reminder (mezzanotte): resta attivo da quel giorno in poi.
            $remindDayStart = strtotime(date('Y-m-d', $remindAt) . ' 00:00:00') ?: $remindAt;

            return $now >= $remindDayStart;
        }

        return $now >= $remindAt;
    }

    /**
     * Scadenze attive il cui reminder è scattato (o già scadute), non silenziate.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function alerting(array $userIds, int $viewerId, string $today, int $soonDays = 7): array
    {
        if ($userIds === []) {
            return [];
        }
        $until = (new \DateTimeImmutable($today))->modify('+' . max(0, $soonDays) . ' days')->format('Y-m-d');
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('d.user_id', 'd.shared_with_family', $viewerId);
        $rows = Database::fetchAll(
            'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND d.is_active = 1
               AND d.is_completed = 0
               AND d.alert_muted = 0
               AND COALESCE(d.is_archived, 0) = 0
               AND (
                    d.remind_before_minutes = ?
                    OR d.due_on <= ?
               )
             ORDER BY d.due_on ASC, d.id ASC',
            [...$userIds, ...$visParams, remind_before_range_minutes(), $until]
        );
        // Per i test basati su $today usiamo mezzogiorno di quel giorno; in produzione time().
        $now = ($today === date('Y-m-d'))
            ? time()
            : (strtotime($today . ' 12:00:00') ?: time());
        $out = [];
        foreach ($rows as $row) {
            if (self::isRemindingNow($row, $now)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Somma importi delle scadenze attive nel mese (YYYY-MM).
     *
     * @param list<int> $userIds
     * @return array{total:float,count:int,with_amount:int}
     */
    public static function monthTotal(array $userIds, int $viewerId, string $month): array
    {
        if ($userIds === [] || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        }
        $from = $month . '-01';
        $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
        $rows = self::inRange($userIds, $from, $to, $viewerId);
        $total = 0.0;
        $withAmount = 0;
        foreach ($rows as $row) {
            if ($row['amount'] === null || $row['amount'] === '') {
                continue;
            }
            $total += (float) $row['amount'];
            $withAmount++;
        }

        return [
            'total' => $total,
            'count' => count($rows),
            'with_amount' => $withAmount,
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $deadlineId): array
    {
        if (!Database::tableExists('deadline_attachments')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM deadline_attachments WHERE deadline_id = ? ORDER BY id ASC',
            [$deadlineId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findAttachment(int $attachmentId): ?array
    {
        if (!Database::tableExists('deadline_attachments')) {
            return null;
        }

        return Database::fetch(
            'SELECT * FROM deadline_attachments WHERE id = ? LIMIT 1',
            [$attachmentId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $deadlineId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO deadline_attachments (deadline_id, user_id, original_name, path, mime, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $deadlineId,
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
            'SELECT a.id, a.path, a.user_id AS uploader_id, d.user_id AS record_owner, d.shared_with_family
             FROM deadline_attachments a
             INNER JOIN deadlines d ON d.id = a.deadline_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $owner = (int) ($row['record_owner'] ?? 0);
        $uploader = (int) ($row['uploader_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        if ($owner !== $userId
            && $uploader !== $userId
            && !HouseholdAccess::isPrincipalOf($userId, $owner)
            && !HouseholdAccess::canEditRecord($userId, $owner, 'deadlines', $shared)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM deadline_attachments WHERE id = ?', [$attachmentId]);
        RecordAttachments::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForDeadline(int $deadlineId): void
    {
        if (!Database::tableExists('deadline_attachments')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, path FROM deadline_attachments WHERE deadline_id = ?',
            [$deadlineId]
        );
        Database::execute('DELETE FROM deadline_attachments WHERE deadline_id = ?', [$deadlineId]);
        foreach ($rows as $row) {
            RecordAttachments::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteAttachmentsForUser(int $userId): void
    {
        if (!Database::tableExists('deadline_attachments')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, path FROM deadline_attachments WHERE user_id = ?',
            [$userId]
        );
        Database::execute('DELETE FROM deadline_attachments WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            RecordAttachments::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
