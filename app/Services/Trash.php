<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Models\BoardPost;
use App\Models\CommercialDoc;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\TrashItem;
use App\Models\AccountingLedger;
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
        $attachments = Database::tableExists('event_attachments')
            ? Database::fetchAll('SELECT * FROM event_attachments WHERE event_id = ?', [$id])
            : [];
        $trashId = self::discard(
            'event',
            $userId,
            $row,
            (string) ($row['title'] ?? 'Appuntamento'),
            (string) ($row['start_at'] ?? ''),
            ['attachments' => $attachments]
        );
        if (Database::tableExists('event_attachments')) {
            Database::execute('DELETE FROM event_attachments WHERE event_id = ?', [$id]);
        }
        // Cancella per titolare del record (il referente può aver autorizzato la delete).
        self::deleteRecordRow(Event::class, $row);

        return $trashId;
    }

    public static function discardDeadline(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $attachments = Database::tableExists('deadline_attachments')
            ? Database::fetchAll('SELECT * FROM deadline_attachments WHERE deadline_id = ?', [$id])
            : [];
        $trashId = self::discard(
            'deadline',
            $userId,
            $row,
            (string) ($row['title'] ?? 'Scadenza'),
            trim((string) ($row['due_on'] ?? '') . ' ' . (string) ($row['recipient'] ?? '')),
            ['attachments' => $attachments]
        );
        if (Database::tableExists('deadline_attachments')) {
            Database::execute('DELETE FROM deadline_attachments WHERE deadline_id = ?', [$id]);
        }
        self::deleteRecordRow(Deadline::class, $row);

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
        self::deleteRecordRow(Contact::class, $row);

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
        self::deleteRecordRow(Transaction::class, $row);

        return $trashId;
    }

    public static function discardAccountingLedger(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $attachments = Database::fetchAll('SELECT * FROM accounting_ledger_attachments WHERE ledger_id = ?', [$id]);
        $title = trim((string) ($row['subject'] ?? ''));
        if ($title === '') {
            $title = trim((string) ($row['description'] ?? 'Scheda contabile'));
        }
        $trashId = self::discard(
            'accounting_ledger',
            $userId,
            $row,
            $title,
            trim((string) ($row['invoice_on'] ?? '') . ' · ' . (string) ($row['total_amount'] ?? '')),
            ['attachments' => $attachments]
        );
        Database::execute('DELETE FROM accounting_ledger_attachments WHERE ledger_id = ?', [$id]);
        self::deleteRecordRow(AccountingLedger::class, $row);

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
        self::deleteRecordRow(WorkReport::class, $row);

        return $trashId;
    }

    public static function discardCommercialDoc(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        CommercialDoc::assertMutable($row);
        $kind = (string) ($row['kind'] ?? 'invoice');
        $label = CommercialDoc::KINDS[$kind] ?? 'Documento';
        $trashId = self::discard(
            'commercial_doc',
            $userId,
            $row,
            trim($label . ' ' . (string) ($row['number'] ?? '')),
            trim((string) ($row['customer_name'] ?? '') . ' · ' . (string) ($row['doc_date'] ?? ''))
        );
        self::deleteRecordRow(CommercialDoc::class, $row);

        return $trashId;
    }

    public static function discardBoardPost(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $attachments = BoardPost::attachments($id);
        $reads = Database::tableExists('board_post_reads')
            ? Database::fetchAll('SELECT * FROM board_post_reads WHERE post_id = ?', [$id])
            : [];
        $title = trim((string) ($row['title'] ?? ''));
        if ($title === '') {
            $title = 'Post-it';
        }
        $summary = mb_substr(trim(strip_tags((string) ($row['body'] ?? ''))), 0, 120);
        $trashId = self::discard(
            'board_post',
            $userId,
            $row,
            $title,
            $summary,
            ['attachments' => $attachments, 'reads' => $reads]
        );
        // Solo metadati: i file restano fino a svuotamento cestino definitivo.
        if (Database::tableExists('board_post_attachments')) {
            Database::execute('DELETE FROM board_post_attachments WHERE post_id = ?', [$id]);
        }
        BoardPost::deleteReadsForPost($id);
        self::deleteRecordRow(BoardPost::class, $row);

        return $trashId;
    }

    public static function discardCompanyAsset(array $row, int $userId): int
    {
        $id = (int) $row['id'];
        $shares = Database::fetchAll('SELECT * FROM company_asset_shares WHERE asset_id = ?', [$id]);
        $reads = Database::tableExists('company_asset_reads')
            ? Database::fetchAll('SELECT * FROM company_asset_reads WHERE asset_id = ?', [$id])
            : [];
        $title = trim((string) ($row['title'] ?? ''));
        if ($title === '') {
            $title = trim((string) ($row['original_name'] ?? ''));
        }
        if ($title === '') {
            $title = 'File';
        }
        $path = (string) ($row['path'] ?? '');
        $summary = trim(
            CompanyAsset::formatSize((int) ($row['size_bytes'] ?? 0))
            . ' · '
            . (string) ($row['original_name'] ?? '')
        );
        $trashId = self::discard(
            'company_asset',
            $userId,
            $row,
            $title,
            $summary,
            [
                'shares' => $shares,
                'reads' => $reads,
                // path principale: eliminato solo allo svuotamento definitivo
                'attachments' => $path !== '' ? [['path' => $path]] : [],
            ]
        );
        CompanyAsset::deleteReadsForAsset($id);
        Database::execute('DELETE FROM company_asset_shares WHERE asset_id = ?', [$id]);
        $ownerId = (int) ($row['user_id'] ?? 0);
        $deleted = Database::execute(
            'DELETE FROM company_assets WHERE id = ? AND user_id = ?',
            [$id, $ownerId]
        );
        if ($deleted < 1) {
            // Fallback se user_id assente/incoerente: cancella per id (già autorizzato a monte).
            Database::execute('DELETE FROM company_assets WHERE id = ?', [$id]);
        }

        return $trashId;
    }

    /**
     * Elimina il record con lo user_id del titolare (non dell'attore che ha autorizzato).
     * Evita 404 quando il referente sposta nel cestino una voce di un sottoutente.
     *
     * @param class-string<Event|Deadline|Contact|Transaction|WorkReport|CommercialDoc|BoardPost> $model
     * @param array<string, mixed> $row
     */
    private static function deleteRecordRow(string $model, array $row): void
    {
        $id = (int) ($row['id'] ?? 0);
        $ownerId = (int) ($row['user_id'] ?? 0);
        if ($id < 1 || $ownerId < 1) {
            throw new RuntimeException('Elemento non valido per il cestino.');
        }
        $model::deleteOwned($id, $ownerId);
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
            'accounting_ledger' => 'accounting_ledgers',
            'work_report' => 'work_reports',
            'commercial_doc' => 'commercial_docs',
            'board_post' => 'board_posts',
            'company_asset' => 'company_assets',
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
        unset(
            $data['owner_name'],
            $data['interested_name'],
            $data['account_name'],
            $data['category_name'],
            $data['uploader_name'],
            $data['person_name'],
            $data['reader_name']
        );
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
        if ($type === 'deadline' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if (is_array($att)) {
                    $att['deadline_id'] = $parentId;
                }
            }
            unset($att);
        }
        if ($type === 'event' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if (is_array($att)) {
                    $att['event_id'] = $parentId;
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
        if ($type === 'accounting_ledger' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if ((int) ($att['ledger_id'] ?? 0) === $fromId) {
                    $att['ledger_id'] = $toId;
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
        if ($type === 'board_post' && isset($related['attachments']) && is_array($related['attachments'])) {
            foreach ($related['attachments'] as &$att) {
                if ((int) ($att['post_id'] ?? 0) === $fromId) {
                    $att['post_id'] = $toId;
                }
            }
            unset($att);
        }
        if ($type === 'board_post' && isset($related['reads']) && is_array($related['reads'])) {
            foreach ($related['reads'] as &$read) {
                if ((int) ($read['post_id'] ?? 0) === $fromId) {
                    $read['post_id'] = $toId;
                }
            }
            unset($read);
        }
        if ($type === 'company_asset' && isset($related['shares']) && is_array($related['shares'])) {
            foreach ($related['shares'] as &$share) {
                if ((int) ($share['asset_id'] ?? 0) === $fromId) {
                    $share['asset_id'] = $toId;
                }
            }
            unset($share);
        }
        if ($type === 'company_asset' && isset($related['reads']) && is_array($related['reads'])) {
            foreach ($related['reads'] as &$read) {
                if ((int) ($read['asset_id'] ?? 0) === $fromId) {
                    $read['asset_id'] = $toId;
                }
            }
            unset($read);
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
        if ($type === 'deadline') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['deadline_id'] = $parentId;
                unset($att['id']);
                self::insertRow('deadline_attachments', $att, false);
            }
        }
        if ($type === 'event') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['event_id'] = $parentId;
                unset($att['id']);
                self::insertRow('event_attachments', $att, false);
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
        if ($type === 'accounting_ledger') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['ledger_id'] = $parentId;
                unset($att['id']);
                self::insertRow('accounting_ledger_attachments', $att, false);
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
        if ($type === 'board_post') {
            foreach (($related['attachments'] ?? []) as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $att['post_id'] = $parentId;
                unset($att['id'], $att['uploader_name']);
                self::insertRow('board_post_attachments', $att, false);
            }
            foreach (($related['reads'] ?? []) as $read) {
                if (!is_array($read)) {
                    continue;
                }
                $read['post_id'] = $parentId;
                unset($read['id'], $read['reader_name']);
                self::insertRow('board_post_reads', $read, false);
            }
        }
        if ($type === 'company_asset') {
            foreach (($related['shares'] ?? []) as $share) {
                if (!is_array($share)) {
                    continue;
                }
                $share['asset_id'] = $parentId;
                unset($share['id']);
                self::insertRow('company_asset_shares', $share, false);
            }
            foreach (($related['reads'] ?? []) as $read) {
                if (!is_array($read)) {
                    continue;
                }
                $read['asset_id'] = $parentId;
                unset($read['id'], $read['reader_name']);
                self::insertRow('company_asset_reads', $read, false);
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
