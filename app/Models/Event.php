<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;
use App\Services\RecordAttachments;

final class Event extends UserScopedModel
{
    public const TITLE_MAX = 500;

    protected static string $table = 'events';
    protected static array $fillable = [
        'user_id', 'member_id', 'interested_user_id', 'shared_with_family',
        'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color',
        'remind_before_minutes', 'remind_from', 'remind_to', 'remind_all_day', 'alert_muted',
        'cost_center', 'url', 'is_active', 'job_id',
    ];

    /**
     * True se l'avvenimento è attivo. Colonna assente o NULL = attivo (migrazione non ancora applicata).
     *
     * @param array<string, mixed> $row
     */
    public static function isActive(array $row): bool
    {
        return (int) ($row['is_active'] ?? 1) === 1;
    }

    /**
     * Filtro SQL: active (default calendario), inactive (riattivazione), all.
     * Se la colonna non c'è ancora, active/all non filtrano e inactive non restituisce nulla.
     */
    public static function activeSql(string $mode = 'active', string $alias = 'e'): string
    {
        if (!Database::columnExists('events', 'is_active')) {
            return $mode === 'inactive' ? ' AND 0 = 1' : '';
        }
        $col = $alias !== '' ? $alias . '.is_active' : 'is_active';

        return match ($mode) {
            'inactive' => ' AND COALESCE(' . $col . ', 1) = 0',
            'all' => '',
            default => ' AND COALESCE(' . $col . ', 1) = 1',
        };
    }

    /**
     * I propri avvenimenti si vedono sempre. Quelli degli altri solo se condivisi.
     * Il referente vede anche i privati dei sottoutenti.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function upcoming(array $userIds, int $viewerId, int $limit = 8): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('e.user_id', 'e.shared_with_family', $viewerId);

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name, iu.name AS interested_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND e.start_at >= ?' . self::activeSql('active') . '
             ORDER BY e.start_at ASC
             LIMIT ' . (int) $limit,
            [...$userIds, ...$visParams, date('Y-m-d H:i:s')]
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
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('e.user_id', 'e.shared_with_family', $viewerId);

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name, iu.name AS interested_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND e.start_at >= ? AND e.start_at <= ?' . self::activeSql('active') . '
             ORDER BY e.start_at ASC',
            [...$userIds, ...$visParams, $from, $to]
        );
    }

    /**
     * Avvenimenti con inizio nel periodo, oppure con Ricorda «Dal..al» che si sovrappone al periodo.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function inCalendarRange(array $userIds, string $from, string $to, int $viewerId, string $status = 'active'): array
    {
        if ($userIds === []) {
            return [];
        }
        if (!in_array($status, ['active', 'inactive', 'all'], true)) {
            $status = 'active';
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('e.user_id', 'e.shared_with_family', $viewerId);
        $fromDay = substr($from, 0, 10);
        $toDay = substr($to, 0, 10);
        $rangeMinutes = remind_before_range_minutes();

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name, iu.name AS interested_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND (
                 (e.start_at >= ? AND e.start_at <= ?)
                 OR (
                   e.remind_before_minutes = ?
                   AND e.remind_from IS NOT NULL AND TRIM(e.remind_from) <> \'\'
                   AND e.remind_to IS NOT NULL AND TRIM(e.remind_to) <> \'\'
                   AND SUBSTR(e.remind_from, 1, 10) <= ?
                   AND SUBSTR(e.remind_to, 1, 10) >= ?
                 )
               )' . self::activeSql($status) . '
             ORDER BY e.start_at ASC',
            [...$userIds, ...$visParams, $from, $to, $rangeMinutes, $toDay, $fromDay]
        );
    }

    /**
     * True se il promemoria a intervallo dell'avvenimento è attivo in questo momento.
     *
     * @param array<string, mixed> $row
     */
    public static function isRemindingNow(array $row, ?int $nowTs = null): bool
    {
        if (!self::isActive($row) || (int) ($row['alert_muted'] ?? 0) === 1) {
            return false;
        }
        $minutes = remind_before_normalize($row['remind_before_minutes'] ?? 0);
        if ($minutes !== remind_before_range_minutes()) {
            return false;
        }
        $now = $nowTs ?? time();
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

    /**
     * Avvenimenti il cui Ricorda «Dal..al» è attivo adesso, non silenziati.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function alerting(array $userIds, int $viewerId, string $today): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('e.user_id', 'e.shared_with_family', $viewerId);
        $rows = Database::fetchAll(
            'SELECT e.*, u.name AS owner_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND e.remind_before_minutes = ?
               AND COALESCE(e.alert_muted, 0) = 0' . self::activeSql('active') . '
             ORDER BY e.start_at ASC, e.id ASC',
            [...$userIds, ...$visParams, remind_before_range_minutes()]
        );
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

    /** @return array<string, mixed> */
    public static function findAccessible(int $id, int $userId, string $action = HouseholdAccess::ACTION_VIEW): array
    {
        $row = Database::fetch('SELECT * FROM events WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            Response::abort(404, 'Avvenimento non trovato.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        $ok = $action === HouseholdAccess::ACTION_EDIT
            ? HouseholdAccess::canEditRecord($userId, $ownerId, 'events', $shared)
            : HouseholdAccess::canViewRecord($userId, $ownerId, 'events', $shared);
        if ($ok) {
            return $row;
        }
        if (HouseholdAccess::canViewRecord($userId, $ownerId, 'events', $shared)) {
            Response::abort(403, 'Non hai il permesso su questo avvenimento.');
        }
        Response::abort(404, 'Avvenimento non trovato.');
    }

    /**
     * @param list<int> $userIds
     * @return list<string>
     */
    public static function costCenters(array $userIds, int $viewerId): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('e.user_id', 'e.shared_with_family', $viewerId);
        $rows = Database::fetchAll(
            'SELECT DISTINCT TRIM(e.cost_center) AS cost_center
             FROM events e
             WHERE e.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
               AND TRIM(COALESCE(e.cost_center, \'\')) <> \'\'',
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

    /** @return list<array<string, mixed>> */
    public static function attachments(int $eventId): array
    {
        if (!Database::tableExists('event_attachments')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM event_attachments WHERE event_id = ? ORDER BY id ASC',
            [$eventId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findAttachment(int $attachmentId): ?array
    {
        if (!Database::tableExists('event_attachments')) {
            return null;
        }

        return Database::fetch(
            'SELECT * FROM event_attachments WHERE id = ? LIMIT 1',
            [$attachmentId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $eventId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO event_attachments (event_id, user_id, original_name, path, mime, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $eventId,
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
            'SELECT a.id, a.path, a.user_id AS uploader_id, e.user_id AS record_owner, e.shared_with_family
             FROM event_attachments a
             INNER JOIN events e ON e.id = a.event_id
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
            && !HouseholdAccess::canEditRecord($userId, $owner, 'events', $shared)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM event_attachments WHERE id = ?', [$attachmentId]);
        RecordAttachments::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForEvent(int $eventId): void
    {
        if (!Database::tableExists('event_attachments')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, path FROM event_attachments WHERE event_id = ?',
            [$eventId]
        );
        Database::execute('DELETE FROM event_attachments WHERE event_id = ?', [$eventId]);
        foreach ($rows as $row) {
            RecordAttachments::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteAttachmentsForUser(int $userId): void
    {
        if (!Database::tableExists('event_attachments')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, path FROM event_attachments WHERE user_id = ?',
            [$userId]
        );
        Database::execute('DELETE FROM event_attachments WHERE user_id = ?', [$userId]);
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
