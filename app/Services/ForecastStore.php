<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Household;

/**
 * Persistenza delle sole impostazioni previsionali.
 * Non scrive su conti, movimenti, scadenze, fatture, preventivi o rapportini.
 */
final class ForecastStore
{
    /** @return array<string, mixed> */
    public static function settings(int $userId): array
    {
        $hid = Household::ensure($userId);
        self::ensureRow($hid, $userId);
        $row = Database::fetch(
            'SELECT * FROM forecast_settings WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$hid, $userId]
        ) ?? [];

        return self::normalizeSettings($row, $hid, $userId);
    }

    /** @param array<string, mixed> $patch */
    public static function saveSettings(int $userId, array $patch): void
    {
        $current = self::settings($userId);
        $hid = (int) $current['household_id'];
        $next = array_merge($current, $patch);
        $accounts = $next['account_ids'] ?? [];
        if (!is_array($accounts)) {
            $accounts = [];
        }
        $accountIds = [];
        foreach ($accounts as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $accountIds[] = $id;
            }
        }
        $token = trim((string) ($next['weekly_token'] ?? ''));
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
        }
        Database::execute(
            'UPDATE forecast_settings SET
                account_ids_json = ?, alert_threshold = ?, collection_view = ?, horizon_days = ?,
                include_open_quotes = ?, vat_period = ?, tax_profit_coeff = ?, tax_rate = ?,
                tax_contrib_rate = ?, margin_threshold = ?, default_hourly_cost = ?,
                weekly_email = ?, weekly_token = ?, updated_at = ?
             WHERE household_id = ? AND user_id = ?',
            [
                json_encode(array_values(array_unique($accountIds)), JSON_UNESCAPED_UNICODE) ?: '[]',
                DecimalMoney::toFloat(DecimalMoney::round2((string) ($next['alert_threshold'] ?? '0'))),
                in_array((string) ($next['collection_view'] ?? ''), ['due', 'realistic'], true)
                    ? (string) $next['collection_view'] : 'due',
                in_array((int) ($next['horizon_days'] ?? 30), [30, 60, 90], true)
                    ? (int) $next['horizon_days'] : 30,
                !empty($next['include_open_quotes']) ? 1 : 0,
                in_array((string) ($next['vat_period'] ?? ''), ['monthly', 'quarterly'], true)
                    ? (string) $next['vat_period'] : 'monthly',
                DecimalMoney::toFloat(DecimalMoney::of((string) ($next['tax_profit_coeff'] ?? '0'), 4)),
                DecimalMoney::toFloat(DecimalMoney::of((string) ($next['tax_rate'] ?? '0'), 4)),
                DecimalMoney::toFloat(DecimalMoney::of((string) ($next['tax_contrib_rate'] ?? '0'), 4)),
                DecimalMoney::toFloat(DecimalMoney::round2((string) ($next['margin_threshold'] ?? '0'))),
                DecimalMoney::toFloat(DecimalMoney::round2((string) ($next['default_hourly_cost'] ?? '0'))),
                !empty($next['weekly_email']) ? 1 : 0,
                $token,
                date('Y-m-d H:i:s'),
                $hid,
                $userId,
            ]
        );
    }

    public static function disableWeeklyByToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || !Database::tableExists('forecast_settings')) {
            return false;
        }
        $row = Database::fetch(
            'SELECT household_id, user_id FROM forecast_settings WHERE weekly_token = ? LIMIT 1',
            [$token]
        );
        if ($row === null) {
            return false;
        }
        Database::execute(
            'UPDATE forecast_settings SET weekly_email = 0, updated_at = ? WHERE household_id = ? AND user_id = ?',
            [date('Y-m-d H:i:s'), (int) $row['household_id'], (int) $row['user_id']]
        );

        return true;
    }

    /** @return list<array<string, mixed>> */
    public static function weeklySubscribers(): array
    {
        if (!Database::tableExists('forecast_settings')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT s.*, u.email, u.name, u.status
             FROM forecast_settings s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.weekly_email = 1 AND u.status = 1'
        );
    }

    /** @return list<array<string, mixed>> */
    public static function recurring(int $userId): array
    {
        $hid = Household::ensure($userId);

        return Database::fetchAll(
            'SELECT * FROM forecast_recurring WHERE household_id = ? AND user_id = ? ORDER BY id ASC',
            [$hid, $userId]
        );
    }

    /** @param array<string, mixed> $data */
    public static function saveRecurring(int $userId, array $data): int
    {
        $hid = Household::ensure($userId);
        $id = (int) ($data['id'] ?? 0);
        $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 180);
        $amount = DecimalMoney::toFloat(DecimalMoney::round2((string) ($data['amount'] ?? '0')));
        $direction = ((string) ($data['direction'] ?? 'out')) === 'in' ? 'in' : 'out';
        $cadence = in_array((string) ($data['cadence'] ?? ''), ['monthly', 'quarterly', 'yearly'], true)
            ? (string) $data['cadence'] : 'monthly';
        $nextOn = (string) ($data['next_on'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextOn) !== 1) {
            $nextOn = date('Y-m-d');
        }
        $source = mb_substr(trim((string) ($data['source_key'] ?? '')), 0, 180);
        $confirmed = !empty($data['confirmed']) ? 1 : 0;
        if ($id > 0) {
            Database::execute(
                'UPDATE forecast_recurring SET title = ?, amount = ?, direction = ?, cadence = ?, next_on = ?, source_key = ?, confirmed = ?
                 WHERE id = ? AND household_id = ? AND user_id = ?',
                [$title, $amount, $direction, $cadence, $nextOn, $source, $confirmed, $id, $hid, $userId]
            );

            return $id;
        }

        return Database::insert(
            'INSERT INTO forecast_recurring (household_id, user_id, title, amount, direction, cadence, next_on, source_key, confirmed, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$hid, $userId, $title, $amount, $direction, $cadence, $nextOn, $source, $confirmed, date('Y-m-d H:i:s')]
        );
    }

    public static function deleteRecurring(int $userId, int $id): void
    {
        $hid = Household::ensure($userId);
        Database::execute(
            'DELETE FROM forecast_recurring WHERE id = ? AND household_id = ? AND user_id = ?',
            [$id, $hid, $userId]
        );
    }

    public static function saveInvoiceOverride(int $userId, int $docId, ?string $expectedOn, bool $excluded): void
    {
        $hid = Household::ensure($userId);
        $doc = Database::fetch(
            'SELECT id FROM commercial_docs WHERE id = ? AND household_id = ? LIMIT 1',
            [$docId, $hid]
        );
        if ($doc === null) {
            return;
        }
        $expected = '';
        if (is_string($expectedOn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expectedOn) === 1) {
            $expected = $expectedOn;
        }
        $existing = Database::fetch(
            'SELECT id FROM forecast_invoice_overrides WHERE household_id = ? AND commercial_doc_id = ? LIMIT 1',
            [$hid, $docId]
        );
        if ($existing === null) {
            Database::insert(
                'INSERT INTO forecast_invoice_overrides (household_id, commercial_doc_id, expected_on, excluded, updated_at)
                 VALUES (?, ?, ?, ?, ?)',
                [$hid, $docId, $expected, $excluded ? 1 : 0, date('Y-m-d H:i:s')]
            );

            return;
        }
        Database::execute(
            'UPDATE forecast_invoice_overrides SET expected_on = ?, excluded = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            [$expected, $excluded ? 1 : 0, date('Y-m-d H:i:s'), (int) $existing['id'], $hid]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public static function invoiceOverrides(int $householdId): array
    {
        $out = [];
        foreach (Database::fetchAll(
            'SELECT * FROM forecast_invoice_overrides WHERE household_id = ?',
            [$householdId]
        ) as $row) {
            $out[(int) $row['commercial_doc_id']] = $row;
        }

        return $out;
    }

    public static function saveVatCredit(int $userId, string $periodKey, string $amount): void
    {
        $hid = Household::ensure($userId);
        $periodKey = mb_substr(trim($periodKey), 0, 16);
        if ($periodKey === '') {
            return;
        }
        $value = DecimalMoney::toFloat(DecimalMoney::round2($amount));
        $existing = Database::fetch(
            'SELECT id FROM forecast_vat_credits WHERE household_id = ? AND period_key = ? LIMIT 1',
            [$hid, $periodKey]
        );
        if ($existing === null) {
            Database::insert(
                'INSERT INTO forecast_vat_credits (household_id, period_key, amount, updated_at) VALUES (?, ?, ?, ?)',
                [$hid, $periodKey, $value, date('Y-m-d H:i:s')]
            );

            return;
        }
        Database::execute(
            'UPDATE forecast_vat_credits SET amount = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            [$value, date('Y-m-d H:i:s'), (int) $existing['id'], $hid]
        );
    }

    public static function vatCredit(int $householdId, string $periodKey): string
    {
        $row = Database::fetch(
            'SELECT amount FROM forecast_vat_credits WHERE household_id = ? AND period_key = ? LIMIT 1',
            [$householdId, $periodKey]
        );

        return DecimalMoney::round2((string) ($row['amount'] ?? '0'));
    }

    public static function saveHourlyRate(int $userId, string $personKey, string $cost): void
    {
        $hid = Household::ensure($userId);
        $personKey = mb_substr(trim($personKey), 0, 120);
        if ($personKey === '') {
            return;
        }
        $value = DecimalMoney::toFloat(DecimalMoney::round2($cost));
        $existing = Database::fetch(
            'SELECT id FROM forecast_hourly_rates WHERE household_id = ? AND person_key = ? LIMIT 1',
            [$hid, $personKey]
        );
        if ($existing === null) {
            Database::insert(
                'INSERT INTO forecast_hourly_rates (household_id, person_key, hourly_cost, updated_at) VALUES (?, ?, ?, ?)',
                [$hid, $personKey, $value, date('Y-m-d H:i:s')]
            );

            return;
        }
        Database::execute(
            'UPDATE forecast_hourly_rates SET hourly_cost = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            [$value, date('Y-m-d H:i:s'), (int) $existing['id'], $hid]
        );
    }

    /** @return array<string, string> */
    public static function hourlyRates(int $householdId): array
    {
        $out = [];
        foreach (Database::fetchAll(
            'SELECT person_key, hourly_cost FROM forecast_hourly_rates WHERE household_id = ?',
            [$householdId]
        ) as $row) {
            $out[(string) $row['person_key']] = DecimalMoney::round2((string) $row['hourly_cost']);
        }

        return $out;
    }

    public static function saveMaterialCost(int $userId, string $description, string $unitCost): void
    {
        $hid = Household::ensure($userId);
        $description = mb_substr(trim($description), 0, 180);
        if ($description === '') {
            return;
        }
        $value = DecimalMoney::toFloat(DecimalMoney::round2($unitCost));
        $existing = Database::fetch(
            'SELECT id FROM forecast_material_costs WHERE household_id = ? AND description = ? LIMIT 1',
            [$hid, $description]
        );
        if ($existing === null) {
            Database::insert(
                'INSERT INTO forecast_material_costs (household_id, description, unit_cost, updated_at) VALUES (?, ?, ?, ?)',
                [$hid, $description, $value, date('Y-m-d H:i:s')]
            );

            return;
        }
        Database::execute(
            'UPDATE forecast_material_costs SET unit_cost = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            [$value, date('Y-m-d H:i:s'), (int) $existing['id'], $hid]
        );
    }

    /** @return array<string, string> */
    public static function materialCosts(int $householdId): array
    {
        $out = [];
        foreach (Database::fetchAll(
            'SELECT description, unit_cost FROM forecast_material_costs WHERE household_id = ?',
            [$householdId]
        ) as $row) {
            $out[mb_strtolower((string) $row['description'])] = DecimalMoney::round2((string) $row['unit_cost']);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public static function scenarios(int $userId): array
    {
        $hid = Household::ensure($userId);

        return Database::fetchAll(
            'SELECT * FROM forecast_scenarios WHERE household_id = ? AND user_id = ? ORDER BY id DESC',
            [$hid, $userId]
        );
    }

    public static function createScenario(int $userId, string $name): int
    {
        $hid = Household::ensure($userId);
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') {
            $name = 'Scenario';
        }

        return Database::insert(
            'INSERT INTO forecast_scenarios (household_id, user_id, name, created_at) VALUES (?, ?, ?, ?)',
            [$hid, $userId, $name, date('Y-m-d H:i:s')]
        );
    }

    public static function deleteScenario(int $userId, int $id): void
    {
        $hid = Household::ensure($userId);
        $row = Database::fetch(
            'SELECT id FROM forecast_scenarios WHERE id = ? AND household_id = ? AND user_id = ? LIMIT 1',
            [$id, $hid, $userId]
        );
        if ($row === null) {
            return;
        }
        Database::execute('DELETE FROM forecast_scenario_items WHERE scenario_id = ?', [$id]);
        Database::execute(
            'DELETE FROM forecast_scenarios WHERE id = ? AND household_id = ? AND user_id = ?',
            [$id, $hid, $userId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function scenario(int $userId, int $id): ?array
    {
        $hid = Household::ensure($userId);

        return Database::fetch(
            'SELECT * FROM forecast_scenarios WHERE id = ? AND household_id = ? AND user_id = ? LIMIT 1',
            [$id, $hid, $userId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function scenarioItems(int $userId, int $scenarioId): array
    {
        if (self::scenario($userId, $scenarioId) === null) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM forecast_scenario_items WHERE scenario_id = ? ORDER BY id ASC',
            [$scenarioId]
        );
    }

    /** @param array<string, mixed> $data */
    public static function addScenarioItem(int $userId, int $scenarioId, array $data): int
    {
        if (self::scenario($userId, $scenarioId) === null) {
            return 0;
        }
        $kind = (string) ($data['kind'] ?? '');
        if (!in_array($kind, ['add_in', 'add_out', 'move', 'exclude'], true)) {
            return 0;
        }
        $on = (string) ($data['on_date'] ?? '');
        if ($on !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) !== 1) {
            $on = '';
        }
        $cadence = (string) ($data['cadence'] ?? 'once');
        if (!in_array($cadence, ['once', 'monthly', 'quarterly', 'yearly'], true)) {
            $cadence = 'once';
        }

        return Database::insert(
            'INSERT INTO forecast_scenario_items (scenario_id, kind, source_key, title, amount, on_date, cadence, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $scenarioId,
                $kind,
                mb_substr(trim((string) ($data['source_key'] ?? '')), 0, 180),
                mb_substr(trim((string) ($data['title'] ?? '')), 0, 180),
                DecimalMoney::toFloat(DecimalMoney::round2((string) ($data['amount'] ?? '0'))),
                $on,
                $cadence,
                date('Y-m-d H:i:s'),
            ]
        );
    }

    public static function deleteScenarioItem(int $userId, int $scenarioId, int $itemId): void
    {
        if (self::scenario($userId, $scenarioId) === null) {
            return;
        }
        Database::execute(
            'DELETE FROM forecast_scenario_items WHERE id = ? AND scenario_id = ?',
            [$itemId, $scenarioId]
        );
    }

    private static function ensureRow(int $householdId, int $userId): void
    {
        $row = Database::fetch(
            'SELECT user_id FROM forecast_settings WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$householdId, $userId]
        );
        if ($row !== null) {
            return;
        }
        Database::insert(
            'INSERT INTO forecast_settings (
                household_id, user_id, account_ids_json, alert_threshold, collection_view, horizon_days,
                include_open_quotes, vat_period, tax_profit_coeff, tax_rate, tax_contrib_rate,
                margin_threshold, default_hourly_cost, weekly_email, weekly_token, updated_at
             ) VALUES (?, ?, ?, 0, ?, 30, 0, ?, 0, 0, 0, 0, 0, 0, ?, ?)',
            [
                $householdId,
                $userId,
                '[]',
                'due',
                'monthly',
                bin2hex(random_bytes(16)),
                date('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeSettings(array $row, int $householdId, int $userId): array
    {
        $ids = json_decode((string) ($row['account_ids_json'] ?? '[]'), true);
        if (!is_array($ids)) {
            $ids = [];
        }

        return [
            'household_id' => $householdId,
            'user_id' => $userId,
            'account_ids' => array_values(array_map('intval', $ids)),
            'alert_threshold' => DecimalMoney::round2((string) ($row['alert_threshold'] ?? '0')),
            'collection_view' => in_array((string) ($row['collection_view'] ?? ''), ['due', 'realistic'], true)
                ? (string) $row['collection_view'] : 'due',
            'horizon_days' => in_array((int) ($row['horizon_days'] ?? 30), [30, 60, 90], true)
                ? (int) $row['horizon_days'] : 30,
            'include_open_quotes' => (int) ($row['include_open_quotes'] ?? 0) === 1,
            'vat_period' => ((string) ($row['vat_period'] ?? '')) === 'quarterly' ? 'quarterly' : 'monthly',
            'tax_profit_coeff' => DecimalMoney::of((string) ($row['tax_profit_coeff'] ?? '0'), 4),
            'tax_rate' => DecimalMoney::of((string) ($row['tax_rate'] ?? '0'), 4),
            'tax_contrib_rate' => DecimalMoney::of((string) ($row['tax_contrib_rate'] ?? '0'), 4),
            'margin_threshold' => DecimalMoney::round2((string) ($row['margin_threshold'] ?? '0')),
            'default_hourly_cost' => DecimalMoney::round2((string) ($row['default_hourly_cost'] ?? '0')),
            'weekly_email' => (int) ($row['weekly_email'] ?? 0) === 1,
            'weekly_token' => (string) ($row['weekly_token'] ?? ''),
        ];
    }
}
