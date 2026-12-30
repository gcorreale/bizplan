<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Warehouse;

/**
 * Ricerca globale “Everything”: definizione dichiarativa per entità,
 * copertura di tutti i campi non tecnici (note obbligatorie), SQL parametrizzato.
 */
final class EverythingSearch
{
    public const PER_TYPE_LIMIT = 80;

    /** Pattern colonne “note/testo libero” che devono sempre essere in include. */
    public const NOTES_COLUMN_PATTERN = '/^(notes?|note|description|descrizione|annotazioni?|comments?|commenti|body|work_description|site_description)$/i';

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
            'ledgers' => 'Schede contabili',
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
     * Inventario copertura: ogni colonna delle tabelle in scope deve essere
     * in include o exclude. I campi note devono stare in include.
     *
     * @return array<string, array{table:string,include:list<string>,exclude:list<string>,via?:string}>
     */
    public static function coverageManifest(): array
    {
        return [
            'contacts' => [
                'table' => 'contacts',
                'include' => [
                    'first_name', 'last_name', 'name_title', 'middle_name', 'company', 'display_as', 'job_title',
                    'address', 'phone', 'phone_other', 'phone_business', 'phone_home', 'phone_business_fax', 'phone_mobile',
                    'email', 'email2', 'email3', 'email_display', 'pec', 'website', 'im_address',
                    'notes', 'birth_date', 'shared_with_family', 'is_mailing_address', 'address_type',
                    'subject_type', 'vat_number', 'tax_code', 'address_street', 'address_number',
                    'postal_code', 'city', 'province', 'country', 'sdi_code',
                ],
                'exclude' => [
                    'id', 'user_id', 'linked_user_id', 'latitude', 'longitude', 'created_at', 'updated_at',
                    'photo_path', 'file_as_mode',
                    'phone_row1_type', 'phone_row2_type', 'phone_row3_type', 'phone_row4_type',
                ],
            ],
            'contact_notes' => [
                'table' => 'contact_notes',
                'include' => ['body'],
                'exclude' => ['id', 'contact_id', 'user_id', 'created_at', 'updated_at'],
                'via' => 'contacts',
            ],
            'contact_attachments' => [
                'table' => 'contact_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'contact_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'contacts',
            ],
            'commercial_docs' => [
                'table' => 'commercial_docs',
                'include' => [
                    'kind', 'number', 'doc_date', 'customer_name', 'customer_vat', 'customer_address',
                    'status', 'currency', 'notes', 'notes_print_visible', 'lines_json', 'total_amount', 'invoice_type',
                    'shared_with_family',
                    'einvoice_attach_pdf', 'einvoice_pa', 'recipient_code', 'pec',
                    'vat_collectability', 'issued_following', 'payment_method', 'bank_name',
                    'iban', 'beneficiary_name', 'document_type', 'extra_attributes',
                    'pension_fund_percent', 'withholding_percent',
                    'customer_tax_code', 'customer_subject_type', 'customer_first_name', 'customer_last_name',
                    'customer_street', 'customer_street_number', 'customer_cap', 'customer_city',
                    'customer_province', 'customer_country', 'issued_at', 'xml_progressivo', 'sdi_status',
                    'collection_status', 'related_invoice_number', 'related_invoice_date', 'payment_due_on',
                    'pension_fund_type', 'withholding_type', 'withholding_reason', 'stamp_duty',
                    'payment_installments_json', 'fiscal_snapshot_json', 'pension_fund_vat',
                ],
                'exclude' => ['id', 'user_id', 'household_id', 'created_at', 'updated_at', 'contact_id', 'issued_by', 'related_invoice_id', 'job_id', 'source_doc_id'],
            ],
            'deadlines' => [
                'table' => 'deadlines',
                'include' => [
                    'title', 'description', 'due_on', 'amount', 'color', 'is_active', 'alert_muted',
                    'shared_with_family', 'remind_before_minutes', 'remind_from', 'remind_to', 'remind_all_day',
                    'payment_method',
                    'installment_number', 'installment_total', 'recipient', 'recipient_type',
                    'cost_center', 'url', 'payer_mode', 'payer_other', 'is_completed', 'prevent_auto_complete',
                    'is_archived',
                ],
                'exclude' => [
                    'id', 'user_id', 'installment_group_id', 'payer_user_id', 'archive_folder_id',
                    'archived_at', 'created_at', 'updated_at', 'commercial_doc_id', 'invoice_installment',
                    'supplier_invoice_id',
                ],
            ],
            'deadline_attachments' => [
                'table' => 'deadline_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'deadline_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'deadlines',
            ],
            'events' => [
                'table' => 'events',
                'include' => [
                    'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color',
                    'shared_with_family', 'remind_before_minutes', 'remind_from', 'remind_to', 'remind_all_day',
                    'alert_muted', 'cost_center', 'url', 'is_active',
                ],
                'exclude' => ['id', 'user_id', 'member_id', 'interested_user_id', 'created_at', 'updated_at', 'job_id'],
            ],
            'event_attachments' => [
                'table' => 'event_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'event_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'events',
            ],
            'company_assets' => [
                'table' => 'company_assets',
                'include' => [
                    'kind', 'title', 'original_name', 'share_mode', 'supplier', 'category', 'cost_center',
                    'description', 'invoice_number', 'document_date', 'currency', 'file_type',
                    'expires_on', 'remind_expiry',
                ],
                'exclude' => [
                    'id', 'user_id', 'household_id', 'path', 'mime', 'size_bytes', 'folder_id',
                    'deadline_id', 'created_at', 'updated_at', 'job_id',
                ],
            ],
            'company_asset_folders' => [
                'table' => 'company_asset_folders',
                'include' => ['name', 'kind'],
                'exclude' => ['id', 'household_id', 'user_id', 'parent_id', 'created_at', 'updated_at'],
                'via' => 'documents',
            ],
            'transactions' => [
                'table' => 'transactions',
                'include' => [
                    'type', 'amount', 'description', 'payment_method', 'hide_from_family',
                    'to_cash', 'occurred_on',
                ],
                'exclude' => [
                    'id', 'user_id', 'account_id', 'category_id', 'member_id',
                    'transfer_to_user_id', 'transfer_to_account_id', 'created_at', 'updated_at',
                    'commercial_doc_id', 'invoice_collection_id', 'job_id',
                    'supplier_invoice_id', 'supplier_payment_id',
                ],
            ],
            'transaction_attachments' => [
                'table' => 'transaction_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'transaction_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'transactions',
            ],
            'accounting_ledgers' => [
                'table' => 'accounting_ledgers',
                'include' => [
                    'subject', 'invoice_on', 'description', 'taxable_amount', 'pension_fund_percent', 'pension_fund_amount',
                    'vat_percent', 'vat_amount', 'total_amount',
                    'debit_amount', 'credit_amount', 'withholding_percent', 'withholding_amount', 'net_amount',
                    'collection_days', 'paid_on', 'payment_description',
                    'cost_center', 'notes', 'hide_from_family', 'is_completed',
                ],
                'exclude' => ['id', 'user_id', 'created_at', 'updated_at'],
                'via' => 'ledgers',
            ],
            'accounting_ledger_attachments' => [
                'table' => 'accounting_ledger_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'ledger_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'ledgers',
            ],
            'categories' => [
                'table' => 'categories',
                'include' => ['name', 'type', 'color'],
                'exclude' => ['id', 'user_id', 'created_at', 'updated_at'],
            ],
            'accounts' => [
                'table' => 'accounts',
                'include' => ['name', 'type', 'currency'],
                'exclude' => [
                    'id', 'user_id', 'opening_balance', 'balance_adjustment', 'color',
                    'is_archived', 'created_at', 'updated_at',
                ],
                'via' => 'transactions',
            ],
            'warehouse_products' => [
                'table' => 'warehouse_products',
                'include' => [
                    'sku', 'name', 'unit', 'min_qty', 'unit_cost', 'location', 'notes', 'is_active',
                ],
                'exclude' => [
                    'id', 'household_id', 'user_id', 'brand_id', 'category_id',
                    'created_at', 'updated_at',
                ],
            ],
            'warehouse_brands' => [
                'table' => 'warehouse_brands',
                'include' => ['name', 'notes'],
                'exclude' => ['id', 'household_id', 'user_id', 'created_at', 'updated_at'],
                'via' => 'warehouse',
            ],
            'warehouse_categories' => [
                'table' => 'warehouse_categories',
                'include' => ['name', 'notes'],
                'exclude' => ['id', 'household_id', 'user_id', 'created_at', 'updated_at'],
                'via' => 'warehouse',
            ],
            'work_reports' => [
                'table' => 'work_reports',
                'include' => [
                    'report_date', 'weather', 'job_number', 'site_description', 'client_name',
                    'supervisor_name', 'work_description', 'notes', 'duration_minutes',
                    'personnel_json', 'equipment_json', 'materials_json', 'subcontractors_json',
                    'shared_with_family', 'signature_name', 'signed_at',
                ],
                'exclude' => ['id', 'user_id', 'created_at', 'updated_at', 'contact_id', 'job_id', 'invoice_id', 'signature_path'],
            ],
            'work_report_attachments' => [
                'table' => 'work_report_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'work_report_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'work_reports',
            ],
            'board_posts' => [
                'table' => 'board_posts',
                'include' => ['title', 'body', 'color', 'shared_with_family', 'is_hidden'],
                'exclude' => ['id', 'user_id', 'created_at', 'updated_at'],
            ],
            'board_post_attachments' => [
                'table' => 'board_post_attachments',
                'include' => ['original_name'],
                'exclude' => ['id', 'post_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at'],
                'via' => 'board',
            ],
            'household_people' => [
                'table' => 'household_people',
                'include' => [
                    'first_name', 'last_name', 'birth_date', 'address', 'postal_code', 'city',
                    'province', 'email', 'phone', 'is_active', 'notes',
                ],
                'exclude' => [
                    'id', 'household_id', 'user_id', 'role_id', 'contact_id', 'photo_path',
                    'created_by', 'created_at', 'updated_at',
                ],
            ],
            'household_person_documents' => [
                'table' => 'household_person_documents',
                'include' => ['title', 'original_name'],
                'exclude' => [
                    'id', 'person_id', 'household_id', 'user_id', 'path', 'mime', 'size_bytes', 'created_at',
                ],
                'via' => 'people',
            ],
            'household_roles' => [
                'table' => 'household_roles',
                'include' => ['name', 'code', 'description', 'is_active', 'sort_order'],
                'exclude' => ['id', 'household_id', 'permissions', 'created_at', 'updated_at'],
            ],
            'work_shifts' => [
                'table' => 'work_shifts',
                'include' => [
                    'shift_date', 'start_time', 'end_time', 'label', 'color', 'notes',
                ],
                'exclude' => [
                    'id', 'household_id', 'person_id', 'user_id', 'created_by',
                    'created_at', 'updated_at',
                ],
            ],
            'shopping_items' => [
                'table' => 'shopping_items',
                'include' => ['label', 'is_done'],
                'exclude' => ['id', 'list_id', 'user_id', 'created_at', 'updated_at'],
            ],
            'jobs' => [
                'table' => 'jobs',
                'include' => [
                    'customer_name', 'site_address', 'status', 'starts_on', 'ends_on', 'notes', 'shared_with_family',
                ],
                'exclude' => [
                    'id', 'user_id', 'household_id', 'contact_id', 'responsible_user_id', 'created_at', 'updated_at',
                ],
            ],
            'shopping_lists' => [
                'table' => 'shopping_lists',
                'include' => ['title', 'shared_with_family'],
                'exclude' => ['id', 'user_id', 'archived_at', 'created_at', 'updated_at'],
                'via' => 'shopping',
            ],
        ];
    }

