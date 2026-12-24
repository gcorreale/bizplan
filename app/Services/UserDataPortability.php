<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Core\Settings;
use App\Models\Household;
use App\Models\User;

/**
 * Esporta e reimporta i dati dell'account che ha fatto l'accesso.
 * Password, codici 2FA e appartenenza all'azienda non entrano nel file.
 */
final class UserDataPortability
{
    public const FORMAT = 'bizplan-user-data';
    public const FAMILYPLAN_FORMAT = 'familyplan-userdata';
    public const VERSION = 1;
    public const MAX_UPLOAD_BYTES = 33554432;
    public const MAX_ROWS = 20000;
    public const MAX_EMBEDDED_BYTES = 24000000;
    public const MAX_FILE_BYTES = 20971520;

    /** @var list<string> */
    private static array $createdFiles = [];

    /** @var list<string> */
    private static array $retiredFiles = [];

    /** @return array<string, array{label:string, hint:string}> */
    public static function sections(): array
    {
        return [
            'profile' => [
                'label' => 'Profilo',
                'hint' => 'Nome, email, newsletter, saldo visibile e salvadanaio. Password e verifica in due passaggi restano fuori.',
            ],
            'accounts' => [
                'label' => 'Conti',
                'hint' => 'Conti correnti, risparmi, contanti e carte.',
            ],
            'categories' => [
                'label' => 'Categorie',
                'hint' => 'Categorie di entrate e uscite.',
            ],
            'transactions' => [
                'label' => 'Prima nota',
                'hint' => 'Entrate, uscite, trasferimenti e salvadanaio.',
            ],
            'budgets' => [
                'label' => 'Budget',
                'hint' => 'Budget mensili e annuali.',
            ],
            'events' => [
                'label' => 'Calendario',
                'hint' => 'Appuntamenti del calendario.',
            ],
            'deadlines' => [
                'label' => 'Scadenze',
                'hint' => 'Scadenze, rate e promemoria.',
            ],
            'contacts' => [
                'label' => 'Rubrica',
                'hint' => 'Contatti e note sulle tue schede.',
            ],
            'work_reports' => [
                'label' => 'Rapportini',
                'hint' => 'Rapportini di lavoro.',
            ],
            'documents' => [
                'label' => 'Documenti',
                'hint' => 'Documenti caricati, entro lo spazio del file di backup.',
            ],
            'files' => [
                'label' => 'File',
                'hint' => 'File caricati, entro lo spazio del file di backup.',
            ],
            'warehouse' => [
                'label' => 'Magazzino',
                'hint' => 'Marchi, categorie, prodotti e movimenti che hai registrato tu. La giacenza in azienda conta anche i movimenti degli altri.',
            ],
        ];
    }

