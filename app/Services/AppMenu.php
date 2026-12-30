<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Household;
use App\Models\HouseholdAccess;

/**
 * Menu laterale utente: chiavi stabili, visibilità per permessi/piano, ordine per utente e azienda.
 * Nascondere una voce è solo visivo e non cambia i permessi.
 */
final class AppMenu
{
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,62}$/';

    /** @return list<string> */
    public static function lockedKeys(): array
    {
        return ['dashboard', 'profile', 'security'];
    }

    /**
     * Catalogo predefinito. Le chiavi restano stabili anche se etichetta o URL cambiano.
     * Un gruppo vuoto indica menu piatto; se un giorno le voci avranno un gruppo, si riordinano gruppi e voci.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalog(): array
    {
        return [
            self::item('dashboard', '/app', 'Dashboard', 'home', 'Riepilogo di oggi', ['app.dashboard'], null, null, true),
            self::item('board', '/app/bacheca', 'Bacheca', 'sticky', 'Post-it aziendali', ['app.board', 'app.board-form', 'app.board-show'], 'board', null, false),
            self::item('contacts', '/app/rubrica', 'Rubrica', 'book', 'Contatti e note', ['app.contacts', 'app.contact-form', 'app.contact-show'], 'contacts', null, false),
            self::item('events', '/app/avvenimenti', 'Calendario', 'calendar', 'Calendario e promemoria', ['app.events', 'app.event-form'], 'events', 'events', false),
            self::item('work_reports', '/app/rapportini', 'Rapportini', 'clipboard', 'Ore e attività', ['app.work-reports', 'app.work-report-show', 'app.work-report-form'], 'work_reports', 'work_reports', false),
            self::item('files', '/app/file', 'Files', 'folder', 'Allegati e foto', ['app.files'], 'files', null, false),
            self::item('deadlines', '/app/scadenze', 'Scadenze', 'bell', 'Promemoria e rate', ['app.deadlines', 'app.deadline-form'], 'deadlines', 'deadlines', false),
            self::item('transactions', '/app/movimenti', 'Prima nota', 'wallet', 'Prima nota: entrate e uscite', ['app.transactions', 'app.transaction-form'], 'transactions', 'transactions', false),
            self::item('ledgers', '/app/schede-contabili', 'Schede contabili', 'book', 'Partitario per soggetto', ['app.ledgers', 'app.ledger-form'], 'ledgers', 'ledgers', false),
            self::item('previsioni', '/app/previsioni', 'Previsioni', 'budget', 'Cassa, incassi e margini', ['app.previsioni'], null, null, false, true),
            self::item('piggy', '/app/salvadanaio', 'Salvadanaio', 'piggy', 'Versamenti e prelievi', ['app.piggy'], null, 'transactions', false, false, true),
            self::item('warehouse', '/app/magazzino', 'Magazzino', 'boxes', 'Prodotti, carichi e giacenze', ['app.warehouse', 'app.warehouse-product'], 'warehouse', 'warehouse', false),
            self::item('quotes', '/app/preventivi', 'Preventivi', 'invoice', 'Offerte ai clienti', ['app.quotes', 'app.commercial-docs', 'app.commercial-doc-form'], 'quotes', 'quotes', false),
            self::item('orders', '/app/ordini', 'Ordini clienti', 'cart', 'Ordini ricevuti', ['app.orders'], 'orders', 'orders', false),
            self::item('invoices', '/app/fatture', 'Fatture', 'invoice', 'Fatture emesse', ['app.invoices'], 'invoices', 'invoices', false),
            self::item('supplier_invoices', '/app/fatture-fornitori', 'Fatture fornitori', 'invoice', 'Fatture ricevute dai fornitori', ['app.supplier-invoices', 'app.supplier-invoice-form', 'app.supplier-invoice-show', 'app.supplier-invoice-import'], 'invoices', 'invoices', false),
            self::item('ddt', '/app/ddt', 'DDT', 'page', 'Documenti di trasporto', ['app.ddt'], 'ddt', 'ddt', false),
            self::item('jobs', '/app/commesse', 'Commesse', 'clipboard', 'Cantieri, costi e documenti', ['app.jobs', 'app.job-form', 'app.job-show'], 'jobs', 'jobs', false),
            self::item('budgets', '/app/budget', 'Budget', 'budget', 'Limiti di spesa', ['app.budgets'], null, null, false),
            self::item('accounts', '/app/conti', 'Conti', 'bank', 'Saldi e tipologie', ['app.accounts', 'app.account-form'], null, null, false),
            self::item('categories', '/app/categorie', 'Categorie', 'tags', 'Voci di entrata e uscita', ['app.categories', 'app.category-form'], null, null, false),
            self::item('company', '/app/azienda', 'Azienda', 'users', 'Componenti, documenti, turni, dati e ruoli', ['app.members', 'app.member-form', 'app.member-person-form', 'app.member-password-form', 'app.household-role-form', 'app.invite', 'app.assets', 'app.assets-upload'], null, null, false),
            self::item('profile', '/app/profilo', 'Profilo', 'user', 'Nome, moduli e preferenze', ['app.profile'], null, null, true),
            self::item('security', '/app/sicurezza', 'Sicurezza', 'shield', 'Password e verifica', ['app.security'], null, null, true),
            self::item('trash', '/app/cestino', 'Cestino', 'trash', 'Elementi eliminati', ['app.trash'], null, null, false),
        ];
    }

    /**
     * @param array<string, mixed>|null $user
     * @return list<array<string, mixed>>
     */
    public static function allowedItems(?array $user): array
    {
        if ($user === null || (int) ($user['id'] ?? 0) < 1) {
            return [];
        }
        $uid = (int) $user['id'];
        $out = [];
        foreach (self::catalog() as $item) {
            if (!empty($item['piggy']) && (int) ($user['piggy_enabled'] ?? 0) !== 1) {
                continue;
            }
            $section = $item['section'] ?? null;
            if (is_string($section) && $section !== '' && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW)) {
                continue;
            }
            $module = $item['module'] ?? null;
            if (is_string($module) && $module !== '' && !module_enabled($user, $module)) {
                continue;
            }
            if (!empty($item['finance']) && !CashForecast::canSeeFinances($uid, $user)) {
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Voci visibili nel menu, già ordinate. Le nascoste restano raggiungibili da URL e permessi.
     *
     * @param array<string, mixed>|null $user
     * @return list<array<string, mixed>>
     */
    public static function visibleItems(?array $user): array
    {
        $state = self::resolved($user);

        return array_values(array_filter(
            $state['items'],
            static fn (array $item): bool => empty($item['hidden'])
        ));
    }

    /**
     * Elenco per il pannello Personalizza menu: tutte le voci ammesse, anche nascoste.
     *
     * @param array<string, mixed>|null $user
     * @return array{groups: list<array{key:string,label:string,items:list<array<string,mixed>>}>, items: list<array<string,mixed>>, grouped: bool}
     */
    public static function editorState(?array $user): array
    {
        return self::resolved($user);
    }

    /**
     * @param array<string, mixed>|null $user
     * @param list<mixed> $order
     * @param list<mixed> $hidden
     * @param list<mixed> $groups
     */
    public static function save(?array $user, array $order, array $hidden, array $groups = []): void
    {
        if ($user === null || (int) ($user['id'] ?? 0) < 1) {
            return;
        }
        $uid = (int) $user['id'];
        $hid = Household::ensure($uid);
        $allowed = self::allowedItems($user);
        $allowedKeys = [];
        foreach ($allowed as $item) {
            $allowedKeys[(string) $item['key']] = true;
        }
        $cleanOrder = self::sanitizeKeys($order, $allowedKeys);
        foreach ($allowed as $item) {
            $key = (string) $item['key'];
            if (!in_array($key, $cleanOrder, true)) {
                $cleanOrder[] = $key;
            }
        }
        $locked = array_fill_keys(self::lockedKeys(), true);
        $cleanHidden = [];
        foreach (self::sanitizeKeys($hidden, $allowedKeys) as $key) {
            if (!isset($locked[$key])) {
                $cleanHidden[] = $key;
            }
        }
        $allowedGroups = self::catalogGroups($allowed);
        $cleanGroups = self::sanitizeKeys($groups, array_fill_keys($allowedGroups, true));
        foreach ($allowedGroups as $group) {
            if (!in_array($group, $cleanGroups, true)) {
                $cleanGroups[] = $group;
            }
        }
        $payload = json_encode([
            'order' => $cleanOrder,
            'hidden' => $cleanHidden,
            'groups' => $cleanGroups,
        ], JSON_UNESCAPED_UNICODE) ?: '{"order":[],"hidden":[],"groups":[]}';
        $now = date('Y-m-d H:i:s');
        $existing = Database::fetch(
            'SELECT id FROM user_menu_prefs WHERE user_id = ? AND household_id = ? LIMIT 1',
            [$uid, $hid]
        );
        if ($existing !== null) {
            Database::execute(
                'UPDATE user_menu_prefs SET prefs_json = ?, updated_at = ? WHERE id = ? AND user_id = ? AND household_id = ?',
                [$payload, $now, (int) $existing['id'], $uid, $hid]
            );

            return;
        }
        Database::insert(
            'INSERT INTO user_menu_prefs (user_id, household_id, prefs_json, updated_at) VALUES (?, ?, ?, ?)',
            [$uid, $hid, $payload, $now]
        );
    }

    /** @param array<string, mixed>|null $user */
    public static function reset(?array $user): void
    {
        if ($user === null || (int) ($user['id'] ?? 0) < 1) {
            return;
        }
        $uid = (int) $user['id'];
        $hid = Household::ensure($uid);
        if (!Database::tableExists('user_menu_prefs')) {
            return;
        }
        Database::execute(
            'DELETE FROM user_menu_prefs WHERE user_id = ? AND household_id = ?',
            [$uid, $hid]
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function isActive(array $item, string $current, string $reqPath): bool
    {
        $href = (string) ($item['href'] ?? '');
        $pathOnly = explode('?', $href, 2)[0];
        $views = is_array($item['views'] ?? null) ? $item['views'] : [];
        if (in_array($current, $views, true) && !in_array($current, ['app.commercial-docs', 'app.commercial-doc-form'], true)) {
            return true;
        }
        if ($pathOnly === $reqPath && $pathOnly !== '/app/azienda') {
            return true;
        }
        if ($pathOnly !== '/app' && $pathOnly !== '/app/azienda' && str_starts_with($reqPath, $pathOnly . '/')) {
            return true;
        }
        if ($pathOnly === '/app/azienda' && (
            $reqPath === '/app/azienda'
            || str_starts_with($reqPath, '/app/documenti')
        ) && (
            $current === 'app.members'
            || str_starts_with($current, 'app.member')
            || $current === 'app.household-role-form'
            || $current === 'app.invite'
            || $current === 'app.assets'
            || $current === 'app.assets-upload'
            || str_starts_with($reqPath, '/app/documenti')
        )) {
            return true;
        }

        return false;
    }

    public static function badge(array $item, int $userId): array
    {
        $pathOnly = explode('?', (string) ($item['href'] ?? ''), 2)[0];
        $count = 0;
        $label = '';
        try {
            if ($pathOnly === '/app/bacheca' && HouseholdAccess::can($userId, 'board', HouseholdAccess::ACTION_VIEW)) {
                $count = \App\Models\BoardPost::unreadCountFor($userId);
                $label = (int) $count . ' post-it da leggere';
            } elseif ($pathOnly === '/app/file' && HouseholdAccess::can($userId, 'files', HouseholdAccess::ACTION_VIEW)) {
                $count = \App\Models\CompanyAsset::unreadCountFor(\App\Models\CompanyAsset::KIND_FILE, $userId);
                $label = (int) $count . ' file da leggere';
            } elseif ($pathOnly === '/app/azienda' && HouseholdAccess::can($userId, 'documents', HouseholdAccess::ACTION_VIEW)) {
                $count = \App\Models\CompanyAsset::unreadCountFor(\App\Models\CompanyAsset::KIND_DOCUMENT, $userId);
                $label = (int) $count . ' document' . ((int) $count === 1 ? 'o' : 'i') . ' da leggere';
            } elseif ($pathOnly === '/app/cestino') {
                $count = \App\Models\TrashItem::countForUser($userId);
                $label = (int) $count . ' element' . ((int) $count === 1 ? 'o' : 'i') . ' nel cestino';
            }
        } catch (\Throwable) {
            $count = 0;
            $label = '';
        }

        return [$count, $label];
    }

    public static function deleteForUser(int $userId): void
    {
        if ($userId < 1 || !Database::tableExists('user_menu_prefs')) {
            return;
        }
        Database::execute('DELETE FROM user_menu_prefs WHERE user_id = ?', [$userId]);
    }

    /**
     * @param array<string, mixed>|null $user
     * @return array{groups: list<array{key:string,label:string,items:list<array<string,mixed>>}>, items: list<array<string,mixed>>, grouped: bool}
     */
    private static function resolved(?array $user): array
    {
        $allowed = self::allowedItems($user);
        $prefs = self::loadPrefs($user);
        $ordered = self::applyOrder($allowed, $prefs['order']);
        $locked = array_fill_keys(self::lockedKeys(), true);
        $hidden = array_fill_keys($prefs['hidden'], true);
        foreach ($ordered as &$item) {
            $key = (string) $item['key'];
            $item['hidden'] = isset($hidden[$key]) && !isset($locked[$key]);
            $item['locked'] = isset($locked[$key]);
        }
        unset($item);

        $grouped = false;
        foreach ($ordered as $item) {
            if ((string) ($item['group'] ?? '') !== '') {
                $grouped = true;
                break;
            }
        }
        $groups = [];
        if ($grouped) {
            $byGroup = [];
            foreach ($ordered as $item) {
                $g = (string) ($item['group'] ?? '');
                if ($g === '') {
                    $g = '_';
                }
                $byGroup[$g][] = $item;
            }
            $groupOrder = self::applyGroupOrder(array_keys($byGroup), $prefs['groups']);
            foreach ($groupOrder as $g) {
                $groups[] = [
                    'key' => $g,
                    'label' => $g === '_' ? '' : $g,
                    'items' => $byGroup[$g] ?? [],
                ];
            }
        }

        return [
            'groups' => $groups,
            'items' => $ordered,
            'grouped' => $grouped,
        ];
    }

    /**
     * @param array<string, mixed>|null $user
     * @return array{order: list<string>, hidden: list<string>, groups: list<string>}
     */
    private static function loadPrefs(?array $user): array
    {
        $empty = ['order' => [], 'hidden' => [], 'groups' => []];
        if ($user === null || (int) ($user['id'] ?? 0) < 1 || !Database::tableExists('user_menu_prefs')) {
            return $empty;
        }
        $uid = (int) $user['id'];
        $hid = Household::ensure($uid);
        $row = Database::fetch(
            'SELECT prefs_json FROM user_menu_prefs WHERE user_id = ? AND household_id = ? LIMIT 1',
            [$uid, $hid]
        );
        if ($row === null) {
            return $empty;
        }
        $decoded = json_decode((string) ($row['prefs_json'] ?? ''), true);
        if (!is_array($decoded)) {
            return $empty;
        }

        return [
            'order' => self::stringList($decoded['order'] ?? []),
            'hidden' => self::stringList($decoded['hidden'] ?? []),
            'groups' => self::stringList($decoded['groups'] ?? []),
        ];
    }

    /**
     * @param list<array<string, mixed>> $allowed
     * @param list<string> $savedOrder
     * @return list<array<string, mixed>>
     */
    private static function applyOrder(array $allowed, array $savedOrder): array
    {
        $map = [];
        foreach ($allowed as $item) {
            $map[(string) $item['key']] = $item;
        }
        $out = [];
        $seen = [];
        foreach ($savedOrder as $key) {
            if (!isset($map[$key]) || isset($seen[$key])) {
                continue;
            }
            $out[] = $map[$key];
            $seen[$key] = true;
        }
        foreach ($allowed as $item) {
            $key = (string) $item['key'];
            if (!isset($seen[$key])) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $available
     * @param list<string> $saved
     * @return list<string>
     */
    private static function applyGroupOrder(array $available, array $saved): array
    {
        $have = array_fill_keys($available, true);
        $out = [];
        $seen = [];
        foreach ($saved as $key) {
            if (!isset($have[$key]) || isset($seen[$key])) {
                continue;
            }
            $out[] = $key;
            $seen[$key] = true;
        }
        foreach ($available as $key) {
            if (!isset($seen[$key])) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $allowed
     * @return list<string>
     */
    private static function catalogGroups(array $allowed): array
    {
        $out = [];
        foreach ($allowed as $item) {
            $g = (string) ($item['group'] ?? '');
            if ($g !== '' && !in_array($g, $out, true)) {
                $out[] = $g;
            }
        }

        return $out;
    }

    /**
     * @param list<mixed> $raw
     * @param array<string, true> $allowed
     * @return list<string>
     */
    private static function sanitizeKeys(array $raw, array $allowed): array
    {
        $out = [];
        $seen = [];
        foreach ($raw as $value) {
            if (!is_string($value) && !is_numeric($value)) {
                continue;
            }
            $key = strtolower(trim((string) $value));
            if ($key === '' || preg_match(self::KEY_PATTERN, $key) !== 1) {
                continue;
            }
            if (!isset($allowed[$key]) || isset($seen[$key])) {
                continue;
            }
            $out[] = $key;
            $seen[$key] = true;
        }

        return $out;
    }

    /** @return list<string> */
    private static function stringList(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $value) {
            if (is_string($value) || is_numeric($value)) {
                $out[] = (string) $value;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $views
     * @return array<string, mixed>
     */
    private static function item(
        string $key,
        string $href,
        string $label,
        string $icon,
        string $hint,
        array $views,
        ?string $section,
        ?string $module,
        bool $locked,
        bool $finance = false,
        bool $piggy = false,
        string $group = ''
    ): array {
        return [
            'key' => $key,
            'href' => $href,
            'label' => $label,
            'icon' => $icon,
            'hint' => $hint,
            'views' => $views,
            'section' => $section,
            'module' => $module,
            'locked' => $locked,
            'finance' => $finance,
            'piggy' => $piggy,
            'group' => $group,
        ];
    }
}
