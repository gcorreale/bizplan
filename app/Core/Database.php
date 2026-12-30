<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $driver = Env::get('DB_CONNECTION', 'sqlite');
        try {
            if ($driver === 'mysql') {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    Env::get('DB_HOST', '127.0.0.1'),
                    Env::get('DB_PORT', '3306'),
                    Env::get('DB_NAME', 'familyplan')
                );
                self::$pdo = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''), self::options());
            } else {
                $relative = Env::get('DB_DATABASE', 'database/familyplan.sqlite') ?: 'database/familyplan.sqlite';
                $path = App::path($relative);
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    mkdir($dir, 0750, true);
                }
                self::$pdo = new PDO('sqlite:' . $path, null, null, self::options());
                self::$pdo->exec('PRAGMA foreign_keys = ON');
                self::$pdo->exec('PRAGMA journal_mode = WAL');
                self::registerSqliteFoldFunction(self::$pdo);
            }
        } catch (PDOException $e) {
            throw new RuntimeException('Impossibile connettersi al database.');
        }

        return self::$pdo;
    }

    /** Fold accenti + lower per ricerca tollerante (SQLite non ha unaccent). */
    private static function registerSqliteFoldFunction(PDO $pdo): void
    {
        $pdo->sqliteCreateFunction('fold_ci', static function (mixed $value): string {
            return \App\Services\EverythingSearch::fold((string) ($value ?? ''));
        }, 1);
    }

    public static function pdo(): PDO
    {
        return self::$pdo ?? self::connect();
    }

    public static function disconnect(): void
    {
        self::$pdo = null;
    }

    public static function migrate(): void
    {
        self::ensureMigrationsTable();
        $current = self::schemaVersion();
        if ($current === 0 && self::tableExists('users')) {
            self::insert('INSERT INTO schema_migrations (version) VALUES (1)', []);
            $current = 1;
        }
        $steps = [
            1 => static function (): void {
                self::execSchemaFile();
            },
            2 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('users', 'newsletter_opt_in', $flag);
                self::ensureColumn('users', 'newsletter_opt_in_at', 'TEXT');
                self::ensureColumn('users', 'must_change_password', $flag);
                self::execSchemaFile();
            },
            3 => static function (): void {
                self::ensureColumn('transactions', 'transfer_to_user_id', 'INTEGER');
                self::ensureColumn('transactions', 'transfer_to_account_id', 'INTEGER');
            },
            4 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('users', 'share_balance', $flag);
            },
            5 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('transactions', 'hide_from_family', $flag);
            },
            6 => static function (): void {
                self::execSchemaFile();
            },
            7 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('shopping_lists', 'shared_with_family', $flag);
            },
            8 => static function (): void {
                self::ensureColumn('visits', 'country', 'TEXT');
                self::ensureColumn('visits', 'browser', 'TEXT');
                self::ensureColumn('visits', 'os', 'TEXT');
                self::ensureColumn('visits', 'device', 'TEXT');
                foreach (self::fetchAll('SELECT id, user_agent FROM visits') as $row) {
                    $agent = \App\Core\UserAgent::parse((string) ($row['user_agent'] ?? ''));
                    self::execute(
                        'UPDATE visits SET browser = ?, os = ?, device = ? WHERE id = ?',
                        [$agent['browser'], $agent['os'], $agent['device'], (int) $row['id']]
                    );
                }
            },
            9 => static function (): void {
                $off = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                $on = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
                self::ensureColumn('users', 'show_balance', $on);
                self::ensureColumn('users', 'piggy_enabled', $off);
            },
            10 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('transactions', 'to_cash', $flag);
            },
            11 => static function (): void {
                self::ensureColumn('accounts', 'balance_adjustment', 'REAL NOT NULL DEFAULT 0');
            },
            12 => static function (): void {
                $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
                self::ensureColumn('events', 'interested_user_id', 'INTEGER');
                self::ensureColumn('events', 'shared_with_family', $flag);
            },
            13 => static function (): void {
                self::ensureColumn('transactions', 'payment_method', "TEXT NOT NULL DEFAULT ''");
                self::execSchemaFile();
                self::ensureDeadlinesTable();
            },
            14 => static function (): void {
                self::ensureColumn('transactions', 'payment_method', "TEXT NOT NULL DEFAULT ''");
                self::ensureDeadlinesTable();
            },
            15 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureColumn('deadlines', 'remind_before_minutes', 'INTEGER NOT NULL DEFAULT 0');
                self::ensureColumn('events', 'remind_before_minutes', 'INTEGER NOT NULL DEFAULT 0');
            },
            16 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureDeadlinePaymentColumns();
            },
            17 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureDeadlinePaymentColumns();
                self::ensureColumn('deadlines', 'recipient', "TEXT NOT NULL DEFAULT ''");
            },
            18 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureDeadlinePayerColumns();
            },
            19 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureDeadlineCompletedColumns();
            },
            20 => static function (): void {
                self::ensureContactsTable();
            },
            21 => static function (): void {
                self::ensureContactsTable();
                self::ensureContactNotesTable();
            },
            22 => static function (): void {
                self::ensureWorkReportsTable();
            },
            23 => static function (): void {
                self::ensureColumn('household_users', 'job_role', "TEXT NOT NULL DEFAULT 'collaboratore'");
                self::ensureColumn('contacts', 'linked_user_id', 'INTEGER');
                self::ensureCompanyAssetsTables();
            },
            24 => static function (): void {
                self::ensureDeadlinesTable();
                self::ensureDeadlineInstallmentGroupColumn();
            },
            25 => static function (): void {
                self::ensureWarehouseTables();
            },
            26 => static function (): void {
                self::ensureCompanyAssetMetaColumns();
                self::ensureDeadlineCostCenterColumn();
            },
            27 => static function (): void {
                self::ensureHouseholdPeopleTables();
            },
            28 => static function (): void {
                self::ensureHouseholdRolePermissionsColumn();
            },
            29 => static function (): void {
                self::ensureUserAndPeoplePhotoColumns();
            },
            30 => static function (): void {
                self::ensureHouseholdBrandingColumns();
                self::ensureWorkReportAttachmentsTable();
            },
            31 => static function (): void {
                self::ensureDeadlineRecipientTypeColumn();
            },
            32 => static function (): void {
                self::ensureUserModulesColumn();
                self::ensureCommercialDocsTable();
                self::ensureWorkShiftsTable();
                self::ensureHouseholdPrivacyColumn();
            },
            33 => static function (): void {
                self::ensureTransactionAttachmentsTable();
            },
            34 => static function (): void {
                self::ensureCommercialDocInvoiceTypeColumn();
            },
            35 => static function (): void {
                self::ensureHouseholdParamOptionsTable();
            },
            36 => static function (): void {
                self::ensureTrashItemsTable();
            },
            37 => static function (): void {
                self::ensureHouseholdMailAndBirthdayColumns();
                self::ensureContactBirthDateColumn();
            },
            38 => static function (): void {
                self::ensureAiUsageTable();
            },
            39 => static function (): void {
                self::ensureBoardTables();
            },
            40 => static function (): void {
                self::ensureBoardHiddenColumn();
            },
            41 => static function (): void {
                self::ensureContactAttachmentsTable();
                self::ensureAccountProfilesAndQuota();
            },
            42 => static function (): void {
                self::ensureCompanyAssetFileTypeColumn();
            },
            43 => static function (): void {
                self::ensureCompanyAssetExpiryColumns();
            },
            44 => static function (): void {
                self::ensureCompanyAssetReadsTable();
            },
            45 => static function (): void {
                self::ensurePaidPlanColumns();
            },
            46 => static function (): void {
                self::ensurePageMenuOrderColumn();
            },
            47 => static function (): void {
                self::ensureCompanyAssetFolders();
            },
            48 => static function (): void {
                self::ensureContactOutlookColumns();
            },
            49 => static function (): void {
                self::backfillContactNamesFromDisplayAs();
            },
            50 => static function (): void {
                self::ensureDeadlineArchiveAndRemindColumns();
            },
            51 => static function (): void {
                self::ensureEventCostCenterColumn();
            },
            52 => static function (): void {
                self::ensureAccountingLedgersTables();
            },
            53 => static function (): void {
                self::ensureAccountingLedgerNotesAndWithholding();
            },
            54 => static function (): void {
                self::ensureAccountingLedgerVatPercent();
            },
            55 => static function (): void {
                self::ensureAccountingLedgerPensionFund();
            },
            56 => static function (): void {
                self::ensureAccountingLedgerCompleted();
            },
            57 => static function (): void {
                self::ensureCommercialDocInvoiceExtras();
            },
            58 => static function (): void {
                self::ensureDeadlineAndEventAttachmentsTables();
            },
            59 => static function (): void {
                self::ensureEventAndDeadlineUrlColumns();
            },
            60 => static function (): void {
                self::ensureEventRemindColumns();
            },
            61 => static function (): void {
                self::ensureEventActiveColumn();
            },
            62 => static function (): void {
                self::ensureGestionaleFatturazione();
            },
            63 => static function (): void {
                self::ensureOperationalModules();
            },
            64 => static function (): void {
                self::ensurePrevisioniTables();
            },
            65 => static function (): void {
                self::ensureSdiOpenApi();
            },
            66 => static function (): void {
                self::ensureVisitIpColumn();
            },
            67 => static function (): void {
                self::ensureSupplierInvoices();
            },
            68 => static function (): void {
                self::ensureUserMenuPrefsTable();
            },
        ];
        foreach ($steps as $version => $callback) {
            if ($version <= $current) {
                continue;
            }
            try {
                $callback();
                self::insert('INSERT INTO schema_migrations (version) VALUES (?)', [$version]);
            } catch (\Throwable $e) {
                // Non bloccare il boot: log + ritenta al prossimo avvio (versione non registrata).
                error_log('Database::migrate step ' . $version . ' fallito: ' . $e->getMessage());
                if ($version >= 48 && $version <= 68) {
                    // Outlook / archive-remind / event cost center / schede / allegati / URL / reminder eventi / is_active eventi: sito resta su, feature degrada finché completa.
                    continue;
                }
                throw $e;
            }
        }
        // Ripara installazioni dove la v13 risultava applicata senza la tabella.
        self::ensureColumn('transactions', 'payment_method', "TEXT NOT NULL DEFAULT ''");
        self::ensureDeadlinesTable();
        self::ensureHouseholdParamOptionsTable();
        self::ensureTrashItemsTable();
        self::ensureHouseholdMailAndBirthdayColumns();
        self::ensureContactBirthDateColumn();
        self::ensureAiUsageTable();
        self::ensureBoardTables();
        self::ensureBoardHiddenColumn();
        self::ensureContactAttachmentsTable();
        self::ensureAccountProfilesAndQuota();
        self::ensurePaidPlanColumns();
        self::ensurePageMenuOrderColumn();
        self::ensureCompanyAssetFileTypeColumn();
        self::ensureCompanyAssetExpiryColumns();
        self::ensureCompanyAssetReadsTable();
        self::ensureCompanyAssetFolders();
        try {
            self::ensureContactOutlookColumns();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureContactOutlookColumns fallito: ' . $e->getMessage());
        }
        try {
            self::backfillContactNamesFromDisplayAs();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair backfillContactNamesFromDisplayAs fallito: ' . $e->getMessage());
        }
        try {
            self::ensureDeadlineArchiveAndRemindColumns();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureDeadlineArchiveAndRemindColumns fallito: ' . $e->getMessage());
        }
        try {
            self::ensureEventCostCenterColumn();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureEventCostCenterColumn fallito: ' . $e->getMessage());
        }
        try {
            self::ensureAccountingLedgersTables();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureAccountingLedgersTables fallito: ' . $e->getMessage());
        }
        try {
            self::ensureAccountingLedgerNotesAndWithholding();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureAccountingLedgerNotesAndWithholding fallito: ' . $e->getMessage());
        }
        try {
            self::ensureAccountingLedgerVatPercent();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureAccountingLedgerVatPercent fallito: ' . $e->getMessage());
        }
        try {
            self::ensureAccountingLedgerPensionFund();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureAccountingLedgerPensionFund fallito: ' . $e->getMessage());
        }
        try {
            self::ensureAccountingLedgerCompleted();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureAccountingLedgerCompleted fallito: ' . $e->getMessage());
        }
        try {
            self::ensureCommercialDocInvoiceExtras();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureCommercialDocInvoiceExtras fallito: ' . $e->getMessage());
        }
        try {
            self::ensureDeadlineAndEventAttachmentsTables();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureDeadlineAndEventAttachmentsTables fallito: ' . $e->getMessage());
        }
        try {
            self::ensureEventAndDeadlineUrlColumns();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureEventAndDeadlineUrlColumns fallito: ' . $e->getMessage());
        }
        try {
            self::ensureEventRemindColumns();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureEventRemindColumns fallito: ' . $e->getMessage());
        }
        try {
            self::ensureEventActiveColumn();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureEventActiveColumn fallito: ' . $e->getMessage());
        }
        if (self::tableExists('deadlines')) {
            self::ensureColumn('deadlines', 'remind_before_minutes', 'INTEGER NOT NULL DEFAULT 0');
            self::ensureDeadlinePaymentColumns();
            self::ensureColumn('deadlines', 'recipient', "TEXT NOT NULL DEFAULT ''");
            self::ensureColumn('deadlines', 'url', "TEXT NOT NULL DEFAULT ''");
            self::ensureDeadlinePayerColumns();
            self::ensureDeadlineCompletedColumns();
            self::ensureDeadlineInstallmentGroupColumn();
            self::ensureDeadlineCostCenterColumn();
            self::ensureDeadlineRecipientTypeColumn();
        }
        if (self::tableExists('events')) {
            self::ensureColumn('events', 'remind_before_minutes', 'INTEGER NOT NULL DEFAULT 0');
            self::ensureEventCostCenterColumn();
            self::ensureColumn('events', 'url', "TEXT NOT NULL DEFAULT ''");
            try {
                self::ensureEventRemindColumns();
            } catch (\Throwable $e) {
                error_log('Database::migrate repair ensureEventRemindColumns fallito: ' . $e->getMessage());
            }
            try {
                self::ensureEventActiveColumn();
            } catch (\Throwable $e) {
                error_log('Database::migrate repair ensureEventActiveColumn fallito: ' . $e->getMessage());
            }
            try {
                self::ensureEventTitleLength();
            } catch (\Throwable $e) {
                error_log('Database::migrate repair ensureEventTitleLength fallito: ' . $e->getMessage());
            }
        }
        self::ensureContactsTable();
        self::ensureContactNotesTable();
        self::ensureWorkReportsTable();
        self::ensureWorkReportAttachmentsTable();
        self::ensureTransactionAttachmentsTable();
        self::ensureColumn('household_users', 'job_role', "TEXT NOT NULL DEFAULT 'collaboratore'");
        self::ensureColumn('contacts', 'linked_user_id', 'INTEGER');
        self::ensureCompanyAssetsTables();
        self::ensureCompanyAssetMetaColumns();
        self::ensureWarehouseTables();
        self::ensureHouseholdPeopleTables();
        self::ensureHouseholdRolePermissionsColumn();
        self::ensureUserAndPeoplePhotoColumns();
        self::ensureHouseholdBrandingColumns();
        self::ensureUserModulesColumn();
        self::ensureCommercialDocsTable();
        self::ensureCommercialDocInvoiceTypeColumn();
        try {
            self::ensureCommercialDocInvoiceExtras();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureCommercialDocInvoiceExtras fallito: ' . $e->getMessage());
        }
        try {
            self::ensureEventTitleLength();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureEventTitleLength fallito: ' . $e->getMessage());
        }
        self::ensureWorkShiftsTable();
        self::ensureHouseholdPrivacyColumn();
        try {
            self::ensureGestionaleFatturazione();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureGestionaleFatturazione fallito: ' . $e->getMessage());
        }
        try {
            self::ensureOperationalModules();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureOperationalModules fallito: ' . $e->getMessage());
        }
        try {
            self::ensurePrevisioniTables();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensurePrevisioniTables fallito: ' . $e->getMessage());
        }
        try {
            self::ensureSdiOpenApi();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureSdiOpenApi fallito: ' . $e->getMessage());
        }
        try {
            self::ensureVisitIpColumn();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureVisitIpColumn fallito: ' . $e->getMessage());
        }
        try {
            self::ensureSupplierInvoices();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureSupplierInvoices fallito: ' . $e->getMessage());
        }
        try {
            self::ensureUserMenuPrefsTable();
        } catch (\Throwable $e) {
            error_log('Database::migrate repair ensureUserMenuPrefsTable fallito: ' . $e->getMessage());
        }
        Seeder::run();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        if (self::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE');
        } else {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn();
            if (self::driver() === 'sqlite') {
                $pdo->exec('COMMIT');
            } else {
                $pdo->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if (self::driver() === 'sqlite') {
                $pdo->exec('ROLLBACK');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function ensureCommercialDocInvoiceTypeColumn(): void
    {
        if (!self::tableExists('commercial_docs')) {
            return;
        }
        self::ensureColumn('commercial_docs', 'invoice_type', "TEXT NOT NULL DEFAULT 'fiscale'");
    }

    /**
     * Schema v57: note in stampa, fatturazione elettronica e contributi sulle fatture.
     * Idempotente. Le fatture già salvate restano con note visibili in stampa,
     * cassa e ritenuta a 0: nessun totale esistente viene riscritto.
     */
    private static function ensureCommercialDocInvoiceExtras(): void
    {
        if (!self::tableExists('commercial_docs')) {
            self::ensureCommercialDocsTable();
        }
        if (!self::tableExists('commercial_docs')) {
            return;
        }
        $mysql = self::driver() === 'mysql';
        $flagOn = $mysql ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        $flagOff = $mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $text = $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $percent = $mysql ? 'DECIMAL(6,2) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0';
        self::ensureColumn('commercial_docs', 'notes_print_visible', $flagOn);
        self::ensureColumn('commercial_docs', 'einvoice_attach_pdf', $flagOff);
        self::ensureColumn('commercial_docs', 'einvoice_pa', $flagOff);
        self::ensureColumn('commercial_docs', 'recipient_code', $text);
        self::ensureColumn('commercial_docs', 'pec', $text);
        self::ensureColumn('commercial_docs', 'vat_collectability', $text);
        self::ensureColumn('commercial_docs', 'issued_following', $text);
        self::ensureColumn('commercial_docs', 'payment_method', $text);
        self::ensureColumn('commercial_docs', 'bank_name', $text);
        self::ensureColumn('commercial_docs', 'iban', $text);
        self::ensureColumn('commercial_docs', 'beneficiary_name', $text);
        self::ensureColumn('commercial_docs', 'document_type', $mysql ? "VARCHAR(8) NOT NULL DEFAULT 'TD01'" : "TEXT NOT NULL DEFAULT 'TD01'");
        self::ensureColumn('commercial_docs', 'extra_attributes', $text);
        self::ensureColumn('commercial_docs', 'pension_fund_percent', $percent);
        self::ensureColumn('commercial_docs', 'withholding_percent', $percent);
    }

    private static function ensureHouseholdBrandingColumns(): void
    {
        if (!self::tableExists('households')) {
            return;
        }
        self::ensureColumn('households', 'logo_path', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('households', 'company_email', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureHouseholdMailAndBirthdayColumns(): void
    {
        if (!self::tableExists('households')) {
            return;
        }
        $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        self::ensureColumn('households', 'smtp_host', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('households', 'smtp_port', "TEXT NOT NULL DEFAULT '587'");
        self::ensureColumn('households', 'smtp_user', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('households', 'smtp_pass', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('households', 'smtp_encryption', "TEXT NOT NULL DEFAULT 'tls'");
        self::ensureColumn('households', 'smtp_from_name', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('households', 'show_birthdays', $flag);
    }

    private static function ensureContactBirthDateColumn(): void
    {
        if (!self::tableExists('contacts')) {
            return;
        }
        self::ensureColumn('contacts', 'birth_date', 'TEXT');
    }

    /** Scheda contatto stile Outlook: nuovi campi + mapping retrocompatibile. Idempotente. */
    private static function ensureContactOutlookColumns(): void
    {
        if (!self::tableExists('contacts')) {
            return;
        }
        $mysql = self::driver() === 'mysql';
        $flag = $mysql ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        $t190 = $mysql ? "VARCHAR(190) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $t255 = $mysql ? "VARCHAR(255) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $t60 = $mysql ? "VARCHAR(60) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        $tMode = static function (string $default) use ($mysql): string {
            $safe = str_replace("'", "''", $default);

            return $mysql
                ? "VARCHAR(40) NOT NULL DEFAULT '" . $safe . "'"
                : "TEXT NOT NULL DEFAULT '" . $safe . "'";
        };

        $columns = [
            'name_title' => $t190,
            'middle_name' => $t190,
            'photo_path' => $t255,
            'file_as_mode' => $tMode('last_first'),
            'email_display' => $t255,
            'email2' => $t190,
            'email3' => $t190,
            'website' => $t255,
            'im_address' => $t190,
            'phone_business' => $t60,
            'phone_home' => $t60,
            'phone_business_fax' => $t60,
            'phone_mobile' => $t60,
            'phone_row1_type' => $tMode('business'),
            'phone_row2_type' => $tMode('home'),
            'phone_row3_type' => $tMode('business_fax'),
            'phone_row4_type' => $tMode('mobile'),
            'address_type' => $tMode('business'),
            'is_mailing_address' => $flag,
        ];
        foreach ($columns as $name => $definition) {
            self::ensureColumn('contacts', $name, $definition);
            if (!self::columnExists('contacts', $name)) {
                throw new \RuntimeException(
                    'Migrazione contatti Outlook: colonna contacts.' . $name
                    . ' assente dopo ALTER (verifica PRAGMA/information_schema).'
                );
            }
        }

        // Backfill solo dopo che TUTTE le colonne esistono (verificate sopra).
        self::backfillContactOutlookColumn('phone_business', 'phone');
        self::backfillContactOutlookColumn('phone_home', 'phone_other');
        self::backfillContactOutlookColumn('email2', 'pec');
    }

    private static function backfillContactOutlookColumn(string $target, string $source): void
    {
        if (!self::isSafeIdent($target) || !self::isSafeIdent($source)) {
            return;
        }
        if (!self::columnExists('contacts', $target) || !self::columnExists('contacts', $source)) {
            error_log('Database::backfillContactOutlookColumn saltato: manca ' . $target . ' o ' . $source);

            return;
        }
        try {
            self::execute(
                'UPDATE contacts SET ' . $target . ' = ' . $source
                . ' WHERE COALESCE(' . $target . ", '') = '' AND COALESCE(" . $source . ", '') <> ''"
            );
        } catch (\Throwable $e) {
            error_log('Database::backfillContactOutlookColumn fallita ' . $source . '→' . $target . ': ' . $e->getMessage());
            throw $e;
        }
    }

    /** Retrofill first/last/middle da display_as quando i campi nome sono vuoti. Idempotente. */
    private static function backfillContactNamesFromDisplayAs(): void
    {
        if (!self::tableExists('contacts')) {
            return;
        }
        foreach (['first_name', 'last_name', 'middle_name', 'display_as'] as $col) {
            if (!self::columnExists('contacts', $col)) {
                return;
            }
        }
        $rows = self::fetchAll(
            "SELECT id, display_as, first_name, last_name, middle_name FROM contacts
             WHERE COALESCE(display_as, '') <> ''
               AND COALESCE(first_name, '') = ''
               AND COALESCE(last_name, '') = ''"
        );
        foreach ($rows as $row) {
            $parts = \App\Models\Contact::splitDisplayName((string) ($row['display_as'] ?? ''));
            if ($parts['first_name'] === '' && $parts['last_name'] === '') {
                continue;
            }
            self::execute(
                'UPDATE contacts SET first_name = ?, last_name = ?, middle_name = ? WHERE id = ?',
                [
                    $parts['first_name'],
                    $parts['last_name'],
                    $parts['middle_name'] !== '' ? $parts['middle_name'] : (string) ($row['middle_name'] ?? ''),
                    (int) $row['id'],
                ]
            );
        }
    }

    private static function ensureAiUsageTable(): void
    {
        if (self::tableExists('ai_usage')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS ai_usage (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL DEFAULT 0,
                    kind VARCHAR(40) NOT NULL DEFAULT \'chat\',
                    model VARCHAR(120) NOT NULL DEFAULT \'\',
                    prompt_tokens INT NOT NULL DEFAULT 0,
                    completion_tokens INT NOT NULL DEFAULT 0,
                    total_tokens INT NOT NULL DEFAULT 0,
                    requests INT NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_ai_usage_day (created_at),
                    INDEX idx_ai_usage_user (user_id, created_at)
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS ai_usage (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL DEFAULT 0,
                kind TEXT NOT NULL DEFAULT \'chat\',
                model TEXT NOT NULL DEFAULT \'\',
                prompt_tokens INTEGER NOT NULL DEFAULT 0,
                completion_tokens INTEGER NOT NULL DEFAULT 0,
                total_tokens INTEGER NOT NULL DEFAULT 0,
                requests INTEGER NOT NULL DEFAULT 1,
                created_at TEXT
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ai_usage_day ON ai_usage (created_at)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ai_usage_user ON ai_usage (user_id, created_at)');
    }

    private static function ensureBoardTables(): void
    {
        $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        if (!self::tableExists('board_posts')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_posts (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        title VARCHAR(200) NOT NULL DEFAULT \'\',
                        body TEXT NOT NULL,
                        color VARCHAR(20) NOT NULL DEFAULT \'#F7E9A0\',
                        shared_with_family TINYINT NOT NULL DEFAULT 1,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_board_posts_user (user_id, id)
                    )'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_posts (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        title TEXT NOT NULL DEFAULT \'\',
                        body TEXT NOT NULL DEFAULT \'\',
                        color TEXT NOT NULL DEFAULT \'#F7E9A0\',
                        shared_with_family INTEGER NOT NULL DEFAULT 1,
                        created_at TEXT,
                        updated_at TEXT
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_board_posts_user ON board_posts (user_id, id)');
            }
        }
        self::ensureColumn('board_posts', 'shared_with_family', $flag);
        if (!self::tableExists('board_post_attachments')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_post_attachments (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        post_id INT NOT NULL,
                        user_id INT NOT NULL,
                        original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                        path VARCHAR(255) NOT NULL,
                        mime VARCHAR(120) NOT NULL DEFAULT \'\',
                        size_bytes INT NOT NULL DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_board_att_post (post_id, id)
                    )'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_post_attachments (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        post_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        original_name TEXT NOT NULL DEFAULT \'\',
                        path TEXT NOT NULL,
                        mime TEXT NOT NULL DEFAULT \'\',
                        size_bytes INTEGER NOT NULL DEFAULT 0,
                        created_at TEXT
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_board_att_post ON board_post_attachments (post_id, id)');
            }
        }
        if (!self::tableExists('board_post_reads')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_post_reads (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        post_id INT NOT NULL,
                        user_id INT NOT NULL,
                        read_at TIMESTAMP NULL,
                        author_notified TINYINT NOT NULL DEFAULT 0,
                        UNIQUE KEY uq_board_read (post_id, user_id),
                        INDEX idx_board_reads_author (post_id, author_notified)
                    )'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS board_post_reads (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        post_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        read_at TEXT,
                        author_notified INTEGER NOT NULL DEFAULT 0,
                        UNIQUE (post_id, user_id)
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_board_reads_author ON board_post_reads (post_id, author_notified)');
            }
        }
        self::ensureBoardHiddenColumn();
    }

    private static function ensureBoardHiddenColumn(): void
    {
        if (!self::tableExists('board_posts')) {
            return;
        }
        $flag = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        self::ensureColumn('board_posts', 'is_hidden', $flag);
    }

    private static function ensureContactAttachmentsTable(): void
    {
        if (self::tableExists('contact_attachments')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS contact_attachments (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    contact_id INT UNSIGNED NOT NULL,
                    user_id INT UNSIGNED NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(500) NOT NULL DEFAULT \'\',
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at DATETIME NULL,
                    INDEX idx_contact_attachments_contact (contact_id),
                    INDEX idx_contact_attachments_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        } else {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS contact_attachments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    contact_id INTEGER NOT NULL,
                    user_id INTEGER NOT NULL,
                    original_name TEXT NOT NULL DEFAULT \'\',
                    path TEXT NOT NULL DEFAULT \'\',
                    mime TEXT NOT NULL DEFAULT \'\',
                    size_bytes INTEGER NOT NULL DEFAULT 0,
                    created_at TEXT
                )'
            );
            self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_contact_attachments_contact ON contact_attachments (contact_id)');
            self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_contact_attachments_user ON contact_attachments (user_id)');
        }
    }

    private static function ensureAccountProfilesAndQuota(): void
    {
        if (!self::tableExists('account_profiles')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS account_profiles (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        name VARCHAR(120) NOT NULL DEFAULT \'\',
                        monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0,
                        storage_quota_bytes BIGINT NOT NULL DEFAULT 209715200,
                        description TEXT NOT NULL,
                        is_active TINYINT NOT NULL DEFAULT 1,
                        created_at DATETIME NULL,
                        updated_at DATETIME NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS account_profiles (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        name TEXT NOT NULL DEFAULT \'\',
                        monthly_price REAL NOT NULL DEFAULT 0,
                        storage_quota_bytes INTEGER NOT NULL DEFAULT 209715200,
                        description TEXT NOT NULL DEFAULT \'\',
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_at TEXT,
                        updated_at TEXT
                    )'
                );
            }
        }
        if (self::tableExists('users')) {
            $quotaType = self::driver() === 'mysql' ? 'BIGINT NOT NULL DEFAULT 209715200' : 'INTEGER NOT NULL DEFAULT 209715200';
            $profileType = self::driver() === 'mysql' ? 'INT UNSIGNED NULL' : 'INTEGER NULL';
            self::ensureColumn('users', 'storage_quota_bytes', $quotaType);
            self::ensureColumn('users', 'account_profile_id', $profileType);
        }
        $count = (int) (self::fetch('SELECT COUNT(*) AS c FROM account_profiles')['c'] ?? 0);
        if ($count === 0) {
            $now = date('Y-m-d H:i:s');
            $defaults = [
                ['Base', 0, 209715200, 'Profilo base: 200 MB di spazio file.'],
                ['Plus', 9.90, 1073741824, 'Profilo Plus: 1 GB di spazio file.'],
                ['Pro', 19.90, 5368709120, 'Profilo Pro: 5 GB di spazio file.'],
            ];
            foreach ($defaults as [$name, $price, $bytes, $desc]) {
                self::insert(
                    'INSERT INTO account_profiles (name, monthly_price, storage_quota_bytes, description, is_active, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 1, ?, ?)',
                    [$name, $price, $bytes, $desc, $now, $now]
                );
            }
        }
    }

    private static function ensurePageMenuOrderColumn(): void
    {
        if (!self::tableExists('pages')) {
            return;
        }
        $int0 = self::driver() === 'mysql' ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        self::ensureColumn('pages', 'menu_order', $int0);
        // Assegna un ordine iniziale alle pagine ancora a 0, in base al titolo.
        $rows = self::fetchAll('SELECT id FROM pages WHERE menu_order = 0 ORDER BY is_home DESC, title ASC, id ASC');
        if (count($rows) <= 1) {
            // Una sola a 0: ok. Se molte sono a 0, rinumera solo se tutte sono 0.
            $zeroCount = (int) (self::fetch('SELECT COUNT(*) AS c FROM pages WHERE menu_order = 0')['c'] ?? 0);
            $total = (int) (self::fetch('SELECT COUNT(*) AS c FROM pages')['c'] ?? 0);
            if ($zeroCount === 0 || $zeroCount < $total) {
                return;
            }
        } else {
            $zeroCount = (int) (self::fetch('SELECT COUNT(*) AS c FROM pages WHERE menu_order = 0')['c'] ?? 0);
            $total = (int) (self::fetch('SELECT COUNT(*) AS c FROM pages')['c'] ?? 0);
            if ($zeroCount < $total) {
                return;
            }
        }
        $n = 10;
        foreach (self::fetchAll('SELECT id FROM pages ORDER BY is_home DESC, title ASC, id ASC') as $row) {
            self::execute('UPDATE pages SET menu_order = ? WHERE id = ?', [$n, (int) $row['id']]);
            $n += 10;
        }
    }

    private static function ensurePaidPlanColumns(): void
    {
        if (!self::tableExists('account_profiles')) {
            self::ensureAccountProfilesAndQuota();
        }
        if (!self::tableExists('account_profiles')) {
            return;
        }
        $mysql = self::driver() === 'mysql';
        $flag = $mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $flagOn = $mysql ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        $dec = $mysql ? 'DECIMAL(12,2) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0';
        $int0 = $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $text = "TEXT NOT NULL DEFAULT ''";
        $varchar = static function (int $n, string $def = '') use ($mysql): string {
            if ($mysql) {
                return 'VARCHAR(' . $n . ') NOT NULL DEFAULT ' . self::pdo()->quote($def);
            }

            return "TEXT NOT NULL DEFAULT '" . str_replace("'", "''", $def) . "'";
        };

        self::ensureColumn('account_profiles', 'annual_price', $dec);
        self::ensureColumn('account_profiles', 'max_users', $int0);
        self::ensureColumn('account_profiles', 'allowed_modules_json', $text);
        self::ensureColumn('account_profiles', 'ai_daily_limit', $int0);
        self::ensureColumn('account_profiles', 'trial_days', $int0);
        self::ensureColumn('account_profiles', 'stripe_price_id', $varchar(120));
        self::ensureColumn('account_profiles', 'features_text', $text);
        self::ensureColumn('account_profiles', 'badge', $varchar(80));
        self::ensureColumn('account_profiles', 'sort_order', $int0);
        self::ensureColumn('account_profiles', 'is_public', $flagOn);
        self::ensureColumn('account_profiles', 'is_trial_default', $flag);

        if (self::tableExists('users')) {
            self::ensureColumn('users', 'trial_ends_at', $mysql ? 'DATE NULL' : 'TEXT');
            self::ensureColumn('users', 'subscription_status', $varchar(20, 'active'));
            self::ensureColumn('users', 'subscription_ends_at', $mysql ? 'DATE NULL' : 'TEXT');
            self::ensureColumn('users', 'stripe_customer_id', $varchar(120));
            self::ensureColumn('users', 'stripe_subscription_id', $varchar(120));
            // Solo valori vuoti/legacy → active. Non toccare 'none' (scelta admin / pre-trial).
            self::execute(
                "UPDATE users SET subscription_status = 'active'
                 WHERE subscription_status IS NULL OR TRIM(subscription_status) = ''"
            );
        }

        // Se nessun piano è prova di default, marca il più economico attivo.
        $hasTrial = (int) (self::fetch(
            'SELECT COUNT(*) AS c FROM account_profiles WHERE is_trial_default = 1'
        )['c'] ?? 0);
        if ($hasTrial === 0) {
            $row = self::fetch(
                'SELECT id FROM account_profiles WHERE is_active = 1 ORDER BY monthly_price ASC, id ASC LIMIT 1'
            );
            if ($row !== null) {
                self::execute(
                    'UPDATE account_profiles SET is_trial_default = 1, trial_days = CASE WHEN trial_days < 1 THEN 14 ELSE trial_days END WHERE id = ?',
                    [(int) $row['id']]
                );
            }
        }
    }

    private static function ensureHouseholdPrivacyColumn(): void
    {
        if (!self::tableExists('households')) {
            return;
        }
        self::ensureColumn('households', 'privacy_text', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureUserModulesColumn(): void
    {
        if (!self::tableExists('users')) {
            return;
        }
        self::ensureColumn('users', 'modules_json', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureCommercialDocsTable(): void
    {
        if (self::tableExists('commercial_docs')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS commercial_docs (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    household_id INT NOT NULL,
                    kind VARCHAR(20) NOT NULL,
                    number VARCHAR(80) NOT NULL DEFAULT \'\',
                    doc_date DATE NOT NULL,
                    customer_name VARCHAR(200) NOT NULL DEFAULT \'\',
                    customer_vat VARCHAR(40) NOT NULL DEFAULT \'\',
                    customer_address TEXT NOT NULL,
                    status VARCHAR(40) NOT NULL DEFAULT \'bozza\',
                    currency VARCHAR(8) NOT NULL DEFAULT \'EUR\',
                    notes TEXT NOT NULL,
                    lines_json LONGTEXT NOT NULL,
                    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    shared_with_family TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_commercial_house_kind (household_id, kind, doc_date),
                    INDEX idx_commercial_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS commercial_docs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                household_id INTEGER NOT NULL,
                kind TEXT NOT NULL,
                number TEXT NOT NULL DEFAULT \'\',
                doc_date TEXT NOT NULL,
                customer_name TEXT NOT NULL DEFAULT \'\',
                customer_vat TEXT NOT NULL DEFAULT \'\',
                customer_address TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL DEFAULT \'bozza\',
                currency TEXT NOT NULL DEFAULT \'EUR\',
                notes TEXT NOT NULL DEFAULT \'\',
                lines_json TEXT NOT NULL DEFAULT \'[]\',
                total_amount REAL NOT NULL DEFAULT 0,
                shared_with_family INTEGER NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_commercial_house_kind ON commercial_docs (household_id, kind, doc_date)');
    }

    private static function ensureWorkShiftsTable(): void
    {
        if (self::tableExists('work_shifts')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS work_shifts (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    person_id INT NULL,
                    user_id INT NULL,
                    created_by INT NOT NULL,
                    shift_date DATE NOT NULL,
                    start_time VARCHAR(8) NOT NULL DEFAULT \'09:00\',
                    end_time VARCHAR(8) NOT NULL DEFAULT \'18:00\',
                    label VARCHAR(160) NOT NULL DEFAULT \'\',
                    color VARCHAR(16) NOT NULL DEFAULT \'#1F5C45\',
                    notes TEXT NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_shifts_house_date (household_id, shift_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS work_shifts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                person_id INTEGER,
                user_id INTEGER,
                created_by INTEGER NOT NULL,
                shift_date TEXT NOT NULL,
                start_time TEXT NOT NULL DEFAULT \'09:00\',
                end_time TEXT NOT NULL DEFAULT \'18:00\',
                label TEXT NOT NULL DEFAULT \'\',
                color TEXT NOT NULL DEFAULT \'#1F5C45\',
                notes TEXT NOT NULL DEFAULT \'\',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_shifts_house_date ON work_shifts (household_id, shift_date)');
    }

    private static function ensureWorkReportAttachmentsTable(): void
    {
        if (self::tableExists('work_report_attachments')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS work_report_attachments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    work_report_id INT NOT NULL,
                    user_id INT NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(255) NOT NULL,
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_work_report_attachments_report ON work_report_attachments (work_report_id, id)');
            self::pdo()->exec('CREATE INDEX idx_work_report_attachments_user ON work_report_attachments (user_id, id)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS work_report_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                work_report_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL DEFAULT \'\',
                path TEXT NOT NULL,
                mime TEXT NOT NULL DEFAULT \'\',
                size_bytes INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_work_report_attachments_report ON work_report_attachments (work_report_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_work_report_attachments_user ON work_report_attachments (user_id, id)');
    }

    private static function ensureTransactionAttachmentsTable(): void
    {
        if (self::tableExists('transaction_attachments')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS transaction_attachments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    transaction_id INT NOT NULL,
                    user_id INT NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(255) NOT NULL,
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_transaction_attachments_tx ON transaction_attachments (transaction_id, id)');
            self::pdo()->exec('CREATE INDEX idx_transaction_attachments_user ON transaction_attachments (user_id, id)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS transaction_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                transaction_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL DEFAULT \'\',
                path TEXT NOT NULL,
                mime TEXT NOT NULL DEFAULT \'\',
                size_bytes INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_transaction_attachments_tx ON transaction_attachments (transaction_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_transaction_attachments_user ON transaction_attachments (user_id, id)');
    }

    private static function ensureUserAndPeoplePhotoColumns(): void
    {
        if (self::tableExists('users')) {
            self::ensureColumn('users', 'photo_path', "TEXT NOT NULL DEFAULT ''");
            self::ensureColumn('users', 'username', "TEXT NOT NULL DEFAULT ''");
        }
        if (self::tableExists('household_people')) {
            self::ensureColumn('household_people', 'photo_path', "TEXT NOT NULL DEFAULT ''");
        }
    }

    private static function ensureHouseholdRolePermissionsColumn(): void
    {
        if (!self::tableExists('household_roles')) {
            return;
        }
        self::ensureColumn('household_roles', 'permissions', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureHouseholdPeopleTables(): void
    {
        if (!self::tableExists('household_roles')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_roles (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        name VARCHAR(120) NOT NULL,
                        code VARCHAR(80) NOT NULL DEFAULT \'\',
                        description VARCHAR(500) NOT NULL DEFAULT \'\',
                        permissions TEXT NOT NULL,
                        is_active TINYINT NOT NULL DEFAULT 1,
                        sort_order INT NOT NULL DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX idx_household_roles_house ON household_roles (household_id, sort_order, id)');
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_roles (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        name TEXT NOT NULL,
                        code TEXT NOT NULL DEFAULT \'\',
                        description TEXT NOT NULL DEFAULT \'\',
                        permissions TEXT NOT NULL DEFAULT \'\',
                        is_active INTEGER NOT NULL DEFAULT 1,
                        sort_order INTEGER NOT NULL DEFAULT 0,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_household_roles_house ON household_roles (household_id, sort_order, id)');
            }
        }
        self::ensureHouseholdRolePermissionsColumn();
        if (!self::tableExists('household_people')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_people (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        user_id INT NULL,
                        role_id INT NULL,
                        first_name VARCHAR(120) NOT NULL DEFAULT \'\',
                        last_name VARCHAR(120) NOT NULL DEFAULT \'\',
                        birth_date TEXT NULL,
                        address VARCHAR(500) NOT NULL DEFAULT \'\',
                        postal_code VARCHAR(20) NOT NULL DEFAULT \'\',
                        city VARCHAR(120) NOT NULL DEFAULT \'\',
                        province VARCHAR(10) NOT NULL DEFAULT \'\',
                        email VARCHAR(190) NOT NULL DEFAULT \'\',
                        phone VARCHAR(60) NOT NULL DEFAULT \'\',
                        contact_id INT NULL,
                        photo_path VARCHAR(255) NOT NULL DEFAULT \'\',
                        is_active TINYINT NOT NULL DEFAULT 1,
                        notes TEXT,
                        created_by INT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX idx_household_people_house ON household_people (household_id, is_active, id)');
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_people (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        user_id INTEGER,
                        role_id INTEGER,
                        first_name TEXT NOT NULL DEFAULT \'\',
                        last_name TEXT NOT NULL DEFAULT \'\',
                        birth_date TEXT,
                        address TEXT NOT NULL DEFAULT \'\',
                        postal_code TEXT NOT NULL DEFAULT \'\',
                        city TEXT NOT NULL DEFAULT \'\',
                        province TEXT NOT NULL DEFAULT \'\',
                        email TEXT NOT NULL DEFAULT \'\',
                        phone TEXT NOT NULL DEFAULT \'\',
                        contact_id INTEGER,
                        photo_path TEXT NOT NULL DEFAULT \'\',
                        is_active INTEGER NOT NULL DEFAULT 1,
                        notes TEXT NOT NULL DEFAULT \'\',
                        created_by INTEGER,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_household_people_house ON household_people (household_id, is_active, id)');
            }
        }
        if (!self::tableExists('household_person_documents')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_person_documents (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        person_id INT NOT NULL,
                        household_id INT NOT NULL,
                        user_id INT NOT NULL,
                        title VARCHAR(200) NOT NULL DEFAULT \'\',
                        original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                        path VARCHAR(255) NOT NULL,
                        mime VARCHAR(120) NOT NULL DEFAULT \'\',
                        size_bytes INT NOT NULL DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX idx_household_person_docs ON household_person_documents (person_id, id)');
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS household_person_documents (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        person_id INTEGER NOT NULL,
                        household_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        title TEXT NOT NULL DEFAULT \'\',
                        original_name TEXT NOT NULL DEFAULT \'\',
                        path TEXT NOT NULL,
                        mime TEXT NOT NULL DEFAULT \'\',
                        size_bytes INTEGER NOT NULL DEFAULT 0,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_household_person_docs ON household_person_documents (person_id, id)');
            }
        }
    }

    private static function ensureCompanyAssetMetaColumns(): void
    {
        if (!self::tableExists('company_assets')) {
            return;
        }
        self::ensureColumn('company_assets', 'supplier', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('company_assets', 'category', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('company_assets', 'cost_center', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('company_assets', 'description', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('company_assets', 'invoice_number', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('company_assets', 'document_date', 'TEXT');
        self::ensureColumn('company_assets', 'currency', "TEXT NOT NULL DEFAULT 'EUR'");
        self::ensureCompanyAssetFileTypeColumn();
    }

    private static function ensureCompanyAssetFileTypeColumn(): void
    {
        if (!self::tableExists('company_assets')) {
            return;
        }
        self::ensureColumn('company_assets', 'file_type', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureCompanyAssetExpiryColumns(): void
    {
        if (!self::tableExists('company_assets')) {
            return;
        }
        self::ensureColumn('company_assets', 'expires_on', 'TEXT');
        self::ensureColumn('company_assets', 'remind_expiry', 'INTEGER NOT NULL DEFAULT 1');
        self::ensureColumn('company_assets', 'deadline_id', 'INTEGER');
    }

    private static function ensureCompanyAssetFolders(): void
    {
        if (!self::tableExists('company_asset_folders')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS company_asset_folders (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        user_id INT NOT NULL,
                        kind VARCHAR(20) NOT NULL,
                        parent_id INT UNSIGNED NULL,
                        name VARCHAR(160) NOT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_asset_folders_house (household_id, kind, parent_id),
                        INDEX idx_asset_folders_parent (parent_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS company_asset_folders (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        kind TEXT NOT NULL,
                        parent_id INTEGER,
                        name TEXT NOT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec(
                    'CREATE INDEX IF NOT EXISTS idx_asset_folders_house
                     ON company_asset_folders (household_id, kind, parent_id)'
                );
                self::pdo()->exec(
                    'CREATE INDEX IF NOT EXISTS idx_asset_folders_parent
                     ON company_asset_folders (parent_id)'
                );
            }
        }
        if (self::tableExists('company_assets')) {
            self::ensureColumn('company_assets', 'folder_id', 'INTEGER');
        }
    }

    private static function ensureCompanyAssetReadsTable(): void
    {
        if (self::tableExists('company_asset_reads')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS company_asset_reads (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    asset_id BIGINT UNSIGNED NOT NULL,
                    user_id BIGINT UNSIGNED NOT NULL,
                    read_at TIMESTAMP NULL,
                    author_notified TINYINT NOT NULL DEFAULT 0,
                    UNIQUE KEY uq_asset_reader (asset_id, user_id),
                    INDEX idx_asset_reads_author (asset_id, author_notified)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );

            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS company_asset_reads (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                asset_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                read_at TEXT,
                author_notified INTEGER NOT NULL DEFAULT 0,
                UNIQUE (asset_id, user_id)
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_asset_reads_author ON company_asset_reads (asset_id, author_notified)');
    }

    private static function ensureDeadlineCostCenterColumn(): void
    {
        if (!self::tableExists('deadlines')) {
            return;
        }
        self::ensureColumn('deadlines', 'cost_center', "TEXT NOT NULL DEFAULT ''");
    }

    /**
     * Schema v51: centro di costo sugli avvenimenti (stesso concetto delle scadenze).
     * Idempotente: safe da richiamare in repair.
     */
    /**
     * Schema v52: schede contabili / partitario e allegati.
     * Idempotente: CREATE TABLE IF NOT EXISTS, safe da richiamare in repair.
     */
    private static function ensureAccountingLedgersTables(): void
    {
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS accounting_ledgers (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    subject VARCHAR(160) NOT NULL DEFAULT \'\',
                    invoice_on VARCHAR(10) NOT NULL,
                    description VARCHAR(240) NOT NULL DEFAULT \'\',
                    taxable_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    pension_fund_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
                    pension_fund_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    vat_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
                    vat_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    debit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    credit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    collection_days INT NULL,
                    paid_on VARCHAR(10) NOT NULL DEFAULT \'\',
                    payment_description VARCHAR(240) NOT NULL DEFAULT \'\',
                    cost_center VARCHAR(120) NOT NULL DEFAULT \'\',
                    notes TEXT NULL,
                    withholding_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
                    withholding_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    net_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    hide_from_family TINYINT NOT NULL DEFAULT 0,
                    is_completed TINYINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS accounting_ledger_attachments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    ledger_id INT NOT NULL,
                    user_id INT NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(255) NOT NULL,
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
        } else {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS accounting_ledgers (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL,
                    subject TEXT NOT NULL DEFAULT \'\',
                    invoice_on TEXT NOT NULL,
                    description TEXT NOT NULL DEFAULT \'\',
                    taxable_amount REAL NOT NULL DEFAULT 0,
                    pension_fund_percent REAL NOT NULL DEFAULT 0,
                    pension_fund_amount REAL NOT NULL DEFAULT 0,
                    vat_percent REAL NOT NULL DEFAULT 0,
                    vat_amount REAL NOT NULL DEFAULT 0,
                    total_amount REAL NOT NULL DEFAULT 0,
                    debit_amount REAL NOT NULL DEFAULT 0,
                    credit_amount REAL NOT NULL DEFAULT 0,
                    collection_days INTEGER,
                    paid_on TEXT NOT NULL DEFAULT \'\',
                    payment_description TEXT NOT NULL DEFAULT \'\',
                    cost_center TEXT NOT NULL DEFAULT \'\',
                    notes TEXT NOT NULL DEFAULT \'\',
                    withholding_percent REAL NOT NULL DEFAULT 0,
                    withholding_amount REAL NOT NULL DEFAULT 0,
                    net_amount REAL NOT NULL DEFAULT 0,
                    hide_from_family INTEGER NOT NULL DEFAULT 0,
                    is_completed INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS accounting_ledger_attachments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ledger_id INTEGER NOT NULL,
                    user_id INTEGER NOT NULL,
                    original_name TEXT NOT NULL DEFAULT \'\',
                    path TEXT NOT NULL,
                    mime TEXT NOT NULL DEFAULT \'\',
                    size_bytes INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )'
            );
        }
        if (self::driver() === 'mysql') {
            try {
                self::pdo()->exec('CREATE INDEX idx_ledgers_user ON accounting_ledgers (user_id)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_ledgers_subject ON accounting_ledgers (subject, invoice_on)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_ledgers_date ON accounting_ledgers (invoice_on)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_ledger_attachments_ledger ON accounting_ledger_attachments (ledger_id, id)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_ledger_attachments_user ON accounting_ledger_attachments (user_id, id)');
            } catch (\Throwable) {
            }

            return;
        }
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ledgers_user ON accounting_ledgers (user_id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ledgers_subject ON accounting_ledgers (subject, invoice_on)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ledgers_date ON accounting_ledgers (invoice_on)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ledger_attachments_ledger ON accounting_ledger_attachments (ledger_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_ledger_attachments_user ON accounting_ledger_attachments (user_id, id)');
    }

    /**
     * Schema v53: note e ritenuta d'acconto sulle schede contabili.
     * Idempotente: ensureColumn + ricalcolo importo/netto.
     */
    private static function ensureAccountingLedgerNotesAndWithholding(): void
    {
        if (!self::tableExists('accounting_ledgers')) {
            self::ensureAccountingLedgersTables();
        }
        if (!self::tableExists('accounting_ledgers')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::ensureColumn('accounting_ledgers', 'notes', 'TEXT NULL');
            self::ensureColumn('accounting_ledgers', 'withholding_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'withholding_amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'net_amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0');
        } else {
            self::ensureColumn('accounting_ledgers', 'notes', "TEXT NOT NULL DEFAULT ''");
            self::ensureColumn('accounting_ledgers', 'withholding_percent', 'REAL NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'withholding_amount', 'REAL NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'net_amount', 'REAL NOT NULL DEFAULT 0');
        }
        self::execute(
            "UPDATE accounting_ledgers SET notes = '' WHERE notes IS NULL"
        );
        self::execute(
            'UPDATE accounting_ledgers
             SET withholding_amount = ROUND(COALESCE(taxable_amount, 0) * COALESCE(withholding_percent, 0) / 100.0, 2),
                 net_amount = ROUND(COALESCE(total_amount, 0) - (COALESCE(taxable_amount, 0) * COALESCE(withholding_percent, 0) / 100.0), 2)'
        );
    }

    /**
     * Schema v54: IVA in percentuale sulle schede contabili.
     * Aggiunge vat_percent e la ricava dagli importi già salvati, senza toccare vat_amount né total_amount.
     */
    private static function ensureAccountingLedgerVatPercent(): void
    {
        if (!self::tableExists('accounting_ledgers')) {
            self::ensureAccountingLedgersTables();
        }
        if (!self::tableExists('accounting_ledgers')) {
            return;
        }
        $added = !self::columnExists('accounting_ledgers', 'vat_percent');
        if (self::driver() === 'mysql') {
            self::ensureColumn('accounting_ledgers', 'vat_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0');
        } else {
            self::ensureColumn('accounting_ledgers', 'vat_percent', 'REAL NOT NULL DEFAULT 0');
        }
        if (!$added && !self::columnExists('accounting_ledgers', 'vat_percent')) {
            return;
        }
        // Solo righe ancora a 0: non sovrascrive una percentuale già salvata e non modifica gli importi.
        self::execute(
            'UPDATE accounting_ledgers
             SET vat_percent = CASE
                WHEN COALESCE(taxable_amount, 0) = 0 THEN 0
                ELSE ROUND(COALESCE(vat_amount, 0) * 100.0 / taxable_amount, 2)
             END
             WHERE COALESCE(vat_percent, 0) = 0
               AND COALESCE(taxable_amount, 0) <> 0
               AND COALESCE(vat_amount, 0) <> 0'
        );
    }

    /**
     * Schema v55: cassa previdenziale (% e importo) sulle schede contabili.
     * Le schede già salvate restano a cassa 0: nessun importo esistente viene riscritto.
     */
    private static function ensureAccountingLedgerPensionFund(): void
    {
        if (!self::tableExists('accounting_ledgers')) {
            self::ensureAccountingLedgersTables();
        }
        if (!self::tableExists('accounting_ledgers')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::ensureColumn('accounting_ledgers', 'pension_fund_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'pension_fund_amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0');
        } else {
            self::ensureColumn('accounting_ledgers', 'pension_fund_percent', 'REAL NOT NULL DEFAULT 0');
            self::ensureColumn('accounting_ledgers', 'pension_fund_amount', 'REAL NOT NULL DEFAULT 0');
        }
    }

    /** Stato «completata» delle schede contabili (come le scadenze); nessun importo viene toccato. */
    private static function ensureAccountingLedgerCompleted(): void
    {
        if (!self::tableExists('accounting_ledgers')) {
            self::ensureAccountingLedgersTables();
        }
        if (!self::tableExists('accounting_ledgers')) {
            return;
        }
        self::ensureColumn(
            'accounting_ledgers',
            'is_completed',
            self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'
        );
    }

    private static function ensureEventCostCenterColumn(): void
    {
        if (!self::tableExists('events')) {
            return;
        }
        $type = self::driver() === 'mysql' ? "VARCHAR(120) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        self::ensureColumn('events', 'cost_center', $type);
    }

    /**
     * Schema v60: Ricorda «Dal..al» e tutto il giorno sugli avvenimenti. Idempotente.
     */
    private static function ensureEventRemindColumns(): void
    {
        if (!self::tableExists('events')) {
            return;
        }
        $flag0 = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $flag1 = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        self::ensureColumn('events', 'remind_from', 'TEXT');
        self::ensureColumn('events', 'remind_to', 'TEXT');
        self::ensureColumn('events', 'remind_all_day', $flag1);
        self::ensureColumn('events', 'alert_muted', $flag0);
    }

    /**
     * Schema v61: flag attivo sugli avvenimenti. Default 1: gli esistenti restano visibili.
     * Idempotente; il chiamante non blocca il boot.
     */
    private static function ensureEventActiveColumn(): void
    {
        if (!self::tableExists('events')) {
            return;
        }
        $flag1 = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        self::ensureColumn('events', 'is_active', $flag1);
    }

    /**
     * Schema v59: URL facoltativo su eventi e scadenze. Idempotente.
     * Le righe già salvate restano con URL vuoto.
     */
    private static function ensureEventAndDeadlineUrlColumns(): void
    {
        $type = self::driver() === 'mysql' ? "VARCHAR(500) NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''";
        if (self::tableExists('events')) {
            self::ensureColumn('events', 'url', $type);
        }
        if (self::tableExists('deadlines')) {
            self::ensureColumn('deadlines', 'url', $type);
        }
    }

    /**
     * Titolo avvenimento: allarga la colonna se è più corta del limite del form.
     * SQLite TEXT non ha un tetto breve. Su MySQL si interviene solo se events.title
     * è un VARCHAR più corto di Event::TITLE_MAX. Idempotente; il chiamante non blocca il boot.
     */
    private static function ensureEventTitleLength(): void
    {
        if (!self::tableExists('events') || !self::columnExists('events', 'title')) {
            return;
        }
        if (self::driver() !== 'mysql') {
            return;
        }
        $row = self::fetch(
            'SELECT DATA_TYPE AS data_type, CHARACTER_MAXIMUM_LENGTH AS max_len
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['events', 'title']
        );
        $type = strtolower((string) ($row['data_type'] ?? ''));
        if (in_array($type, ['text', 'tinytext', 'mediumtext', 'longtext'], true)) {
            return;
        }
        $maxLen = $row['max_len'] ?? null;
        if ($maxLen !== null && (int) $maxLen >= \App\Models\Event::TITLE_MAX) {
            return;
        }
        self::pdo()->exec(
            'ALTER TABLE `events` MODIFY COLUMN `title` VARCHAR(' . (int) \App\Models\Event::TITLE_MAX . ') NOT NULL'
        );
    }

    /**
     * Schema v58: allegati su scadenze ed eventi del calendario.
     * Idempotente: CREATE TABLE IF NOT EXISTS, safe da richiamare in repair.
     */
    private static function ensureDeadlineAndEventAttachmentsTables(): void
    {
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS deadline_attachments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    deadline_id INT NOT NULL,
                    user_id INT NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(255) NOT NULL,
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS event_attachments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    event_id INT NOT NULL,
                    user_id INT NOT NULL,
                    original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                    path VARCHAR(255) NOT NULL,
                    mime VARCHAR(120) NOT NULL DEFAULT \'\',
                    size_bytes INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            try {
                self::pdo()->exec('CREATE INDEX idx_deadline_attachments_deadline ON deadline_attachments (deadline_id, id)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_deadline_attachments_user ON deadline_attachments (user_id, id)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_event_attachments_event ON event_attachments (event_id, id)');
            } catch (\Throwable) {
            }
            try {
                self::pdo()->exec('CREATE INDEX idx_event_attachments_user ON event_attachments (user_id, id)');
            } catch (\Throwable) {
            }

            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS deadline_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                deadline_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL DEFAULT \'\',
                path TEXT NOT NULL,
                mime TEXT NOT NULL DEFAULT \'\',
                size_bytes INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS event_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL DEFAULT \'\',
                path TEXT NOT NULL,
                mime TEXT NOT NULL DEFAULT \'\',
                size_bytes INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_deadline_attachments_deadline ON deadline_attachments (deadline_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_deadline_attachments_user ON deadline_attachments (user_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_event_attachments_event ON event_attachments (event_id, id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_event_attachments_user ON event_attachments (user_id, id)');
    }

    /**
     * Schema v50: cartelle archivio scadenze + flag reminder (intervallo / tutto il giorno).
     * Idempotente: safe da richiamare in repair.
     */
    private static function ensureDeadlineArchiveAndRemindColumns(): void
    {
        self::ensureDeadlineArchiveFoldersTable();
        if (!self::tableExists('deadlines')) {
            return;
        }
        $flag0 = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $flag1 = self::driver() === 'mysql' ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        self::ensureColumn('deadlines', 'is_archived', $flag0);
        self::ensureColumn('deadlines', 'archive_folder_id', 'INTEGER');
        self::ensureColumn('deadlines', 'archived_at', 'TEXT');
        self::ensureColumn('deadlines', 'remind_from', 'TEXT');
        self::ensureColumn('deadlines', 'remind_to', 'TEXT');
        // Default 1: esistenti e nuove restano coerenti col comportamento «giornaliero» precedente.
        self::ensureColumn('deadlines', 'remind_all_day', $flag1);
    }

    private static function ensureDeadlineArchiveFoldersTable(): void
    {
        if (self::tableExists('deadline_archive_folders')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS deadline_archive_folders (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    name VARCHAR(120) NOT NULL,
                    created_at TIMESTAMP NULL,
                    updated_at TIMESTAMP NULL,
                    KEY idx_deadline_archive_folders_user (user_id)
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS deadline_archive_folders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec(
            'CREATE INDEX IF NOT EXISTS idx_deadline_archive_folders_user
             ON deadline_archive_folders (user_id)'
        );
    }

    private static function ensureDeadlineRecipientTypeColumn(): void
    {
        if (!self::tableExists('deadlines')) {
            return;
        }
        self::ensureColumn('deadlines', 'recipient_type', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureHouseholdParamOptionsTable(): void
    {
        if (self::tableExists('household_param_options')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS household_param_options (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    catalog VARCHAR(64) NOT NULL,
                    option_key VARCHAR(80) NOT NULL,
                    option_label VARCHAR(160) NOT NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    is_active TINYINT NOT NULL DEFAULT 1,
                    created_at TIMESTAMP NULL,
                    updated_at TIMESTAMP NULL,
                    UNIQUE KEY uq_household_param (household_id, catalog, option_key),
                    KEY idx_household_param_catalog (household_id, catalog)
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS household_param_options (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                catalog TEXT NOT NULL,
                option_key TEXT NOT NULL,
                option_label TEXT NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT,
                updated_at TEXT,
                UNIQUE (household_id, catalog, option_key)
            )'
        );
        self::pdo()->exec(
            'CREATE INDEX IF NOT EXISTS idx_household_param_catalog
             ON household_param_options (household_id, catalog)'
        );
    }

    private static function ensureTrashItemsTable(): void
    {
        if (self::tableExists('trash_items')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS trash_items (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    entity_type VARCHAR(40) NOT NULL,
                    entity_id INT NOT NULL,
                    title VARCHAR(200) NOT NULL,
                    summary VARCHAR(500) NOT NULL DEFAULT \'\',
                    payload_json LONGTEXT NOT NULL,
                    deleted_at TIMESTAMP NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_trash_user (user_id, deleted_at)
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS trash_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                summary TEXT NOT NULL DEFAULT \'\',
                payload_json TEXT NOT NULL,
                deleted_at TEXT,
                created_at TEXT,
                updated_at TEXT
            )'
        );
        self::pdo()->exec(
            'CREATE INDEX IF NOT EXISTS idx_trash_user ON trash_items (user_id, deleted_at)'
        );
    }

    private static function ensureWarehouseTables(): void
    {
        if (self::tableExists('warehouse_movements')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS warehouse_brands (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    user_id INT NOT NULL,
                    name VARCHAR(120) NOT NULL,
                    notes TEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS warehouse_categories (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    user_id INT NOT NULL,
                    name VARCHAR(120) NOT NULL,
                    notes TEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS warehouse_products (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    user_id INT NOT NULL,
                    brand_id INT NULL,
                    category_id INT NULL,
                    sku VARCHAR(40) NOT NULL DEFAULT \'\',
                    name VARCHAR(160) NOT NULL,
                    unit VARCHAR(16) NOT NULL DEFAULT \'pz\',
                    min_qty DOUBLE NOT NULL DEFAULT 0,
                    unit_cost DOUBLE NOT NULL DEFAULT 0,
                    location VARCHAR(80) NOT NULL DEFAULT \'\',
                    notes TEXT NOT NULL,
                    is_active TINYINT NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS warehouse_movements (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    user_id INT NOT NULL,
                    product_id INT NOT NULL,
                    kind VARCHAR(12) NOT NULL,
                    qty DOUBLE NOT NULL,
                    unit_cost DOUBLE NULL,
                    supplier VARCHAR(120) NOT NULL DEFAULT \'\',
                    note VARCHAR(300) NOT NULL DEFAULT \'\',
                    happened_on VARCHAR(10) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_wh_brands_house ON warehouse_brands (household_id, name)');
            self::pdo()->exec('CREATE INDEX idx_wh_categories_house ON warehouse_categories (household_id, name)');
            self::pdo()->exec('CREATE INDEX idx_wh_products_house ON warehouse_products (household_id, name)');
            self::pdo()->exec('CREATE INDEX idx_wh_moves_product ON warehouse_movements (product_id, happened_on, id)');
            self::pdo()->exec('CREATE INDEX idx_wh_moves_house ON warehouse_movements (household_id, happened_on)');
            return;
        }
        self::execSchemaFile();
    }

    private static function ensureCompanyAssetsTables(): void
    {
        if (!self::tableExists('company_assets')) {
            if (self::driver() === 'mysql') {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS company_assets (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        household_id INT NOT NULL,
                        kind VARCHAR(20) NOT NULL,
                        title VARCHAR(200) NOT NULL DEFAULT \'\',
                        original_name VARCHAR(240) NOT NULL DEFAULT \'\',
                        path VARCHAR(255) NOT NULL,
                        mime VARCHAR(120) NOT NULL DEFAULT \'\',
                        size_bytes INT NOT NULL DEFAULT 0,
                        share_mode VARCHAR(20) NOT NULL DEFAULT \'private\',
                        supplier VARCHAR(200) NOT NULL DEFAULT \'\',
                        category VARCHAR(160) NOT NULL DEFAULT \'\',
                        cost_center VARCHAR(120) NOT NULL DEFAULT \'\',
                        description TEXT,
                        invoice_number VARCHAR(80) NOT NULL DEFAULT \'\',
                        document_date TEXT NULL,
                        currency VARCHAR(8) NOT NULL DEFAULT \'EUR\',
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX idx_company_assets_house ON company_assets (household_id, kind, id)');
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS company_assets (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        household_id INTEGER NOT NULL,
                        kind TEXT NOT NULL,
                        title TEXT NOT NULL DEFAULT \'\',
                        original_name TEXT NOT NULL DEFAULT \'\',
                        path TEXT NOT NULL,
                        mime TEXT NOT NULL DEFAULT \'\',
                        size_bytes INTEGER NOT NULL DEFAULT 0,
                        share_mode TEXT NOT NULL DEFAULT \'private\',
                        supplier TEXT NOT NULL DEFAULT \'\',
                        category TEXT NOT NULL DEFAULT \'\',
                        cost_center TEXT NOT NULL DEFAULT \'\',
                        description TEXT NOT NULL DEFAULT \'\',
                        invoice_number TEXT NOT NULL DEFAULT \'\',
                        document_date TEXT,
                        currency TEXT NOT NULL DEFAULT \'EUR\',
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
                self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_company_assets_house ON company_assets (household_id, kind, id)');
            }
        }
        if (self::tableExists('company_asset_shares')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS company_asset_shares (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    asset_id INT NOT NULL,
                    user_id INT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_asset_user (asset_id, user_id)
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS company_asset_shares (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                asset_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (asset_id, user_id)
            )'
        );
    }

    private static function ensureWorkReportsTable(): void
    {
        if (self::tableExists('work_reports')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS work_reports (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    report_date TEXT NOT NULL,
                    weather VARCHAR(80) NOT NULL DEFAULT \'\',
                    job_number VARCHAR(80) NOT NULL DEFAULT \'\',
                    site_description TEXT NOT NULL,
                    client_name VARCHAR(160) NOT NULL DEFAULT \'\',
                    supervisor_name VARCHAR(160) NOT NULL DEFAULT \'\',
                    work_description TEXT NOT NULL,
                    notes TEXT NOT NULL,
                    duration_minutes INT NOT NULL DEFAULT 0,
                    personnel_json LONGTEXT NOT NULL,
                    equipment_json LONGTEXT NOT NULL,
                    materials_json LONGTEXT NOT NULL,
                    subcontractors_json LONGTEXT NOT NULL,
                    shared_with_family TINYINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_work_reports_user ON work_reports (user_id, report_date)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS work_reports (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                report_date TEXT NOT NULL,
                weather TEXT NOT NULL DEFAULT \'\',
                job_number TEXT NOT NULL DEFAULT \'\',
                site_description TEXT NOT NULL DEFAULT \'\',
                client_name TEXT NOT NULL DEFAULT \'\',
                supervisor_name TEXT NOT NULL DEFAULT \'\',
                work_description TEXT NOT NULL DEFAULT \'\',
                notes TEXT NOT NULL DEFAULT \'\',
                duration_minutes INTEGER NOT NULL DEFAULT 0,
                personnel_json TEXT NOT NULL DEFAULT \'[]\',
                equipment_json TEXT NOT NULL DEFAULT \'[]\',
                materials_json TEXT NOT NULL DEFAULT \'[]\',
                subcontractors_json TEXT NOT NULL DEFAULT \'[]\',
                shared_with_family INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_work_reports_user ON work_reports (user_id, report_date)');
    }

    private static function ensureContactNotesTable(): void
    {
        if (self::tableExists('contact_notes')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS contact_notes (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    contact_id INT NOT NULL,
                    user_id INT NOT NULL,
                    body TEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_contact_notes_contact ON contact_notes (contact_id, id)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS contact_notes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                contact_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                body TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_contact_notes_contact ON contact_notes (contact_id, id)');
    }

    private static function ensureContactsTable(): void
    {
        if (self::tableExists('contacts')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS contacts (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    first_name VARCHAR(120) NOT NULL DEFAULT \'\',
                    last_name VARCHAR(120) NOT NULL DEFAULT \'\',
                    company VARCHAR(160) NOT NULL DEFAULT \'\',
                    display_as VARCHAR(200) NOT NULL DEFAULT \'\',
                    job_title VARCHAR(160) NOT NULL DEFAULT \'\',
                    address TEXT NOT NULL,
                    phone VARCHAR(60) NOT NULL DEFAULT \'\',
                    phone_other VARCHAR(60) NOT NULL DEFAULT \'\',
                    email VARCHAR(190) NOT NULL DEFAULT \'\',
                    pec VARCHAR(190) NOT NULL DEFAULT \'\',
                    notes TEXT NOT NULL,
                    latitude DOUBLE NULL,
                    longitude DOUBLE NULL,
                    shared_with_family TINYINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_contacts_user ON contacts (user_id)');
            self::pdo()->exec('CREATE INDEX idx_contacts_display ON contacts (user_id, display_as)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS contacts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                first_name TEXT NOT NULL DEFAULT \'\',
                last_name TEXT NOT NULL DEFAULT \'\',
                company TEXT NOT NULL DEFAULT \'\',
                display_as TEXT NOT NULL DEFAULT \'\',
                job_title TEXT NOT NULL DEFAULT \'\',
                address TEXT NOT NULL DEFAULT \'\',
                phone TEXT NOT NULL DEFAULT \'\',
                phone_other TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL DEFAULT \'\',
                pec TEXT NOT NULL DEFAULT \'\',
                notes TEXT NOT NULL DEFAULT \'\',
                latitude REAL,
                longitude REAL,
                shared_with_family INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_contacts_user ON contacts (user_id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_contacts_display ON contacts (user_id, display_as)');
    }

    private static function ensureDeadlinePaymentColumns(): void
    {
        self::ensureColumn('deadlines', 'payment_method', "TEXT NOT NULL DEFAULT ''");
        self::ensureColumn('deadlines', 'installment_number', 'INTEGER');
        self::ensureColumn('deadlines', 'installment_total', 'INTEGER');
    }

    private static function ensureDeadlineInstallmentGroupColumn(): void
    {
        self::ensureColumn('deadlines', 'installment_group_id', "TEXT NOT NULL DEFAULT ''");
        if (!self::tableExists('deadlines')) {
            return;
        }
        $rows = self::fetchAll(
            "SELECT id, user_id, title, installment_total, recipient, payer_mode,
                    COALESCE(payer_user_id, 0) AS payer_user_id, payer_other
             FROM deadlines
             WHERE payment_method = 'installments'
               AND COALESCE(installment_total, 0) > 1
               AND COALESCE(installment_group_id, '') = ''
             ORDER BY user_id ASC, title ASC, id ASC"
        );
        $groups = [];
        foreach ($rows as $row) {
            $key = (int) $row['user_id'] . "\0"
                . (string) $row['title'] . "\0"
                . (int) $row['installment_total'] . "\0"
                . (string) $row['recipient'] . "\0"
                . (string) $row['payer_mode'] . "\0"
                . (int) $row['payer_user_id'] . "\0"
                . (string) $row['payer_other'];
            if (!isset($groups[$key])) {
                $groups[$key] = bin2hex(random_bytes(8));
            }
            self::execute(
                'UPDATE deadlines SET installment_group_id = ?, updated_at = ? WHERE id = ?',
                [$groups[$key], date('Y-m-d H:i:s'), (int) $row['id']]
            );
        }
    }

    private static function ensureDeadlinePayerColumns(): void
    {
        self::ensureColumn('deadlines', 'payer_mode', "TEXT NOT NULL DEFAULT 'self'");
        self::ensureColumn('deadlines', 'payer_user_id', 'INTEGER');
        self::ensureColumn('deadlines', 'payer_other', "TEXT NOT NULL DEFAULT ''");
    }

    private static function ensureDeadlineCompletedColumns(): void
    {
        self::ensureColumn('deadlines', 'is_completed', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn('deadlines', 'prevent_auto_complete', 'INTEGER NOT NULL DEFAULT 0');
    }

    private static function ensureDeadlinesTable(): void
    {
        if (self::tableExists('deadlines')) {
            return;
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS deadlines (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    title TEXT NOT NULL,
                    description TEXT,
                    due_on TEXT NOT NULL,
                    amount DOUBLE NULL,
                    color VARCHAR(16) DEFAULT \'#C45C26\',
                    is_active TINYINT NOT NULL DEFAULT 1,
                    alert_muted TINYINT NOT NULL DEFAULT 0,
                    shared_with_family TINYINT NOT NULL DEFAULT 0,
                    remind_before_minutes INT NOT NULL DEFAULT 0,
                    payment_method VARCHAR(32) NOT NULL DEFAULT \'\',
                    installment_number INT NULL,
                    installment_total INT NULL,
                    installment_group_id VARCHAR(64) NOT NULL DEFAULT \'\',
                    recipient VARCHAR(160) NOT NULL DEFAULT \'\',
                    cost_center VARCHAR(120) NOT NULL DEFAULT \'\',
                    payer_mode VARCHAR(16) NOT NULL DEFAULT \'self\',
                    payer_user_id INT NULL,
                    payer_other VARCHAR(160) NOT NULL DEFAULT \'\',
                    is_completed TINYINT NOT NULL DEFAULT 0,
                    prevent_auto_complete TINYINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            self::pdo()->exec('CREATE INDEX idx_deadlines_user ON deadlines (user_id)');
            self::pdo()->exec('CREATE INDEX idx_deadlines_due ON deadlines (due_on)');
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS deadlines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                description TEXT DEFAULT \'\',
                due_on TEXT NOT NULL,
                amount REAL,
                color TEXT DEFAULT \'#C45C26\',
                is_active INTEGER NOT NULL DEFAULT 1,
                alert_muted INTEGER NOT NULL DEFAULT 0,
                shared_with_family INTEGER NOT NULL DEFAULT 0,
                remind_before_minutes INTEGER NOT NULL DEFAULT 0,
                payment_method TEXT NOT NULL DEFAULT \'\',
                installment_number INTEGER,
                installment_total INTEGER,
                installment_group_id TEXT NOT NULL DEFAULT \'\',
                recipient TEXT NOT NULL DEFAULT \'\',
                cost_center TEXT NOT NULL DEFAULT \'\',
                payer_mode TEXT NOT NULL DEFAULT \'self\',
                payer_user_id INTEGER,
                payer_other TEXT NOT NULL DEFAULT \'\',
                is_completed INTEGER NOT NULL DEFAULT 0,
                prevent_auto_complete INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_deadlines_user ON deadlines (user_id)');
        self::pdo()->exec('CREATE INDEX IF NOT EXISTS idx_deadlines_due ON deadlines (due_on)');
    }

    /** @return array<string, mixed>|null */
    public static function fetch(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function driver(): string
    {
        return Env::get('DB_CONNECTION', 'sqlite') ?: 'sqlite';
    }

    /** @return array<int, mixed> */
    private static function options(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
    }

    private static function schemaVersion(): int
    {
        $row = self::fetch('SELECT MAX(version) AS v FROM schema_migrations');

        return (int) ($row['v'] ?? 0);
    }

    private static function ensureMigrationsTable(): void
    {
        if (self::driver() === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (
                    version INT UNSIGNED NOT NULL PRIMARY KEY,
                    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )'
            );
            return;
        }
        self::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version INTEGER PRIMARY KEY,
                applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
    }

    private static function execSchemaFile(): void
    {
        $sqlFile = App::path('database/schema.sql');
        if (!is_file($sqlFile)) {
            return;
        }
        $sql = (string) file_get_contents($sqlFile);
        if (self::driver() === 'mysql') {
            $sql = str_replace('INTEGER PRIMARY KEY AUTOINCREMENT', 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', $sql);
            $sql = str_replace('DATETIME DEFAULT CURRENT_TIMESTAMP', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP', $sql);
        }
        self::pdo()->exec($sql);
    }

    /** Identificatore SQL sicuro: lettere/underscore, cifre ammesse dopo il primo carattere (email2, phone_row1_type…). */
    public static function isSafeIdent(string $name): bool
    {
        return preg_match('/^[a-z_][a-z0-9_]*$/', $name) === 1;
    }

    public static function tableExists(string $table): bool
    {
        if (!self::isSafeIdent($table)) {
            return false;
        }
        if (self::driver() === 'mysql') {
            $row = self::fetch(
                'SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );

            return (int) ($row['n'] ?? 0) > 0;
        }
        $row = self::fetch("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);

        return $row !== null;
    }

    public static function columnExists(string $table, string $column): bool
    {
        if (!self::isSafeIdent($table) || !self::isSafeIdent($column)) {
            return false;
        }
        if (!self::tableExists($table)) {
            return false;
        }
        if (self::driver() === 'mysql') {
            $row = self::fetch(
                'SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );

            return (int) ($row['n'] ?? 0) > 0;
        }
        foreach (self::fetchAll('PRAGMA table_info(' . $table . ')') as $col) {
            if (($col['name'] ?? '') === $column) {
                return true;
            }
        }

        return false;
    }

    /**
     * Schema v62: anagrafiche fiscali, emissione fatture, log, numerazione e incassi.
     * Idempotente e non distruttiva: aggiunge colonne e tabelle, non riscrive documenti esistenti.
     */
    private static function ensureGestionaleFatturazione(): void
    {
        $mysql = self::driver() === 'mysql';
        $text = "TEXT NOT NULL DEFAULT ''";
        $flag = $mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $intNull = $mysql ? 'INT NULL' : 'INTEGER';
        if (self::tableExists('households')) {
            foreach ([
                'fiscal_name', 'fiscal_first_name', 'fiscal_last_name', 'vat_number', 'tax_code',
                'tax_regime', 'fiscal_address', 'fiscal_cap', 'fiscal_city', 'fiscal_province',
                'fiscal_pec', 'fiscal_iban', 'pension_fund_type',
            ] as $col) {
                self::ensureColumn('households', $col, $text);
            }
            self::ensureColumn('households', 'fiscal_country', $mysql ? "VARCHAR(2) NOT NULL DEFAULT 'IT'" : "TEXT NOT NULL DEFAULT 'IT'");
            self::ensureColumn('households', 'invoice_seq_start', $mysql ? 'INT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1');
        }
        if (self::tableExists('contacts')) {
            self::ensureColumn('contacts', 'subject_type', $mysql ? "VARCHAR(16) NOT NULL DEFAULT 'company'" : "TEXT NOT NULL DEFAULT 'company'");
            foreach (['vat_number', 'tax_code', 'address_street', 'address_number', 'postal_code', 'city', 'province', 'sdi_code'] as $col) {
                self::ensureColumn('contacts', $col, $text);
            }
            self::ensureColumn('contacts', 'country', $mysql ? "VARCHAR(2) NOT NULL DEFAULT 'IT'" : "TEXT NOT NULL DEFAULT 'IT'");
        }
        if (!self::tableExists('commercial_docs')) {
            self::ensureCommercialDocsTable();
        }
        if (self::tableExists('commercial_docs')) {
            self::ensureColumn('commercial_docs', 'contact_id', $intNull);
            foreach ([
                'customer_tax_code', 'customer_first_name', 'customer_last_name',
                'customer_street', 'customer_street_number', 'customer_cap', 'customer_city',
                'customer_province', 'issued_at', 'xml_progressivo', 'sdi_status', 'collection_status',
                'related_invoice_number', 'related_invoice_date', 'payment_due_on',
                'pension_fund_type', 'withholding_type', 'withholding_reason',
            ] as $col) {
                self::ensureColumn('commercial_docs', $col, $text);
            }
            self::ensureColumn('commercial_docs', 'customer_subject_type', $mysql ? "VARCHAR(16) NOT NULL DEFAULT 'company'" : "TEXT NOT NULL DEFAULT 'company'");
            self::ensureColumn('commercial_docs', 'customer_country', $mysql ? "VARCHAR(2) NOT NULL DEFAULT 'IT'" : "TEXT NOT NULL DEFAULT 'IT'");
            self::ensureColumn('commercial_docs', 'issued_by', $intNull);
            self::ensureColumn('commercial_docs', 'related_invoice_id', $intNull);
            self::ensureColumn('commercial_docs', 'stamp_duty', $flag);
            self::ensureColumn('commercial_docs', 'payment_installments_json', $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT '[]'");
            self::ensureColumn('commercial_docs', 'fiscal_snapshot_json', $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT ''");
            self::ensureColumn('commercial_docs', 'pension_fund_vat', $mysql ? 'DECIMAL(6,2) NOT NULL DEFAULT 22' : 'REAL NOT NULL DEFAULT 22');
        }
        if (self::tableExists('deadlines')) {
            self::ensureColumn('deadlines', 'commercial_doc_id', $intNull);
            self::ensureColumn('deadlines', 'invoice_installment', $mysql ? 'INT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0');
        }
        if (self::tableExists('transactions')) {
            self::ensureColumn('transactions', 'commercial_doc_id', $intNull);
            self::ensureColumn('transactions', 'invoice_collection_id', $intNull);
        }
        self::ensureInvoiceAuxTables();
        if (self::tableExists('invoice_collections')) {
            self::ensureColumn('invoice_collections', 'reversed_amount', $mysql ? 'DECIMAL(14,2) NOT NULL DEFAULT 0' : 'REAL NOT NULL DEFAULT 0');
        }
    }

    private static function ensureInvoiceAuxTables(): void
    {
        $mysql = self::driver() === 'mysql';
        if (!self::tableExists('invoice_sequences')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_sequences (
                        household_id INT NOT NULL,
                        year INT NOT NULL,
                        last_number INT NOT NULL DEFAULT 0,
                        PRIMARY KEY (household_id, year)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_sequences (
                        household_id INTEGER NOT NULL,
                        year INTEGER NOT NULL,
                        last_number INTEGER NOT NULL DEFAULT 0,
                        PRIMARY KEY (household_id, year)
                    )'
                );
            }
        }
        if (!self::tableExists('invoice_events')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_events (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        commercial_doc_id INT NOT NULL,
                        user_id INT NOT NULL,
                        event_type VARCHAR(40) NOT NULL,
                        detail TEXT NOT NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_invoice_events_doc (commercial_doc_id, id),
                        INDEX idx_invoice_events_house (household_id, id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        commercial_doc_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        event_type TEXT NOT NULL,
                        detail TEXT NOT NULL DEFAULT \'\',
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
            }
        }
        if (!self::tableExists('invoice_collections')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_collections (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        commercial_doc_id INT NOT NULL,
                        user_id INT NOT NULL,
                        account_id INT NOT NULL,
                        transaction_id INT NULL,
                        deadline_id INT NULL,
                        amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                        collected_on DATE NOT NULL,
                        notes TEXT NOT NULL,
                        reversed INTEGER NOT NULL DEFAULT 0,
                        reversed_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_invoice_collections_doc (commercial_doc_id, id),
                        INDEX idx_invoice_collections_house (household_id, id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS invoice_collections (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        commercial_doc_id INTEGER NOT NULL,
                        user_id INTEGER NOT NULL,
                        account_id INTEGER NOT NULL,
                        transaction_id INTEGER,
                        deadline_id INTEGER,
                        amount REAL NOT NULL DEFAULT 0,
                        collected_on TEXT NOT NULL,
                        notes TEXT NOT NULL DEFAULT \'\',
                        reversed INTEGER NOT NULL DEFAULT 0,
                        reversed_amount REAL NOT NULL DEFAULT 0,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
            }
        }
    }

    /**
     * Schema v63: flusso documenti, scarico magazzino, commesse, firma rapportini.
     * Idempotente e non distruttiva.
     */
    private static function ensureOperationalModules(): void
    {
        $mysql = self::driver() === 'mysql';
        $intNull = $mysql ? 'INT NULL' : 'INTEGER';
        $flagOn = $mysql ? 'TINYINT NOT NULL DEFAULT 1' : 'INTEGER NOT NULL DEFAULT 1';
        $text = "TEXT NOT NULL DEFAULT ''";
        if (self::tableExists('households')) {
            self::ensureColumn('households', 'warehouse_auto_unload', $flagOn);
        }
        if (!self::tableExists('jobs')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS jobs (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        household_id INT NOT NULL,
                        contact_id INT NULL,
                        customer_name VARCHAR(200) NOT NULL DEFAULT \'\',
                        site_address VARCHAR(500) NOT NULL DEFAULT \'\',
                        status VARCHAR(20) NOT NULL DEFAULT \'aperta\',
                        starts_on VARCHAR(10) NOT NULL DEFAULT \'\',
                        ends_on VARCHAR(10) NOT NULL DEFAULT \'\',
                        responsible_user_id INT NULL,
                        notes TEXT NOT NULL,
                        shared_with_family TINYINT NOT NULL DEFAULT 1,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_jobs_house (household_id, id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS jobs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        household_id INTEGER NOT NULL,
                        contact_id INTEGER,
                        customer_name TEXT NOT NULL DEFAULT \'\',
                        site_address TEXT NOT NULL DEFAULT \'\',
                        status TEXT NOT NULL DEFAULT \'aperta\',
                        starts_on TEXT NOT NULL DEFAULT \'\',
                        ends_on TEXT NOT NULL DEFAULT \'\',
                        responsible_user_id INTEGER,
                        notes TEXT NOT NULL DEFAULT \'\',
                        shared_with_family INTEGER NOT NULL DEFAULT 1,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
            }
        }
        if (!self::tableExists('commercial_doc_links')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS commercial_doc_links (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        source_id INT NOT NULL,
                        dest_id INT NOT NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_doc_links_src (source_id),
                        INDEX idx_doc_links_dst (dest_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS commercial_doc_links (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        source_id INTEGER NOT NULL,
                        dest_id INTEGER NOT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
            }
        }
        if (!self::tableExists('commercial_doc_line_uses')) {
            if ($mysql) {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS commercial_doc_line_uses (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        household_id INT NOT NULL,
                        source_doc_id INT NOT NULL,
                        source_line_key VARCHAR(40) NOT NULL,
                        dest_doc_id INT NOT NULL,
                        qty DECIMAL(14,3) NOT NULL DEFAULT 0,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_line_uses_src (source_doc_id, source_line_key)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } else {
                self::pdo()->exec(
                    'CREATE TABLE IF NOT EXISTS commercial_doc_line_uses (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        household_id INTEGER NOT NULL,
                        source_doc_id INTEGER NOT NULL,
                        source_line_key TEXT NOT NULL,
                        dest_doc_id INTEGER NOT NULL,
                        qty REAL NOT NULL DEFAULT 0,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )'
                );
            }
        }
        if (self::tableExists('commercial_docs')) {
            self::ensureColumn('commercial_docs', 'job_id', $intNull);
            self::ensureColumn('commercial_docs', 'source_doc_id', $intNull);
        }
        if (self::tableExists('work_reports')) {
            self::ensureColumn('work_reports', 'contact_id', $intNull);
            self::ensureColumn('work_reports', 'job_id', $intNull);
            self::ensureColumn('work_reports', 'invoice_id', $intNull);
            self::ensureColumn('work_reports', 'signature_name', $text);
            self::ensureColumn('work_reports', 'signature_path', $text);
            self::ensureColumn('work_reports', 'signed_at', $text);
        }
        if (self::tableExists('events')) {
            self::ensureColumn('events', 'job_id', $intNull);
        }
        if (self::tableExists('transactions')) {
            self::ensureColumn('transactions', 'job_id', $intNull);
        }
        if (self::tableExists('company_assets')) {
            self::ensureColumn('company_assets', 'job_id', $intNull);
        }
        if (self::tableExists('warehouse_movements')) {
            self::ensureColumn('warehouse_movements', 'commercial_doc_id', $intNull);
            self::ensureColumn('warehouse_movements', 'source_ref', $mysql ? 'VARCHAR(80) NULL' : 'TEXT');
            try {
                if ($mysql) {
                    self::pdo()->exec('CREATE UNIQUE INDEX idx_wh_source_ref ON warehouse_movements (household_id, source_ref)');
                } else {
                    self::pdo()->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_wh_source_ref ON warehouse_movements (household_id, source_ref)');
                }
            } catch (\Throwable) {
                // Indice già presente, oppure source_ref ancora vuoto su movimenti manuali.
            }
        }
        if (self::tableExists('pages')) {
            $home = self::fetch('SELECT id, title, excerpt, content FROM pages WHERE is_home = 1 LIMIT 1');
            if ($home !== null) {
                $excerpt = (string) ($home['excerpt'] ?? '');
                $content = (string) ($home['content'] ?? '');
                $old = str_contains($excerpt, 'Eventi, spese, budget')
                    || str_contains($content, 'Calendario condiviso')
                    || str_contains($excerpt, 'Ogni membro');
                if ($old) {
                    self::execute(
                        'UPDATE pages SET title = ?, excerpt = ?, content = ?, meta_title = ?, meta_description = ?, meta_keywords = ? WHERE id = ?',
                        [
                            'BizPlan',
                            'Il gestionale semplice per artigiani e impiantisti',
                            self::publicHomeContent(),
                            'BizPlan — gestionale per artigiani e impiantisti',
                            'Preventivi, ordini, DDT, fatture, magazzino, rapportini e commesse in un solo gestionale.',
                            'artigiani, impiantisti, preventivi, fatture, ddt, magazzino, rapportini',
                            (int) $home['id'],
                        ]
                    );
                } elseif (str_contains($content, 'BizPlan non invia allo SDI')) {
                    self::execute(
                        'UPDATE pages SET content = ? WHERE id = ?',
                        [
                            str_replace(
                                'BizPlan non invia allo SDI.',
                                'Di default l’XML lo scarichi tu. L’invio allo SDI non parte da solo.',
                                $content
                            ),
                            (int) $home['id'],
                        ]
                    );
                }
            }
        }
    }

    public static function publicHomeContent(): string
    {
        return '<ul class="feature-list">'
            . '<li><strong>Preventivi, ordini, DDT e fatture</strong>: converti anche in parte, tieni le quantità residue e scarica l’XML FatturaPA da caricare tu sul portale. L’invio allo SDI non parte da solo.</li>'
            . '<li><strong>Magazzino</strong>: prodotti, carichi, giacenze e scarico collegato a DDT o fattura.</li>'
            . '<li><strong>Commesse e rapportini</strong>: cantiere, materiali, firma del cliente e costi della commessa.</li>'
            . '<li><strong>Calendario, scadenze e prima nota</strong> per impegni, incassi e spese dell’azienda.</li>'
            . '<li><strong>Documenti e files</strong> con anteprima, più isolamento dei dati e 2FA.</li>'
            . '</ul>';
    }

    /**
     * Schema v64: tabelle del modulo Previsioni. Solo aggiunte, nessun dato reale riscritto.
     */
    private static function ensurePrevisioniTables(): void
    {
        $mysql = self::driver() === 'mysql';
        $statements = $mysql ? [
            'CREATE TABLE IF NOT EXISTS forecast_settings (
                household_id INT NOT NULL,
                user_id INT NOT NULL,
                account_ids_json TEXT NOT NULL,
                alert_threshold DECIMAL(14,2) NOT NULL DEFAULT 0,
                collection_view VARCHAR(16) NOT NULL DEFAULT \'due\',
                horizon_days INT NOT NULL DEFAULT 30,
                include_open_quotes TINYINT NOT NULL DEFAULT 0,
                vat_period VARCHAR(16) NOT NULL DEFAULT \'monthly\',
                tax_profit_coeff DECIMAL(8,4) NOT NULL DEFAULT 0,
                tax_rate DECIMAL(8,4) NOT NULL DEFAULT 0,
                tax_contrib_rate DECIMAL(8,4) NOT NULL DEFAULT 0,
                margin_threshold DECIMAL(14,2) NOT NULL DEFAULT 0,
                default_hourly_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
                weekly_email TINYINT NOT NULL DEFAULT 0,
                weekly_token VARCHAR(64) NOT NULL DEFAULT \'\',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (household_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_recurring (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                user_id INT NOT NULL,
                title VARCHAR(180) NOT NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                direction VARCHAR(8) NOT NULL DEFAULT \'out\',
                cadence VARCHAR(16) NOT NULL DEFAULT \'monthly\',
                next_on DATE NOT NULL,
                source_key VARCHAR(180) NOT NULL DEFAULT \'\',
                confirmed TINYINT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_forecast_recurring_user (household_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_invoice_overrides (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                commercial_doc_id INT NOT NULL,
                expected_on VARCHAR(10) NOT NULL DEFAULT \'\',
                excluded TINYINT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_forecast_invoice_override (household_id, commercial_doc_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_scenarios (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                user_id INT NOT NULL,
                name VARCHAR(120) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_forecast_scenarios_user (household_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_scenario_items (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                scenario_id INT NOT NULL,
                kind VARCHAR(16) NOT NULL,
                source_key VARCHAR(180) NOT NULL DEFAULT \'\',
                title VARCHAR(180) NOT NULL DEFAULT \'\',
                amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                on_date VARCHAR(10) NOT NULL DEFAULT \'\',
                cadence VARCHAR(16) NOT NULL DEFAULT \'once\',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_forecast_scenario_items (scenario_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_vat_credits (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                period_key VARCHAR(16) NOT NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_forecast_vat_credit (household_id, period_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_hourly_rates (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                person_key VARCHAR(120) NOT NULL,
                hourly_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_forecast_hourly (household_id, person_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS forecast_material_costs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                household_id INT NOT NULL,
                description VARCHAR(180) NOT NULL,
                unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_forecast_material (household_id, description)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ] : [
            'CREATE TABLE IF NOT EXISTS forecast_settings (
                household_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                account_ids_json TEXT NOT NULL DEFAULT \'[]\',
                alert_threshold REAL NOT NULL DEFAULT 0,
                collection_view TEXT NOT NULL DEFAULT \'due\',
                horizon_days INTEGER NOT NULL DEFAULT 30,
                include_open_quotes INTEGER NOT NULL DEFAULT 0,
                vat_period TEXT NOT NULL DEFAULT \'monthly\',
                tax_profit_coeff REAL NOT NULL DEFAULT 0,
                tax_rate REAL NOT NULL DEFAULT 0,
                tax_contrib_rate REAL NOT NULL DEFAULT 0,
                margin_threshold REAL NOT NULL DEFAULT 0,
                default_hourly_cost REAL NOT NULL DEFAULT 0,
                weekly_email INTEGER NOT NULL DEFAULT 0,
                weekly_token TEXT NOT NULL DEFAULT \'\',
                updated_at TEXT,
                PRIMARY KEY (household_id, user_id)
            )',
            'CREATE TABLE IF NOT EXISTS forecast_recurring (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                amount REAL NOT NULL DEFAULT 0,
                direction TEXT NOT NULL DEFAULT \'out\',
                cadence TEXT NOT NULL DEFAULT \'monthly\',
                next_on TEXT NOT NULL,
                source_key TEXT NOT NULL DEFAULT \'\',
                confirmed INTEGER NOT NULL DEFAULT 0,
                created_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS forecast_invoice_overrides (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                commercial_doc_id INTEGER NOT NULL,
                expected_on TEXT NOT NULL DEFAULT \'\',
                excluded INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT,
                UNIQUE (household_id, commercial_doc_id)
            )',
            'CREATE TABLE IF NOT EXISTS forecast_scenarios (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                created_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS forecast_scenario_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                scenario_id INTEGER NOT NULL,
                kind TEXT NOT NULL,
                source_key TEXT NOT NULL DEFAULT \'\',
                title TEXT NOT NULL DEFAULT \'\',
                amount REAL NOT NULL DEFAULT 0,
                on_date TEXT NOT NULL DEFAULT \'\',
                cadence TEXT NOT NULL DEFAULT \'once\',
                created_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS forecast_vat_credits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                period_key TEXT NOT NULL,
                amount REAL NOT NULL DEFAULT 0,
                updated_at TEXT,
                UNIQUE (household_id, period_key)
            )',
            'CREATE TABLE IF NOT EXISTS forecast_hourly_rates (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                person_key TEXT NOT NULL,
                hourly_cost REAL NOT NULL DEFAULT 0,
                updated_at TEXT,
                UNIQUE (household_id, person_key)
            )',
            'CREATE TABLE IF NOT EXISTS forecast_material_costs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                household_id INTEGER NOT NULL,
                description TEXT NOT NULL,
                unit_cost REAL NOT NULL DEFAULT 0,
                updated_at TEXT,
                UNIQUE (household_id, description)
            )',
        ];
        foreach ($statements as $sql) {
            self::pdo()->exec($sql);
        }
    }

    /**
     * Schema v65: integrazione SDI OpenAPI. Solo tabelle nuove, nessuna riscrittura dei documenti.
     */
    public static function ensureSdiOpenApi(): void
    {
        $mysql = self::driver() === 'mysql';
        if (!self::tableExists('sdi_settings_audit')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_settings_audit (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    admin_id INT NOT NULL DEFAULT 0,
                    action VARCHAR(40) NOT NULL,
                    detail TEXT NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_sdi_audit_id (id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_settings_audit (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    admin_id INTEGER NOT NULL DEFAULT 0,
                    action TEXT NOT NULL,
                    detail TEXT NOT NULL DEFAULT \'\',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )');
        }
        if (!self::tableExists('sdi_plans')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_plans (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    account_profile_id INT NOT NULL,
                    enabled TINYINT NOT NULL DEFAULT 0,
                    monthly_quota INT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_sdi_plans_profile (account_profile_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_plans (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    account_profile_id INTEGER NOT NULL UNIQUE,
                    enabled INTEGER NOT NULL DEFAULT 0,
                    monthly_quota INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )');
        }
        if (!self::tableExists('sdi_companies')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_companies (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    enabled TINYINT NOT NULL DEFAULT 0,
                    vat_number VARCHAR(32) NULL,
                    vat_status VARCHAR(20) NOT NULL DEFAULT \'\',
                    notify_email VARCHAR(190) NOT NULL DEFAULT \'\',
                    monthly_quota INT NULL,
                    apply_signature TINYINT NULL,
                    apply_legal_storage TINYINT NULL,
                    receive_passive TINYINT NULL,
                    registered_sandbox TINYINT NOT NULL DEFAULT 0,
                    registered_production TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_sdi_companies_house (household_id),
                    UNIQUE KEY uq_sdi_companies_vat (vat_number)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_companies (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    household_id INTEGER NOT NULL UNIQUE,
                    enabled INTEGER NOT NULL DEFAULT 0,
                    vat_number TEXT,
                    vat_status TEXT NOT NULL DEFAULT \'\',
                    notify_email TEXT NOT NULL DEFAULT \'\',
                    monthly_quota INTEGER,
                    apply_signature INTEGER,
                    apply_legal_storage INTEGER,
                    receive_passive INTEGER,
                    registered_sandbox INTEGER NOT NULL DEFAULT 0,
                    registered_production INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )');
            if (!$mysql) {
                self::pdo()->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_sdi_companies_vat ON sdi_companies (vat_number) WHERE vat_number IS NOT NULL AND vat_number != \'\'');
            }
        }
        if (!self::tableExists('sdi_transmissions')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_transmissions (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    commercial_doc_id INT NOT NULL,
                    environment VARCHAR(16) NOT NULL,
                    generation INT NOT NULL DEFAULT 1,
                    endpoint VARCHAR(80) NOT NULL DEFAULT \'\',
                    uuid VARCHAR(64) NOT NULL DEFAULT \'\',
                    status VARCHAR(20) NOT NULL DEFAULT \'\',
                    reject_reason TEXT NOT NULL,
                    last_error TEXT NOT NULL,
                    xml_sha256 VARCHAR(64) NOT NULL DEFAULT \'\',
                    created_by INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_sdi_tx_gen (household_id, commercial_doc_id, environment, generation),
                    INDEX idx_sdi_tx_uuid (environment, uuid),
                    INDEX idx_sdi_tx_doc (commercial_doc_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_transmissions (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    household_id INTEGER NOT NULL,
                    commercial_doc_id INTEGER NOT NULL,
                    environment TEXT NOT NULL,
                    generation INTEGER NOT NULL DEFAULT 1,
                    endpoint TEXT NOT NULL DEFAULT \'\',
                    uuid TEXT NOT NULL DEFAULT \'\',
                    status TEXT NOT NULL DEFAULT \'\',
                    reject_reason TEXT NOT NULL DEFAULT \'\',
                    last_error TEXT NOT NULL DEFAULT \'\',
                    xml_sha256 TEXT NOT NULL DEFAULT \'\',
                    created_by INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE (household_id, commercial_doc_id, environment, generation)
                )');
        }
        if (!self::tableExists('sdi_callback_events')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_callback_events (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    fingerprint CHAR(64) NOT NULL,
                    event_name VARCHAR(80) NOT NULL DEFAULT \'\',
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_sdi_cb_fp (fingerprint)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_callback_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    fingerprint TEXT NOT NULL UNIQUE,
                    event_name TEXT NOT NULL DEFAULT \'\',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )');
        }
        if (!self::tableExists('sdi_received_invoices')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_received_invoices (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    environment VARCHAR(16) NOT NULL,
                    uuid VARCHAR(64) NOT NULL,
                    supplier_name VARCHAR(190) NOT NULL DEFAULT \'\',
                    supplier_vat VARCHAR(32) NOT NULL DEFAULT \'\',
                    invoice_number VARCHAR(40) NOT NULL DEFAULT \'\',
                    invoice_date VARCHAR(16) NOT NULL DEFAULT \'\',
                    total_amount VARCHAR(24) NOT NULL DEFAULT \'\',
                    xml_body MEDIUMTEXT NOT NULL,
                    payload_json MEDIUMTEXT NOT NULL,
                    contact_id INT NULL,
                    deadline_id INT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_sdi_recv_uuid (household_id, environment, uuid),
                    INDEX idx_sdi_recv_house (household_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_received_invoices (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    household_id INTEGER NOT NULL,
                    environment TEXT NOT NULL,
                    uuid TEXT NOT NULL,
                    supplier_name TEXT NOT NULL DEFAULT \'\',
                    supplier_vat TEXT NOT NULL DEFAULT \'\',
                    invoice_number TEXT NOT NULL DEFAULT \'\',
                    invoice_date TEXT NOT NULL DEFAULT \'\',
                    total_amount TEXT NOT NULL DEFAULT \'\',
                    xml_body TEXT NOT NULL DEFAULT \'\',
                    payload_json TEXT NOT NULL DEFAULT \'\',
                    contact_id INTEGER,
                    deadline_id INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE (household_id, environment, uuid)
                )');
        }
        if (!self::tableExists('sdi_usage')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS sdi_usage (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    environment VARCHAR(16) NOT NULL,
                    month CHAR(7) NOT NULL,
                    send_count INT NOT NULL DEFAULT 0,
                    receive_count INT NOT NULL DEFAULT 0,
                    UNIQUE KEY uq_sdi_usage (household_id, environment, month)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS sdi_usage (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    household_id INTEGER NOT NULL,
                    environment TEXT NOT NULL,
                    month TEXT NOT NULL,
                    send_count INTEGER NOT NULL DEFAULT 0,
                    receive_count INTEGER NOT NULL DEFAULT 0,
                    UNIQUE (household_id, environment, month)
                )');
        }
    }

    /** Schema v66: IP in chiaro delle visite, visibile solo in amministrazione. */
    private static function ensureVisitIpColumn(): void
    {
        if (!self::tableExists('visits')) {
            return;
        }
        $definition = self::driver() === 'mysql' ? "VARCHAR(45) NOT NULL DEFAULT ''" : "TEXT DEFAULT ''";
        self::ensureColumn('visits', 'ip', $definition);
    }

    /**
     * Schema v67: fatture fornitori nello stesso archivio delle passive SDI.
     * Solo colonne e tabelle nuove: le fatture già ricevute restano.
     */
    public static function ensureSupplierInvoices(): void
    {
        self::ensureSdiOpenApi();
        $mysql = self::driver() === 'mysql';
        $text = "TEXT NOT NULL DEFAULT ''";
        $flag = $mysql ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $intNull = $mysql ? 'INT NULL' : 'INTEGER';
        if (self::tableExists('sdi_received_invoices')) {
            foreach ([
                'origin' => $mysql ? "VARCHAR(16) NOT NULL DEFAULT 'sdi'" : "TEXT NOT NULL DEFAULT 'sdi'",
                'document_type' => $mysql ? "VARCHAR(8) NOT NULL DEFAULT 'TD01'" : "TEXT NOT NULL DEFAULT 'TD01'",
                'payment_status' => $mysql ? "VARCHAR(20) NOT NULL DEFAULT 'da_pagare'" : "TEXT NOT NULL DEFAULT 'da_pagare'",
                'taxable_amount' => $text,
                'vat_amount' => $text,
                'lines_json' => $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT '[]'",
                'summaries_json' => $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT '[]'",
                'installments_json' => $mysql ? "TEXT NOT NULL DEFAULT ''" : "TEXT NOT NULL DEFAULT '[]'",
                'payment_method' => $text,
                'notes' => $text,
                'attachment_path' => $text,
                'attachment_name' => $text,
                'attachment_mime' => $text,
                'original_filename' => $text,
                'original_path' => $text,
                'recipient_vat' => $text,
                'recipient_tax_code' => $text,
            ] as $col => $definition) {
                self::ensureColumn('sdi_received_invoices', $col, $definition);
            }
            self::ensureColumn('sdi_received_invoices', 'category_id', $intNull);
            self::ensureColumn('sdi_received_invoices', 'job_id', $intNull);
            self::ensureColumn('sdi_received_invoices', 'duplicate_of_id', $intNull);
            self::ensureColumn('sdi_received_invoices', 'user_id', $intNull);
            self::ensureColumn('sdi_received_invoices', 'linked_transaction_id', $intNull);
            self::ensureColumn('sdi_received_invoices', 'recipient_mismatch', $flag);
            self::ensureColumn('sdi_received_invoices', 'warehouse_loaded', $flag);
            self::ensureColumn('sdi_received_invoices', 'updated_at', $mysql ? 'DATETIME NULL' : 'TEXT');
            self::execute("UPDATE sdi_received_invoices SET origin = 'sdi' WHERE origin IS NULL OR origin = ''");
            self::execute("UPDATE sdi_received_invoices SET document_type = 'TD01' WHERE document_type IS NULL OR document_type = ''");
            self::execute("UPDATE sdi_received_invoices SET payment_status = 'da_pagare' WHERE payment_status IS NULL OR payment_status = ''");
        }
        if (self::tableExists('deadlines')) {
            self::ensureColumn('deadlines', 'supplier_invoice_id', $intNull);
        }
        if (self::tableExists('transactions')) {
            self::ensureColumn('transactions', 'supplier_invoice_id', $intNull);
            self::ensureColumn('transactions', 'supplier_payment_id', $intNull);
        }
        if (!self::tableExists('supplier_invoice_payments')) {
            self::pdo()->exec($mysql
                ? 'CREATE TABLE IF NOT EXISTS supplier_invoice_payments (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    household_id INT NOT NULL,
                    invoice_id INT NOT NULL,
                    user_id INT NOT NULL,
                    account_id INT NOT NULL DEFAULT 0,
                    transaction_id INT NULL,
                    deadline_id INT NULL,
                    amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                    paid_on VARCHAR(16) NOT NULL DEFAULT \'\',
                    notes TEXT NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_sup_pay_inv (invoice_id, id),
                    INDEX idx_sup_pay_house (household_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                : 'CREATE TABLE IF NOT EXISTS supplier_invoice_payments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    household_id INTEGER NOT NULL,
                    invoice_id INTEGER NOT NULL,
                    user_id INTEGER NOT NULL,
                    account_id INTEGER NOT NULL DEFAULT 0,
                    transaction_id INTEGER,
                    deadline_id INTEGER,
                    amount REAL NOT NULL DEFAULT 0,
                    paid_on TEXT NOT NULL DEFAULT \'\',
                    notes TEXT NOT NULL DEFAULT \'\',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )');
        }
    }

    /** Schema v68: ordine e visibilità del menu per utente e azienda. Non distruttiva. */
    private static function ensureUserMenuPrefsTable(): void
    {
        if (self::tableExists('user_menu_prefs')) {
            return;
        }
        $mysql = self::driver() === 'mysql';
        self::pdo()->exec($mysql
            ? 'CREATE TABLE IF NOT EXISTS user_menu_prefs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                household_id INT NOT NULL,
                prefs_json TEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_user_menu_prefs (user_id, household_id),
                INDEX idx_user_menu_prefs_house (household_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            : 'CREATE TABLE IF NOT EXISTS user_menu_prefs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                household_id INTEGER NOT NULL,
                prefs_json TEXT NOT NULL DEFAULT \'{}\',
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, household_id)
            )');
    }

    private static function ensureColumn(string $table, string $column, string $definition): void
    {
        if (!self::isSafeIdent($table) || !self::isSafeIdent($column)) {
            error_log('Database::ensureColumn: identificatore non valido table=' . $table . ' column=' . $column);

            return;
        }
        if (!self::tableExists($table)) {
            return;
        }
        if (self::columnExists($table, $column)) {
            return;
        }
        try {
            if (self::driver() === 'mysql') {
                self::pdo()->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
                return;
            }
            self::pdo()->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
        } catch (\Throwable $e) {
            error_log('Database::ensureColumn fallita su ' . $table . '.' . $column . ': ' . $e->getMessage());
            throw $e;
        }
    }
}
