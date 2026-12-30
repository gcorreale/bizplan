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
            'ledgers' => 'Schede contabili',
            'warehouse' => 'Magazzino',
            'quotes' => 'Preventivi',
            'orders' => 'Ordini clienti',
            'invoices' => 'Fatture',
            'ddt' => 'DDT',
            'jobs' => 'Commesse',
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
            '/app/schede-contabili' => 'ledgers',
            '/app/magazzino' => 'warehouse',
            '/app/preventivi' => 'quotes',
            '/app/ordini' => 'orders',
            '/app/fatture' => 'invoices',
            '/app/fatture-fornitori' => 'invoices',
            '/app/ddt' => 'ddt',
            '/app/commesse' => 'jobs',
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

    /**
     * Referente (owner) della stessa azienda del titolare del record.
     * Isolamento tra aziende: fuori household → false.
     */
    public static function isPrincipalOf(int $actorId, int $recordOwnerId): bool
    {
        if ($actorId < 1 || $recordOwnerId < 1) {
            return false;
        }
        if (!Household::isOwner($actorId)) {
            return false;
        }
        if ($actorId === $recordOwnerId) {
            return true;
        }

        return in_array($recordOwnerId, Household::memberIds($actorId), true);
    }

    /**
     * Visibilità di un record user-scoped (shared_with_family o equivalente).
     * - proprio: sempre
     * - referente sulla stessa azienda: sempre (anche privato)
     * - altrimenti: condiviso + permesso view (se sezione nota) + stesso household
     */
    public static function canViewRecord(
        int $actorId,
        int $recordOwnerId,
        ?string $section,
        bool $isShared
    ): bool {
        if ($actorId < 1 || $recordOwnerId < 1) {
            return false;
        }
        if ($actorId === $recordOwnerId) {
            return true;
        }
        if (self::isPrincipalOf($actorId, $recordOwnerId)) {
            return true;
        }
        if (!$isShared) {
            return false;
        }
        if (!in_array($recordOwnerId, Household::memberIds($actorId), true)) {
            return false;
        }
        if ($section === null) {
            return true;
        }

        return self::can($actorId, $section, self::ACTION_VIEW);
    }

    /**
     * Mutazione (edit/update/delete/complete/move) di un record user-scoped.
     * - proprio: sempre
     * - referente sulla stessa azienda: sempre (anche privato dei sottoutenti)
     * - altrimenti: condiviso + permesso edit + stesso household
     */
    public static function canEditRecord(
        int $actorId,
        int $recordOwnerId,
        ?string $section,
        bool $isShared
    ): bool {
        if ($actorId < 1 || $recordOwnerId < 1) {
            return false;
        }
        if ($actorId === $recordOwnerId) {
            return true;
        }
        if (self::isPrincipalOf($actorId, $recordOwnerId)) {
            return true;
        }
        if (!$isShared) {
            return false;
        }
        if (!in_array($recordOwnerId, Household::memberIds($actorId), true)) {
            return false;
        }
        if ($section === null) {
            return false;
        }

        return self::can($actorId, $section, self::ACTION_EDIT);
    }

    /**
     * Frammento SQL per elenchi: propri + condivisi; il referente vede tutti
     * i record già limitati dall'IN dei member id (nessun filtro extra).
     *
     * @return array{0:string,1:list<mixed>}
     */
    public static function ownOrSharedSql(string $userCol, string $sharedCol, int $viewerId): array
    {
        if ($viewerId < 1) {
            return [' AND 1 = 0', []];
        }
        if (Household::isOwner($viewerId)) {
            return ['', []];
        }

        return [' AND (' . $userCol . ' = ? OR ' . $sharedCol . ' = 1)', [$viewerId]];
    }

    /** Interpreta shared_with_family / share_mode / hide_from_family su una riga. */
    public static function rowIsShared(array $row): bool
    {
        if (array_key_exists('shared_with_family', $row)) {
            return (int) ($row['shared_with_family'] ?? 0) === 1;
        }
        if (array_key_exists('share_mode', $row)) {
            return (string) ($row['share_mode'] ?? 'private') === 'company';
        }
        if (array_key_exists('hide_from_family', $row)) {
            return (int) ($row['hide_from_family'] ?? 0) === 0;
        }

        return false;
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>
     */
    public static function assertCanEditRow(
        ?array $row,
        int $actorId,
        ?string $section,
        string $notFound = 'Risorsa non trovata.',
        string $forbidden = 'Non hai il permesso di modificare questa risorsa.'
    ): array {
        if ($row === null) {
            Response::abort(404, $notFound);
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = self::rowIsShared($row);
        if (self::canEditRecord($actorId, $ownerId, $section, $shared)) {
            return $row;
        }
        if (self::canViewRecord($actorId, $ownerId, $section, $shared)) {
            Response::abort(403, $forbidden);
        }
        Response::abort(404, $notFound);
    }

    /**
     * Visibilità file/documenti con share_mode private|company|selected.
     *
     * @param array<string, mixed> $row
     */
    public static function canViewAsset(int $actorId, array $row): bool
    {
        $ownerId = (int) ($row['user_id'] ?? 0);
        if ($actorId < 1 || $ownerId < 1) {
            return false;
        }
        if ($actorId === $ownerId || self::isPrincipalOf($actorId, $ownerId)) {
            return true;
        }
        if (!in_array($ownerId, Household::memberIds($actorId), true)) {
            return false;
        }
        $kind = (string) ($row['kind'] ?? '');
        $section = $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files';
        if (!self::can($actorId, $section, self::ACTION_VIEW)) {
            return false;
        }
        $mode = (string) ($row['share_mode'] ?? 'private');
        if ($mode === 'company') {
            return true;
        }
        if ($mode === 'selected') {
            $assetId = (int) ($row['id'] ?? 0);
            if ($assetId < 1) {
                return false;
            }
            $share = Database::fetch(
                'SELECT id FROM company_asset_shares WHERE asset_id = ? AND user_id = ? LIMIT 1',
                [$assetId, $actorId]
            );

            return $share !== null;
        }

        return false;
    }

    /**
     * Mutazione file/documenti: proprio, referente, oppure company + edit sezione.
     *
     * @param array<string, mixed> $row
     */
    public static function canEditAsset(int $actorId, array $row): bool
    {
        $ownerId = (int) ($row['user_id'] ?? 0);
        if ($actorId < 1 || $ownerId < 1) {
            return false;
        }
        if ($actorId === $ownerId || self::isPrincipalOf($actorId, $ownerId)) {
            return true;
        }
        $kind = (string) ($row['kind'] ?? '');
        $section = $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files';

        return self::canEditRecord(
            $actorId,
            $ownerId,
            $section,
            (string) ($row['share_mode'] ?? 'private') === 'company'
        );
    }
}
