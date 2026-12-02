<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;

/**
 * Opzioni personalizzabili dei menu a tendina per azienda.
 */
final class HouseholdParam
{
    public const CATALOG_RECIPIENT_TYPES = 'deadline_recipient_types';
    public const CATALOG_PAYMENT_METHODS = 'payment_methods';
    public const CATALOG_FILE_TYPES = 'file_types';

    /** @return array<string, string> */
    public static function catalogs(): array
    {
        return [
            self::CATALOG_RECIPIENT_TYPES => 'Tipo destinatario (scadenze)',
            self::CATALOG_PAYMENT_METHODS => 'Modalità di pagamento',
            self::CATALOG_FILE_TYPES => 'Tipo file',
        ];
    }

    /** @return array<string, string> */
    public static function defaults(string $catalog): array
    {
        return match ($catalog) {
            self::CATALOG_RECIPIENT_TYPES => [
                'fornitore' => 'Fornitore',
                'cliente' => 'Cliente',
                'ente' => 'Ente',
                'banca' => 'Banca',
                'professionista' => 'Professionista',
                'dipendente' => 'Dipendente',
                'altro' => 'Altro',
            ],
            self::CATALOG_PAYMENT_METHODS => [
                'cash' => 'Contanti',
                'debit' => 'Bancomat',
                'credit' => 'Carta di credito',
                'transfer' => 'Bonifico',
                'giro' => 'Giroconto',
                'installments' => 'Rate',
                'other' => 'Altro',
            ],
            self::CATALOG_FILE_TYPES => [
                'documento' => 'Documento',
                'foto' => 'Foto',
                'contratto' => 'Contratto',
                'fattura' => 'Fattura',
                'manuale' => 'Manuale',
                'altro' => 'Altro',
            ],
            default => [],
        };
    }

    /** Chiavi built-in non eliminabili. */
    public static function isBuiltin(string $catalog, string $key): bool
    {
        return array_key_exists($key, self::defaults($catalog));
    }

    public static function resolveHouseholdId(?int $householdId = null): int
    {
        if ($householdId !== null && $householdId > 0) {
            return $householdId;
        }
        $user = Auth::user();
        if ($user === null) {
            return 0;
        }
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1) {
            return 0;
        }

