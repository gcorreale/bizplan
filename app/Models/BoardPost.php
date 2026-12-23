<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;

final class BoardPost extends UserScopedModel
{
    protected static string $table = 'board_posts';
    protected static array $fillable = [
        'user_id', 'title', 'body', 'color', 'shared_with_family', 'is_hidden', 'created_at', 'updated_at',
    ];

    /** @return array<string, string> */
    public static function colors(): array
    {
        return [
            '#F7E9A0' => 'Giallo',
            '#F8C8DC' => 'Rosa',
            '#C7E4F8' => 'Azzurro',
            '#D4EDC5' => 'Verde',
            '#E8D5F5' => 'Lilla',
            '#FFD8B5' => 'Pesca',
        ];
    }

    public static function normalizeColor(string $color): string
    {
        $color = strtoupper(trim($color));
        if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
            return '#F7E9A0';
        }
        $allowed = array_map('strtoupper', array_keys(self::colors()));
        if (!in_array($color, $allowed, true)) {
            return '#F7E9A0';
        }

        return $color;
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, string $query = '', string $status = 'attivi'): array
    {
        if ($userIds === []) {
            return [];
        }
        if (!in_array($status, ['attivi', 'nascosti', 'tutti'], true)) {
            $status = 'attivi';
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('p.user_id', 'p.shared_with_family', $viewerId);
        $sql = 'SELECT p.*, u.name AS owner_name
             FROM board_posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.user_id IN (' . self::inClause($userIds) . ')' . $visSql;
        $params = [...$userIds, ...$visParams];
        if ($status === 'attivi') {
            $sql .= ' AND COALESCE(p.is_hidden, 0) = 0';
        } elseif ($status === 'nascosti') {
            // Nascosti: propri; il referente vede anche quelli dei sottoutenti.
            if (Household::isOwner($viewerId)) {
                $sql .= ' AND COALESCE(p.is_hidden, 0) = 1';
            } else {
                $sql .= ' AND p.user_id = ? AND COALESCE(p.is_hidden, 0) = 1';
                $params[] = $viewerId;
            }
        } else {
            // Tutti: attivi di tutti + nascosti propri (o tutti se referente).
            if (Household::isOwner($viewerId)) {
                $sql .= '';
            } else {
                $sql .= ' AND (COALESCE(p.is_hidden, 0) = 0 OR p.user_id = ?)';
                $params[] = $viewerId;
            }
        }
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(p.title, \'\')) LIKE ?
                OR LOWER(COALESCE(p.body, \'\')) LIKE ?
            )';
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY p.updated_at DESC, p.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /**
     * Conteggi sulla bacheca che l’utente può vedere: tutti, visibili, nascosti.
     * Non applica ricerca né filtro Visualizza, così i tre numeri restano confrontabili.
     *
     * @param list<int> $userIds
     * @return array{total:int,visible:int,hidden:int}
     */
    public static function visibilityCounts(array $userIds, int $viewerId): array
    {
        $visible = 0;
        $hidden = 0;
        foreach (self::listed($userIds, $viewerId, '', 'tutti') as $row) {
            if ((int) ($row['is_hidden'] ?? 0) === 1) {
                $hidden++;
            } else {
                $visible++;
            }
        }

        return [
            'total' => $visible + $hidden,
            'visible' => $visible,
            'hidden' => $hidden,
        ];
    }

    public static function setHidden(int $id, int $userId, bool $hidden): void
    {
        self::findManageable($id, $userId, 'board', 'Post-it non trovato.');
        self::updateById($id, ['is_hidden' => $hidden ? 1 : 0]);
    }

    /** @return array<string, mixed>|null */
    public static function visibleTo(int $id, int $viewerId): ?array
    {
        $row = Database::fetch(
            'SELECT p.*, u.name AS owner_name
             FROM board_posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.id = ? LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        if ((int) ($row['is_hidden'] ?? 0) === 1
            && $ownerId !== $viewerId
            && !HouseholdAccess::isPrincipalOf($viewerId, $ownerId)
        ) {
            return null;
        }
        if (!HouseholdAccess::canViewRecord($viewerId, $ownerId, 'board', $shared)) {
            return null;
        }

        return $row;
    }

    public static function unreadCountFor(int $viewerId): int
    {
        $ids = HouseholdAccess::visibleMemberIds($viewerId, 'board');
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id !== $viewerId));
        if ($ids === [] || !HouseholdAccess::can($viewerId, 'board', HouseholdAccess::ACTION_VIEW)) {
            return 0;
        }
        $row = Database::fetch(
            'SELECT COUNT(*) AS c
             FROM board_posts p
             WHERE p.user_id IN (' . self::inClause($ids) . ')
               AND p.shared_with_family = 1
               AND COALESCE(p.is_hidden, 0) = 0
               AND NOT EXISTS (
                 SELECT 1 FROM board_post_reads r
                 WHERE r.post_id = p.id AND r.user_id = ?
               )',
            [...$ids, $viewerId]
        );

        return (int) ($row['c'] ?? 0);
    }

    public static function markRead(int $postId, int $readerId, int $authorId): void
    {
        if ($readerId < 1 || $postId < 1 || $readerId === $authorId) {
            return;
        }
        $existing = Database::fetch(
            'SELECT id FROM board_post_reads WHERE post_id = ? AND user_id = ? LIMIT 1',
            [$postId, $readerId]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert(
            'INSERT INTO board_post_reads (post_id, user_id, read_at, author_notified) VALUES (?, ?, ?, 0)',
            [$postId, $readerId, date('Y-m-d H:i:s')]
        );
    }

    /**
     * @param list<array<string, mixed>> $posts
     */
    public static function markListedAsRead(array $posts, int $viewerId): void
    {
        foreach ($posts as $post) {
            if (!is_array($post)) {
                continue;
            }
            $authorId = (int) ($post['user_id'] ?? 0);
            $postId = (int) ($post['id'] ?? 0);
            if ((int) ($post['shared_with_family'] ?? 0) !== 1 || $authorId === $viewerId || $postId < 1) {
                continue;
            }
            self::markRead($postId, $viewerId, $authorId);
        }
    }

    /**
     * Avvisi per l’autore: chi ha letto i suoi post-it (non ancora notificati).
     *
     * @return list<array{post_id:int,title:string,reader_name:string,read_at:string,read_id:int}>
     */
    public static function pendingReadNotices(int $authorId): array
    {
        $rows = Database::fetchAll(
            'SELECT r.id AS read_id, r.post_id, r.read_at, p.title, u.name AS reader_name
             FROM board_post_reads r
             INNER JOIN board_posts p ON p.id = r.post_id
             LEFT JOIN users u ON u.id = r.user_id
             WHERE p.user_id = ? AND r.author_notified = 0 AND r.user_id <> ?
             ORDER BY r.read_at DESC, r.id DESC
             LIMIT 30',
            [$authorId, $authorId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'read_id' => (int) ($row['read_id'] ?? 0),
                'post_id' => (int) ($row['post_id'] ?? 0),
                'title' => trim((string) ($row['title'] ?? '')) !== '' ? (string) $row['title'] : 'Post-it',
                'reader_name' => trim((string) ($row['reader_name'] ?? '')) !== '' ? (string) $row['reader_name'] : 'Un collega',
                'read_at' => (string) ($row['read_at'] ?? ''),
            ];
        }

        return $out;
    }

    public static function markNoticesSeen(int $authorId): void
    {
        Database::execute(
            'UPDATE board_post_reads
             SET author_notified = 1
             WHERE author_notified = 0
               AND post_id IN (SELECT id FROM board_posts WHERE user_id = ?)',
            [$authorId]
        );
    }

    /**
     * @return list<array{user_id:int,name:string,read_at:string}>
     */
    public static function readers(int $postId): array
    {
        $rows = Database::fetchAll(
            'SELECT r.user_id, r.read_at, u.name
             FROM board_post_reads r
             LEFT JOIN users u ON u.id = r.user_id
             WHERE r.post_id = ?
             ORDER BY r.read_at ASC, r.id ASC',
            [$postId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'name' => trim((string) ($row['name'] ?? '')) !== '' ? (string) $row['name'] : ('Utente #' . (int) ($row['user_id'] ?? 0)),
                'read_at' => (string) ($row['read_at'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $postId): array
    {
        return Database::fetchAll(
            'SELECT * FROM board_post_attachments WHERE post_id = ? ORDER BY id ASC',
            [$postId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $postId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO board_post_attachments (post_id, user_id, original_name, path, mime, size_bytes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $postId,
                $userId,
                mb_substr((string) ($file['original'] ?? 'file'), 0, 240),
                (string) $file['path'],
                mb_substr((string) ($file['mime'] ?? ''), 0, 120),
                (int) ($file['size'] ?? 0),
                date('Y-m-d H:i:s'),
            ]
        );
    }

    public static function deleteAttachmentOwned(int $attachmentId, int $userId): void
    {
        $row = Database::fetch(
            'SELECT a.id, a.path, a.post_id, a.user_id AS uploader_id, p.user_id AS post_owner
             FROM board_post_attachments a
             INNER JOIN board_posts p ON p.id = a.post_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $owner = (int) ($row['post_owner'] ?? 0);
        $uploader = (int) ($row['uploader_id'] ?? 0);
        if ($owner !== $userId
            && $uploader !== $userId
            && !HouseholdAccess::isPrincipalOf($userId, $owner)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM board_post_attachments WHERE id = ?', [$attachmentId]);
        self::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForPost(int $postId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM board_post_attachments WHERE post_id = ?',
            [$postId]
        );
        Database::execute('DELETE FROM board_post_attachments WHERE post_id = ?', [$postId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteReadsForPost(int $postId): void
    {
        Database::execute('DELETE FROM board_post_reads WHERE post_id = ?', [$postId]);
    }

    private static function unlinkUpload(string $path): void
    {
        if ($path === '' || !str_starts_with($path, '/uploads/')) {
            return;
        }
        $full = App::path('public' . $path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