    /** Sezioni condivise con FamilyPlan (escludono rapportini, documenti, file e magazzino). */
    /** @return list<string> */
    public static function familyplanSections(): array
    {
        return ['profile', 'accounts', 'categories', 'budgets', 'transactions', 'events', 'deadlines', 'contacts'];
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public static function export(int $userId, array $keys, bool $familyplanCompatible = false): array
    {
        if ($familyplanCompatible) {
            return self::exportFamilyPlan($userId, $keys);
        }
        $keys = self::knownKeys($keys);
        if ($keys === []) {
            throw new \RuntimeException('Seleziona almeno una sezione da esportare.');
        }
        $user = Database::fetch(
            'SELECT name, email, newsletter_opt_in, newsletter_opt_in_at, share_balance, show_balance, piggy_enabled
             FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        if ($user === null) {
            throw new \RuntimeException('Account non trovato.');
        }

        $document = [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => date('c'),
            'app' => Settings::get('site_name', 'BizPlan'),
        ];
        $notes = [];
        $budget = self::MAX_EMBEDDED_BYTES;
        foreach ($keys as $key) {
            $document[$key] = match ($key) {
                'profile' => self::exportProfile($user),
                'accounts' => self::exportAccounts($userId),
                'categories' => self::exportCategories($userId),
                'transactions' => self::exportTransactions($userId),
                'budgets' => self::exportBudgets($userId),
                'events' => self::exportEvents($userId),
                'deadlines' => self::exportDeadlines($userId),
                'contacts' => self::exportContacts($userId),
                'work_reports' => self::exportWorkReports($userId),
                'documents' => self::exportAssets($userId, 'document', $budget, $notes),
                'files' => self::exportAssets($userId, 'file', $budget, $notes),
                'warehouse' => self::exportWarehouse($userId),
                default => [],
            };
        }
        if ($notes !== []) {
            $document['notes'] = $notes;
        }

        return $document;
    }

    /**
     * Export nel formato riconosciuto da FamilyPlan (`familyplan-userdata`).
     *
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public static function exportFamilyPlan(int $userId, array $keys): array
    {
        $keys = array_values(array_intersect(self::knownKeys($keys), self::familyplanSections()));
        if ($keys === []) {
            throw new \RuntimeException(
                'Per FamilyPlan seleziona almeno una sezione compatibile (rapportini, documenti, file e magazzino non sono supportati).'
            );
        }
        $user = Database::fetch(
            'SELECT name, email, newsletter_opt_in, newsletter_opt_in_at, share_balance, show_balance, piggy_enabled
             FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        if ($user === null) {
            throw new \RuntimeException('Account non trovato.');
        }
        $email = strtolower((string) ($user['email'] ?? ''));
        $payload = [
            'format' => self::FAMILYPLAN_FORMAT,
            'version' => self::VERSION,
            'exported_at' => date('c'),
            'app' => Settings::get('site_name', 'BizPlan'),
            'source' => 'bizplan',
            'sections' => [],
        ];
        foreach ($keys as $key) {
            $payload['sections'][$key] = match ($key) {
                'profile' => self::exportFamilyPlanProfile($user),
                'accounts' => self::exportFamilyPlanAccounts($userId),
                'categories' => self::exportFamilyPlanCategories($userId),
                'budgets' => self::exportFamilyPlanBudgets($userId),
                'transactions' => self::exportFamilyPlanTransactions($userId),
                'events' => self::exportFamilyPlanEvents($userId, $email),
                'deadlines' => self::exportFamilyPlanDeadlines($userId, $email),
                'contacts' => self::exportFamilyPlanContacts($userId),
                default => [],
            };
        }

        return $payload;
    }

    /** @param array<string, mixed> $document */
    public static function toJson(array $document): string
    {
        $json = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $json . "\n";
    }

    /** @return array<string, mixed> */
    public static function parse(string $json): array
    {
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        if (strlen($json) > self::MAX_UPLOAD_BYTES) {
            throw new \RuntimeException('Il file supera 32 MB.');
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Il file non è un JSON valido.');
        }
        $format = (string) ($data['format'] ?? '');
        $version = (int) ($data['version'] ?? 0);
        if (!is_array($data) || $format !== self::FORMAT || $version !== self::VERSION) {
            if ($format === self::FAMILYPLAN_FORMAT) {
                throw new \RuntimeException(
                    'Questo file è un export nativo FamilyPlan. Su FamilyPlan riesporta con il flag «Compatibile con BizPlan» e riprova.'
                );
            }
            throw new \RuntimeException('Questo file non è un’esportazione di BizPlan (né FamilyPlan compatibile).');
        }
        $known = self::sections();
        $has = false;
        foreach ($known as $key => $meta) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $has = true;
            if ($key === 'profile') {
                if (!is_array($data['profile']) || array_is_list($data['profile'])) {
                    throw new \RuntimeException('La sezione Profilo non è valida.');
                }
                continue;
            }
            if (!is_array($data[$key]) || !array_is_list($data[$key])) {
                throw new \RuntimeException('La sezione ' . $meta['label'] . ' non è valida.');
            }
            if (count($data[$key]) > self::MAX_ROWS) {
                throw new \RuntimeException('La sezione ' . $meta['label'] . ' contiene troppi elementi.');
            }
        }
        if (!$has) {
            throw new \RuntimeException('Il file non contiene dati da importare.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $document
     * @return array{sections: array<string, array{label:string, hint:string, count:int}>, notes: list<string>, exported_at: string}
     */
    public static function summarize(array $document): array
    {
        $sections = [];
        $notes = [];
        foreach (self::sections() as $key => $meta) {
            if (!array_key_exists($key, $document)) {
                continue;
            }
            $count = $key === 'profile' ? 1 : (is_array($document[$key]) ? count($document[$key]) : 0);
            $sections[$key] = $meta + ['count' => $count];
            if (in_array($key, ['documents', 'files'], true) && is_array($document[$key])) {
                $missing = 0;
                foreach ($document[$key] as $row) {
                    if (is_array($row) && trim((string) ($row['content_base64'] ?? '')) === '') {
                        $missing++;
                    }
                }
                if ($missing > 0) {
                    $notes[] = $meta['label'] . ': ' . $missing . ' senza contenuto, in importazione verranno saltati.';
                }
            }
        }
        if (isset($document['notes']) && is_array($document['notes'])) {
            foreach ($document['notes'] as $note) {
                if (is_string($note) && $note !== '') {
                    $notes[] = self::clip($note, 300);
                }
            }
        }

        return [
            'sections' => $sections,
            'notes' => array_slice($notes, 0, 20),
            'exported_at' => is_string($document['exported_at'] ?? null) ? $document['exported_at'] : '',
        ];
    }

    public static function stage(int $userId, string $json): string
    {
        $data = self::parse($json);
        self::cleanup($userId);
        foreach (self::importDirCandidates($userId) as $oldDir) {
            if (!is_dir($oldDir)) {
                continue;
            }
            foreach (glob($oldDir . '/*.json') ?: [] as $old) {
                if (is_file($old)) {
                    @unlink($old);
                }
            }
        }
        $dir = self::importDir($userId);
        $token = bin2hex(random_bytes(16));
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (@file_put_contents($dir . '/' . $token . '.json', $encoded, LOCK_EX) === false) {
            throw new \RuntimeException(
                'Impossibile conservare il file per l’importazione: storage/imports non è scrivibile. '
                . 'Su aaPanel esegui: chown -R www:www storage && chmod -R u+rwX storage'
            );
        }

        return $token;
    }

    /** @return array<string, mixed> */
    public static function readStaged(int $userId, string $token): array
    {
        $path = self::stagedPath($userId, $token);
        if (!is_file($path)) {
            throw new \RuntimeException('Ricarica il file: la lettura è scaduta.');
        }
        $mtime = filemtime($path);
        if ($mtime !== false && $mtime < time() - 7200) {
            @unlink($path);
            throw new \RuntimeException('La lettura del file è scaduta. Caricalo di nuovo.');
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('Impossibile leggere il file caricato.');
        }

        return self::parse($raw);
    }

    public static function discard(int $userId, string $token): void
    {
        $path = self::stagedPath($userId, $token);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function cleanup(int $userId): void
    {
        $limit = time() - 7200;
        foreach (self::importDirCandidates($userId) as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.json') ?: [] as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $mtime = filemtime($file);
                if ($mtime !== false && $mtime < $limit) {
                    @unlink($file);
                }
            }
        }
    }

    /**
     * Elimina i dati operativi dell'account (calendario, prima nota, schede contabili, scadenze, documenti, magazzino, ecc.)
     * senza toccare l'utente (login, password, 2FA, appartenenza azienda).
     *
     * @return array{cleared: list<string>, warnings: list<string>}
     */
    public static function wipeOperational(int $userId): array
    {
        if (Database::fetch('SELECT id FROM users WHERE id = ?', [$userId]) === null) {
            throw new \RuntimeException('Account non trovato.');
        }
        $keys = array_values(array_filter(
            array_keys(self::sections()),
            static fn (string $key): bool => $key !== 'profile'
        ));
        self::$createdFiles = [];
        self::$retiredFiles = [];
        $warnings = [];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            self::replaceExisting($userId, $keys, $warnings);
            $listIds = Database::fetchAll('SELECT id FROM shopping_lists WHERE user_id = ?', [$userId]);
            foreach ($listIds as $row) {
                Database::execute('DELETE FROM shopping_items WHERE list_id = ?', [(int) $row['id']]);
            }
            Database::execute('DELETE FROM shopping_lists WHERE user_id = ?', [$userId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::$createdFiles = [];
            self::$retiredFiles = [];
            throw $e;
        }
        foreach (self::$retiredFiles as $path) {
            self::unlinkUpload($path);
        }
        self::$createdFiles = [];
        self::$retiredFiles = [];

        return [
            'cleared' => $keys,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<string, mixed> $document
     * @param list<string> $keys
     * @return array{imported: array<string, int>, created: array<string, int>, warnings: list<string>}
     */
    public static function import(int $userId, array $document, array $keys, string $mode): array
    {
        $keys = array_values(array_filter(
            self::knownKeys($keys),
            static fn (string $key): bool => array_key_exists($key, $document)
        ));
        if ($keys === []) {
            throw new \RuntimeException('Seleziona almeno una sezione presente nel file.');
        }
        if (!in_array($mode, ['add', 'replace'], true)) {
            throw new \RuntimeException('Scegli se aggiungere o sostituire i dati.');
        }
        if (Database::fetch('SELECT id FROM users WHERE id = ?', [$userId]) === null) {
            throw new \RuntimeException('Account non trovato.');
        }

        self::$createdFiles = [];
        self::$retiredFiles = [];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $result = self::apply($userId, $document, $keys, $mode);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach (self::$createdFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            self::$createdFiles = [];
            self::$retiredFiles = [];
            throw $e;
        }
        foreach (self::$retiredFiles as $path) {
            self::unlinkUpload($path);
        }
        self::$createdFiles = [];
        self::$retiredFiles = [];

        return $result;
    }

    /**
     * @param array<string, mixed> $document
     * @param list<string> $keys
     * @return array{imported: array<string, int>, created: array<string, int>, warnings: list<string>}
     */
    private static function apply(int $userId, array $document, array $keys, string $mode): array
    {
        $warnings = [];
        $imported = [];
        $created = ['accounts' => 0, 'categories' => 0];
        $me = Database::fetch('SELECT email FROM users WHERE id = ?', [$userId]);
        $ownerEmail = strtolower(trim((string) ($document['profile']['email'] ?? '')));
        if ($ownerEmail === '') {
            $ownerEmail = strtolower((string) ($me['email'] ?? ''));
        }

        if ($mode === 'replace') {
            self::replaceExisting($userId, $keys, $warnings);
        }

        /** @var array<int, int> $accountMap */
        $accountMap = [];
        /** @var array<int, int> $categoryMap */
        $categoryMap = [];
        /** @var array<string, int>|null $emailMap */
        $emailMap = null;
        $emails = static function () use ($userId, &$emailMap): array {
            if ($emailMap === null) {
                $emailMap = [];
                foreach (Household::members($userId) as $member) {
                    $emailMap[strtolower((string) $member['email'])] = (int) $member['id'];
                }
            }

            return $emailMap;
        };

        if (in_array('profile', $keys, true)) {
            $imported['profile'] = self::importProfile($userId, is_array($document['profile'] ?? null) ? $document['profile'] : [], $warnings);
        }
        if (in_array('accounts', $keys, true)) {
            $imported['accounts'] = self::importAccounts($userId, self::rows($document['accounts'] ?? []), $accountMap, $warnings);
        }
        if (in_array('categories', $keys, true)) {
            $imported['categories'] = self::importCategories($userId, self::rows($document['categories'] ?? []), $categoryMap, $warnings);
        }
        if (in_array('transactions', $keys, true)) {
            $imported['transactions'] = self::importTransactions(
                $userId,
                self::rows($document['transactions'] ?? []),
                $accountMap,
                $categoryMap,
                $emails(),
                $created,
                $warnings
            );
        }
        if (in_array('budgets', $keys, true)) {
            $imported['budgets'] = self::importBudgets(
                $userId,
                self::rows($document['budgets'] ?? []),
                $categoryMap,
                $created,
                $warnings
            );
        }
        if (in_array('events', $keys, true)) {
            $imported['events'] = self::importEvents($userId, self::rows($document['events'] ?? []), $emails(), $ownerEmail, $warnings);
        }
        if (in_array('deadlines', $keys, true)) {
            $imported['deadlines'] = self::importDeadlines($userId, self::rows($document['deadlines'] ?? []), $emails(), $ownerEmail, $warnings);
        }
        if (in_array('contacts', $keys, true)) {
            $imported['contacts'] = self::importContacts($userId, self::rows($document['contacts'] ?? []), $emails(), $ownerEmail, $warnings);
        }
        if (in_array('work_reports', $keys, true)) {
            $imported['work_reports'] = self::importWorkReports($userId, self::rows($document['work_reports'] ?? []), $warnings);
        }
        if (in_array('documents', $keys, true)) {
            $imported['documents'] = self::importAssets($userId, 'document', self::rows($document['documents'] ?? []), $emails(), $warnings);
        }
        if (in_array('files', $keys, true)) {
            $imported['files'] = self::importAssets($userId, 'file', self::rows($document['files'] ?? []), $emails(), $warnings);
        }
        if (in_array('warehouse', $keys, true)) {
            $imported['warehouse'] = self::importWarehouse($userId, self::rows($document['warehouse'] ?? []), $warnings);
        }

        return [
            'imported' => $imported,
            'created' => array_filter($created, static fn (int $count): bool => $count > 0),
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<string> $keys
     * @param list<string> $warnings
     */
    private static function replaceExisting(int $userId, array $keys, array &$warnings): void
    {
        $transactions = in_array('transactions', $keys, true);
        $accounts = in_array('accounts', $keys, true);
        $categories = in_array('categories', $keys, true);
        $budgets = in_array('budgets', $keys, true);

        if ($transactions || $accounts) {
            \App\Models\Transaction::deleteAttachmentsForUser($userId);
            $removed = Database::execute('DELETE FROM transactions WHERE user_id = ?', [$userId]);
            if ($accounts && !$transactions && $removed > 0) {
                $warnings[] = 'Sostituendo i conti sono stati cancellati anche ' . $removed . ' movimenti collegati.';
            }
        }
        if ($budgets) {
            Database::execute('DELETE FROM budgets WHERE user_id = ?', [$userId]);
        } elseif ($categories) {
            $removed = Database::execute('DELETE FROM budgets WHERE user_id = ?', [$userId]);
            if ($removed > 0) {
                $warnings[] = 'Sostituendo le categorie sono stati cancellati ' . $removed . ' budget collegati.';
            }
        }
        if ($categories && !$transactions && !$accounts) {
            $cleared = Database::execute('UPDATE transactions SET category_id = NULL WHERE user_id = ? AND category_id IS NOT NULL', [$userId]);
            if ($cleared > 0) {
                $warnings[] = 'I movimenti rimasti non hanno più la categoria, perché le categorie sono state sostituite.';
            }
        }
        if ($accounts) {
            Database::execute('DELETE FROM accounts WHERE user_id = ?', [$userId]);
        }
        if ($categories) {
            Database::execute('DELETE FROM categories WHERE user_id = ?', [$userId]);
        }
        if (in_array('events', $keys, true)) {
            \App\Models\Event::deleteAttachmentsForUser($userId);
            Database::execute('DELETE FROM events WHERE user_id = ?', [$userId]);
        }
        if (in_array('deadlines', $keys, true)) {
            \App\Models\Deadline::deleteAttachmentsForUser($userId);
            Database::execute('DELETE FROM deadlines WHERE user_id = ?', [$userId]);
        }
        if (in_array('transactions', $keys, true) && Database::tableExists('accounting_ledgers')) {
            \App\Models\AccountingLedger::deleteAttachmentsForUser($userId);
            Database::execute('DELETE FROM accounting_ledgers WHERE user_id = ?', [$userId]);
        }
        if (in_array('contacts', $keys, true)) {
            $ids = Database::fetchAll('SELECT id FROM contacts WHERE user_id = ?', [$userId]);
            foreach ($ids as $row) {
                Database::execute('DELETE FROM contact_notes WHERE contact_id = ?', [(int) $row['id']]);
            }
            Database::execute('DELETE FROM contacts WHERE user_id = ?', [$userId]);
        }
        if (in_array('work_reports', $keys, true)) {
            \App\Models\WorkReport::deleteAttachmentsForUser($userId);
            Database::execute('DELETE FROM work_reports WHERE user_id = ?', [$userId]);
        }
        if (in_array('documents', $keys, true)) {
            self::deleteAssets($userId, 'document');
        }
        if (in_array('files', $keys, true)) {
            self::deleteAssets($userId, 'file');
        }
        if (in_array('warehouse', $keys, true)) {
            self::replaceWarehouse($userId, $warnings);
        }
    }

    /** @param array<string, mixed> $user */
    private static function exportProfile(array $user): array
    {
        return [
            'name' => (string) $user['name'],
            'email' => strtolower((string) $user['email']),
            'newsletter_opt_in' => (int) $user['newsletter_opt_in'] === 1 ? 1 : 0,
            'newsletter_opt_in_at' => $user['newsletter_opt_in_at'] !== null ? (string) $user['newsletter_opt_in_at'] : null,
            'share_balance' => (int) $user['share_balance'] === 1 ? 1 : 0,
            'show_balance' => (int) ($user['show_balance'] ?? 1) === 1 ? 1 : 0,
            'piggy_enabled' => (int) ($user['piggy_enabled'] ?? 0) === 1 ? 1 : 0,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function exportAccounts(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT id, name, type, currency, opening_balance, balance_adjustment, color, is_archived, created_at, updated_at
             FROM accounts WHERE user_id = ? ORDER BY id ASC',
            [$userId]
        );

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'currency' => (string) $row['currency'],
                'opening_balance' => (float) $row['opening_balance'],
                'balance_adjustment' => (float) $row['balance_adjustment'],
                'color' => (string) $row['color'],
                'is_archived' => (int) $row['is_archived'] === 1 ? 1 : 0,
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            ];
        }, $rows);
    }

    /** @return list<array<string, mixed>> */
    private static function exportCategories(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT id, name, type, color, created_at, updated_at FROM categories WHERE user_id = ? ORDER BY id ASC',
            [$userId]
        );

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'color' => (string) $row['color'],
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            ];
        }, $rows);
    }

    /** @return list<array<string, mixed>> */
    private static function exportTransactions(int $userId): array
    {
        return Database::fetchAll(
            'SELECT t.id, t.account_id, t.category_id, t.type, t.amount, t.description, t.payment_method,
                    t.hide_from_family, t.to_cash, t.occurred_on, t.created_at, t.updated_at,
                    a.name AS account_name, a.type AS account_type, a.currency AS account_currency,
                    c.name AS category_name, c.type AS category_type,
                    tu.email AS transfer_to_email, ta.name AS transfer_to_account_name
             FROM transactions t
             LEFT JOIN accounts a ON a.id = t.account_id AND a.user_id = t.user_id
             LEFT JOIN categories c ON c.id = t.category_id AND c.user_id = t.user_id
             LEFT JOIN users tu ON tu.id = t.transfer_to_user_id
             LEFT JOIN accounts ta ON ta.id = t.transfer_to_account_id
             WHERE t.user_id = ?
             ORDER BY t.id ASC',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function exportBudgets(int $userId): array
    {
        return Database::fetchAll(
            'SELECT b.id, b.category_id, b.amount, b.period, b.year, b.month, b.created_at, b.updated_at,
                    c.name AS category_name, c.type AS category_type
             FROM budgets b
             LEFT JOIN categories c ON c.id = b.category_id AND c.user_id = b.user_id
             WHERE b.user_id = ?
             ORDER BY b.id ASC',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function exportEvents(int $userId): array
    {
        return Database::fetchAll(
            'SELECT e.id, e.title, e.description, e.location, e.start_at, e.end_at, e.all_day, e.color,
                    e.shared_with_family, e.remind_before_minutes, e.remind_from, e.remind_to, e.remind_all_day,
                    e.cost_center, e.url, e.is_active, e.created_at, e.updated_at,
                    iu.email AS interested_email
             FROM events e
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id = ?
             ORDER BY e.id ASC',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function exportDeadlines(int $userId): array
    {
        return Database::fetchAll(
            'SELECT d.id, d.title, d.description, d.due_on, d.amount, d.color, d.is_active, d.alert_muted,
                    d.shared_with_family, d.remind_before_minutes, d.remind_from, d.remind_to, d.remind_all_day,
                    d.payment_method, d.installment_number,
                    d.installment_total, d.installment_group_id, d.recipient, d.recipient_type, d.cost_center, d.url, d.payer_mode, d.payer_other,
                    d.is_completed, d.prevent_auto_complete, d.is_archived, d.archived_at, d.created_at, d.updated_at,
                    pu.email AS payer_email
             FROM deadlines d
             LEFT JOIN users pu ON pu.id = d.payer_user_id
             WHERE d.user_id = ?
             ORDER BY d.id ASC',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function exportContacts(int $userId): array
    {
        $contacts = Database::fetchAll(
            'SELECT c.id, c.first_name, c.last_name, c.name_title, c.middle_name, c.company, c.display_as,
                    c.file_as_mode, c.job_title, c.photo_path, c.address, c.address_type, c.is_mailing_address,
                    c.phone, c.phone_other, c.phone_business, c.phone_home, c.phone_business_fax, c.phone_mobile,
                    c.phone_row1_type, c.phone_row2_type, c.phone_row3_type, c.phone_row4_type,
                    c.email, c.email2, c.email3, c.email_display, c.pec, c.website, c.im_address,
                    c.notes, c.birth_date, c.latitude, c.longitude,
                    c.shared_with_family, c.created_at, c.updated_at, lu.email AS linked_email
             FROM contacts c
             LEFT JOIN users lu ON lu.id = c.linked_user_id
             WHERE c.user_id = ?
             ORDER BY c.id ASC',
            [$userId]
        );
        $notes = Database::fetchAll(
            'SELECT n.contact_id, n.body, n.created_at, n.updated_at, u.email AS author_email
             FROM contact_notes n
             JOIN contacts c ON c.id = n.contact_id
             LEFT JOIN users u ON u.id = n.user_id
             WHERE c.user_id = ?
             ORDER BY n.id ASC',
            [$userId]
        );
        $byContact = [];
        foreach ($notes as $note) {
            $byContact[(int) $note['contact_id']][] = [
                'body' => (string) $note['body'],
                'author_email' => strtolower((string) ($note['author_email'] ?? '')),
                'created_at' => (string) $note['created_at'],
                'updated_at' => (string) $note['updated_at'],
            ];
        }
        foreach ($contacts as &$contact) {
            $contact['id'] = (int) $contact['id'];
            $contact['note_entries'] = $byContact[(int) $contact['id']] ?? [];
            if ($contact['linked_email'] !== null) {
                $contact['linked_email'] = strtolower((string) $contact['linked_email']);
            }
        }
        unset($contact);

        return $contacts;
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    private static function exportFamilyPlanProfile(array $user): array
    {
        return [
            'name' => (string) $user['name'],
            'newsletter_opt_in' => (int) $user['newsletter_opt_in'] === 1 ? 1 : 0,
            'share_balance' => (int) $user['share_balance'] === 1 ? 1 : 0,
            'show_balance' => (int) ($user['show_balance'] ?? 1) === 1 ? 1 : 0,
            'piggy_enabled' => (int) ($user['piggy_enabled'] ?? 0) === 1 ? 1 : 0,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanAccounts(int $userId): array
    {
        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'currency' => (string) $row['currency'],
                'opening_balance' => (float) $row['opening_balance'],
                'balance_adjustment' => (float) $row['balance_adjustment'],
                'color' => (string) $row['color'],
                'is_archived' => (int) $row['is_archived'] === 1 ? 1 : 0,
            ];
        }, self::exportAccounts($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanCategories(int $userId): array
    {
        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'color' => (string) $row['color'],
            ];
        }, self::exportCategories($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanBudgets(int $userId): array
    {
        return array_map(static function (array $row): array {
            return [
                'category_id' => $row['category_id'] !== null && $row['category_id'] !== ''
                    ? (int) $row['category_id']
                    : null,
                'amount' => (float) $row['amount'],
                'period' => (string) ($row['period'] ?? 'monthly'),
                'year' => (int) ($row['year'] ?? date('Y')),
                'month' => $row['month'] !== null && $row['month'] !== '' ? (int) $row['month'] : null,
            ];
        }, self::exportBudgets($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanTransactions(int $userId): array
    {
        return array_map(static function (array $row): array {
            $type = (string) ($row['type'] ?? '');
            if ($type === 'savings') {
                $type = 'piggy_in';
            } elseif ($type === 'withdrawal') {
                $type = 'piggy_out';
            }

            return [
                'account_id' => (int) ($row['account_id'] ?? 0),
                'category_id' => $row['category_id'] !== null && $row['category_id'] !== ''
                    ? (int) $row['category_id']
                    : null,
                'member_id' => null,
                'type' => $type,
                'amount' => (float) ($row['amount'] ?? 0),
                'description' => (string) ($row['description'] ?? ''),
                'payment_method' => (string) ($row['payment_method'] ?? ''),
                'occurred_on' => (string) ($row['occurred_on'] ?? ''),
                'hide_from_family' => (int) ($row['hide_from_family'] ?? 0) === 1 ? 1 : 0,
                'to_cash' => (int) ($row['to_cash'] ?? 0) === 1 ? 1 : 0,
            ];
        }, self::exportTransactions($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanEvents(int $userId, string $ownerEmail): array
    {
        return array_map(static function (array $row) use ($ownerEmail): array {
            $interested = strtolower(trim((string) ($row['interested_email'] ?? '')));

            return [
                'member_id' => null,
                'interested_is_self' => $interested === '' || $interested === $ownerEmail ? 1 : 0,
                'shared_with_family' => (int) ($row['shared_with_family'] ?? 0) === 1 ? 1 : 0,
                'title' => (string) ($row['title'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'location' => (string) ($row['location'] ?? ''),
                'start_at' => (string) ($row['start_at'] ?? ''),
                'end_at' => $row['end_at'] !== null && $row['end_at'] !== '' ? (string) $row['end_at'] : null,
                'all_day' => (int) ($row['all_day'] ?? 0) === 1 ? 1 : 0,
                'color' => (string) ($row['color'] ?? '#1F5C45'),
                'remind_before_minutes' => (int) ($row['remind_before_minutes'] ?? 0),
                'remind_from' => $row['remind_from'] !== null && $row['remind_from'] !== '' ? (string) $row['remind_from'] : null,
                'remind_to' => $row['remind_to'] !== null && $row['remind_to'] !== '' ? (string) $row['remind_to'] : null,
                'remind_all_day' => (int) ($row['remind_all_day'] ?? 1) === 1 ? 1 : 0,
                'cost_center' => (string) ($row['cost_center'] ?? ''),
                'url' => (string) ($row['url'] ?? ''),
                'is_active' => (int) ($row['is_active'] ?? 1) === 1 ? 1 : 0,
            ];
        }, self::exportEvents($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanDeadlines(int $userId, string $ownerEmail): array
    {
        return array_map(static function (array $row) use ($ownerEmail): array {
            $payerEmail = strtolower(trim((string) ($row['payer_email'] ?? '')));
            $payerIsSelf = $payerEmail === '' || $payerEmail === $ownerEmail ? 1 : 0;
            $payerMode = (string) ($row['payer_mode'] ?? 'self');
            if (!in_array($payerMode, ['self', 'member', 'other'], true)) {
                $payerMode = 'self';
            }
            if ($payerMode === 'member') {
                $payerMode = $payerIsSelf === 1 ? 'self' : 'other';
            }
            $payerOther = (string) ($row['payer_other'] ?? '');
            if ($payerMode === 'other' && $payerOther === '' && $payerEmail !== '' && $payerEmail !== $ownerEmail) {
                $payerOther = $payerEmail;
            }

            return [
                'title' => (string) ($row['title'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'due_on' => (string) ($row['due_on'] ?? ''),
                'amount' => $row['amount'] !== null && $row['amount'] !== '' ? (float) $row['amount'] : null,
                'color' => (string) ($row['color'] ?? '#C45C26'),
                'is_active' => (int) ($row['is_active'] ?? 1) === 1 ? 1 : 0,
                'alert_muted' => (int) ($row['alert_muted'] ?? 0) === 1 ? 1 : 0,
                'shared_with_family' => (int) ($row['shared_with_family'] ?? 0) === 1 ? 1 : 0,
                'remind_before_minutes' => (int) ($row['remind_before_minutes'] ?? 0),
                'remind_from' => $row['remind_from'] !== null && $row['remind_from'] !== '' ? (string) $row['remind_from'] : null,
                'remind_to' => $row['remind_to'] !== null && $row['remind_to'] !== '' ? (string) $row['remind_to'] : null,
                'remind_all_day' => (int) ($row['remind_all_day'] ?? 1) === 1 ? 1 : 0,
                'payment_method' => (string) ($row['payment_method'] ?? ''),
                'installment_number' => $row['installment_number'] !== null && $row['installment_number'] !== ''
                    ? (int) $row['installment_number']
                    : null,
                'installment_total' => $row['installment_total'] !== null && $row['installment_total'] !== ''
                    ? (int) $row['installment_total']
                    : null,
                'installment_group' => (string) ($row['installment_group_id'] ?? ''),
                'recipient' => (string) ($row['recipient'] ?? ''),
                'recipient_type' => (string) ($row['recipient_type'] ?? ''),
                'cost_center' => (string) ($row['cost_center'] ?? ''),
                'url' => (string) ($row['url'] ?? ''),
                'is_archived' => (int) ($row['is_archived'] ?? 0) === 1 ? 1 : 0,
                'archived_at' => $row['archived_at'] !== null && $row['archived_at'] !== '' ? (string) $row['archived_at'] : null,
                'payer_mode' => $payerMode,
                'payer_is_self' => $payerIsSelf,
                'payer_other' => $payerOther,
                'is_completed' => (int) ($row['is_completed'] ?? 0) === 1 ? 1 : 0,
                'prevent_auto_complete' => (int) ($row['prevent_auto_complete'] ?? 0) === 1 ? 1 : 0,
            ];
        }, self::exportDeadlines($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportFamilyPlanContacts(int $userId): array
    {
        return array_map(static function (array $row): array {
            $notes = $row['note_entries'] ?? [];
            $thread = [];
            if (is_array($notes)) {
                foreach ($notes as $note) {
                    if (!is_array($note)) {
                        continue;
                    }
                    $thread[] = [
                        'body' => (string) ($note['body'] ?? ''),
                        'created_at' => (string) ($note['created_at'] ?? ''),
                    ];
                }
            }

            return [
                'first_name' => (string) ($row['first_name'] ?? ''),
                'last_name' => (string) ($row['last_name'] ?? ''),
                'company' => (string) ($row['company'] ?? ''),
                'display_as' => (string) ($row['display_as'] ?? ''),
                'job_title' => (string) ($row['job_title'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'phone_other' => (string) ($row['phone_other'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'pec' => (string) ($row['pec'] ?? ''),
                'notes' => (string) ($row['notes'] ?? ''),
                'latitude' => $row['latitude'] !== null && $row['latitude'] !== '' ? (float) $row['latitude'] : null,
                'longitude' => $row['longitude'] !== null && $row['longitude'] !== '' ? (float) $row['longitude'] : null,
                'shared_with_family' => (int) ($row['shared_with_family'] ?? 0) === 1 ? 1 : 0,
                'thread_notes' => $thread,
            ];
        }, self::exportContacts($userId));
    }

    /** @return list<array<string, mixed>> */
    private static function exportWorkReports(int $userId): array
    {
        $rows = Database::fetchAll('SELECT * FROM work_reports WHERE user_id = ? ORDER BY id ASC', [$userId]);
        $out = [];
        foreach ($rows as $row) {
            unset($row['user_id']);
            $row['id'] = (int) $row['id'];
            foreach (['personnel_json', 'equipment_json', 'materials_json', 'subcontractors_json'] as $column) {
                $decoded = json_decode((string) ($row[$column] ?? '[]'), true);
                $row[$column] = is_array($decoded) ? $decoded : [];
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<string> $notes
     * @return list<array<string, mixed>>
     */
    private static function exportAssets(int $userId, string $kind, int &$budget, array &$notes): array
    {
        $rows = Database::fetchAll(
            'SELECT id, title, original_name, path, mime, size_bytes, share_mode,
                    supplier, category, cost_center, description, invoice_number, document_date, currency,
                    created_at, updated_at
             FROM company_assets WHERE user_id = ? AND kind = ? ORDER BY id ASC',
            [$userId, $kind]
        );
        $shares = Database::fetchAll(
            'SELECT s.asset_id, u.email
             FROM company_asset_shares s
             JOIN company_assets a ON a.id = s.asset_id
             JOIN users u ON u.id = s.user_id
             WHERE a.user_id = ? AND a.kind = ?
             ORDER BY s.id ASC',
            [$userId, $kind]
        );
        $byAsset = [];
        foreach ($shares as $share) {
            $byAsset[(int) $share['asset_id']][] = strtolower((string) $share['email']);
        }
        $label = $kind === 'document' ? 'Documento' : 'File';
        $out = [];
        foreach ($rows as $row) {
            $item = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'original_name' => (string) $row['original_name'],
                'mime' => (string) $row['mime'],
                'size_bytes' => (int) $row['size_bytes'],
                'share_mode' => (string) $row['share_mode'],
                'supplier' => (string) ($row['supplier'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
                'cost_center' => (string) ($row['cost_center'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'invoice_number' => (string) ($row['invoice_number'] ?? ''),
                'document_date' => $row['document_date'] !== null && $row['document_date'] !== ''
                    ? (string) $row['document_date']
                    : null,
                'currency' => (string) ($row['currency'] ?? 'EUR'),
                'share_emails' => $byAsset[(int) $row['id']] ?? [],
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            ];
            $stored = self::readOwnedFile((string) $row['path'], $budget);
            if ($stored['content'] !== null) {
                $item['content_base64'] = $stored['content'];
            } else {
                $title = trim((string) $row['title']) !== '' ? (string) $row['title'] : (string) $row['original_name'];
                $notes[] = $label . ' «' . self::clip($title, 80) . '»: ' . ($stored['reason'] ?? 'contenuto non incluso.');
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $profile
     * @param list<string> $warnings
     */
    private static function importProfile(int $userId, array $profile, array &$warnings): int
    {
        $current = Database::fetch('SELECT email, newsletter_opt_in FROM users WHERE id = ?', [$userId]);
        if ($current === null) {
            throw new \RuntimeException('Account non trovato.');
        }
        $payload = [
            'newsletter_opt_in' => self::flag($profile['newsletter_opt_in'] ?? 0),
            'share_balance' => self::flag($profile['share_balance'] ?? 0),
            'show_balance' => self::flag($profile['show_balance'] ?? 1),
            'piggy_enabled' => self::flag($profile['piggy_enabled'] ?? 0),
        ];
        $name = self::clip($profile['name'] ?? '', 80);
        if ($name !== '') {
            $payload['name'] = $name;
        }
        $email = strtolower(self::clip($profile['email'] ?? '', 160));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $taken = User::findByEmail($email);
            if ($taken !== null && (int) $taken['id'] !== $userId) {
                $warnings[] = 'L’email del file è già usata da un altro account: è rimasta quella attuale.';
            } else {
                $payload['email'] = $email;
            }
        }
        if ($payload['newsletter_opt_in'] === 1) {
            $stamp = self::dateTime($profile['newsletter_opt_in_at'] ?? null, false);
            if ($stamp === null && (int) $current['newsletter_opt_in'] !== 1) {
                $stamp = date('Y-m-d H:i:s');
            }
            if ($stamp !== null) {
                $payload['newsletter_opt_in_at'] = $stamp;
            }
        } else {
            $payload['newsletter_opt_in_at'] = null;
        }
        User::updateById($userId, $payload);

        return 1;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<int, int> $map
     * @param list<string> $warnings
     */
    private static function importAccounts(int $userId, array $rows, array &$map, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $clean = self::accountPayload($row);
            if ($clean === null) {
                $skipped++;
                continue;
            }
            $id = self::insertRow('accounts', $clean + ['user_id' => $userId]);
            $exportId = (int) ($row['id'] ?? 0);
            if ($exportId > 0) {
                $map[$exportId] = $id;
            }
            $count++;
        }
        self::warnSkipped($warnings, 'Conti', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<int, int> $map
     * @param list<string> $warnings
     */
    private static function importCategories(int $userId, array $rows, array &$map, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $clean = self::categoryPayload($row);
            if ($clean === null) {
                $skipped++;
                continue;
            }
            $id = self::insertRow('categories', $clean + ['user_id' => $userId]);
            $exportId = (int) ($row['id'] ?? 0);
            if ($exportId > 0) {
                $map[$exportId] = $id;
            }
            $count++;
        }
        self::warnSkipped($warnings, 'Categorie', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<int, int> $accountMap
     * @param array<int, int> $categoryMap
     * @param array<string, int> $emailMap
     * @param array<string, int> $created
     * @param list<string> $warnings
     */
    private static function importTransactions(
        int $userId,
        array $rows,
        array &$accountMap,
        array &$categoryMap,
        array $emailMap,
        array &$created,
        array &$warnings
    ): int {
        $count = 0;
        $skipped = 0;
        $unlinked = 0;
        foreach ($rows as $row) {
            $type = (string) ($row['type'] ?? '');
            if (!in_array($type, ['income', 'expense', 'transfer', 'savings', 'withdrawal'], true)) {
                $skipped++;
                continue;
            }
            $occurred = self::dateTime($row['occurred_on'] ?? null, true);
            $amount = self::money($row['amount'] ?? null);
            if ($occurred === null || $amount === null) {
                $skipped++;
                continue;
            }
            $toCash = $type === 'withdrawal' && self::flag($row['to_cash'] ?? 0) === 1;
            $accountId = 0;
            if (!$toCash) {
                $accountId = self::resolveAccount($userId, $row, $accountMap, $created);
                if ($accountId < 1) {
                    $skipped++;
                    continue;
                }
            }
            $categoryId = null;
            if (!in_array($type, ['transfer', 'withdrawal'], true)) {
                $categoryId = self::resolveCategory($userId, $row, $categoryMap, $created);
            }
            $toUser = null;
            $toAccount = null;
            if ($type === 'transfer') {
                $email = strtolower(self::clip($row['transfer_to_email'] ?? '', 160));
                $target = $emailMap[$email] ?? 0;
                $accountName = self::clip($row['transfer_to_account_name'] ?? '', 80);
                if ($target > 0 && $target !== $userId && $accountName !== '') {
                    $dest = Database::fetch(
                        'SELECT id FROM accounts WHERE user_id = ? AND name = ? ORDER BY id ASC LIMIT 1',
                        [$target, $accountName]
                    );
                    if ($dest !== null) {
                        $toUser = $target;
                        $toAccount = (int) $dest['id'];
                    }
                }
                if ($toUser === null) {
                    $unlinked++;
                }
            }
            $method = (string) ($row['payment_method'] ?? '');
            if (!array_key_exists($method, payment_methods())) {
                $method = '';
            }
            self::insertRow('transactions', [
                'user_id' => $userId,
                'account_id' => $accountId,
                'category_id' => $categoryId,
                'member_id' => null,
                'type' => $type,
                'transfer_to_user_id' => $toUser,
                'transfer_to_account_id' => $toAccount,
                'amount' => $amount,
                'description' => self::clip($row['description'] ?? '', 4000),
                'payment_method' => $method,
                'hide_from_family' => self::flag($row['hide_from_family'] ?? 0),
                'to_cash' => $toCash ? 1 : 0,
                'occurred_on' => $occurred,
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $count++;
        }
        self::warnSkipped($warnings, 'Prima nota', $skipped);
        if ($unlinked > 0) {
            $warnings[] = $unlinked . ' trasferimenti sono stati importati senza il conto di destinazione: quel componente non è in azienda o il conto non c’è più.';
        }

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<int, int> $categoryMap
     * @param array<string, int> $created
     * @param list<string> $warnings
     */
    private static function importBudgets(int $userId, array $rows, array &$categoryMap, array &$created, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $amount = self::money($row['amount'] ?? null);
            $year = (int) ($row['year'] ?? 0);
            $period = (string) ($row['period'] ?? 'monthly');
            if (!in_array($period, ['monthly', 'yearly'], true)) {
                $period = 'monthly';
            }
            if ($amount === null || $year < 1970 || $year > 2100) {
                $skipped++;
                continue;
            }
            $categoryId = self::resolveCategory($userId, $row, $categoryMap, $created);
            if ($categoryId === null) {
                $skipped++;
                continue;
            }
            $month = null;
            if ($period === 'monthly') {
                $month = (int) ($row['month'] ?? 0);
                if ($month < 1 || $month > 12) {
                    $skipped++;
                    continue;
                }
            }
            self::insertRow('budgets', [
                'user_id' => $userId,
                'category_id' => $categoryId,
                'amount' => $amount,
                'period' => $period,
                'year' => $year,
                'month' => $month,
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $count++;
        }
        self::warnSkipped($warnings, 'Budget', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, int> $emailMap
     * @param list<string> $warnings
     */
    private static function importEvents(int $userId, array $rows, array $emailMap, string $ownerEmail, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $title = self::clip($row['title'] ?? '', \App\Models\Event::TITLE_MAX);
            $start = self::dateTime($row['start_at'] ?? null, false);
            if ($title === '' || $start === null) {
                $skipped++;
                continue;
            }
            $interested = self::resolvePerson(self::clip($row['interested_email'] ?? '', 160), $userId, $emailMap, $ownerEmail);
            $remindMinutes = remind_before_normalize($row['remind_before_minutes'] ?? 0);
            $remindAllDay = self::flag($row['remind_all_day'] ?? 1);
            $remindFrom = null;
            $remindTo = null;
            if ($remindMinutes === remind_before_range_minutes()) {
                $remindFrom = remind_datetime_normalize($row['remind_from'] ?? '', $remindAllDay === 1, false);
                $remindTo = remind_datetime_normalize($row['remind_to'] ?? '', $remindAllDay === 1, true);
                if ($remindFrom === null || $remindTo === null) {
                    $remindMinutes = 0;
                    $remindFrom = null;
                    $remindTo = null;
                }
            }
            self::insertRow('events', [
                'user_id' => $userId,
                'member_id' => null,
                'title' => $title,
                'description' => self::clip($row['description'] ?? '', 4000),
                'location' => self::clip($row['location'] ?? '', 200),
                'start_at' => $start,
                'end_at' => self::dateTime($row['end_at'] ?? null, false),
                'all_day' => self::flag($row['all_day'] ?? 0),
                'color' => self::color($row['color'] ?? null, '#1F5C45'),
                'interested_user_id' => $interested,
                'shared_with_family' => self::flag($row['shared_with_family'] ?? 0),
                'remind_before_minutes' => $remindMinutes,
                'remind_from' => $remindFrom,
                'remind_to' => $remindTo,
                'remind_all_day' => $remindAllDay,
                'cost_center' => self::clip($row['cost_center'] ?? '', 120),
                'url' => (static function (mixed $raw): string {
                    $normalized = normalize_optional_http_url((string) $raw);

                    return is_string($normalized) ? $normalized : '';
                })($row['url'] ?? ''),
                'is_active' => array_key_exists('is_active', $row) ? self::flag($row['is_active']) : 1,
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $count++;
        }
        self::warnSkipped($warnings, 'Calendario', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, int> $emailMap
     * @param list<string> $warnings
     */
    private static function importDeadlines(int $userId, array $rows, array $emailMap, string $ownerEmail, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        $groups = [];
        foreach ($rows as $row) {
            $title = self::clip($row['title'] ?? '', 200);
            $due = self::dateTime($row['due_on'] ?? null, true);
            if ($title === '' || $due === null) {
                $skipped++;
                continue;
            }
            $mode = (string) ($row['payer_mode'] ?? 'self');
            if (!in_array($mode, ['self', 'member', 'other'], true)) {
                $mode = 'self';
            }
            $payerId = $userId;
            $payerOther = '';
            if ($mode === 'other') {
                $payerId = null;
                $payerOther = self::clip($row['payer_other'] ?? '', 160);
            } elseif ($mode === 'member') {
                $payerId = self::resolvePerson(self::clip($row['payer_email'] ?? '', 160), $userId, $emailMap, $ownerEmail);
                if ($payerId === null) {
                    $mode = 'other';
                    $payerOther = self::clip($row['payer_email'] ?? 'Componente non più in azienda', 160);
                } elseif ($payerId === $userId) {
                    $mode = 'self';
                }
            }
            $method = (string) ($row['payment_method'] ?? '');
            if (!array_key_exists($method, payment_methods())) {
                $method = '';
            }
            $group = self::clip($row['installment_group_id'] ?? '', 64);
            if ($group !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $group) === 1) {
                $groups[$group] ??= bin2hex(random_bytes(8));
                $group = $groups[$group];
            } else {
                $group = '';
            }
            $number = self::positiveInt($row['installment_number'] ?? null);
            $total = self::positiveInt($row['installment_total'] ?? null);
            $amount = null;
            if (array_key_exists('amount', $row) && $row['amount'] !== null && $row['amount'] !== '') {
                $amount = self::money($row['amount']);
            }
            $remindMinutes = remind_before_normalize($row['remind_before_minutes'] ?? 0);
            $remindAllDay = self::flag($row['remind_all_day'] ?? 1);
            $remindFrom = null;
            $remindTo = null;
            if ($remindMinutes === remind_before_range_minutes()) {
                $remindFrom = remind_datetime_normalize($row['remind_from'] ?? '', $remindAllDay === 1, false);
                $remindTo = remind_datetime_normalize($row['remind_to'] ?? '', $remindAllDay === 1, true);
                if ($remindFrom === null || $remindTo === null) {
                    $remindMinutes = 0;
                    $remindFrom = null;
                    $remindTo = null;
                }
            }
            self::insertRow('deadlines', [
                'user_id' => $userId,
                'title' => $title,
                'description' => self::clip($row['description'] ?? '', 4000),
                'due_on' => $due,
                'amount' => $amount,
                'color' => self::color($row['color'] ?? null, '#C45C26'),
                'is_active' => self::flag($row['is_active'] ?? 1),
                'alert_muted' => self::flag($row['alert_muted'] ?? 0),
                'shared_with_family' => self::flag($row['shared_with_family'] ?? 0),
                'remind_before_minutes' => $remindMinutes,
                'remind_from' => $remindFrom,
                'remind_to' => $remindTo,
                'remind_all_day' => $remindAllDay,
                'payment_method' => $method,
                'installment_number' => $number,
                'installment_total' => $total,
                'installment_group_id' => $group,
                'recipient' => self::clip($row['recipient'] ?? '', 160),
                'recipient_type' => array_key_exists((string) ($row['recipient_type'] ?? ''), deadline_recipient_types())
                    ? (string) $row['recipient_type']
                    : '',
                'cost_center' => self::clip($row['cost_center'] ?? '', 120),
                'url' => (static function (mixed $raw): string {
                    $normalized = normalize_optional_http_url((string) $raw);

                    return is_string($normalized) ? $normalized : '';
                })($row['url'] ?? ''),
                'payer_mode' => $mode,
                'payer_user_id' => $payerId,
                'payer_other' => $payerOther,
                'is_completed' => self::flag($row['is_completed'] ?? 0),
                'prevent_auto_complete' => self::flag($row['prevent_auto_complete'] ?? 0),
                'is_archived' => self::flag($row['is_archived'] ?? 0),
                'archived_at' => self::dateTime($row['archived_at'] ?? null, false),
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $count++;
        }
        self::warnSkipped($warnings, 'Scadenze', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, int> $emailMap
     * @param list<string> $warnings
     */
    private static function importContacts(int $userId, array $rows, array $emailMap, string $ownerEmail, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        $notesSkipped = 0;
        foreach ($rows as $row) {
            $first = self::clip($row['first_name'] ?? '', 80);
            $last = self::clip($row['last_name'] ?? '', 80);
            $company = self::clip($row['company'] ?? '', 160);
            $display = self::clip($row['display_as'] ?? '', 160);
            if ($first === '' && $last === '' && $company === '' && $display === '') {
                $skipped++;
                continue;
            }
            $linked = self::resolvePerson(self::clip($row['linked_email'] ?? '', 160), $userId, $emailMap, $ownerEmail);
            $lat = self::coordinate($row['latitude'] ?? null, -90, 90);
            $lng = self::coordinate($row['longitude'] ?? null, -180, 180);
            $phoneBusiness = self::clip($row['phone_business'] ?? ($row['phone'] ?? ''), 40);
            $phoneHome = self::clip($row['phone_home'] ?? ($row['phone_other'] ?? ''), 40);
            $email2 = self::clip($row['email2'] ?? ($row['pec'] ?? ''), 160);
            $pec = self::clip($row['pec'] ?? $email2, 160);
            $id = self::insertRow('contacts', [
                'user_id' => $userId,
                'linked_user_id' => $linked,
                'first_name' => $first,
                'last_name' => $last,
                'name_title' => self::clip($row['name_title'] ?? '', 40),
                'middle_name' => self::clip($row['middle_name'] ?? '', 80),
                'company' => $company,
                'display_as' => $display,
                'file_as_mode' => self::clip($row['file_as_mode'] ?? 'last_first', 40) ?: 'last_first',
                'job_title' => self::clip($row['job_title'] ?? '', 120),
                'photo_path' => '',
                'address' => self::clip($row['address'] ?? '', 500),
                'address_type' => self::clip($row['address_type'] ?? 'business', 40) ?: 'business',
                'is_mailing_address' => self::flag($row['is_mailing_address'] ?? 1),
                'phone' => self::clip($row['phone'] ?? $phoneBusiness, 40),
                'phone_other' => self::clip($row['phone_other'] ?? $phoneHome, 40),
                'phone_business' => $phoneBusiness,
                'phone_home' => $phoneHome,
                'phone_business_fax' => self::clip($row['phone_business_fax'] ?? '', 40),
                'phone_mobile' => self::clip($row['phone_mobile'] ?? '', 40),
                'phone_row1_type' => self::clip($row['phone_row1_type'] ?? 'business', 40) ?: 'business',
                'phone_row2_type' => self::clip($row['phone_row2_type'] ?? 'home', 40) ?: 'home',
                'phone_row3_type' => self::clip($row['phone_row3_type'] ?? 'business_fax', 40) ?: 'business_fax',
                'phone_row4_type' => self::clip($row['phone_row4_type'] ?? 'mobile', 40) ?: 'mobile',
                'email' => self::clip($row['email'] ?? '', 160),
                'email2' => $email2,
                'email3' => self::clip($row['email3'] ?? '', 160),
                'email_display' => self::clip($row['email_display'] ?? '', 200),
                'pec' => $pec,
                'website' => self::clip($row['website'] ?? '', 255),
                'im_address' => self::clip($row['im_address'] ?? '', 160),
                'notes' => self::clip(is_scalar($row['notes'] ?? null) ? ($row['notes'] ?? '') : '', 8000),
                'birth_date' => self::dateTime($row['birth_date'] ?? null, true),
                'latitude' => $lat,
                'longitude' => $lng,
                'shared_with_family' => self::flag($row['shared_with_family'] ?? 0),
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $entries = $row['note_entries'] ?? $row['notes'] ?? [];
            foreach (self::rows(is_array($entries) && array_is_list($entries) ? $entries : []) as $note) {
                $body = self::clip($note['body'] ?? '', 2000);
                if ($body === '') {
                    continue;
                }
                $author = self::resolvePerson(self::clip($note['author_email'] ?? '', 160), $userId, $emailMap, $ownerEmail);
                if ($author === null) {
                    $notesSkipped++;
                    continue;
                }
                self::insertRow('contact_notes', [
                    'contact_id' => $id,
                    'user_id' => $author,
                    'body' => $body,
                    'created_at' => self::dateTime($note['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                    'updated_at' => self::dateTime($note['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                ]);
            }
            $count++;
        }
        self::warnSkipped($warnings, 'Rubrica', $skipped);
        if ($notesSkipped > 0) {
            $warnings[] = $notesSkipped . ' note di rubrica non sono state importate: chi le ha scritte non è in questa azienda.';
        }

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $warnings
     */
    private static function importWorkReports(int $userId, array $rows, array &$warnings): int
    {
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $date = self::dateTime($row['report_date'] ?? null, true);
            if ($date === null) {
                $skipped++;
                continue;
            }
            $minutes = (int) ($row['duration_minutes'] ?? 0);
            if ($minutes < 0) {
                $minutes = 0;
            }
            if ($minutes > 100000) {
                $minutes = 100000;
            }
            self::insertRow('work_reports', [
                'user_id' => $userId,
                'report_date' => $date,
                'weather' => self::clip($row['weather'] ?? '', 80),
                'job_number' => self::clip($row['job_number'] ?? '', 80),
                'site_description' => self::clip($row['site_description'] ?? '', 500),
                'client_name' => self::clip($row['client_name'] ?? '', 160),
                'supervisor_name' => self::clip($row['supervisor_name'] ?? '', 160),
                'work_description' => self::clip($row['work_description'] ?? '', 8000),
                'notes' => self::clip($row['notes'] ?? '', 8000),
                'duration_minutes' => $minutes,
                'personnel_json' => self::jsonText($row['personnel_json'] ?? []),
                'equipment_json' => self::jsonText($row['equipment_json'] ?? []),
                'materials_json' => self::jsonText($row['materials_json'] ?? []),
                'subcontractors_json' => self::jsonText($row['subcontractors_json'] ?? []),
                'shared_with_family' => self::flag($row['shared_with_family'] ?? 0),
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            $count++;
        }
        self::warnSkipped($warnings, 'Rapportini', $skipped);

        return $count;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, int> $emailMap
     * @param list<string> $warnings
     */
    private static function importAssets(int $userId, string $kind, array $rows, array $emailMap, array &$warnings): int
    {
        $householdId = Household::ensure($userId);
        $count = 0;
        $skipped = 0;
        $label = $kind === 'document' ? 'Documenti' : 'File';
        foreach ($rows as $row) {
            $stored = self::storeBytes($kind, (string) ($row['original_name'] ?? ''), (string) ($row['content_base64'] ?? ''));
            if ($stored === null) {
                $skipped++;
                continue;
            }
            $mode = (string) ($row['share_mode'] ?? 'private');
            if (!in_array($mode, ['private', 'company', 'selected'], true)) {
                $mode = 'private';
            }
            $shareIds = [];
            if ($mode === 'selected') {
                $emails = $row['share_emails'] ?? [];
                if (is_array($emails)) {
                    foreach ($emails as $email) {
                        $id = $emailMap[strtolower(self::clip($email, 160))] ?? 0;
                        if ($id > 0 && $id !== $userId) {
                            $shareIds[] = $id;
                        }
                    }
                }
                $shareIds = array_values(array_unique($shareIds));
                if ($shareIds === []) {
                    $mode = 'private';
                }
            }
            $title = self::clip($row['title'] ?? '', 200);
            if ($title === '') {
                $title = self::clip(pathinfo($stored['original'], PATHINFO_FILENAME), 200);
            }
            $docDate = self::dateTime($row['document_date'] ?? null, true);
            $currency = strtoupper(self::clip($row['currency'] ?? 'EUR', 8));
            if ($currency === '') {
                $currency = 'EUR';
            }
            $id = self::insertRow('company_assets', [
                'user_id' => $userId,
                'household_id' => $householdId,
                'kind' => $kind,
                'title' => $title !== '' ? $title : 'File',
                'original_name' => $stored['original'],
                'path' => $stored['path'],
                'mime' => $stored['mime'],
                'size_bytes' => $stored['size'],
                'share_mode' => $mode,
                'supplier' => self::clip($row['supplier'] ?? '', 200),
                'category' => self::clip($row['category'] ?? '', 160),
                'cost_center' => self::clip($row['cost_center'] ?? '', 120),
                'description' => self::clip($row['description'] ?? '', 2000),
                'invoice_number' => self::clip($row['invoice_number'] ?? '', 80),
                'document_date' => $docDate,
                'currency' => $currency,
                'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
                'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            ]);
            if ($mode === 'selected') {
                \App\Models\CompanyAsset::replaceShares($id, $shareIds);
            }
            $count++;
        }
        self::warnSkipped($warnings, $label, $skipped);

        return $count;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, int> $map
     * @param array<string, int> $created
     */
    private static function resolveAccount(int $userId, array $row, array &$map, array &$created): int
    {
        $exportId = (int) ($row['account_id'] ?? $row['id'] ?? 0);
        if ($exportId > 0 && isset($map[$exportId])) {
            return $map[$exportId];
        }
        $snapshot = [
            'name' => $row['account_name'] ?? ($row['name'] ?? ''),
            'type' => $row['account_type'] ?? ($row['type'] ?? 'checking'),
            'currency' => $row['account_currency'] ?? ($row['currency'] ?? 'EUR'),
            'opening_balance' => 0,
            'balance_adjustment' => 0,
            'color' => '#1F5C45',
            'is_archived' => 0,
        ];
        $clean = self::accountPayload($snapshot);
        if ($clean === null) {
            return 0;
        }
        $existing = Database::fetch(
            'SELECT id FROM accounts WHERE user_id = ? AND name = ? AND type = ? ORDER BY id ASC LIMIT 1',
            [$userId, $clean['name'], $clean['type']]
        );
        if ($existing !== null) {
            $id = (int) $existing['id'];
        } else {
            $id = self::insertRow('accounts', $clean + ['user_id' => $userId]);
            $created['accounts']++;
        }
        if ($exportId > 0) {
            $map[$exportId] = $id;
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, int> $map
     * @param array<string, int> $created
     */
    private static function resolveCategory(int $userId, array $row, array &$map, array &$created): ?int
    {
        $exportId = (int) ($row['category_id'] ?? 0);
        if ($exportId > 0 && isset($map[$exportId])) {
            return $map[$exportId];
        }
        $name = self::clip($row['category_name'] ?? '', 80);
        if ($name === '' || $exportId < 1) {
            return null;
        }
        $type = (string) ($row['category_type'] ?? 'expense');
        if (!in_array($type, ['income', 'expense'], true)) {
            $type = 'expense';
        }
        $existing = Database::fetch(
            'SELECT id FROM categories WHERE user_id = ? AND name = ? AND type = ? ORDER BY id ASC LIMIT 1',
            [$userId, $name, $type]
        );
        if ($existing !== null) {
            $id = (int) $existing['id'];
        } else {
            $id = self::insertRow('categories', [
                'user_id' => $userId,
                'name' => $name,
                'type' => $type,
                'color' => '#D4784A',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $created['categories']++;
        }
        $map[$exportId] = $id;

        return $id;
    }

    /** @param array<string, int> $emailMap */
    private static function resolvePerson(string $email, int $userId, array $emailMap, string $ownerEmail): ?int
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        if (isset($emailMap[$email])) {
            return $emailMap[$email];
        }
        if ($ownerEmail !== '' && $email === $ownerEmail) {
            return $userId;
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    private static function accountPayload(array $row): ?array
    {
        $name = self::clip($row['name'] ?? '', 80);
        if ($name === '') {
            return null;
        }
        $type = (string) ($row['type'] ?? 'checking');
        if (!in_array($type, ['checking', 'savings', 'cash', 'credit', 'other'], true)) {
            $type = 'checking';
        }
        $currency = strtoupper(self::clip($row['currency'] ?? 'EUR', 3));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'EUR';
        }
        $opening = self::number($row['opening_balance'] ?? 0) ?? 0.0;
        $adjustment = self::number($row['balance_adjustment'] ?? 0) ?? 0.0;

        return [
            'name' => $name,
            'type' => $type,
            'currency' => $currency,
            'opening_balance' => $opening,
            'balance_adjustment' => $adjustment,
            'color' => self::color($row['color'] ?? null, '#1F5C45'),
            'is_archived' => self::flag($row['is_archived'] ?? 0),
            'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
        ];
    }

    /** @param array<string, mixed> $row */
    private static function categoryPayload(array $row): ?array
    {
        $name = self::clip($row['name'] ?? '', 80);
        if ($name === '') {
            return null;
        }
        $type = (string) ($row['type'] ?? 'expense');
        if (!in_array($type, ['income', 'expense'], true)) {
            $type = 'expense';
        }

        return [
            'name' => $name,
            'type' => $type,
            'color' => self::color($row['color'] ?? null, '#D4784A'),
            'created_at' => self::dateTime($row['created_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
            'updated_at' => self::dateTime($row['updated_at'] ?? null, false) ?? date('Y-m-d H:i:s'),
        ];
    }

    private static function deleteAssets(int $userId, string $kind): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM company_assets WHERE user_id = ? AND kind = ?',
            [$userId, $kind]
        );
        foreach ($rows as $row) {
            Database::execute('DELETE FROM company_asset_shares WHERE asset_id = ?', [(int) $row['id']]);
            $path = (string) ($row['path'] ?? '');
            if ($path !== '') {
                self::$retiredFiles[] = $path;
            }
        }
        Database::execute('DELETE FROM company_assets WHERE user_id = ? AND kind = ?', [$userId, $kind]);
    }

    /** @return array{content:?string, reason:?string} */
    private static function readOwnedFile(string $path, int &$budget): array
    {
        if (!str_starts_with($path, '/uploads/')) {
            return ['content' => null, 'reason' => 'file non trovato sul server.'];
        }
        $full = App::path('public' . $path);
        $real = realpath($full);
        $root = realpath(App::path('public/uploads'));
        if ($real === false || $root === false || !is_file($real) || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return ['content' => null, 'reason' => 'file non trovato sul server.'];
        }
        $size = filesize($real);
        if ($size === false || $size < 1) {
            return ['content' => null, 'reason' => 'file vuoto.'];
        }
        if ($size > self::MAX_FILE_BYTES) {
            return ['content' => null, 'reason' => 'supera 20 MB e non entra nel backup.'];
        }
        if ($size > $budget) {
            return ['content' => null, 'reason' => 'lo spazio allegati del backup (24 MB) è esaurito.'];
        }
        $bytes = file_get_contents($real);
        if ($bytes === false) {
            return ['content' => null, 'reason' => 'lettura non riuscita.'];
        }
        $budget -= strlen($bytes);

        return ['content' => base64_encode($bytes), 'reason' => null];
    }

    /** @return array{path:string, mime:string, size:int, original:string}|null */
    private static function storeBytes(string $kind, string $original, string $base64): ?array
    {
        $base64 = trim($base64);
        if ($base64 === '' || strlen($base64) > 28000000) {
            return null;
        }
        $raw = base64_decode($base64, true);
        if ($raw === false || $raw === '' || strlen($raw) > self::MAX_FILE_BYTES) {
            return null;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($raw) ?: '';
        $ext = self::extensionFor($mime, $original);
        if ($ext === null) {
            return null;
        }
        $dirName = $kind === 'document' ? 'documents' : 'files';
        $dir = App::path('public/uploads/' . $dirName);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return null;
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (file_put_contents($dest, $raw) === false) {
            return null;
        }
        self::$createdFiles[] = $dest;
        $safeOriginal = self::clip(basename(str_replace('\\', '/', $original)), 240);
        if ($safeOriginal === '' || $safeOriginal === '.' || $safeOriginal === '..') {
            $safeOriginal = 'file.' . $ext;
        }

        return [
            'path' => '/uploads/' . $dirName . '/' . $name,
            'mime' => $mime !== '' ? $mime : 'application/octet-stream',
            'size' => strlen($raw),
            'original' => $safeOriginal,
        ];
    }

    private static function extensionFor(string $mime, string $original): ?string
    {
        $types = [
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (isset($types[$mime])) {
            return $types[$mime];
        }
        if ($mime !== 'application/octet-stream') {
            return null;
        }
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $byExt = [
            'pdf' => 'pdf', 'doc' => 'doc', 'docx' => 'docx', 'xls' => 'xls', 'xlsx' => 'xlsx',
            'ppt' => 'ppt', 'pptx' => 'pptx', 'txt' => 'txt', 'csv' => 'csv', 'zip' => 'zip',
            'png' => 'png', 'jpg' => 'jpg', 'jpeg' => 'jpg', 'webp' => 'webp', 'gif' => 'gif',
        ];

        return $byExt[$ext] ?? null;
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

    /** @param array<string, mixed> $data */
    private static function insertRow(string $table, array $data): int
    {
        if (preg_match('/^[a-z_]+$/', $table) !== 1) {
            throw new \RuntimeException('Importazione non riuscita.');
        }
        $cols = array_keys($data);
        foreach ($cols as $col) {
            // Identificatori SQL sicuri: lettere/underscore, cifre ammesse dopo il primo char (email2, phone_row1_type…).
            if (preg_match('/^[a-z_][a-z0-9_]*$/', $col) !== 1) {
                throw new \RuntimeException('Importazione non riuscita.');
            }
        }
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')';

        return Database::insert($sql, array_values($data));
    }

    /** @param list<string> $keys */
    private static function knownKeys(array $keys): array
    {
        $known = array_keys(self::sections());
        $out = [];
        foreach ($keys as $key) {
            if (is_string($key) && in_array($key, $known, true) && !in_array($key, $out, true)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** @param list<string> $warnings */
    private static function warnSkipped(array &$warnings, string $label, int $skipped): void
    {
        if ($skipped > 0) {
            $warnings[] = $label . ': ' . $skipped . ' elementi saltati perché incompleti o non validi.';
        }
    }

    private static function importDir(int $userId): string
    {
        foreach (self::importDirCandidates($userId) as $dir) {
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
        }

        throw new \RuntimeException(
            'Impossibile preparare l’importazione: la cartella storage/imports non è scrivibile. '
            . 'Su aaPanel esegui: chown -R www:www storage && chmod -R u+rwX storage'
        );
    }

    /** @return list<string> */
    private static function importDirCandidates(int $userId): array
    {
        $safe = max(0, $userId);

        return [
            App::path('storage/imports/' . $safe),
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/bizplan-imports/' . $safe,
        ];
    }

    private static function stagedPath(int $userId, string $token): string
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            throw new \RuntimeException('Ricarica il file: la lettura è scaduta.');
        }
        $name = $token . '.json';
        foreach (self::importDirCandidates($userId) as $dir) {
            $path = $dir . '/' . $name;
            if (is_file($path)) {
                return $path;
            }
        }

        return self::importDir($userId) . '/' . $name;
    }

    private static function clip(mixed $value, int $max): string
    {
        if (!is_scalar($value) && $value !== null) {
            return '';
        }
        $text = trim((string) $value);
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return mb_substr($text, 0, $max);
    }

    private static function flag(mixed $value): int
    {
        return ($value === true || $value === 1 || $value === '1' || $value === 'on') ? 1 : 0;
    }

    private static function number(mixed $value): ?float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        if (!is_finite($number)) {
            return null;
        }

        return round($number, 2);
    }

    private static function money(mixed $value): ?float
    {
        $number = self::number($value);

        return $number === null ? null : abs($number);
    }

    private static function color(mixed $value, string $default): string
    {
        $color = strtoupper(trim((string) $value));
        if (preg_match('/^#[0-9A-F]{6}$/', $color) === 1) {
            return $color;
        }

        return $default;
    }

    private static function dateTime(mixed $value, bool $dateOnly): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        $value = preg_replace('/\.\d+/', '', $value) ?? $value;
        $value = preg_replace('/([+-]\d{2}:?\d{2}|Z)$/', '', $value) ?? $value;
        $value = trim($value);
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if (!$parsed instanceof \DateTimeImmutable) {
                continue;
            }
            if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
                continue;
            }
            if ($dateOnly) {
                return $parsed->format('Y-m-d');
            }
            if ($format === 'Y-m-d') {
                return $parsed->format('Y-m-d 00:00:00');
            }
            if ($format === 'Y-m-d H:i') {
                return $parsed->format('Y-m-d H:i:00');
            }

            return $parsed->format('Y-m-d H:i:s');
        }

        return null;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $number = (int) $value;

        return $number > 0 ? $number : null;
    }

    private static function coordinate(mixed $value, float $min, float $max): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $number = self::number($value);
        if ($number === null || $number < $min || $number > $max) {
            return null;
        }

        return $number;
    }

    /** @return list<array<string, mixed>> */
    private static function exportWarehouse(int $userId): array
    {
        $rows = [];
        foreach (Database::fetchAll('SELECT id, name, notes FROM warehouse_brands WHERE user_id = ? ORDER BY id', [$userId]) as $row) {
            $rows[] = [
                'record' => 'brand',
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'notes' => (string) $row['notes'],
            ];
        }
        foreach (Database::fetchAll('SELECT id, name, notes FROM warehouse_categories WHERE user_id = ? ORDER BY id', [$userId]) as $row) {
            $rows[] = [
                'record' => 'category',
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'notes' => (string) $row['notes'],
            ];
        }
        $products = Database::fetchAll(
            'SELECT p.*, b.name AS brand_name, c.name AS category_name
             FROM warehouse_products p
             LEFT JOIN warehouse_brands b ON b.id = p.brand_id
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE p.user_id = ? ORDER BY p.id',
            [$userId]
        );
        foreach ($products as $row) {
            $rows[] = [
                'record' => 'product',
                'id' => (int) $row['id'],
                'brand_id' => $row['brand_id'] !== null ? (int) $row['brand_id'] : null,
                'brand_name' => (string) ($row['brand_name'] ?? ''),
                'category_id' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
                'category_name' => (string) ($row['category_name'] ?? ''),
                'sku' => (string) $row['sku'],
                'name' => (string) $row['name'],
                'unit' => (string) $row['unit'],
                'min_qty' => round((float) $row['min_qty'], 3),
                'unit_cost' => round((float) $row['unit_cost'], 2),
                'location' => (string) $row['location'],
                'notes' => (string) $row['notes'],
                'is_active' => (int) $row['is_active'] === 1 ? 1 : 0,
            ];
        }
        $moves = Database::fetchAll(
            'SELECT m.*, p.name AS product_name, p.sku
             FROM warehouse_movements m
             JOIN warehouse_products p ON p.id = m.product_id
             WHERE m.user_id = ? ORDER BY m.id',
            [$userId]
        );
        foreach ($moves as $row) {
            $rows[] = [
                'record' => 'movement',
                'id' => (int) $row['id'],
                'product_id' => (int) $row['product_id'],
                'product_name' => (string) $row['product_name'],
                'sku' => (string) $row['sku'],
                'kind' => (string) $row['kind'],
                'qty' => round((float) $row['qty'], 3),
                'unit_cost' => $row['unit_cost'] === null ? null : round((float) $row['unit_cost'], 2),
                'supplier' => (string) $row['supplier'],
                'note' => (string) $row['note'],
                'happened_on' => (string) $row['happened_on'],
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $warnings
     */
    private static function importWarehouse(int $userId, array $rows, array &$warnings): int
    {
        $hid = Household::ensure($userId);
        /** @var array<int, int> $brandMap */
        $brandMap = [];
        /** @var array<int, int> $categoryMap */
        $categoryMap = [];
        /** @var array<int, int> $productMap */
        $productMap = [];
        $count = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $record = (string) ($row['record'] ?? '');
            if ($record === 'brand') {
                $id = self::importWarehouseName('warehouse_brands', $hid, $userId, $row);
                if ($id === null) {
                    $skipped++;
                    continue;
                }
                $brandMap[(int) ($row['id'] ?? 0)] = $id;
                $count++;
            } elseif ($record === 'category') {
                $id = self::importWarehouseName('warehouse_categories', $hid, $userId, $row);
                if ($id === null) {
                    $skipped++;
                    continue;
                }
                $categoryMap[(int) ($row['id'] ?? 0)] = $id;
                $count++;
            }
        }
        foreach ($rows as $row) {
            if ((string) ($row['record'] ?? '') !== 'product') {
                continue;
            }
            $name = self::clip($row['name'] ?? '', 160);
            if ($name === '') {
                $skipped++;
                continue;
            }
            $brandId = self::importWarehouseLink($hid, $userId, 'warehouse_brands', $brandMap, $row['brand_id'] ?? null, (string) ($row['brand_name'] ?? ''));
            $categoryId = self::importWarehouseLink($hid, $userId, 'warehouse_categories', $categoryMap, $row['category_id'] ?? null, (string) ($row['category_name'] ?? ''));
            $sku = self::clip($row['sku'] ?? '', 40);
            if ($sku !== '') {
                $dup = Database::fetch(
                    'SELECT id FROM warehouse_products WHERE household_id = ? AND sku = ? LIMIT 1',
                    [$hid, $sku]
                );
                if ($dup !== null) {
                    $sku = '';
                    $warnings[] = 'Magazzino: un codice prodotto era già usato e non è stato ricopiato.';
                }
            }
            $unit = self::clip($row['unit'] ?? 'pz', 16);
            if ($unit === '') {
                $unit = 'pz';
            }
            $id = Database::insert(
                'INSERT INTO warehouse_products
                 (household_id, user_id, brand_id, category_id, sku, name, unit, min_qty, unit_cost, location, notes, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $hid,
                    $userId,
                    $brandId,
                    $categoryId,
                    $sku,
                    $name,
                    $unit,
                    max(0, round((float) ($row['min_qty'] ?? 0), 3)),
                    max(0, round((float) ($row['unit_cost'] ?? 0), 2)),
                    self::clip($row['location'] ?? '', 80),
                    self::clip($row['notes'] ?? '', 1000),
                    self::flag($row['is_active'] ?? 1),
                ]
            );
            $productMap[(int) ($row['id'] ?? 0)] = $id;
            $count++;
        }
        foreach ($rows as $row) {
            if ((string) ($row['record'] ?? '') !== 'movement') {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            if (!in_array($kind, ['in', 'out', 'adjust'], true)) {
                $skipped++;
                continue;
            }
            $qty = round((float) ($row['qty'] ?? 0), 3);
            if ($kind === 'adjust' ? $qty < 0 : $qty <= 0) {
                $skipped++;
                continue;
            }
            $date = self::dateTime($row['happened_on'] ?? '', true);
            if ($date === null) {
                $skipped++;
                continue;
            }
            $productId = $productMap[(int) ($row['product_id'] ?? 0)] ?? self::matchWarehouseProduct(
                $hid,
                self::clip($row['sku'] ?? '', 40),
                self::clip($row['product_name'] ?? '', 160)
            );
            if ($productId === null) {
                $skipped++;
                continue;
            }
            $cost = $row['unit_cost'] ?? null;
            Database::insert(
                'INSERT INTO warehouse_movements
                 (household_id, user_id, product_id, kind, qty, unit_cost, supplier, note, happened_on)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $hid,
                    $userId,
                    $productId,
                    $kind,
                    $qty,
                    ($cost === null || $cost === '') ? null : max(0, round((float) $cost, 2)),
                    self::clip($row['supplier'] ?? '', 120),
                    self::clip($row['note'] ?? '', 300),
                    $date,
                ]
            );
            $count++;
        }
        self::warnSkipped($warnings, 'Magazzino', $skipped);

        return $count;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function importWarehouseName(string $table, int $householdId, int $userId, array $row): ?int
    {
        $name = self::clip($row['name'] ?? '', 120);
        if ($name === '') {
            return null;
        }
        $existing = Database::fetch(
            'SELECT id FROM ' . $table . ' WHERE household_id = ? AND LOWER(name) = LOWER(?) LIMIT 1',
            [$householdId, $name]
        );
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        return Database::insert(
            'INSERT INTO ' . $table . ' (household_id, user_id, name, notes) VALUES (?, ?, ?, ?)',
            [$householdId, $userId, $name, self::clip($row['notes'] ?? '', 500)]
        );
    }

    /**
     * @param array<int, int> $map
     */
    private static function importWarehouseLink(int $householdId, int $userId, string $table, array &$map, mixed $oldId, string $name): ?int
    {
        $old = (int) $oldId;
        if ($old > 0 && isset($map[$old])) {
            return $map[$old];
        }
        $name = self::clip($name, 120);
        if ($name === '') {
            return null;
        }
        $id = self::importWarehouseName($table, $householdId, $userId, ['name' => $name, 'notes' => '']);
        if ($id !== null && $old > 0) {
            $map[$old] = $id;
        }

        return $id;
    }

    private static function matchWarehouseProduct(int $householdId, string $sku, string $name): ?int
    {
        if ($sku !== '') {
            $row = Database::fetch(
                'SELECT id FROM warehouse_products WHERE household_id = ? AND sku = ? LIMIT 1',
                [$householdId, $sku]
            );
            if ($row !== null) {
                return (int) $row['id'];
            }
        }
        if ($name === '') {
            return null;
        }
        $row = Database::fetch(
            'SELECT id FROM warehouse_products WHERE household_id = ? AND LOWER(name) = LOWER(?) LIMIT 1',
            [$householdId, $name]
        );

        return $row === null ? null : (int) $row['id'];
    }

    /** @param list<string> $warnings */
    private static function replaceWarehouse(int $userId, array &$warnings): void
    {
        $products = Database::fetchAll('SELECT id FROM warehouse_products WHERE user_id = ?', [$userId]);
        foreach ($products as $row) {
            Database::execute('DELETE FROM warehouse_movements WHERE product_id = ?', [(int) $row['id']]);
        }
        Database::execute('DELETE FROM warehouse_movements WHERE user_id = ?', [$userId]);
        Database::execute('DELETE FROM warehouse_products WHERE user_id = ?', [$userId]);
        $clearedBrand = 0;
        foreach (Database::fetchAll('SELECT id FROM warehouse_brands WHERE user_id = ?', [$userId]) as $row) {
            $clearedBrand += Database::execute(
                'UPDATE warehouse_products SET brand_id = NULL WHERE brand_id = ?',
                [(int) $row['id']]
            );
            Database::execute('DELETE FROM warehouse_brands WHERE id = ?', [(int) $row['id']]);
        }
        $clearedCategory = 0;
        foreach (Database::fetchAll('SELECT id FROM warehouse_categories WHERE user_id = ?', [$userId]) as $row) {
            $clearedCategory += Database::execute(
                'UPDATE warehouse_products SET category_id = NULL WHERE category_id = ?',
                [(int) $row['id']]
            );
            Database::execute('DELETE FROM warehouse_categories WHERE id = ?', [(int) $row['id']]);
        }
        if ($clearedBrand > 0 || $clearedCategory > 0) {
            $warnings[] = 'Sostituendo il magazzino, alcuni prodotti degli altri sono rimasti senza il marchio o la categoria che hai tolto.';
        }
    }

    private static function jsonText(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            $value = [];
        }
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return '[]';
        }
        if (strlen($encoded) > 200000) {
            return '[]';
        }

        return $encoded;
    }
}