    /**
     * @return array{
     *   query:string,
     *   tokens:list<string>,
     *   type:?string,
     *   counts:array<string,int>,
     *   total:int,
     *   items:list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,match_field:string,url:string,meta:string}>
     * }
     */
    public static function search(int $userId, ?array $user, string $query, ?string $type = null, int $perTypeLimit = self::PER_TYPE_LIMIT): array
    {
        $query = trim(mb_substr($query, 0, 200));
        $tokens = self::tokens($query);
        $searchTokens = self::expandTokens($tokens);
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
            $chunk = self::searchSection($key, $searchTokens, $userId, $perTypeLimit);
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

    /**
     * Espande token per importi/date (varianti IT/ISO).
     *
     * @param list<string> $tokens
     * @return list<list<string>> ogni gruppo è OR di varianti dello stesso token AND
     */
    public static function expandTokens(array $tokens): array
    {
        $groups = [];
        foreach ($tokens as $token) {
            $variants = [$token];
            // Importi: 1.234,56 / 1234,56 / 1234.56
            if (preg_match('/^\d{1,3}(?:\.\d{3})*(?:,\d{1,2})?$/', $token) === 1
                || preg_match('/^\d+(?:[.,]\d{1,2})?$/', $token) === 1
            ) {
                $normalized = str_replace('.', '', $token);
                $normalized = str_replace(',', '.', $normalized);
                if (is_numeric($normalized)) {
                    $n = (float) $normalized;
                    $variants[] = self::fold(number_format($n, 2, '.', ''));
                    $variants[] = self::fold(number_format($n, 2, ',', '.'));
                    $variants[] = self::fold(number_format($n, 2, ',', ''));
                    $variants[] = self::fold((string) (int) round($n));
                    if (abs($n - round($n)) > 0.001) {
                        $variants[] = self::fold(rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
                    }
                }
            }
            // Date IT → ISO
            if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $token, $m) === 1) {
                $iso = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
                $variants[] = $iso;
                $variants[] = self::fold(sprintf('%02d/%02d/%04d', (int) $m[1], (int) $m[2], (int) $m[3]));
            }
            // Date ISO → IT
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $token, $m) === 1) {
                $variants[] = self::fold(sprintf('%02d/%02d/%04d', (int) $m[3], (int) $m[2], (int) $m[1]));
            }
            $groups[] = array_values(array_unique(array_filter($variants)));
        }

        return $groups;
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

    public static function foldExpr(string $expr): string
    {
        $coalesced = 'COALESCE(' . $expr . ", '')";
        if (Database::driver() === 'sqlite') {
            return 'fold_ci(' . $coalesced . ')';
        }

        return 'LOWER(' . $coalesced . ')';
    }

    /**
     * @param list<string> $columns
     * @param list<list<string>> $tokenGroups
     * @param list<mixed> $params
     */
    public static function andLikeSql(array $columns, array $tokenGroups, array &$params): string
    {
        $tokenGroups = self::normalizeTokenGroups($tokenGroups);
        if ($columns === [] || $tokenGroups === []) {
            return ' AND 1 = 0';
        }
        $parts = [];
        foreach ($tokenGroups as $variants) {
            $ors = [];
            foreach ($variants as $token) {
                $like = self::likePattern($token);
                foreach ($columns as $col) {
                    $ors[] = self::foldExpr($col) . " LIKE ? ESCAPE '\\'";
                    $params[] = $like;
                }
            }
            $parts[] = '(' . implode(' OR ', $ors) . ')';
        }

        return ' AND ' . implode(' AND ', $parts);
    }

    /**
     * @param list<list<string>>|list<string> $tokenGroups
     * @return list<list<string>>
     */
    public static function normalizeTokenGroups(array $tokenGroups): array
    {
        if ($tokenGroups === []) {
            return [];
        }
        if (isset($tokenGroups[0]) && is_string($tokenGroups[0])) {
            /** @var list<string> $tokenGroups */
            return array_map(static fn (string $t): array => [$t], $tokenGroups);
        }
        $out = [];
        foreach ($tokenGroups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $variants = [];
            foreach ($group as $item) {
                if (is_string($item) && $item !== '') {
                    $variants[] = $item;
                }
            }
            if ($variants !== []) {
                $out[] = array_values(array_unique($variants));
            }
        }

        return $out;
    }

    /** @param list<list<string>>|list<string> $tokenGroups */
    public static function excerpt(string $haystack, array $tokenGroups, int $radius = 60): string
    {
        $haystack = trim(preg_replace('/\s+/u', ' ', strip_tags($haystack)) ?? '');
        if ($haystack === '') {
            return '';
        }
        $groups = self::normalizeTokenGroups($tokenGroups);
        $foldedHay = self::fold($haystack);
        $pos = false;
        $matchLen = 0;
        foreach ($groups as $variants) {
            foreach ($variants as $token) {
                $p = mb_stripos($foldedHay, $token);
                if ($p !== false) {
                    $pos = $p;
                    $matchLen = mb_strlen($token);
                    break 2;
                }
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

    /** @param list<list<string>>|list<string> $tokenGroups */
    public static function highlight(string $text, array $tokenGroups): string
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($tokenGroups === [] || $safe === '') {
            return $safe;
        }
        $patterns = [];
        foreach (self::normalizeTokenGroups($tokenGroups) as $variants) {
            foreach ($variants as $token) {
                $re = self::tokenRegex($token);
                if ($re !== '') {
                    $patterns[] = $re;
                }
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
            'ledgers' => 'ledgers',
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
     * @param list<list<string>> $tokenGroups
     * @return list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,match_field:string,url:string,meta:string}>
     */
    private static function searchSection(string $section, array $tokenGroups, int $userId, int $limit): array
    {
        return match ($section) {
            'contacts' => self::searchContacts($tokenGroups, $userId, $limit),
            'quotes' => self::searchCommercial('quote', 'quotes', $tokenGroups, $userId, $limit),
            'orders' => self::searchCommercial('order', 'orders', $tokenGroups, $userId, $limit),
            'invoices' => self::searchCommercial('invoice', 'invoices', $tokenGroups, $userId, $limit),
            'ddt' => self::searchCommercial('ddt', 'ddt', $tokenGroups, $userId, $limit),
            'deadlines' => self::searchDeadlines($tokenGroups, $userId, $limit),
            'events' => self::searchEvents($tokenGroups, $userId, $limit),
            'documents' => self::searchAssets('document', 'documents', $tokenGroups, $userId, $limit),
            'files' => self::searchAssets('file', 'files', $tokenGroups, $userId, $limit),
            'transactions' => self::searchTransactions($tokenGroups, $userId, $limit),
            'ledgers' => self::searchLedgers($tokenGroups, $userId, $limit),
            'warehouse' => self::searchWarehouse($tokenGroups, $userId, $limit),
            'work_reports' => self::searchWorkReports($tokenGroups, $userId, $limit),
            'board' => self::searchBoard($tokenGroups, $userId, $limit),
            'people' => self::searchPeople($tokenGroups, $userId, $limit),
            'roles' => self::searchRoles($tokenGroups, $userId, $limit),
            'shifts' => self::searchShifts($tokenGroups, $userId, $limit),
            'shopping' => self::searchShopping($tokenGroups, $userId, $limit),
            'categories' => self::searchCategories($tokenGroups, $userId, $limit),
            default => [],
        };
    }

    /**
     * @param list<array{key:string,label:string,value:string}> $fieldValues
     * @param list<list<string>> $tokenGroups
     * @return array{match_field:string,excerpt:string,excerpt_html:string}
     */
    private static function matchExcerpt(array $fieldValues, array $tokenGroups, string $fallbackTitle): array
    {
        foreach ($fieldValues as $field) {
            $value = trim((string) ($field['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            if (!self::valueMatchesAll($value, $tokenGroups)) {
                continue;
            }
            $slice = self::excerpt($value, $tokenGroups);
            $label = (string) ($field['label'] ?? 'Campo');
            $excerpt = $label . ': ' . $slice;

            return [
                'match_field' => $label,
                'excerpt' => $excerpt,
                'excerpt_html' => htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . ': ' . self::highlight($slice, $tokenGroups),
            ];
        }
        $slice = self::excerpt($fallbackTitle, $tokenGroups);

        return [
            'match_field' => 'Titolo',
            'excerpt' => $slice !== '' ? ('Titolo: ' . $slice) : '',
            'excerpt_html' => $slice !== ''
                ? ('Titolo: ' . self::highlight($slice, $tokenGroups))
                : '',
        ];
    }

    /** @param list<list<string>> $tokenGroups */
    private static function valueMatchesAll(string $value, array $tokenGroups): bool
    {
        $folded = self::fold($value);
        foreach (self::normalizeTokenGroups($tokenGroups) as $variants) {
            $ok = false;
            foreach ($variants as $token) {
                if ($token !== '' && mb_strpos($folded, $token) !== false) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,match_field:string,url:string,meta:string}> $rows
     * @return list<array{type:string,label:string,title:string,excerpt:string,excerpt_html:string,match_field:string,url:string,meta:string}>
     */
    private static function finalize(string $type, array $rows): array
    {
        $label = self::typeLabels()[$type] ?? $type;
        foreach ($rows as &$row) {
            $row['type'] = $type;
            $row['label'] = $label;
            $row['match_field'] = (string) ($row['match_field'] ?? '');
            $row['meta'] = (string) ($row['meta'] ?? '');
        }
        unset($row);

        return $rows;
    }

    private static function boolLabel(bool $on, string $yes, string $no): string
    {
        return $on ? $yes : $no;
    }

    private static function amountSearchText(?float $amount): string
    {
        if ($amount === null) {
            return '';
        }
        $n = (float) $amount;

        return implode(' ', array_unique([
            number_format($n, 2, '.', ''),
            number_format($n, 2, ',', '.'),
            number_format($n, 2, ',', ''),
            format_amount_it($n),
            money($n),
        ]));
    }

    private static function dateSearchText(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $date = substr($raw, 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return $raw;
        }
        $it = sprintf('%02d/%02d/%04d', (int) $m[3], (int) $m[2], (int) $m[1]);

        return $date . ' ' . $it . ' ' . $raw;
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchContacts(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'contacts');
        if ($ids === []) {
            return [];
        }
        $notesAgg = '(SELECT GROUP_CONCAT(cn.body, \' \') FROM contact_notes cn WHERE cn.contact_id = c.id)';
        $attAgg = '(SELECT GROUP_CONCAT(ca.original_name, \' \') FROM contact_attachments ca WHERE ca.contact_id = c.id)';
        $shareExpr = '(CASE WHEN c.shared_with_family = 1 THEN \'condiviso azienda\' ELSE \'privato\' END)';
        $params = [...$ids, $userId];
        $optional = [
            'name_title', 'middle_name', 'phone_business', 'phone_home', 'phone_business_fax', 'phone_mobile',
            'email2', 'email3', 'email_display', 'website', 'im_address', 'is_mailing_address', 'address_type',
        ];
        $baseCols = [
            'c.display_as', 'c.first_name', 'c.last_name',
            'c.company', 'c.job_title', 'c.address',
            'c.phone', 'c.phone_other',
            'c.email', 'c.pec',
            'c.notes', 'c.birth_date', $notesAgg, $attAgg, $shareExpr,
        ];
        foreach ($optional as $col) {
            if (Database::columnExists('contacts', $col)) {
                if ($col === 'is_mailing_address') {
                    $baseCols[] = '(CASE WHEN c.is_mailing_address = 1 THEN \'indirizzo postale\' ELSE \'non postale\' END)';
                } elseif ($col === 'address_type') {
                    $baseCols[] = "(CASE c.address_type WHEN 'home' THEN 'abitazione' WHEN 'other' THEN 'altro' ELSE 'ufficio' END)";
                } else {
                    $baseCols[] = 'c.' . $col;
                }
            }
        }
        $cols = $baseCols;
        $sql = 'SELECT c.*, ' . $notesAgg . ' AS notes_agg, ' . $attAgg . ' AS att_agg
             FROM contacts c
             WHERE c.user_id IN (' . self::inClause($ids) . ')
               AND (c.user_id = ? OR c.shared_with_family = 1)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY c.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['display_as'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['company'] ?? ''));
            }
            if ($title === '') {
                $title = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
            }
            if ($title === '') {
                $title = 'Contatto #' . (int) $row['id'];
            }
            $phones = trim(implode(' ', array_filter([
                (string) ($row['phone'] ?? ''),
                (string) ($row['phone_other'] ?? ''),
                (string) ($row['phone_business'] ?? ''),
                (string) ($row['phone_home'] ?? ''),
                (string) ($row['phone_business_fax'] ?? ''),
                (string) ($row['phone_mobile'] ?? ''),
            ])));
            $emails = trim(implode(' ', array_filter([
                (string) ($row['email'] ?? ''),
                (string) ($row['email2'] ?? ''),
                (string) ($row['email3'] ?? ''),
                (string) ($row['pec'] ?? ''),
            ])));
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Note contatto', 'value' => (string) ($row['notes_agg'] ?? '')],
                ['label' => 'Nome', 'value' => $title],
                ['label' => 'Titolo', 'value' => (string) ($row['name_title'] ?? '')],
                ['label' => 'Secondo nome', 'value' => (string) ($row['middle_name'] ?? '')],
                ['label' => 'Azienda', 'value' => (string) ($row['company'] ?? '')],
                ['label' => 'Posizione', 'value' => (string) ($row['job_title'] ?? '')],
                ['label' => 'Indirizzo', 'value' => (string) ($row['address'] ?? '')],
                ['label' => 'Tipo indirizzo', 'value' => match ((string) ($row['address_type'] ?? 'business')) {
                    'home' => 'Abitazione',
                    'other' => 'Altro',
                    default => 'Ufficio',
                }],
                ['label' => 'Telefono', 'value' => $phones],
                ['label' => 'Email', 'value' => $emails],
                ['label' => 'Visualizza come', 'value' => (string) ($row['email_display'] ?? '')],
                ['label' => 'Web', 'value' => (string) ($row['website'] ?? '')],
                ['label' => 'IM', 'value' => (string) ($row['im_address'] ?? '')],
                ['label' => 'Data di nascita', 'value' => self::dateSearchText((string) ($row['birth_date'] ?? ''))],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
                ['label' => 'Condivisione', 'value' => self::boolLabel((int) ($row['shared_with_family'] ?? 0) === 1, 'Condiviso azienda', 'Privato')],
                ['label' => 'Indirizzo postale', 'value' => self::boolLabel((int) ($row['is_mailing_address'] ?? 1) === 1, 'Indirizzo postale', 'Non postale')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/rubrica/' . (int) $row['id'],
                'meta' => (string) ($row['email'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('contacts', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchCommercial(string $kind, string $type, array $tokenGroups, int $userId, int $limit): array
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
        $statusExpr = "(CASE d.status
            WHEN 'bozza' THEN 'bozza'
            WHEN 'inviato' THEN 'inviato'
            WHEN 'confermato' THEN 'confermato'
            WHEN 'pagato' THEN 'pagato'
            WHEN 'annullato' THEN 'annullato'
            ELSE COALESCE(d.status, '')
        END)";
        $invoiceExpr = "(CASE COALESCE(NULLIF(d.invoice_type, ''), 'fiscale')
            WHEN 'proforma' THEN 'proforma pro forma'
            ELSE 'fiscale'
        END)";
        $params = [$kind, ...$ids, $userId];
        $cols = [
            'd.number', 'd.doc_date', 'd.customer_name', 'd.customer_vat', 'd.customer_address',
            'd.status', $statusExpr, 'd.currency', 'd.notes', 'd.lines_json',
            'CAST(d.total_amount AS TEXT)', $invoiceExpr, 'd.invoice_type', 'd.kind',
            'd.recipient_code', 'd.pec', 'd.iban', 'd.bank_name', 'd.beneficiary_name',
            'd.payment_method', 'd.document_type', 'd.extra_attributes',
            "(CASE WHEN d.shared_with_family = 1 THEN 'condiviso azienda' ELSE 'privato' END)",
        ];
        $sql = 'SELECT d.*
             FROM commercial_docs d
             WHERE d.kind = ?
               AND d.user_id IN (' . self::inClause($ids) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY d.doc_date DESC, d.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $statusLabels = [
            'bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato',
            'pagato' => 'Pagato', 'annullato' => 'Annullato',
        ];
        $out = [];
        foreach ($rows as $row) {
            $number = trim((string) ($row['number'] ?? ''));
            $customer = trim((string) ($row['customer_name'] ?? ''));
            $title = $number !== '' ? $number : ('Documento #' . (int) $row['id']);
            if ($customer !== '') {
                $title .= ' — ' . $customer;
            }
            $linesText = '';
            $decoded = json_decode((string) ($row['lines_json'] ?? '[]'), true);
            if (is_array($decoded)) {
                $parts = [];
                foreach ($decoded as $line) {
                    if (!is_array($line)) {
                        continue;
                    }
                    $parts[] = trim(
                        (string) ($line['description'] ?? '') . ' '
                        . (string) ($line['unit'] ?? '') . ' '
                        . (string) ($line['qty'] ?? '') . ' '
                        . (string) ($line['price'] ?? '') . ' '
                        . (string) ($line['vat'] ?? '') . ' '
                        . (string) ($line['notes'] ?? '') . ' '
                        . (string) ($line['note'] ?? '') . ' '
                        . (string) ($line['comment'] ?? '')
                    );
                }
                $linesText = implode(' · ', array_filter($parts));
            }
            $status = (string) ($row['status'] ?? '');
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Righe', 'value' => $linesText . ' ' . (string) ($row['lines_json'] ?? '')],
                ['label' => 'Numero', 'value' => $number],
                ['label' => 'Cliente', 'value' => $customer],
                ['label' => 'P.IVA', 'value' => (string) ($row['customer_vat'] ?? '')],
                ['label' => 'Indirizzo cliente', 'value' => (string) ($row['customer_address'] ?? '')],
                ['label' => 'Stato', 'value' => ($statusLabels[$status] ?? $status) . ' ' . $status],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['doc_date'] ?? ''))],
                ['label' => 'Totale', 'value' => self::amountSearchText(isset($row['total_amount']) ? (float) $row['total_amount'] : null)],
                ['label' => 'Valuta', 'value' => (string) ($row['currency'] ?? '')],
                ['label' => 'Tipo fattura', 'value' => (string) ($row['invoice_type'] ?? '')],
                ['label' => 'Codice destinatario', 'value' => (string) ($row['recipient_code'] ?? '')],
                ['label' => 'PEC', 'value' => (string) ($row['pec'] ?? '')],
                ['label' => 'IBAN', 'value' => (string) ($row['iban'] ?? '')],
                ['label' => 'Pagamento', 'value' => (string) ($row['payment_method'] ?? '')],
                ['label' => 'Tipo documento', 'value' => (string) ($row['document_type'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => $base . '/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['doc_date'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize($type, $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchDeadlines(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'deadlines');
        if ($ids === []) {
            return [];
        }
        $statusExpr = "(CASE
            WHEN COALESCE(d.is_archived, 0) = 1 THEN 'archiviata archived'
            WHEN d.is_completed = 1 THEN 'completata pagata done'
            WHEN d.is_active = 0 THEN 'disattivata off'
            WHEN date(d.due_on) < date('now') THEN 'scaduta past'
            WHEN date(d.due_on) = date('now') THEN 'oggi today'
            ELSE 'in programma aperta da fare'
        END)";
        $payerExpr = "(CASE d.payer_mode
            WHEN 'self' THEN 'io me ' || COALESCE(u.name, '')
            WHEN 'member' THEN COALESCE(pu.name, '')
            WHEN 'other' THEN COALESCE(d.payer_other, 'altro')
            ELSE ''
        END)";
        $params = [...$ids, $userId];
        $attAgg = Database::tableExists('deadline_attachments')
            ? '(SELECT GROUP_CONCAT(da.original_name, \' \') FROM deadline_attachments da WHERE da.deadline_id = d.id)'
            : '\'\'';
        $cols = [
            'd.title', 'd.description', 'd.due_on', 'CAST(d.amount AS TEXT)', 'd.color',
            'd.payment_method', 'CAST(d.installment_number AS TEXT)', 'CAST(d.installment_total AS TEXT)',
            'd.recipient', 'd.recipient_type', 'd.cost_center', 'd.url', 'd.payer_mode', 'd.payer_other',
            $statusExpr, $payerExpr,
            "(CASE WHEN d.shared_with_family = 1 THEN 'condiviso azienda' ELSE 'privato' END)",
            "(CASE WHEN d.alert_muted = 1 THEN 'avviso silenziato' ELSE 'avviso attivo' END)",
            "(CASE WHEN d.prevent_auto_complete = 1 THEN 'no auto completa' ELSE '' END)",
            'CAST(d.remind_before_minutes AS TEXT)',
            'COALESCE(d.remind_from, \'\')',
            'COALESCE(d.remind_to, \'\')',
            "(CASE WHEN COALESCE(d.remind_all_day, 1) = 1 THEN 'ricorda tutto il giorno' ELSE '' END)",
            $attAgg,
        ];
        $sql = 'SELECT d.*, u.name AS owner_name, pu.name AS payer_name, ' . $attAgg . ' AS att_agg
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             LEFT JOIN users pu ON pu.id = d.payer_user_id
             WHERE d.user_id IN (' . self::inClause($ids) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY d.due_on ASC, d.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? '')) ?: ('Scadenza #' . (int) $row['id']);
            $state = 'In programma';
            if ((int) ($row['is_archived'] ?? 0) === 1) {
                $state = 'Archiviata';
            } elseif ((int) ($row['is_completed'] ?? 0) === 1) {
                $state = 'Completata';
            } elseif ((int) ($row['is_active'] ?? 1) === 0) {
                $state = 'Disattivata';
            } elseif (($row['due_on'] ?? '') !== '' && (string) $row['due_on'] < date('Y-m-d')) {
                $state = 'Scaduta';
            } elseif ((string) ($row['due_on'] ?? '') === date('Y-m-d')) {
                $state = 'Oggi';
            }
            $pay = payment_method_label((string) ($row['payment_method'] ?? ''));
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Titolo', 'value' => $title],
                ['label' => 'Destinatario', 'value' => (string) ($row['recipient'] ?? '')],
                ['label' => 'Tipo destinatario', 'value' => (string) ($row['recipient_type'] ?? '')],
                ['label' => 'Centro di costo', 'value' => (string) ($row['cost_center'] ?? '')],
                ['label' => 'URL', 'value' => (string) ($row['url'] ?? '')],
                ['label' => 'Importo', 'value' => self::amountSearchText(isset($row['amount']) && $row['amount'] !== null && $row['amount'] !== '' ? (float) $row['amount'] : null)],
                ['label' => 'Scadenza', 'value' => self::dateSearchText((string) ($row['due_on'] ?? ''))],
                ['label' => 'Stato', 'value' => $state],
                ['label' => 'Pagamento', 'value' => $pay . ' ' . (string) ($row['payment_method'] ?? '')],
                ['label' => 'Chi paga', 'value' => trim((string) ($row['payer_other'] ?? '') . ' ' . (string) ($row['payer_name'] ?? '') . ' ' . (string) ($row['payer_mode'] ?? ''))],
                ['label' => 'Rate', 'value' => trim((string) ($row['installment_number'] ?? '') . '/' . (string) ($row['installment_total'] ?? ''))],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/scadenze/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['due_on'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('deadlines', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchEvents(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'events');
        if ($ids === []) {
            return [];
        }
        $params = [...$ids, $userId];
        $attAgg = Database::tableExists('event_attachments')
            ? '(SELECT GROUP_CONCAT(ea.original_name, \' \') FROM event_attachments ea WHERE ea.event_id = e.id)'
            : '\'\'';
        $cols = [
            'e.title', 'e.description', 'e.location', 'e.start_at', 'e.end_at', 'e.color',
            'e.cost_center', 'e.url',
            "(CASE WHEN e.all_day = 1 THEN 'tutto il giorno' ELSE 'orario' END)",
            "(CASE WHEN e.shared_with_family = 1 THEN 'condiviso azienda' ELSE 'privato' END)",
            'CAST(e.remind_before_minutes AS TEXT)',
            'COALESCE(e.remind_from, \'\')',
            'COALESCE(e.remind_to, \'\')',
            "(CASE WHEN COALESCE(e.remind_all_day, 1) = 1 THEN 'ricorda tutto il giorno' ELSE '' END)",
            "(CASE WHEN COALESCE(e.alert_muted, 0) = 1 THEN 'avviso silenziato' ELSE 'avviso attivo' END)",
            Database::columnExists('events', 'is_active')
                ? "(CASE WHEN COALESCE(e.is_active, 1) = 0 THEN 'disattivato off' ELSE 'attivo' END)"
                : "'attivo'",
            'iu.name',
            $attAgg,
        ];
        $sql = 'SELECT e.*, iu.name AS interested_name, ' . $attAgg . ' AS att_agg
             FROM events e
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($ids) . ')
               AND (e.user_id = ? OR e.shared_with_family = 1)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY e.start_at DESC, e.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? '')) ?: ('Evento #' . (int) $row['id']);
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Titolo', 'value' => $title],
                ['label' => 'Luogo', 'value' => (string) ($row['location'] ?? '')],
                ['label' => 'Centro di costo', 'value' => (string) ($row['cost_center'] ?? '')],
                ['label' => 'URL', 'value' => (string) ($row['url'] ?? '')],
                ['label' => 'Inizio', 'value' => self::dateSearchText((string) ($row['start_at'] ?? ''))],
                ['label' => 'Fine', 'value' => self::dateSearchText((string) ($row['end_at'] ?? ''))],
                ['label' => 'Interessato', 'value' => (string) ($row['interested_name'] ?? '')],
                ['label' => 'Tutto il giorno', 'value' => self::boolLabel((int) ($row['all_day'] ?? 0) === 1, 'Tutto il giorno', 'Orario')],
                ['label' => 'Stato', 'value' => self::boolLabel((int) ($row['is_active'] ?? 1) === 1, 'Attivo', 'Disattivato')],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/avvenimenti/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['start_at'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('events', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchAssets(string $kind, string $type, array $tokenGroups, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$kind, $hid, $userId, $userId];
        $cols = [
            'a.title', 'a.original_name', 'a.supplier', 'a.category', 'a.cost_center',
            'a.description', 'a.invoice_number', 'a.document_date', 'a.currency', 'a.file_type',
            'a.expires_on', 'a.kind', 'a.share_mode', 'f.name',
            "(CASE WHEN a.remind_expiry = 1 THEN 'ricorda scadenza' ELSE '' END)",
        ];
        $sql = 'SELECT a.*, f.name AS folder_name
             FROM company_assets a
             LEFT JOIN company_asset_folders f ON f.id = a.folder_id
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
        if (!HouseholdAccess::can($userId, $type, HouseholdAccess::ACTION_VIEW)) {
            $sql .= ' AND a.user_id = ?';
            $params[] = $userId;
        }
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY a.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $listUrl = $type === 'documents' ? '/app/documenti' : '/app/file';
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['original_name'] ?? ''));
            }
            if ($title === '') {
                $title = $type === 'documents' ? 'Documento' : 'File';
            }
            $fields = [
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Note', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Titolo', 'value' => $title],
                ['label' => 'Nome file', 'value' => (string) ($row['original_name'] ?? '')],
                ['label' => 'Cartella', 'value' => (string) ($row['folder_name'] ?? 'Radice')],
                ['label' => 'Tipo', 'value' => (string) ($row['file_type'] ?? '')],
                ['label' => 'Fornitore', 'value' => (string) ($row['supplier'] ?? '')],
                ['label' => 'Categoria', 'value' => (string) ($row['category'] ?? '')],
                ['label' => 'Centro di costo', 'value' => (string) ($row['cost_center'] ?? '')],
                ['label' => 'N. fattura', 'value' => (string) ($row['invoice_number'] ?? '')],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['document_date'] ?? ''))],
                ['label' => 'Scadenza', 'value' => self::dateSearchText((string) ($row['expires_on'] ?? ''))],
                ['label' => 'Condivisione', 'value' => (string) ($row['share_mode'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => $listUrl . '?q=' . rawurlencode($title),
                'meta' => (string) ($row['folder_name'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize($type, $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchTransactions(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'transactions');
        if ($ids === []) {
            return [];
        }
        $typeExpr = "(CASE t.type
            WHEN 'income' THEN 'entrata income'
            WHEN 'expense' THEN 'uscita spesa expense'
            WHEN 'transfer' THEN 'trasferimento transfer'
            WHEN 'savings' THEN 'salvadanaio versamento'
            WHEN 'withdrawal' THEN 'prelievo salvadanaio'
            ELSE COALESCE(t.type, '')
        END)";
        $attAgg = '(SELECT GROUP_CONCAT(ta.original_name, \' \') FROM transaction_attachments ta WHERE ta.transaction_id = t.id)';
        $params = [...$ids, ...$ids, $userId];
        $cols = [
            't.description', 't.payment_method', 't.occurred_on', 'CAST(t.amount AS TEXT)',
            'c.name', 'a.name', $typeExpr, $attAgg,
            "(CASE WHEN t.hide_from_family = 1 THEN 'nascosto famiglia' ELSE 'visibile famiglia' END)",
            "(CASE WHEN t.to_cash = 1 THEN 'contanti' ELSE '' END)",
        ];
        $sql = 'SELECT t.*, c.name AS category_name, a.name AS account_name, ' . $attAgg . ' AS att_agg
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             LEFT JOIN accounts a ON a.id = t.account_id
             WHERE (t.user_id IN (' . self::inClause($ids) . ')
                OR (t.type = \'transfer\' AND t.transfer_to_user_id IN (' . self::inClause($ids) . ')))
               AND (t.hide_from_family = 0 OR t.user_id = ?)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY t.occurred_on DESC, t.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['description'] ?? '')) ?: ('Movimento #' . (int) $row['id']);
            $fields = [
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Note', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Categoria', 'value' => (string) ($row['category_name'] ?? '')],
                ['label' => 'Conto', 'value' => (string) ($row['account_name'] ?? '')],
                ['label' => 'Importo', 'value' => self::amountSearchText((float) ($row['amount'] ?? 0))],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['occurred_on'] ?? ''))],
                ['label' => 'Tipo', 'value' => (string) ($row['type'] ?? '')],
                ['label' => 'Pagamento', 'value' => payment_method_label((string) ($row['payment_method'] ?? '')) . ' ' . (string) ($row['payment_method'] ?? '')],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/movimenti/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['occurred_on'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('transactions', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchLedgers(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'ledgers');
        if ($ids === []) {
            return [];
        }
        $attAgg = '(SELECT GROUP_CONCAT(la.original_name, \' \') FROM accounting_ledger_attachments la WHERE la.ledger_id = l.id)';
        $params = [...$ids, $userId];
        $cols = [
            'l.subject', 'l.description', 'l.notes', 'l.payment_description', 'l.cost_center',
            'l.invoice_on', 'l.paid_on',
            'CAST(l.taxable_amount AS TEXT)', 'CAST(l.pension_fund_percent AS TEXT)', 'CAST(l.pension_fund_amount AS TEXT)',
            'CAST(l.vat_percent AS TEXT)', 'CAST(l.vat_amount AS TEXT)', 'CAST(l.total_amount AS TEXT)',
            'CAST(l.withholding_percent AS TEXT)', 'CAST(l.withholding_amount AS TEXT)', 'CAST(l.net_amount AS TEXT)',
            'CAST(l.debit_amount AS TEXT)', 'CAST(l.credit_amount AS TEXT)', 'CAST(l.collection_days AS TEXT)',
            $attAgg,
            "(CASE WHEN l.hide_from_family = 1 THEN 'nascosto famiglia' ELSE 'visibile famiglia' END)",
            "(CASE WHEN l.is_completed = 1 THEN 'completata done' ELSE 'da completare' END)",
        ];
        $sql = 'SELECT l.*, ' . $attAgg . ' AS att_agg
             FROM accounting_ledgers l
             WHERE l.user_id IN (' . self::inClause($ids) . ')
               AND (l.hide_from_family = 0 OR l.user_id = ?)';
        if (Household::isOwner($userId)) {
            $params = $ids;
            $sql = 'SELECT l.*, ' . $attAgg . ' AS att_agg
             FROM accounting_ledgers l
             WHERE l.user_id IN (' . self::inClause($ids) . ')';
        }
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY l.invoice_on DESC, l.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['subject'] ?? ''));
            $desc = trim((string) ($row['description'] ?? ''));
            if ($title === '') {
                $title = $desc !== '' ? $desc : ('Scheda #' . (int) $row['id']);
            } elseif ($desc !== '') {
                $title .= ' · ' . $desc;
            }
            $fields = [
                ['label' => 'Soggetto', 'value' => (string) ($row['subject'] ?? '')],
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Pagamento', 'value' => (string) ($row['payment_description'] ?? '')],
                ['label' => 'Centro di costo', 'value' => (string) ($row['cost_center'] ?? '')],
                ['label' => 'Imponibile', 'value' => self::amountSearchText((float) ($row['taxable_amount'] ?? 0))],
                ['label' => 'Cassa %', 'value' => self::amountSearchText((float) ($row['pension_fund_percent'] ?? 0))],
                ['label' => 'Cassa', 'value' => self::amountSearchText((float) ($row['pension_fund_amount'] ?? 0))],
                ['label' => 'IVA %', 'value' => self::amountSearchText((float) ($row['vat_percent'] ?? 0))],
                ['label' => 'IVA', 'value' => self::amountSearchText((float) ($row['vat_amount'] ?? 0))],
                ['label' => 'Totale', 'value' => self::amountSearchText((float) ($row['total_amount'] ?? 0))],
                ['label' => 'Ritenuta %', 'value' => self::amountSearchText((float) ($row['withholding_percent'] ?? 0))],
                ['label' => 'Ritenuta', 'value' => self::amountSearchText((float) ($row['withholding_amount'] ?? 0))],
                ['label' => 'Netto', 'value' => self::amountSearchText((float) ($row['net_amount'] ?? 0))],
                ['label' => 'Dare', 'value' => self::amountSearchText((float) ($row['debit_amount'] ?? 0))],
                ['label' => 'Avere', 'value' => self::amountSearchText((float) ($row['credit_amount'] ?? 0))],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['invoice_on'] ?? ''))],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/schede-contabili/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['invoice_on'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('ledgers', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchWarehouse(array $tokenGroups, int $userId, int $limit): array
    {
        $hid = Warehouse::householdId($userId);
        $params = [$hid];
        $cols = [
            'p.name', 'p.sku', 'p.unit', 'p.location', 'p.notes',
            'CAST(p.min_qty AS TEXT)', 'CAST(p.unit_cost AS TEXT)',
            'b.name', 'b.notes', 'c.name', 'c.notes',
            "(CASE WHEN p.is_active = 1 THEN 'attivo' ELSE 'disattivo' END)",
        ];
        $sql = 'SELECT p.*, b.name AS brand_name, b.notes AS brand_notes,
                    c.name AS category_name, c.notes AS category_notes
             FROM warehouse_products p
             LEFT JOIN warehouse_brands b ON b.id = p.brand_id
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE p.household_id = ?';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY p.name ASC, p.id ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['name'] ?? '')) ?: ('Prodotto #' . (int) $row['id']);
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Nome', 'value' => $title],
                ['label' => 'SKU', 'value' => (string) ($row['sku'] ?? '')],
                ['label' => 'Ubicazione', 'value' => (string) ($row['location'] ?? '')],
                ['label' => 'Marchio', 'value' => trim((string) ($row['brand_name'] ?? '') . ' ' . (string) ($row['brand_notes'] ?? ''))],
                ['label' => 'Categoria', 'value' => trim((string) ($row['category_name'] ?? '') . ' ' . (string) ($row['category_notes'] ?? ''))],
                ['label' => 'Costo', 'value' => self::amountSearchText((float) ($row['unit_cost'] ?? 0))],
                ['label' => 'Unità', 'value' => (string) ($row['unit'] ?? '')],
                ['label' => 'Stato', 'value' => self::boolLabel((int) ($row['is_active'] ?? 1) === 1, 'Attivo', 'Disattivo')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/magazzino/prodotti/' . (int) $row['id'],
                'meta' => (string) ($row['sku'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('warehouse', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchWorkReports(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'work_reports');
        if ($ids === []) {
            return [];
        }
        $attAgg = '(SELECT GROUP_CONCAT(wa.original_name, \' \') FROM work_report_attachments wa WHERE wa.work_report_id = w.id)';
        $params = [...$ids, $userId];
        $cols = [
            'w.work_description', 'w.notes', 'w.client_name', 'w.job_number', 'w.site_description',
            'w.supervisor_name', 'w.weather', 'w.report_date', 'CAST(w.duration_minutes AS TEXT)',
            'w.personnel_json', 'w.equipment_json', 'w.materials_json', 'w.subcontractors_json',
            $attAgg,
            "(CASE WHEN w.shared_with_family = 1 THEN 'condiviso azienda' ELSE 'privato' END)",
        ];
        $sql = 'SELECT w.*, ' . $attAgg . ' AS att_agg
             FROM work_reports w
             WHERE w.user_id IN (' . self::inClause($ids) . ')
               AND (w.user_id = ? OR w.shared_with_family = 1)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY w.report_date DESC, w.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $client = trim((string) ($row['client_name'] ?? ''));
            $job = trim((string) ($row['job_number'] ?? ''));
            $title = $client !== '' ? $client : ('Rapportino #' . (int) $row['id']);
            if ($job !== '') {
                $title .= ' · ' . $job;
            }
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Lavori', 'value' => (string) ($row['work_description'] ?? '')],
                ['label' => 'Descrizione', 'value' => (string) ($row['work_description'] ?? '')],
                ['label' => 'Cantiere', 'value' => (string) ($row['site_description'] ?? '')],
                ['label' => 'Cliente', 'value' => $client],
                ['label' => 'Commessa', 'value' => $job],
                ['label' => 'Responsabile', 'value' => (string) ($row['supervisor_name'] ?? '')],
                ['label' => 'Meteo', 'value' => (string) ($row['weather'] ?? '')],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['report_date'] ?? ''))],
                ['label' => 'Personale', 'value' => (string) ($row['personnel_json'] ?? '')],
                ['label' => 'Attrezzature', 'value' => (string) ($row['equipment_json'] ?? '')],
                ['label' => 'Materiali', 'value' => (string) ($row['materials_json'] ?? '')],
                ['label' => 'Subappalti', 'value' => (string) ($row['subcontractors_json'] ?? '')],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/rapportini/' . (int) $row['id'],
                'meta' => self::dateSearchText((string) ($row['report_date'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('work_reports', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchBoard(array $tokenGroups, int $userId, int $limit): array
    {
        $ids = HouseholdAccess::visibleMemberIds($userId, 'board');
        if ($ids === []) {
            return [];
        }
        $attAgg = '(SELECT GROUP_CONCAT(ba.original_name, \' \') FROM board_post_attachments ba WHERE ba.post_id = p.id)';
        $params = [...$ids, $userId, $userId];
        $cols = [
            'p.title', 'p.body', 'p.color', $attAgg,
            "(CASE WHEN p.shared_with_family = 1 THEN 'condiviso azienda' ELSE 'privato' END)",
            "(CASE WHEN COALESCE(p.is_hidden, 0) = 1 THEN 'nascosto' ELSE 'attivo' END)",
        ];
        $sql = 'SELECT p.*, ' . $attAgg . ' AS att_agg
             FROM board_posts p
             WHERE p.user_id IN (' . self::inClause($ids) . ')
               AND (p.user_id = ? OR p.shared_with_family = 1)
               AND (COALESCE(p.is_hidden, 0) = 0 OR p.user_id = ?)';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY p.updated_at DESC, p.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = mb_substr(trim(strip_tags((string) ($row['body'] ?? ''))), 0, 80) ?: ('Post-it #' . (int) $row['id']);
            }
            $fields = [
                ['label' => 'Testo', 'value' => strip_tags((string) ($row['body'] ?? ''))],
                ['label' => 'Note', 'value' => strip_tags((string) ($row['body'] ?? ''))],
                ['label' => 'Titolo', 'value' => (string) ($row['title'] ?? '')],
                ['label' => 'Allegati', 'value' => (string) ($row['att_agg'] ?? '')],
                ['label' => 'Colore', 'value' => (string) ($row['color'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/bacheca/' . (int) $row['id'],
                'meta' => '',
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('board', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchPeople(array $tokenGroups, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $docAgg = '(SELECT GROUP_CONCAT(COALESCE(d.title, \'\') || \' \' || COALESCE(d.original_name, \'\'), \' \') FROM household_person_documents d WHERE d.person_id = p.id)';
        $params = [$hid];
        $cols = [
            'p.first_name', 'p.last_name', 'p.email', 'p.phone', 'p.city', 'p.province',
            'p.address', 'p.postal_code', 'p.birth_date', 'p.notes', 'r.name', 'r.code', $docAgg,
            "(CASE WHEN p.is_active = 1 THEN 'attivo' ELSE 'disattivo' END)",
        ];
        $sql = 'SELECT p.*, r.name AS role_name, r.code AS role_code, ' . $docAgg . ' AS doc_agg
             FROM household_people p
             LEFT JOIN household_roles r ON r.id = p.role_id
             WHERE p.household_id = ?';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY p.last_name ASC, p.first_name ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
            if ($title === '') {
                $title = 'Componente #' . (int) $row['id'];
            }
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Nome', 'value' => $title],
                ['label' => 'Email', 'value' => (string) ($row['email'] ?? '')],
                ['label' => 'Telefono', 'value' => (string) ($row['phone'] ?? '')],
                ['label' => 'Città', 'value' => trim((string) ($row['city'] ?? '') . ' ' . (string) ($row['province'] ?? ''))],
                ['label' => 'Indirizzo', 'value' => (string) ($row['address'] ?? '')],
                ['label' => 'CAP', 'value' => (string) ($row['postal_code'] ?? '')],
                ['label' => 'Ruolo', 'value' => (string) ($row['role_name'] ?? '')],
                ['label' => 'Documenti', 'value' => (string) ($row['doc_agg'] ?? '')],
                ['label' => 'Nascita', 'value' => self::dateSearchText((string) ($row['birth_date'] ?? ''))],
                ['label' => 'Stato', 'value' => self::boolLabel((int) ($row['is_active'] ?? 1) === 1, 'Attivo', 'Disattivo')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/azienda/componenti/' . (int) $row['id'] . '/modifica',
                'meta' => (string) ($row['role_name'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('people', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchRoles(array $tokenGroups, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$hid];
        $cols = [
            'r.name', 'r.code', 'r.description', 'CAST(r.sort_order AS TEXT)',
            "(CASE WHEN r.is_active = 1 THEN 'attivo' ELSE 'disattivo' END)",
        ];
        $sql = 'SELECT r.* FROM household_roles r WHERE r.household_id = ?';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY r.sort_order ASC, r.name ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['name'] ?? '')) ?: ('Ruolo #' . (int) $row['id']);
            $fields = [
                ['label' => 'Descrizione', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Note', 'value' => (string) ($row['description'] ?? '')],
                ['label' => 'Nome', 'value' => $title],
                ['label' => 'Codice', 'value' => (string) ($row['code'] ?? '')],
                ['label' => 'Stato', 'value' => self::boolLabel((int) ($row['is_active'] ?? 1) === 1, 'Attivo', 'Disattivo')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/azienda/ruoli/' . (int) $row['id'] . '/modifica',
                'meta' => (string) ($row['code'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('roles', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchShifts(array $tokenGroups, int $userId, int $limit): array
    {
        $hid = Household::ensure($userId);
        $params = [$hid];
        $cols = [
            's.label', 's.notes', 's.shift_date', 's.start_time', 's.end_time', 's.color',
            'p.first_name', 'p.last_name', 'u.name',
        ];
        $sql = 'SELECT s.*,
                    TRIM(COALESCE(p.first_name, \'\') || \' \' || COALESCE(p.last_name, \'\')) AS person_name,
                    u.name AS user_name
             FROM work_shifts s
             LEFT JOIN household_people p ON p.id = s.person_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.household_id = ?';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY s.shift_date DESC, s.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $person = trim((string) ($row['person_name'] ?? ''));
            if ($person === '') {
                $person = trim((string) ($row['user_name'] ?? ''));
            }
            $title = $label !== '' ? $label : ($person !== '' ? $person : ('Turno #' . (int) $row['id']));
            $fields = [
                ['label' => 'Note', 'value' => (string) ($row['notes'] ?? '')],
                ['label' => 'Etichetta', 'value' => $label],
                ['label' => 'Persona', 'value' => $person],
                ['label' => 'Data', 'value' => self::dateSearchText((string) ($row['shift_date'] ?? ''))],
                ['label' => 'Orario', 'value' => trim((string) ($row['start_time'] ?? '') . '-' . (string) ($row['end_time'] ?? ''))],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/azienda?tab=turni',
                'meta' => self::dateSearchText((string) ($row['shift_date'] ?? '')),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('shifts', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchShopping(array $tokenGroups, int $userId, int $limit): array
    {
        $memberIds = Household::memberIds($userId);
        if ($memberIds === []) {
            $memberIds = [$userId];
        }
        $params = [...$memberIds, $userId];
        $cols = [
            'i.label', 'l.title',
            "(CASE WHEN i.is_done = 1 THEN 'fatto completato' ELSE 'da fare' END)",
            "(CASE WHEN l.shared_with_family = 1 THEN 'condiviso famiglia' ELSE 'privato' END)",
        ];
        $sql = 'SELECT i.*, l.title AS list_title, l.shared_with_family, l.archived_at
             FROM shopping_items i
             JOIN shopping_lists l ON l.id = i.list_id
             WHERE l.user_id IN (' . self::inClause($memberIds) . ')
               AND (l.user_id = ? OR (l.shared_with_family = 1 AND l.archived_at IS NULL))';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY i.id DESC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['label'] ?? '')) ?: ('Voce #' . (int) $row['id']);
            $fields = [
                ['label' => 'Voce', 'value' => $title],
                ['label' => 'Note', 'value' => $title],
                ['label' => 'Lista', 'value' => (string) ($row['list_title'] ?? '')],
                ['label' => 'Stato', 'value' => self::boolLabel((int) ($row['is_done'] ?? 0) === 1, 'Fatto', 'Da fare')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => ((string) ($row['archived_at'] ?? '') !== '') ? '/app/lista/archivio' : '/app/lista',
                'meta' => (string) ($row['list_title'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('shopping', $out);
    }

    /** @param list<list<string>> $tokenGroups */
    private static function searchCategories(array $tokenGroups, int $userId, int $limit): array
    {
        $params = [$userId];
        $cols = [
            'c.name', 'c.type', 'c.color',
            "(CASE c.type WHEN 'income' THEN 'entrata' WHEN 'expense' THEN 'uscita' ELSE COALESCE(c.type, '') END)",
        ];
        $sql = 'SELECT c.* FROM categories c WHERE c.user_id = ?';
        $sql .= self::andLikeSql($cols, $tokenGroups, $params);
        $sql .= ' ORDER BY c.name ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['name'] ?? '')) ?: ('Categoria #' . (int) $row['id']);
            $fields = [
                ['label' => 'Nome', 'value' => $title],
                ['label' => 'Tipo', 'value' => (string) ($row['type'] ?? '')],
                ['label' => 'Colore', 'value' => (string) ($row['color'] ?? '')],
            ];
            $match = self::matchExcerpt($fields, $tokenGroups, $title);
            $out[] = [
                'title' => $title,
                'url' => '/app/categorie/' . (int) $row['id'],
                'meta' => (string) ($row['type'] ?? ''),
                'match_field' => $match['match_field'],
                'excerpt' => $match['excerpt'],
                'excerpt_html' => $match['excerpt_html'],
            ];
        }

        return self::finalize('categories', $out);
    }

    /**
     * Espressioni SQL ricercabili dichiarate (per test di copertura note/campi).
     *
     * @return array<string, list<string>>
     */
    public static function declaredSearchExpressions(): array
    {
        return [
            'contacts' => ['c.notes', 'contact_notes.body'],
            'quotes' => ['d.notes', 'd.lines_json'],
            'orders' => ['d.notes', 'd.lines_json'],
            'invoices' => ['d.notes', 'd.lines_json'],
            'ddt' => ['d.notes', 'd.lines_json'],
            'deadlines' => ['d.description'],
            'events' => ['e.description'],
            'documents' => ['a.description'],
            'files' => ['a.description'],
            'transactions' => ['t.description'],
            'ledgers' => ['l.description', 'l.notes', 'l.payment_description', 'l.subject'],
            'warehouse' => ['p.notes', 'b.notes', 'c.notes'],
            'work_reports' => ['w.notes', 'w.work_description', 'w.site_description'],
            'board' => ['p.body'],
            'people' => ['p.notes'],
            'roles' => ['r.description'],
            'shifts' => ['s.notes'],
            'shopping' => ['i.label', 'l.title'],
            'categories' => ['c.name'],
        ];
    }
}
