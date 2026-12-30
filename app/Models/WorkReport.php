<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;

final class WorkReport extends UserScopedModel
{
    protected static string $table = 'work_reports';
    protected static array $fillable = [
        'user_id', 'report_date', 'weather', 'job_number', 'site_description',
        'client_name', 'supervisor_name', 'work_description', 'notes',
        'duration_minutes', 'personnel_json', 'equipment_json', 'materials_json',
        'subcontractors_json', 'shared_with_family',
        'contact_id', 'job_id', 'invoice_id',
        'signature_name', 'signature_path', 'signed_at',
    ];

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function recent(array $userIds, int $viewerId, int $limit = 8): array
    {
        if ($userIds === []) {
            return [];
        }

        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('w.user_id', 'w.shared_with_family', $viewerId);

        return Database::fetchAll(
            'SELECT w.*, u.name AS owner_name
             FROM work_reports w
             LEFT JOIN users u ON u.id = w.user_id
             WHERE w.user_id IN (' . self::inClause($userIds) . ')' . $visSql . '
             ORDER BY w.report_date DESC, w.id DESC
             LIMIT ' . (int) $limit,
            [...$userIds, ...$visParams]
        );
    }

    /**
     * @param list<int> $userIds
     * @param array{q?:string,from?:string,to?:string,owner_ids?:list<int>} $filters
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, array $filters = []): array
    {
        if ($userIds === []) {
            return [];
        }
        $ownerIds = $filters['owner_ids'] ?? $userIds;
        $ownerIds = array_values(array_filter(
            array_map(static fn ($id): int => (int) $id, is_array($ownerIds) ? $ownerIds : []),
            static fn (int $id): bool => in_array($id, $userIds, true)
        ));
        if ($ownerIds === []) {
            return [];
        }

        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('w.user_id', 'w.shared_with_family', $viewerId);
        $sql = 'SELECT w.*, u.name AS owner_name
             FROM work_reports w
             LEFT JOIN users u ON u.id = w.user_id
             WHERE w.user_id IN (' . self::inClause($ownerIds) . ')' . $visSql;
        $params = [...$ownerIds, ...$visParams];
        $from = trim((string) ($filters['from'] ?? ''));
        $to = trim((string) ($filters['to'] ?? ''));
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $sql .= ' AND w.report_date >= ?';
            $params[] = $from;
        }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $sql .= ' AND w.report_date <= ?';
            $params[] = $to;
        }
        if ($q !== '') {
            $sql .= ' AND (
                lower(coalesce(w.work_description, \'\')) LIKE ?
                OR lower(coalesce(w.client_name, \'\')) LIKE ?
                OR lower(coalesce(w.job_number, \'\')) LIKE ?
                OR lower(coalesce(w.site_description, \'\')) LIKE ?
                OR lower(coalesce(w.supervisor_name, \'\')) LIKE ?
                OR lower(coalesce(u.name, \'\')) LIKE ?
            )';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY w.report_date DESC, w.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /**
     * @param list<int> $memberIds
     * @return array<string, mixed>
     */
    public static function findVisible(int $id, int $viewerId, array $memberIds): array
    {
        if ($memberIds === []) {
            Response::abort(404, 'Rapportino non trovato.');
        }
        $row = Database::fetch(
            'SELECT w.*, u.name AS owner_name
             FROM work_reports w
             LEFT JOIN users u ON u.id = w.user_id
             WHERE w.id = ?
             LIMIT 1',
            [$id]
        );
        if ($row === null) {
            Response::abort(404, 'Rapportino non trovato.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        if (!in_array($ownerId, $memberIds, true)
            && !HouseholdAccess::isPrincipalOf($viewerId, $ownerId)
        ) {
            Response::abort(404, 'Rapportino non trovato.');
        }
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        if (!HouseholdAccess::canViewRecord($viewerId, $ownerId, 'work_reports', $shared)) {
            Response::abort(404, 'Rapportino non trovato.');
        }

        return $row;
    }

    public static function countForUsers(array $userIds, int $viewerId, ?string $from = null, ?string $to = null): int
    {
        if ($userIds === []) {
            return 0;
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('w.user_id', 'w.shared_with_family', $viewerId);
        $sql = 'SELECT COUNT(*) AS c FROM work_reports w
             WHERE w.user_id IN (' . self::inClause($userIds) . ')' . $visSql;
        $params = [...$userIds, ...$visParams];
        if ($from !== null && $from !== '') {
            $sql .= ' AND w.report_date >= ?';
            $params[] = $from;
        }
        if ($to !== null && $to !== '') {
            $sql .= ' AND w.report_date <= ?';
            $params[] = $to;
        }
        $row = Database::fetch($sql, $params);

        return (int) ($row['c'] ?? 0);
    }

    /** @return array{personnel:list<array<string,mixed>>,equipment:list<array<string,mixed>>,materials:list<array<string,mixed>>,subcontractors:list<array<string,mixed>>} */
    public static function decodeLines(array $report): array
    {
        return [
            'personnel' => self::decodeJsonList($report['personnel_json'] ?? '[]'),
            'equipment' => self::decodeJsonList($report['equipment_json'] ?? '[]'),
            'materials' => self::decodeJsonList($report['materials_json'] ?? '[]'),
            'subcontractors' => self::decodeJsonList($report['subcontractors_json'] ?? '[]'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function decodeJsonList(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /** @param list<array<string, mixed>> $rows */
    public static function encodeJsonList(array $rows): string
    {
        return json_encode(array_values($rows), JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    public static function isSigned(array $report): bool
    {
        return trim((string) ($report['signed_at'] ?? '')) !== ''
            && trim((string) ($report['signature_path'] ?? '')) !== '';
    }

    public static function formatDuration(?int $minutes): string
    {
        $minutes = (int) $minutes;
        if ($minutes <= 0) {
            return '';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        if ($h > 0 && $m > 0) {
            return $h . 'h ' . $m . 'm';
        }
        if ($h > 0) {
            return $h . 'h';
        }

        return $m . 'm';
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $reportId): array
    {
        return Database::fetchAll(
            'SELECT * FROM work_report_attachments WHERE work_report_id = ? ORDER BY id ASC',
            [$reportId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $reportId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO work_report_attachments (work_report_id, user_id, original_name, path, mime, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $reportId,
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
            'SELECT a.id, a.path, a.user_id AS uploader_id, w.user_id AS report_owner
             FROM work_report_attachments a
             INNER JOIN work_reports w ON w.id = a.work_report_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $owner = (int) ($row['report_owner'] ?? 0);
        $uploader = (int) ($row['uploader_id'] ?? 0);
        if ($owner !== $userId
            && $uploader !== $userId
            && !HouseholdAccess::isPrincipalOf($userId, $owner)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM work_report_attachments WHERE id = ?', [$attachmentId]);
        self::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForReport(int $reportId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM work_report_attachments WHERE work_report_id = ?',
            [$reportId]
        );
        Database::execute('DELETE FROM work_report_attachments WHERE work_report_id = ?', [$reportId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteAttachmentsForUser(int $userId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM work_report_attachments WHERE user_id = ?',
            [$userId]
        );
        Database::execute('DELETE FROM work_report_attachments WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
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

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
