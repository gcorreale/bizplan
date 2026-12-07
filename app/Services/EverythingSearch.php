<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Warehouse;

/**
 * Ricerca globale “Everything”: SQL parametrizzato, LIKE con escape,
 * case/accent insensitive, parole in AND, rispetto moduli e permessi azienda.
 */
final class EverythingSearch
{
    public const PER_TYPE_LIMIT = 80;

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            'contacts' => 'Rubrica',
            'quotes' => 'Preventivi',
            'orders' => 'Ordini',
            'invoices' => 'Fatture',
            'ddt' => 'DDT',
            'deadlines' => 'Scadenze',
            'events' => 'Calendario',
            'documents' => 'Documenti aziendali',
            'files' => 'Files',
            'transactions' => 'Prima nota',
            'warehouse' => 'Magazzino',
            'work_reports' => 'Rapportini',
            'board' => 'Bacheca',
            'people' => 'Componenti',
            'roles' => 'Ruoli',
            'shifts' => 'Turni',
            'shopping' => 'Lista spesa',
            'categories' => 'Categorie',
        ];
    }

    /**
     * @return array{
     *   query:string,
     *   tokens:list<string>,
     *   type:?string,
     *   counts:array<string,int>,
     *   total:int,
     *   items:list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,url:string,meta:string}>
     * }
     */
    public static function search(int $userId, ?array $user, string $query, ?string $type = null, int $perTypeLimit = self::PER_TYPE_LIMIT): array
    {
        $query = trim(mb_substr($query, 0, 200));
        $tokens = self::tokens($query);
        $labels = self::typeLabels();
        $type = $type !== null && $type !== '' && isset($labels[$type]) ? $type : null;
        $perTypeLimit = max(1, min(200, $perTypeLimit));

        $empty = [
            'query' => $query,
            'tokens' => $tokens,
            'type' => $type,
            'counts' => [],
            'total' => 0,
            'items' => [],
        ];
        if ($userId < 1 || $tokens === []) {
            return $empty;
        }

        $sections = $type === null ? array_keys($labels) : [$type];
        $counts = [];
        $items = [];

        foreach ($sections as $key) {
            if (!self::sectionAllowed($key, $userId, $user)) {
                continue;
            }
            $chunk = self::searchSection($key, $tokens, $userId, $user, $perTypeLimit);
            if ($chunk === []) {
                continue;
            }
            $counts[$key] = count($chunk);
            foreach ($chunk as $row) {
                $items[] = $row;
            }
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(mb_strtolower((string) ($a['title'] ?? '')), mb_strtolower((string) ($b['title'] ?? '')));
        });

        return [
            'query' => $query,
            'tokens' => $tokens,
            'type' => $type,
            'counts' => $counts,
            'total' => array_sum($counts),
            'items' => $items,
        ];
    }

    /** @return list<string> */
    public static function tokens(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $folded = self::fold((string) $part);
            if ($folded === '') {
                continue;
            }
            $out[] = $folded;
        }

        return array_values(array_unique($out));
    }

    public static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        if ($value === '') {
            return '';
        }
        $map = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'ç' => 'c', 'ñ' => 'n',
            '’' => "'", '`' => "'",
        ];

        return strtr($value, $map);
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public static function likePattern(string $foldedToken): string
    {
        return '%' . self::escapeLike($foldedToken) . '%';
    }

    /**
     * Espressione SQL case/accent-insensitive.
     * SQLite: UDF fold_ci registrata in Database::connect.
     * MySQL: LOWER (collation unicode_ci tipicamente già accent-insensitive).
     */
    public static function foldExpr(string $expr): string
    {
        $coalesced = 'COALESCE(' . $expr . ", '')";
        if (Database::driver() === 'sqlite') {
            return 'fold_ci(' . $coalesced . ')';
        }

        return 'LOWER(' . $coalesced . ')';
    }

    /**
     * @param list<string> $columns SQL expressions (table-qualified)
     * @param list<string> $tokens folded tokens
     * @param list<mixed> $params
     */
    public static function andLikeSql(array $columns, array $tokens, array &$params): string
    {
        if ($columns === [] || $tokens === []) {
            return ' AND 1 = 0';
        }
        $parts = [];
        foreach ($tokens as $token) {
            $ors = [];
            $like = self::likePattern($token);
            foreach ($columns as $col) {
                $ors[] = self::foldExpr($col) . " LIKE ? ESCAPE '\\'";
                $params[] = $like;
            }
            $parts[] = '(' . implode(' OR ', $ors) . ')';
        }

        return ' AND ' . implode(' AND ', $parts);
    }

    /**
     * @param list<string> $tokens
     */
    public static function excerpt(string $haystack, array $tokens, int $radius = 60): string
    {
        $haystack = trim(preg_replace('/\s+/u', ' ', strip_tags($haystack)) ?? '');
        if ($haystack === '') {
            return '';
        }
        $foldedHay = self::fold($haystack);
        $pos = false;
        $matchLen = 0;
        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            $p = mb_stripos($foldedHay, $token);
            if ($p !== false) {
                $pos = $p;
                $matchLen = mb_strlen($token);
                break;
            }
        }
        if ($pos === false) {
            return mb_strlen($haystack) > 140 ? mb_substr($haystack, 0, 137) . '…' : $haystack;
        }
        $start = max(0, (int) $pos - $radius);
        $end = min(mb_strlen($haystack), (int) $pos + $matchLen + $radius);
        $slice = mb_substr($haystack, $start, $end - $start);
        if ($start > 0) {
            $slice = '…' . $slice;
        }
        if ($end < mb_strlen($haystack)) {
            $slice .= '…';
        }

        return $slice;
    }

    /**
     * @param list<string> $tokens
     */
    public static function highlight(string $text, array $tokens): string
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($tokens === [] || $safe === '') {
            return $safe;
        }
        $patterns = [];
        foreach ($tokens as $token) {
            $re = self::tokenRegex($token);
            if ($re !== '') {
                $patterns[] = $re;
            }
        }
        $patterns = array_values(array_unique($patterns));
        if ($patterns === []) {
            return $safe;
        }
        $re = '/(' . implode('|', $patterns) . ')/iu';

        return (string) preg_replace($re, '<mark class="search-hit">$1</mark>', $safe);
    }

    private static function tokenRegex(string $token): string
    {
        $token = trim($token);
        if ($token === '') {
            return '';
        }
        $map = [
            'a' => '[aàáâäãå]',
            'e' => '[eèéêë]',
            'i' => '[iìíîï]',
            'o' => '[oòóôöõ]',
            'u' => '[uùúûü]',
            'c' => '[cç]',
            'n' => '[nñ]',
            'y' => '[yýÿ]',
        ];
        $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = [];
        foreach ($chars as $ch) {
            $parts[] = $map[$ch] ?? preg_quote($ch, '/');
        }

        return implode('', $parts);
    }

    private static function sectionAllowed(string $section, int $userId, ?array $user): bool
    {
        $moduleMap = [
            'contacts' => null,
            'quotes' => 'quotes',
            'orders' => 'orders',
            'invoices' => 'invoices',
            'ddt' => 'ddt',
            'deadlines' => 'deadlines',
            'events' => 'events',
            'documents' => null,
            'files' => null,
            'transactions' => 'transactions',
            'warehouse' => 'warehouse',
            'work_reports' => 'work_reports',
            'board' => null,
            'people' => null,
            'roles' => null,
            'shifts' => null,
            'shopping' => null,
            'categories' => 'transactions',
        ];
        if (!array_key_exists($section, $moduleMap)) {
            return false;
        }
        $module = $moduleMap[$section];
        if ($module !== null && !module_enabled($user, $module)) {
            return false;
        }

        $accessMap = [
            'contacts' => 'contacts',
            'quotes' => 'quotes',
            'orders' => 'orders',
            'invoices' => 'invoices',
            'ddt' => 'ddt',
            'deadlines' => 'deadlines',
            'events' => 'events',
            'documents' => 'documents',
            'files' => 'files',
            'transactions' => 'transactions',
            'warehouse' => 'warehouse',
            'work_reports' => 'work_reports',
            'board' => 'board',
            'shifts' => 'shifts',
        ];
        // Contatti/documenti/ecc.: se il ruolo non vede il condiviso, cerca comunque i propri
        // (visibleMemberIds restringe). Board/shifts/warehouse senza view → skip sezione.
        if (in_array($section, ['board', 'warehouse', 'shifts', 'documents', 'files'], true)) {
            $access = $accessMap[$section] ?? null;
            if ($access !== null && !HouseholdAccess::can($userId, $access, HouseholdAccess::ACTION_VIEW)) {
                // documents/files: senza permesso condiviso si vedono comunque i propri
                if (!in_array($section, ['documents', 'files'], true)) {
                    return false;
                }
            }
        }
        if ($section === 'board' && !HouseholdAccess::can($userId, 'board', HouseholdAccess::ACTION_VIEW)) {
            return false;
        }
        if ($section === 'warehouse' && !HouseholdAccess::can($userId, 'warehouse', HouseholdAccess::ACTION_VIEW)) {
            return false;
        }
        if ($section === 'shifts' && !HouseholdAccess::can($userId, 'shifts', HouseholdAccess::ACTION_VIEW)) {
            return false;
        }

        return true;
    }

    /**
     * @param list<string> $tokens
     * @return list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,url:string,meta:string}>
     */
    private static function searchSection(string $section, array $tokens, int $userId, ?array $user, int $limit): array
    {
        return match ($section) {
            'contacts' => self::searchContacts($tokens, $userId, $limit),
            'quotes' => self::searchCommercial('quote', 'quotes', $tokens, $userId, $limit),
            'orders' => self::searchCommercial('order', 'orders', $tokens, $userId, $limit),
            'invoices' => self::searchCommercial('invoice', 'invoices', $tokens, $userId, $limit),
            'ddt' => self::searchCommercial('ddt', 'ddt', $tokens, $userId, $limit),
            'deadlines' => self::searchDeadlines($tokens, $userId, $limit),
            'events' => self::searchEvents($tokens, $userId, $limit),
            'documents' => self::searchAssets('document', 'documents', $tokens, $userId, $limit),
            'files' => self::searchAssets('file', 'files', $tokens, $userId, $limit),
            'transactions' => self::searchTransactions($tokens, $userId, $limit),
            'warehouse' => self::searchWarehouse($tokens, $userId, $limit),
            'work_reports' => self::searchWorkReports($tokens, $userId, $limit),
            'board' => self::searchBoard($tokens, $userId, $limit),
            'people' => self::searchPeople($tokens, $userId, $limit),
            'roles' => self::searchRoles($tokens, $userId, $limit),
            'shifts' => self::searchShifts($tokens, $userId, $limit),
            'shopping' => self::searchShopping($tokens, $userId, $limit),
            'categories' => self::searchCategories($tokens, $userId, $limit),
            default => [],
        };
    }

    /**
     * @param list<string> $tokens
     * @param list<array{title:string,excerpt:string,url:string,meta?:string}> $rows
     * @return list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,url:string,meta:string}>
     */
    private static function mapItems(string $type, array $tokens, array $rows): array
    {
        $label = self::typeLabels()[$type] ?? $type;
        $out = [];
        foreach ($rows as $row) {
            $title = (string) ($row['title'] ?? '');
            $excerpt = trim((string) ($row['excerpt'] ?? ''));
            if ($excerpt === '') {
                $excerpt = self::excerpt($title, $tokens);
            }
            $out[] = [
                'type' => $type,
                'label' => $label,
                'title' => $title,
                'excerpt' => $excerpt,
                'excerpt_html' => self::highlight($excerpt, $tokens),
                'url' => (string) ($row['url'] ?? '/app'),
                'meta' => (string) ($row['meta'] ?? ''),
            ];
        }

        return $out;
    }

    /** @param list<string> $tokens */
    private static function searchContacts(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'contacts');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId];
        $sql = 'SELECT c.*
             FROM contacts c
             WHERE c.user_id IN (' . self::inClause($ids) . ')
               AND (c.user_id = ? OR c.shared_with_family = 1)';
        $sql .= self::andLikeSql([
            'c.display_as', 'c.first_name', 'c.last_name', 'c.company',
            'c.phone', 'c.phone_other', 'c.email', 'c.pec', 'c.notes', 'c.address',
        ], $tokens, $params);
        $sql .= ' ORDER BY c.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['display_as'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['company'] ?? ''));
            }
            if ($title === '') {
                $title = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
            }
            if ($title === '') {
                $title = 'Contatto #' . (int) ($row['id'] ?? 0);
            }
            $excerpt = self::excerpt(implode(' · ', array_filter([
                trim((string) ($row['company'] ?? '')),
                trim((string) ($row['email'] ?? '')),
                trim((string) ($row['phone'] ?? '')),
                trim((string) ($row['notes'] ?? '')),
            ])), $tokens);
            $mapped[] = [
                'title' => $title,
                'excerpt' => $excerpt,
                'url' => '/app/rubrica/' . (int) $row['id'],
                'meta' => trim((string) ($row['email'] ?? '')),
            ];
        }

        return self::mapItems('contacts', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchCommercial(string $kind, string $type, array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, $type);
        if ($ids === []) {
            return [];
        }
        $base = match ($type) {
            'quotes' => '/app/preventivi',
            'orders' => '/app/ordini',
            'invoices' => '/app/fatture',
            'ddt' => '/app/ddt',
            default => '/app',
        };
        $params = [$kind, ...$ids, $userId];
        $sql = 'SELECT d.*
             FROM commercial_docs d
             WHERE d.kind = ?
               AND d.user_id IN (' . self::inClause($ids) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)';
        $sql .= self::andLikeSql(['d.number', 'd.customer_name', 'd.notes'], $tokens, $params);
        $sql .= ' ORDER BY d.doc_date DESC, d.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $number = trim((string) ($row['number'] ?? ''));
            $customer = trim((string) ($row['customer_name'] ?? ''));
            $title = $number !== '' ? $number : ('Documento #' . (int) $row['id']);
            if ($customer !== '') {
                $title .= ' — ' . $customer;
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(trim($customer . ' ' . (string) ($row['notes'] ?? '')), $tokens),
                'url' => $base . '/' . (int) $row['id'],
                'meta' => (string) ($row['doc_date'] ?? ''),
            ];
        }

        return self::mapItems($type, $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchDeadlines(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'deadlines');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId];
        $sql = 'SELECT d.*
             FROM deadlines d
             WHERE d.user_id IN (' . self::inClause($ids) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)';
        $sql .= self::andLikeSql(['d.title', 'd.recipient', 'd.description', 'd.payer_other'], $tokens, $params);
        $sql .= ' ORDER BY d.due_on ASC, d.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['title'] ?? '')) ?: ('Scadenza #' . (int) $row['id']),
                'excerpt' => self::excerpt(trim((string) ($row['recipient'] ?? '') . ' ' . (string) ($row['description'] ?? '')), $tokens),
                'url' => '/app/scadenze/' . (int) $row['id'],
                'meta' => (string) ($row['due_on'] ?? ''),
            ];
        }

        return self::mapItems('deadlines', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchEvents(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'events');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId];
        $sql = 'SELECT e.*
             FROM events e
             WHERE e.user_id IN (' . self::inClause($ids) . ')
               AND (e.user_id = ? OR e.shared_with_family = 1)';
        $sql .= self::andLikeSql(['e.title', 'e.location', 'e.description'], $tokens, $params);
        $sql .= ' ORDER BY e.start_at DESC, e.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['title'] ?? '')) ?: ('Evento #' . (int) $row['id']),
                'excerpt' => self::excerpt(trim((string) ($row['location'] ?? '') . ' ' . (string) ($row['description'] ?? '')), $tokens),
                'url' => '/app/avvenimenti/' . (int) $row['id'],
                'meta' => (string) ($row['start_at'] ?? ''),
            ];
        }

        return self::mapItems('events', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchAssets(string $kind, string $type, array $tokens, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$kind, $hid, $userId, $userId];
        $sql = 'SELECT a.*
             FROM company_assets a
             WHERE a.kind = ?
               AND a.household_id = ?
               AND (
                 a.user_id = ?
                 OR a.share_mode = \'company\'
                 OR (a.share_mode = \'selected\' AND EXISTS (
                   SELECT 1 FROM company_asset_shares s
                   WHERE s.asset_id = a.id AND s.user_id = ?
                 ))
               )';
        // Senza permesso view sul condiviso: solo i propri.
        if (!HouseholdAccess::can($userId, $type, HouseholdAccess::ACTION_VIEW)) {
            $sql .= ' AND a.user_id = ?';
            $params[] = $userId;
        }
        $sql .= self::andLikeSql([
            'a.title', 'a.original_name', 'a.supplier', 'a.category',
            'a.cost_center', 'a.description', 'a.invoice_number',
        ], $tokens, $params);
        $sql .= ' ORDER BY a.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $listUrl = $type === 'documents' ? '/app/documenti' : '/app/file';
        $mapped = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['original_name'] ?? ''));
            }
            if ($title === '') {
                $title = $type === 'documents' ? 'Documento' : 'File';
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(trim(
                    (string) ($row['description'] ?? '') . ' '
                    . (string) ($row['supplier'] ?? '') . ' '
                    . (string) ($row['invoice_number'] ?? '')
                ), $tokens),
                'url' => $listUrl . '?q=' . rawurlencode($title),
                'meta' => (string) ($row['document_date'] ?? ''),
            ];
        }

        return self::mapItems($type, $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchTransactions(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'transactions');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, ...$ids, $userId];
        $sql = 'SELECT t.*, c.name AS category_name, a.name AS account_name
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             LEFT JOIN accounts a ON a.id = t.account_id
             WHERE (t.user_id IN (' . self::inClause($ids) . ')
                OR (t.type = \'transfer\' AND t.transfer_to_user_id IN (' . self::inClause($ids) . ')))
               AND (t.hide_from_family = 0 OR t.user_id = ?)';
        $sql .= self::andLikeSql(['t.description', 'c.name', 'a.name'], $tokens, $params);
        $sql .= ' ORDER BY t.occurred_on DESC, t.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['description'] ?? ''));
            if ($title === '') {
                $title = 'Movimento #' . (int) $row['id'];
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(trim(
                    (string) ($row['category_name'] ?? '') . ' '
                    . (string) ($row['account_name'] ?? '')
                ), $tokens),
                'url' => '/app/movimenti/' . (int) $row['id'],
                'meta' => (string) ($row['occurred_on'] ?? ''),
            ];
        }

        return self::mapItems('transactions', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchWarehouse(array $tokens, int $userId, int $limit): array
    {
        $hid = Warehouse::householdId($userId);
        $params = [$hid];
        $sql = 'SELECT p.*, b.name AS brand_name, c.name AS category_name
             FROM warehouse_products p
             LEFT JOIN warehouse_brands b ON b.id = p.brand_id
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE p.household_id = ?';
        $sql .= self::andLikeSql([
            'p.name', 'p.sku', 'p.location', 'p.notes', 'b.name', 'c.name',
        ], $tokens, $params);
        $sql .= ' ORDER BY p.name ASC, p.id ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['name'] ?? '')) ?: ('Prodotto #' . (int) $row['id']),
                'excerpt' => self::excerpt(trim(
                    (string) ($row['sku'] ?? '') . ' '
                    . (string) ($row['brand_name'] ?? '') . ' '
                    . (string) ($row['category_name'] ?? '') . ' '
                    . (string) ($row['notes'] ?? '')
                ), $tokens),
                'url' => '/app/magazzino/prodotti/' . (int) $row['id'],
                'meta' => trim((string) ($row['sku'] ?? '')),
            ];
        }

        return self::mapItems('warehouse', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchWorkReports(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'work_reports');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId];
        $sql = 'SELECT w.*
             FROM work_reports w
             WHERE w.user_id IN (' . self::inClause($ids) . ')
               AND (w.user_id = ? OR w.shared_with_family = 1)';
        $sql .= self::andLikeSql([
            'w.work_description', 'w.client_name', 'w.job_number',
            'w.site_description', 'w.supervisor_name',
        ], $tokens, $params);
        $sql .= ' ORDER BY w.report_date DESC, w.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $client = trim((string) ($row['client_name'] ?? ''));
            $job = trim((string) ($row['job_number'] ?? ''));
            $title = $client !== '' ? $client : ('Rapportino #' . (int) $row['id']);
            if ($job !== '') {
                $title .= ' · ' . $job;
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt((string) ($row['work_description'] ?? ''), $tokens),
                'url' => '/app/rapportini/' . (int) $row['id'],
                'meta' => (string) ($row['report_date'] ?? ''),
            ];
        }

        return self::mapItems('work_reports', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchBoard(array $tokens, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'board');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId, $userId];
        $sql = 'SELECT p.*
             FROM board_posts p
             WHERE p.user_id IN (' . self::inClause($ids) . ')
               AND (p.user_id = ? OR p.shared_with_family = 1)
               AND (COALESCE(p.is_hidden, 0) = 0 OR p.user_id = ?)';
        $sql .= self::andLikeSql(['p.title', 'p.body'], $tokens, $params);
        $sql .= ' ORDER BY p.updated_at DESC, p.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = mb_substr(trim(strip_tags((string) ($row['body'] ?? ''))), 0, 80) ?: ('Post-it #' . (int) $row['id']);
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(strip_tags((string) ($row['body'] ?? '')), $tokens),
                'url' => '/app/bacheca/' . (int) $row['id'],
                'meta' => '',
            ];
        }

        return self::mapItems('board', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchPeople(array $tokens, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$hid];
        $sql = 'SELECT p.*, r.name AS role_name
             FROM household_people p
             LEFT JOIN household_roles r ON r.id = p.role_id
             WHERE p.household_id = ?';
        $sql .= self::andLikeSql([
            'p.first_name', 'p.last_name', 'p.email', 'p.phone', 'p.city', 'r.name',
        ], $tokens, $params);
        $sql .= ' ORDER BY p.last_name ASC, p.first_name ASC, p.id ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $title = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
            if ($title === '') {
                $title = 'Componente #' . (int) $row['id'];
            }
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(trim(
                    (string) ($row['role_name'] ?? '') . ' '
                    . (string) ($row['email'] ?? '') . ' '
                    . (string) ($row['city'] ?? '')
                ), $tokens),
                'url' => '/app/azienda/componenti/' . (int) $row['id'] . '/modifica',
                'meta' => (string) ($row['role_name'] ?? ''),
            ];
        }

        return self::mapItems('people', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchRoles(array $tokens, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$hid];
        $sql = 'SELECT r.* FROM household_roles r WHERE r.household_id = ?';
        $sql .= self::andLikeSql(['r.name', 'r.code', 'r.description'], $tokens, $params);
        $sql .= ' ORDER BY r.sort_order ASC, r.name ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['name'] ?? '')) ?: ('Ruolo #' . (int) $row['id']),
                'excerpt' => self::excerpt(trim((string) ($row['code'] ?? '') . ' ' . (string) ($row['description'] ?? '')), $tokens),
                'url' => '/app/azienda/ruoli/' . (int) $row['id'] . '/modifica',
                'meta' => (string) ($row['code'] ?? ''),
            ];
        }

        return self::mapItems('roles', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchShifts(array $tokens, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$hid];
        $sql = 'SELECT s.*,
                    TRIM(COALESCE(p.first_name, \'\') || \' \' || COALESCE(p.last_name, \'\')) AS person_name,
                    u.name AS user_name
             FROM work_shifts s
             LEFT JOIN household_people p ON p.id = s.person_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.household_id = ?';
        $sql .= self::andLikeSql(['s.label', 's.notes', 'p.first_name', 'p.last_name', 'u.name'], $tokens, $params);
        $sql .= ' ORDER BY s.shift_date DESC, s.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $person = trim((string) ($row['person_name'] ?? ''));
            if ($person === '') {
                $person = trim((string) ($row['user_name'] ?? ''));
            }
            $title = $label !== '' ? $label : ($person !== '' ? $person : ('Turno #' . (int) $row['id']));
            $mapped[] = [
                'title' => $title,
                'excerpt' => self::excerpt(trim($person . ' ' . (string) ($row['notes'] ?? '')), $tokens),
                'url' => '/app/azienda?tab=turni',
                'meta' => (string) ($row['shift_date'] ?? ''),
            ];
        }

        return self::mapItems('shifts', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchShopping(array $tokens, int $userId, int $limit): array
    {
        $memberIds = Household::memberIds($userId);
        if ($memberIds === []) {
            $memberIds = [$userId];
        }
        $params = [...$memberIds, $userId];
        $sql = 'SELECT i.*, l.user_id AS list_owner, l.shared_with_family, l.archived_at
             FROM shopping_items i
             JOIN shopping_lists l ON l.id = i.list_id
             WHERE l.user_id IN (' . self::inClause($memberIds) . ')
               AND (l.user_id = ? OR (l.shared_with_family = 1 AND l.archived_at IS NULL))';
        $sql .= self::andLikeSql(['i.label'], $tokens, $params);
        $sql .= ' ORDER BY i.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['label'] ?? '')) ?: ('Voce #' . (int) $row['id']),
                'excerpt' => self::excerpt((string) ($row['label'] ?? ''), $tokens),
                'url' => ((string) ($row['archived_at'] ?? '') !== '') ? '/app/lista/archivio' : '/app/lista',
                'meta' => '',
            ];
        }

        return self::mapItems('shopping', $tokens, $mapped);
    }

    /** @param list<string> $tokens */
    private static function searchCategories(array $tokens, int $userId, int $limit): array
    {
        $params = [$userId];
        $sql = 'SELECT c.* FROM categories c WHERE c.user_id = ?';
        $sql .= self::andLikeSql(['c.name'], $tokens, $params);
        $sql .= ' ORDER BY c.name ASC, c.id ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'title' => trim((string) ($row['name'] ?? '')) ?: ('Categoria #' . (int) $row['id']),
                'excerpt' => self::excerpt((string) ($row['type'] ?? ''), $tokens),
                'url' => '/app/categorie/' . (int) $row['id'],
                'meta' => (string) ($row['type'] ?? ''),
            ];
        }

        return self::mapItems('categories', $tokens, $mapped);
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
