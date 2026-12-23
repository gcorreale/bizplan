<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\BoardPost;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;

/**
 * Elenco unificato dei file visibili all'utente (Files + allegati Rubrica/Bacheca/Componenti).
 */
final class FileLibrary
{
    /** @return array<string, string> */
    public static function sourceLabels(): array
    {
        return [
            'files' => 'Files',
            'rubrica' => 'Rubrica',
            'bacheca' => 'Bacheca',
            'rapportini' => 'Rapportini',
            'prima_nota' => 'Prima nota',
            'schede_contabili' => 'Schede contabili',
            'scadenze' => 'Scadenze',
            'calendario' => 'Calendario',
            'componenti' => 'Componenti',
        ];
    }

    /**
     * @param list<int> $memberIds
     * @return list<array<string, mixed>>
     */
    public static function listed(int $viewerId, int $householdId, array $memberIds): array
    {
        $items = [];
        $seenPaths = [];

        foreach (CompanyAsset::listed(CompanyAsset::KIND_FILE, $viewerId, $householdId, $memberIds) as $row) {
            $item = self::fromAsset($row);
            $path = (string) ($item['path'] ?? '');
            if ($path !== '') {
                $seenPaths[$path] = true;
            }
            $items[] = $item;
        }

        if (HouseholdAccess::can($viewerId, 'contacts', HouseholdAccess::ACTION_VIEW)
            || in_array($viewerId, $memberIds, true)
        ) {
            $contactIds = HouseholdAccess::visibleMemberIds($viewerId, 'contacts');
            foreach (self::contactAttachments($viewerId, $contactIds) as $item) {
                $path = (string) ($item['path'] ?? '');
                if ($path !== '' && isset($seenPaths[$path])) {
                    continue;
                }
                if ($path !== '') {
                    $seenPaths[$path] = true;
                }
                $items[] = $item;
            }
        }

        if (HouseholdAccess::can($viewerId, 'board', HouseholdAccess::ACTION_VIEW)) {
            $boardIds = HouseholdAccess::visibleMemberIds($viewerId, 'board');
            foreach (self::boardAttachments($viewerId, $boardIds) as $item) {
                $path = (string) ($item['path'] ?? '');
                if ($path !== '' && isset($seenPaths[$path])) {
                    continue;
                }
                if ($path !== '') {
                    $seenPaths[$path] = true;
                }
                $items[] = $item;
            }
        }

        foreach (self::personDocuments($viewerId, $householdId) as $item) {
            $path = (string) ($item['path'] ?? '');
            if ($path !== '' && isset($seenPaths[$path])) {
                continue;
            }
            if ($path !== '') {
                $seenPaths[$path] = true;
            }
            $items[] = $item;
        }

        usort($items, static function (array $a, array $b): int {
            $ta = (string) ($a['sort_at'] ?? '');
            $tb = (string) ($b['sort_at'] ?? '');
            if ($ta === $tb) {
                return strcmp((string) ($b['library_key'] ?? ''), (string) ($a['library_key'] ?? ''));
            }

            return $ta < $tb ? 1 : -1;
        });

        return $items;
    }

