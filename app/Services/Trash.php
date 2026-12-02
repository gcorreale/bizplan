<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\TrashItem;
use App\Models\Transaction;
use App\Models\WorkReport;
use RuntimeException;

/**
 * Cestino generico: snapshot JSON + delete, con ripristino o eliminazione definitiva.
 */
final class Trash
{
    /**
     * @param array<string, mixed> $row
     * @param array{notes?:list<array<string,mixed>>,attachments?:list<array<string,mixed>>,files?:list<string>} $related
     */
    public static function discard(
        string $type,
        int $userId,
        array $row,
        string $title,
        string $summary = '',
        array $related = []
    ): int {
        $entityId = (int) ($row['id'] ?? 0);
        if ($entityId < 1) {
            throw new RuntimeException('Elemento non valido per il cestino.');
        }
        $payload = [
            'table' => self::tableFor($type),
            'row' => $row,
            'related' => $related,
        ];
        $trashId = TrashItem::create([
            'user_id' => $userId,
            'entity_type' => $type,
            'entity_id' => $entityId,
            'title' => mb_substr(trim($title) !== '' ? trim($title) : TrashItem::typeLabel($type), 0, 200),
            'summary' => mb_substr(trim($summary), 0, 500),
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}',
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);

        return $trashId;
    }