        return Household::ensure($uid);
    }

    /**
     * @return array<string, string> key => label (solo attive)
     */
    public static function options(string $catalog, ?int $householdId = null): array
    {
        $defaults = self::defaults($catalog);
        $hid = self::resolveHouseholdId($householdId);
        if ($hid < 1) {
            return $defaults;
        }
        self::ensureSeeded($hid, $catalog);
        $rows = Database::fetchAll(
            'SELECT option_key, option_label, is_active
             FROM household_param_options
             WHERE household_id = ? AND catalog = ?
             ORDER BY sort_order ASC, id ASC',
            [$hid, $catalog]
        );
        if ($rows === []) {
            return $defaults;
        }
        $out = [];
        foreach ($rows as $row) {
            if ((int) ($row['is_active'] ?? 0) !== 1) {
                continue;
            }
            $key = (string) ($row['option_key'] ?? '');
            $label = trim((string) ($row['option_label'] ?? ''));
            if ($key === '' || $label === '') {
                continue;
            }
            $out[$key] = $label;
        }

        return $out !== [] ? $out : $defaults;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listed(int $householdId, string $catalog): array
    {
        self::ensureSeeded($householdId, $catalog);

        return Database::fetchAll(
            'SELECT *
             FROM household_param_options
             WHERE household_id = ? AND catalog = ?
             ORDER BY sort_order ASC, id ASC',
            [$householdId, $catalog]
        );
    }

    public static function ensureSeeded(int $householdId, string $catalog): void
    {
        if ($householdId < 1 || !isset(self::catalogs()[$catalog])) {
            return;
        }
        $count = Database::fetch(
            'SELECT COUNT(*) AS c FROM household_param_options WHERE household_id = ? AND catalog = ?',
            [$householdId, $catalog]
        );
        if ((int) ($count['c'] ?? 0) > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $order = 0;
        foreach (self::defaults($catalog) as $key => $label) {
            Database::insert(
                'INSERT INTO household_param_options
                    (household_id, catalog, option_key, option_label, sort_order, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
                [$householdId, $catalog, $key, $label, $order, $now, $now]
            );
            $order++;
        }
    }

    public static function slugify(string $label): string
    {
        $label = trim(mb_strtolower($label));
        $map = ['à'=>'a','è'=>'e','é'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','’'=>'','\''=>''];
        $label = strtr($label, $map);
        $label = preg_replace('/[^a-z0-9]+/u', '_', $label) ?? '';
        $label = trim($label, '_');
        if ($label === '') {
            $label = 'opzione';
        }

        return mb_substr($label, 0, 60);
    }

    /** Aggiunge (o riattiva) un’opzione e restituisce la chiave. */
    public static function addCustom(int $householdId, string $catalog, string $label): string
    {
        $label = mb_substr(trim($label), 0, 120);
        if ($label === '' || !isset(self::catalogs()[$catalog])) {
            return '';
        }
        self::ensureSeeded($householdId, $catalog);
        foreach (self::listed($householdId, $catalog) as $row) {
            if (mb_strtolower(trim((string) $row['option_label'])) === mb_strtolower($label)) {
                if ((int) ($row['is_active'] ?? 0) !== 1) {
                    self::updateOption((int) $row['id'], $householdId, $label, true);
                }

                return (string) $row['option_key'];
            }
        }
        $base = self::slugify($label);
        $key = $base;
        $n = 2;
        while (self::findByKey($householdId, $catalog, $key) !== null) {
            $key = mb_substr($base, 0, 50) . '_' . $n;
            $n++;
        }
        $max = Database::fetch(
            'SELECT MAX(sort_order) AS m FROM household_param_options WHERE household_id = ? AND catalog = ?',
            [$householdId, $catalog]
        );
        $order = (int) ($max['m'] ?? 0) + 1;
        // Tieni "altro" in fondo se presente.
        $altro = self::findByKey($householdId, $catalog, 'altro');
        if ($altro !== null) {
            $order = max(0, (int) ($altro['sort_order'] ?? $order) - 1);
        }
        $now = date('Y-m-d H:i:s');
        Database::insert(
            'INSERT INTO household_param_options
                (household_id, catalog, option_key, option_label, sort_order, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
            [$householdId, $catalog, $key, $label, $order, $now, $now]
        );
        if ($altro !== null) {
            Database::execute(
                'UPDATE household_param_options SET sort_order = ?, updated_at = ? WHERE id = ? AND household_id = ?',
                [$order + 1, $now, (int) $altro['id'], $householdId]
            );
        }

        return $key;
    }

    /** @return array<string, mixed>|null */
    public static function findByKey(int $householdId, string $catalog, string $key): ?array
    {
        return Database::fetch(
            'SELECT * FROM household_param_options
             WHERE household_id = ? AND catalog = ? AND option_key = ? LIMIT 1',
            [$householdId, $catalog, $key]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findInHousehold(int $id, int $householdId): ?array
    {
        return Database::fetch(
            'SELECT * FROM household_param_options WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
    }

    public static function updateOption(int $id, int $householdId, string $label, bool $active): bool
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            return false;
        }
        $label = mb_substr(trim($label), 0, 120);
        if ($label === '') {
            return false;
        }
        Database::execute(
            'UPDATE household_param_options
             SET option_label = ?, is_active = ?, updated_at = ?
             WHERE id = ? AND household_id = ?',
            [$label, $active ? 1 : 0, date('Y-m-d H:i:s'), $id, $householdId]
        );

        return true;
    }

    public static function deleteOption(int $id, int $householdId): bool
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            return false;
        }
        $catalog = (string) ($row['catalog'] ?? '');
        $key = (string) ($row['option_key'] ?? '');
        if (self::isBuiltin($catalog, $key)) {
            // Built-in: solo disattiva (tranne "altro"/"other" che restano sempre utili)
            if (in_array($key, ['altro', 'other'], true)) {
                return false;
            }
            return self::updateOption($id, $householdId, (string) $row['option_label'], false);
        }
        Database::execute(
            'DELETE FROM household_param_options WHERE id = ? AND household_id = ?',
            [$id, $householdId]
        );

        return true;
    }

    public static function label(string $catalog, ?string $key, ?int $householdId = null): string
    {
        $key = trim((string) $key);
        if ($key === '') {
            return '';
        }
        $options = self::options($catalog, $householdId);

        return $options[$key] ?? $key;
    }
}