    /** @param array<string, mixed> $row */
    private static function fromAsset(array $row): array
    {
        $category = trim((string) ($row['category'] ?? ''));
        $description = (string) ($row['description'] ?? '');
        $source = 'files';
        $sourceUrl = '/app/file';
        if (strcasecmp($category, 'Rapportini') === 0 || str_contains($description, 'rapportino #')) {
            $source = 'rapportini';
            if (preg_match('/rapportino #(\d+)/i', $description, $m) === 1) {
                $sourceUrl = '/app/rapportini/' . (int) $m[1];
            } else {
                $sourceUrl = '/app/rapportini';
            }
        } elseif (strcasecmp($category, 'Prima nota') === 0 || str_contains($description, 'movimento #')) {
            $source = 'prima_nota';
            if (preg_match('/movimento #(\d+)/i', $description, $m) === 1) {
                $sourceUrl = '/app/movimenti/' . (int) $m[1] . '/modifica';
            } else {
                $sourceUrl = '/app/movimenti';
            }
        } elseif (strcasecmp($category, 'Schede contabili') === 0 || str_contains($description, 'scheda contabile #')) {
            $source = 'schede_contabili';
            if (preg_match('/scheda contabile #(\d+)/i', $description, $m) === 1) {
                $sourceUrl = '/app/schede-contabili/' . (int) $m[1];
            } else {
                $sourceUrl = '/app/schede-contabili';
            }
        } elseif (strcasecmp($category, 'Scadenze') === 0 || str_contains($description, 'scadenza #')) {
            $source = 'scadenze';
            if (preg_match('/scadenza #(\d+)/i', $description, $m) === 1) {
                $sourceUrl = '/app/scadenze/' . (int) $m[1];
            } else {
                $sourceUrl = '/app/scadenze';
            }
        } elseif (strcasecmp($category, 'Calendario') === 0 || str_contains($description, 'avvenimento #')) {
            $source = 'calendario';
            if (preg_match('/avvenimento #(\d+)/i', $description, $m) === 1) {
                $sourceUrl = '/app/avvenimenti/' . (int) $m[1];
            } else {
                $sourceUrl = '/app/avvenimenti';
            }
        }

        return [
            'library_key' => 'asset:' . (int) ($row['id'] ?? 0),
            'asset_id' => (int) ($row['id'] ?? 0),
            'source' => $source,
            'source_label' => self::sourceLabels()[$source] ?? $source,
            'source_url' => $sourceUrl,
            'title' => (string) ($row['title'] ?? ''),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'path' => (string) ($row['path'] ?? ''),
            'mime' => (string) ($row['mime'] ?? ''),
            'size_bytes' => (int) ($row['size_bytes'] ?? 0),
            'file_type' => (string) ($row['file_type'] ?? ''),
            'folder_id' => isset($row['folder_id']) && $row['folder_id'] !== null && (int) $row['folder_id'] > 0
                ? (int) $row['folder_id']
                : null,
            'share_mode' => (string) ($row['share_mode'] ?? 'private'),
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'sort_at' => (string) ($row['created_at'] ?? $row['document_date'] ?? ''),
            'manageable' => true,
            'raw' => $row,
        ];
    }