    public static function discardEvent(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $trashId = self::discard(
            'event',
            $userId,
            $row,
            (string) ($row['title'] ?? 'Appuntamento'),
            (string) ($row['start_at'] ?? '')
        );
        Event::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function discardDeadline(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $trashId = self::discard(
            'deadline',
            $userId,
            $row,
            (string) ($row['title'] ?? 'Scadenza'),
            trim((string) ($row['due_on'] ?? '') . ' ' . (string) ($row['recipient'] ?? ''))
        );
        Deadline::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function discardContact(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $notes = Database::fetchAll('SELECT * FROM contact_notes WHERE contact_id = ?', [$id]);
        $attachments = Database::tableExists('contact_attachments')
            ? Database::fetchAll('SELECT * FROM contact_attachments WHERE contact_id = ?', [$id])
            : [];
        $title = Contact::sortLabel($row);
        $trashId = self::discard(
            'contact',
            $userId,
            $row,
            $title !== '' ? $title : 'Contatto',
            trim((string) ($row['phone'] ?? '') . ' ' . (string) ($row['email'] ?? '')),
            ['notes' => $notes, 'attachments' => $attachments]
        );
        Contact::deleteNotesForContact($id);
        // Solo metadati: i file restano fino a svuotamento cestino definitivo.
        if (Database::tableExists('contact_attachments')) {
            Database::execute('DELETE FROM contact_attachments WHERE contact_id = ?', [$id]);
        }
        Contact::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function discardTransaction(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $attachments = Database::fetchAll('SELECT * FROM transaction_attachments WHERE transaction_id = ?', [$id]);
        $trashId = self::discard(
            'transaction',
            $userId,
            $row,
            (string) ($row['description'] ?? 'Movimento'),
            trim((string) ($row['type'] ?? '') . ' ' . (string) ($row['amount'] ?? '') . ' · ' . (string) ($row['occurred_on'] ?? '')),
            ['attachments' => $attachments]
        );
        Database::execute('DELETE FROM transaction_attachments WHERE transaction_id = ?', [$id]);
        Transaction::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function discardWorkReport(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $attachments = Database::fetchAll('SELECT * FROM work_report_attachments WHERE work_report_id = ?', [$id]);
        $title = trim((string) ($row['client_name'] ?? ''));
        if ($title === '') {
            $title = trim((string) ($row['job_number'] ?? ''));
        }
        if ($title === '') {
            $title = 'Rapportino';
        }
        $trashId = self::discard(
            'work_report',
            $userId,
            $row,
            $title,
            trim((string) ($row['report_date'] ?? '') . ' · ' . mb_substr((string) ($row['work_description'] ?? ''), 0, 80)),
            ['attachments' => $attachments]
        );
        Database::execute('DELETE FROM work_report_attachments WHERE work_report_id = ?', [$id]);
        WorkReport::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function discardCommercialDoc(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $kind = (string) ($row['kind'] ?? 'invoice');
        $label = CommercialDoc::KINDS[$kind] ?? 'Documento';
        $trashId = self::discard(
            'commercial_doc',
            $userId,
            $row,
            trim($label . ' ' . (string) ($row['number'] ?? '')),
            trim((string) ($row['customer_name'] ?? '') . ' · ' . (string) ($row['doc_date'] ?? ''))
        );
        CommercialDoc::deleteOwned($id, $userId);

        return $trashId;
    }

    public static function restore(int $trashId, int $userId): void
    {
        $item = TrashItem::owned($trashId, $userId);
        if ($item === null) {
            throw new RuntimeException('Elemento non trovato nel cestino.');
        }
        $payload = json_decode((string) ($item['payload_json'] ?? ''), true);
        if (!is_array($payload) || !is_array($payload['row'] ?? null)) {
            throw new RuntimeException('Dati del cestino non validi.');
        }
        $type = (string) ($item['entity_type'] ?? '');
        $table = self::tableFor($type);
        $row = $payload['row'];
        $related = is_array($payload['related'] ?? null) ? $payload['related'] : [];
        $originalId = (int) ($row['id'] ?? 0);
        $newId = self::insertRow($table, $row, true);
        if ($newId !== $originalId && $originalId > 0) {
            self::remapRelated($type, $related, $originalId, $newId);
        }
        self::restoreRelated($type, $related, $newId);
        Database::execute('DELETE FROM trash_items WHERE id = ? AND user_id = ?', [$trashId, $userId]);
    }

    public static function purge(int $trashId, int $userId): void
    {
        $item = TrashItem::owned($trashId, $userId);
        if ($item === null) {
            throw new RuntimeException('Elemento non trovato nel cestino.');
        }
        $payload = json_decode((string) ($item['payload_json'] ?? ''), true);
        if (is_array($payload)) {
            $related = is_array($payload['related'] ?? null) ? $payload['related'] : [];
            self::unlinkRelatedFiles($related);
        }
        Database::execute('DELETE FROM trash_items WHERE id = ? AND user_id = ?', [$trashId, $userId]);
    }

    public static function emptyForUser(int $userId): int
    {
        $items = TrashItem::forUser($userId);
        foreach ($items as $item) {
            self::purge((int) $item['id'], $userId);
        }

        return count($items);
    }

    private static function tableFor(string $type): string
    {
        return match ($type) {
            'event' => 'events',
            'deadline' => 'deadlines',
            'contact' => 'contacts',
            'transaction' => 'transactions',
            'work_report' => 'work_reports',
            'commercial_doc' => 'commercial_docs',
            default => throw new RuntimeException('Tipo cestino sconosciuto.'),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function insertRow(string $table, array $row, bool $preferId): int
    {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new RuntimeException('Tabella non valida.');
        }
        $data = $row;
        unset($data['owner_name'], $data['interested_name'], $data['account_name'], $data['category_name']);
        if (!$preferId) {
            unset($data['id']);
        }
        $cols = array_keys($data);
        if ($cols === []) {
            throw new RuntimeException('Riga vuota.');
        }
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')';
        try {
            Database::insert($sql, array_values($data));
            if (isset($data['id'])) {
                return (int) $data['id'];
            }

            return (int) Database::pdo()->lastInsertId();
        } catch (\Throwable) {
            if (!isset($data['id'])) {
                throw new RuntimeException('Impossibile ripristinare l’elemento.');
            }
            unset($data['id']);
            $cols = array_keys($data);
            $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
                . implode(', ', array_fill(0, count($cols), '?')) . ')';

            return Database::insert($sql, array_values($data));
        }
    }

    /**
     * @param array<string, mixed> $related
     */
    private static function remapRelated(string $type, array &$related, int $fromId, int $toId): void
    {
        if ($type === 'contact' && isset($related['notes']) && is_array($related['notes'])) {
            foreach ($related['notes'] as &$note) {
                if ((int) ($note['contact_id'] ?? 0) === $fromId) {
                    $note['contact_id'] = $toId;
                }
            }
            unset($note);
        }
        if ($type === 'contact' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if ((int) ($att['contact_id'] ?? 0) === $fromId) {
                    $att['contact_id'] = $toId;
                }
            }
            unset($att);
        }
        if ($type === 'transaction' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if ((int) ($att['transaction_id'] ?? 0) === $fromId) {
                    $att['transaction_id'] = $toId;
                }
            }
            unset($att);
        }
        if ($type === 'work_report' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if ((int) ($att['work_report_id'] ?? 0) === $fromId) {
                    $att['work_report_id'] = $toId;
                }
            }
            unset($att);
        }
    }

    /**
     * @param array<string, mixed> $related
     */
    private static function restoreRelated(string $type, array $related, int $parentId): void
    {
        if ($type === 'contact') {
            foreach (($related['notes'] ?? []) as $note) {
                if (!is_array($note)) {
                    continue;
                }
                $note['contact_id'] = $parentId;
                unset($note['id'], $note['author_name']);
                self::insertRow('contact_notes', $note, false);
            }
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['contact_id'] = $parentId;
                unset($att['id']);
                self::insertRow('contact_attachments', $att, false);
            }
        }
        if ($type === 'transaction') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['transaction_id'] = $parentId;
                unset($att['id']);
                self::insertRow('transaction_attachments', $att, false);
            }
        }
        if ($type === 'work_report') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['work_report_id'] = $parentId;
                unset($att['id']);
                self::insertRow('work_report_attachments', $att, false);
            }
        }
    }

    /**
     * @param array<string, mixed> $related
     */
    private static function unlinkRelatedFiles(array $related): void
    {
        foreach (($related['attachments'] ?? []) as $att) {
            if (!is_array($att)) {
                continue;
            }
            $path = (string) ($att['path'] ?? '');
            if ($path === '' || !str_starts_with($path, '/uploads/')) {
                continue;
            }
            $full = App::path('public' . $path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
}
