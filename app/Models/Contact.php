<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Contact extends UserScopedModel
{
    protected static string $table = 'contacts';
    protected static array $fillable = [
        'user_id', 'first_name', 'last_name', 'company', 'display_as', 'job_title',
        'address', 'phone', 'phone_other', 'email', 'pec', 'notes',
        'latitude', 'longitude', 'shared_with_family',
    ];

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, string $query = '', string $letter = ''): array
    {
        if ($userIds === []) {
            return [];
        }
        $sql = 'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.user_id IN (' . self::inClause($userIds) . ')
               AND (c.user_id = ? OR c.shared_with_family = 1)';
        $params = [...$userIds, $viewerId];
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(c.display_as, \'\')) LIKE ?
                OR LOWER(COALESCE(c.first_name, \'\')) LIKE ?
                OR LOWER(COALESCE(c.last_name, \'\')) LIKE ?
                OR LOWER(COALESCE(c.company, \'\')) LIKE ?
                OR LOWER(COALESCE(c.phone, \'\')) LIKE ?
                OR LOWER(COALESCE(c.phone_other, \'\')) LIKE ?
                OR LOWER(COALESCE(c.email, \'\')) LIKE ?
                OR LOWER(COALESCE(c.pec, \'\')) LIKE ?
            )';
            for ($i = 0; $i < 8; $i++) {
                $params[] = $like;
            }
        }
        $sql .= ' ORDER BY LOWER(COALESCE(NULLIF(c.display_as, \'\'), c.company, c.last_name, c.first_name, \'\')) ASC, c.id ASC';

        $rows = Database::fetchAll($sql, $params);
        $letter = self::normalizeLetter($letter);
        if ($letter === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => self::letterOf(self::sortLabel($row)) === $letter
        ));
    }

    public static function sortLabel(array $row): string
    {
        $display = trim((string) ($row['display_as'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $company = trim((string) ($row['company'] ?? ''));
        if ($company !== '') {
            return $company;
        }

        return trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
    }

    public static function normalizeLetter(string $letter): string
    {
        $letter = mb_strtoupper(trim($letter), 'UTF-8');
        if ($letter === '#' || $letter === '0-9') {
            return '#';
        }
        if (preg_match('/^[A-Z]$/', $letter) === 1) {
            return $letter;
        }

        return '';
    }

    public static function letterOf(string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '#';
        }
        $first = mb_strtoupper(mb_substr($label, 0, 1), 'UTF-8');
        $map = [
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Õ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ý' => 'Y', 'Ÿ' => 'Y', 'Ñ' => 'N', 'Ç' => 'C',
        ];
        $first = $map[$first] ?? $first;
        if (preg_match('/^[A-Z]$/', $first) === 1) {
            return $first;
        }

        return '#';
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, true>
     */
    public static function lettersPresent(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[self::letterOf(self::sortLabel($row))] = true;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function visibleTo(int $id, int $viewerId): ?array
    {
        $row = Database::fetch(
            'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = ?
             LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        if ((int) $row['user_id'] === $viewerId) {
            return $row;
        }
        if ((int) ($row['shared_with_family'] ?? 0) !== 1) {
            return null;
        }
        if (!in_array((int) $row['user_id'], Household::memberIds($viewerId), true)) {
            return null;
        }

        return $row;
    }

    public static function defaultDisplayAs(string $firstName, string $lastName, string $company = ''): string
    {
        $name = trim(trim($firstName) . ' ' . trim($lastName));
        if ($name !== '') {
            return $name;
        }

        return trim($company);
    }

    /** @return list<array<string, mixed>> */
    public static function notesFor(int $contactId): array
    {
        return Database::fetchAll(
            'SELECT n.*, u.name AS author_name
             FROM contact_notes n
             LEFT JOIN users u ON u.id = n.user_id
             WHERE n.contact_id = ?
             ORDER BY n.id ASC',
            [$contactId]
        );
    }

    public static function addNote(int $contactId, int $authorId, string $body): int
    {
        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('La nota non può essere vuota.');
        }

        return Database::insert(
            'INSERT INTO contact_notes (contact_id, user_id, body) VALUES (?, ?, ?)',
            [$contactId, $authorId, mb_substr($body, 0, 2000)]
        );
    }

    /** @return array<string, mixed>|null */
    public static function noteById(int $noteId): ?array
    {
        return Database::fetch(
            'SELECT n.*, c.user_id AS contact_owner_id, c.shared_with_family
             FROM contact_notes n
             JOIN contacts c ON c.id = n.contact_id
             WHERE n.id = ?
             LIMIT 1',
            [$noteId]
        );
    }

    public static function deleteNote(int $noteId, int $actorId): bool
    {
        $note = self::noteById($noteId);
        if ($note === null) {
            return false;
        }
        $isAuthor = (int) $note['user_id'] === $actorId;
        $isOwner = (int) $note['contact_owner_id'] === $actorId;
        if (!$isAuthor && !$isOwner) {
            return false;
        }
        Database::execute('DELETE FROM contact_notes WHERE id = ?', [$noteId]);

        return true;
    }

    public static function deleteNotesForContact(int $contactId): void
    {
        Database::execute('DELETE FROM contact_notes WHERE contact_id = ?', [$contactId]);
    }

    public static function mayWriteNotes(array $contact, int $viewerId): bool
    {
        if ((int) ($contact['user_id'] ?? 0) === $viewerId) {
            return true;
        }
        if ((int) ($contact['shared_with_family'] ?? 0) !== 1) {
            return false;
        }

        return in_array((int) $contact['user_id'], Household::memberIds($viewerId), true);
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
