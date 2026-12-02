<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;

/**
 * Permessi sul contenuto condiviso in azienda, legati al ruolo del componente.
 * Il referente ha sempre accesso completo. I dati personali restano sempre accessibili.
 */
final class HouseholdAccess
{
    public const ACTION_VIEW = 'view';
    public const ACTION_EDIT = 'edit';

    /** @return array<string, string> */
    public static function sections(): array
    {
        return [
            'contacts' => 'Rubrica',
            'events' => 'Calendario',
            'work_reports' => 'Rapportini',
            'documents' => 'Documenti aziendali',
            'files' => 'Files',
            'deadlines' => 'Scadenze',
            'transactions' => 'Prima nota',
            'warehouse' => 'Magazzino',
            'quotes' => 'Preventivi',
            'orders' => 'Ordini clienti',
            'invoices' => 'Fatture',
            'ddt' => 'DDT',
            'shifts' => 'Turni',
            'board' => 'Bacheca',
        ];
    }

    /** @return array<string, array{view:bool,edit:bool}> */
    public static function defaultPermissions(bool $allow = true): array
    {
        $out = [];
        foreach (array_keys(self::sections()) as $key) {
            $out[$key] = ['view' => $allow, 'edit' => $allow];
        }

        return $out;
    }

    /**
     * @param mixed $raw
     * @return array<string, array{view:bool,edit:bool}>
     */
    public static function normalizePermissions(mixed $raw): array
    {
        $base = self::defaultPermissions(true);
        $data = [];
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        } elseif (is_array($raw)) {
            $data = $raw;
        } else {
            return $base;
        }
        foreach ($base as $section => $pair) {
            if (!isset($data[$section]) || !is_array($data[$section])) {
                continue;
            }
            $view = !empty($data[$section]['view']);
            $edit = !empty($data[$section]['edit']);
            if ($edit) {
                $view = true;
            }
            $base[$section] = ['view' => $view, 'edit' => $edit];
        }

        return $base;
    }

    /** @param array<string, mixed> $input */
    public static function permissionsFromInput(array $input): array
    {
        $out = self::defaultPermissions(false);
        foreach (array_keys(self::sections()) as $section) {
            $row = is_array($input[$section] ?? null) ? $input[$section] : [];
            $view = !empty($row['view']);
            $edit = !empty($row['edit']);
            if ($edit) {
                $view = true;
            }
            $out[$section] = ['view' => $view, 'edit' => $edit];
        }

        return $out;
    }

    public static function encodePermissions(array $permissions): string
    {
        return json_encode(self::normalizePermissions($permissions), JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    public static function can(int $userId, string $section, string $action = self::ACTION_VIEW): bool
    {
        if (!isset(self::sections()[$section])) {
            return false;
        }
        if ($action !== self::ACTION_VIEW && $action !== self::ACTION_EDIT) {
            return false;
        }
        if ($userId < 1) {
            return false;
        }
        if (Household::isOwner($userId)) {
            return true;
        }
        $perms = self::permissionsForUser($userId);
        $row = $perms[$section] ?? ['view' => true, 'edit' => true];
        if ($action === self::ACTION_EDIT) {
            return !empty($row['edit']);
        }

        return !empty($row['view']) || !empty($row['edit']);
    }

    public static function canCurrent(string $section, string $action = self::ACTION_VIEW): bool
    {
        return self::can(Auth::userId(), $section, $action);
    }

    /**
     * @return list<int>
     */
    public static function visibleMemberIds(int $userId, string $section): array
    {
        if (self::can($userId, $section, self::ACTION_VIEW)) {
            return Household::memberIds($userId);
        }

        return [$userId];
    }

    public static function require(int $userId, string $section, string $action = self::ACTION_VIEW, string $redirect = '/app'): void
    {
        if (self::can($userId, $section, $action)) {
            return;
        }
        $label = self::sections()[$section] ?? $section;
        $what = $action === self::ACTION_EDIT ? 'modificare' : 'vedere';
        Session::flash('error', 'Il tuo ruolo non ti consente di ' . $what . ' «' . $label . '» condiviso in azienda.');
        Response::redirect($redirect);
    }

    /** @return array<string, array{view:bool,edit:bool}> */
    public static function permissionsForUser(int $userId): array
    {
        $hid = Household::ensure($userId);
        HouseholdRole::ensureDefaults($hid);
        $hu = Database::fetch(
            'SELECT job_role FROM household_users WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$hid, $userId]
        );
        if ($hu === null) {
            return self::defaultPermissions(true);
        }
        $person = Database::fetch(
            'SELECT role_id FROM household_people WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$hid, $userId]
        );
        $role = null;
        $roleId = (int) ($person['role_id'] ?? 0);
        if ($roleId > 0) {
            $role = HouseholdRole::findInHousehold($roleId, $hid);
        }
        if ($role === null) {
            $code = (string) ($hu['job_role'] ?? 'collaboratore');
            $role = Database::fetch(
                'SELECT * FROM household_roles WHERE household_id = ? AND code = ? LIMIT 1',
                [$hid, $code]
            );
        }
        if ($role === null) {
            return self::defaultPermissions(true);
        }

        return self::normalizePermissions($role['permissions'] ?? null);
    }

    public static function sectionForPath(string $path): ?string
    {
        return match ($path) {
            '/app/rubrica' => 'contacts',
            '/app/avvenimenti' => 'events',
            '/app/rapportini' => 'work_reports',
            '/app/documenti' => 'documents',
            '/app/file' => 'files',
            '/app/scadenze' => 'deadlines',
            '/app/movimenti' => 'transactions',
            '/app/magazzino' => 'warehouse',
            '/app/preventivi' => 'quotes',
            '/app/ordini' => 'orders',
            '/app/fatture' => 'invoices',
            '/app/ddt' => 'ddt',
            '/app/bacheca' => 'board',
            default => null,
        };
    }

    /** Condivisione richiesta solo se il ruolo può modificare quella sezione. */
    public static function sharedFlag(int $userId, string $section, bool $wantShared): int
    {
        if (!$wantShared) {
            return 0;
        }

        return self::can($userId, $section, self::ACTION_EDIT) ? 1 : 0;
    }
}