    /**
     * @param list<int> $scopeIds
     * @return list<array<string, mixed>>
     */
    private static function contactAttachments(int $viewerId, array $scopeIds): array
    {
        if ($scopeIds === [] || !Database::tableExists('contact_attachments')) {
            return [];
        }
        $contacts = Contact::listed($scopeIds, $viewerId);
        if ($contacts === []) {
            return [];
        }
        $byId = [];
        foreach ($contacts as $contact) {
            $byId[(int) $contact['id']] = $contact;
        }
        $ids = array_keys($byId);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            'SELECT a.*, u.name AS uploader_name
             FROM contact_attachments a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.contact_id IN (' . $placeholders . ')
             ORDER BY a.id DESC',
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $cid = (int) ($row['contact_id'] ?? 0);
            $contact = $byId[$cid] ?? null;
            if ($contact === null) {
                continue;
            }
            $label = Contact::sortLabel($contact);
            $out[] = [
                'library_key' => 'contact_att:' . (int) ($row['id'] ?? 0),
                'asset_id' => null,
                'source' => 'rubrica',
                'source_label' => self::sourceLabels()['rubrica'],
                'source_url' => '/app/rubrica/' . $cid,
                'title' => (string) ($row['original_name'] ?? 'Allegato contatto'),
                'original_name' => (string) ($row['original_name'] ?? ''),
                'path' => (string) ($row['path'] ?? ''),
                'mime' => (string) ($row['mime'] ?? ''),
                'size_bytes' => (int) ($row['size_bytes'] ?? 0),
                'file_type' => '',
                'share_mode' => (int) ($contact['shared_with_family'] ?? 0) === 1 ? 'company' : 'private',
                'owner_name' => (string) ($row['uploader_name'] ?? $contact['owner_name'] ?? ''),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'sort_at' => (string) ($row['created_at'] ?? ''),
                'manageable' => false,
                'detail' => $label !== '' ? ('Contatto: ' . $label) : '',
                'raw' => $row,
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $scopeIds
     * @return list<array<string, mixed>>
     */
    private static function boardAttachments(int $viewerId, array $scopeIds): array
    {
        if ($scopeIds === [] || !Database::tableExists('board_post_attachments')) {
            return [];
        }
        $posts = BoardPost::listed($scopeIds, $viewerId, '', 'attivi');
        if ($posts === []) {
            return [];
        }
        $byId = [];
        foreach ($posts as $post) {
            $byId[(int) $post['id']] = $post;
        }
        $ids = array_keys($byId);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            'SELECT a.*, u.name AS uploader_name
             FROM board_post_attachments a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.post_id IN (' . $placeholders . ')
             ORDER BY a.id DESC',
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $pid = (int) ($row['post_id'] ?? 0);
            $post = $byId[$pid] ?? null;
            if ($post === null) {
                continue;
            }
            $title = trim((string) ($post['title'] ?? ''));
            if ($title === '') {
                $title = 'Post-it #' . $pid;
            }
            $out[] = [
                'library_key' => 'board_att:' . (int) ($row['id'] ?? 0),
                'asset_id' => null,
                'source' => 'bacheca',
                'source_label' => self::sourceLabels()['bacheca'],
                'source_url' => '/app/bacheca/' . $pid,
                'title' => (string) ($row['original_name'] ?? 'Allegato bacheca'),
                'original_name' => (string) ($row['original_name'] ?? ''),
                'path' => (string) ($row['path'] ?? ''),
                'mime' => (string) ($row['mime'] ?? ''),
                'size_bytes' => (int) ($row['size_bytes'] ?? 0),
                'file_type' => '',
                'share_mode' => (int) ($post['shared_with_family'] ?? 0) === 1 ? 'company' : 'private',
                'owner_name' => (string) ($row['uploader_name'] ?? $post['owner_name'] ?? ''),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'sort_at' => (string) ($row['created_at'] ?? ''),
                'manageable' => false,
                'detail' => 'Post-it: ' . $title,
                'raw' => $row,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function personDocuments(int $viewerId, int $householdId): array
    {
        if (!Database::tableExists('household_person_documents')) {
            return [];
        }
        // Documenti anagrafica componenti: visibili a chi appartiene all'azienda.
        $members = Household::memberIds($viewerId);
        if ($members === [] || !in_array($viewerId, $members, true)) {
            return [];
        }
        $personName = Database::driver() === 'mysql'
            ? "TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, '')))"
            : "TRIM(COALESCE(p.first_name, '') || ' ' || COALESCE(p.last_name, ''))";
        $rows = Database::fetchAll(
            'SELECT d.*, u.name AS uploader_name,
                    ' . $personName . ' AS person_name
             FROM household_person_documents d
             LEFT JOIN users u ON u.id = d.user_id
             LEFT JOIN household_people p ON p.id = d.person_id
             WHERE d.household_id = ?
             ORDER BY d.id DESC',
            [$householdId]
        );
        $out = [];
        foreach ($rows as $row) {
            $personName = trim((string) ($row['person_name'] ?? ''));
            $out[] = [
                'library_key' => 'person_doc:' . (int) ($row['id'] ?? 0),
                'asset_id' => null,
                'source' => 'componenti',
                'source_label' => self::sourceLabels()['componenti'],
                'source_url' => '/app/azienda?tab=componenti',
                'title' => (string) (($row['title'] ?? '') !== '' ? $row['title'] : ($row['original_name'] ?? 'Documento')),
                'original_name' => (string) ($row['original_name'] ?? ''),
                'path' => (string) ($row['path'] ?? ''),
                'mime' => (string) ($row['mime'] ?? ''),
                'size_bytes' => (int) ($row['size_bytes'] ?? 0),
                'file_type' => '',
                'share_mode' => 'company',
                'owner_name' => (string) ($row['uploader_name'] ?? ''),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'sort_at' => (string) ($row['created_at'] ?? ''),
                'manageable' => false,
                'detail' => $personName !== '' ? ('Componente: ' . $personName) : '',
                'raw' => $row,
            ];
        }

        return $out;
    }
}
