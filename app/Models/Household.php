<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\RateLimiter;
use RuntimeException;

final class Household
{
    public static function ensure(int $userId, string $name = 'Azienda'): int
    {
        $row = Database::fetch('SELECT household_id FROM household_users WHERE user_id = ?', [$userId]);
        if ($row) {
            return (int) $row['household_id'];
        }
        $id = Database::insert('INSERT INTO households (name) VALUES (?)', [$name]);
        Database::insert(
            'INSERT INTO household_users (household_id, user_id, role) VALUES (?, ?, ?)',
            [$id, $userId, 'owner']
        );
        return $id;
    }

    public static function backfill(): void
    {
        $users = Database::fetchAll('SELECT id, name FROM users');
        foreach ($users as $user) {
            self::ensure((int) $user['id'], 'Azienda di ' . $user['name']);
        }
    }

    public static function isOwner(int $userId): bool
    {
        self::ensure($userId);
        $row = Database::fetch('SELECT role FROM household_users WHERE user_id = ?', [$userId]);

        return ($row['role'] ?? '') === 'owner';
    }

    /** @return array<string, string> */
    public static function jobRoleOptions(?int $userId = null): array
    {
        if ($userId !== null) {
            $hid = self::ensure($userId);
            HouseholdRole::ensureDefaults($hid);

            return HouseholdRole::optionsMap($hid);
        }

        return HouseholdRole::defaultCatalog();
    }

    public static function jobRoleLabel(?string $jobRole, string $role = 'member', ?int $userId = null): string
    {
        if ($role === 'owner') {
            return 'Referente';
        }
        $options = self::jobRoleOptions($userId);
        $key = (string) $jobRole;

        return $options[$key] ?? ($key !== '' ? $key : 'Collaboratore');
    }

    public static function setJobRole(int $actorId, int $targetId, string $jobRole): void
    {
        if (!self::isOwner($actorId)) {
            throw new RuntimeException('Solo il referente può assegnare i ruoli.');
        }
        $hid = self::ensure($actorId);
        HouseholdRole::ensureDefaults($hid);
        $member = Database::fetch(
            'SELECT user_id, role FROM household_users WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$hid, $targetId]
        );
        if ($member === null) {
            throw new RuntimeException('Utente non trovato in azienda.');
        }
        if (($member['role'] ?? '') === 'owner') {
            throw new RuntimeException('Il referente mantiene il ruolo di Referente.');
        }
        $options = HouseholdRole::optionsMap($hid);
        if (!isset($options[$jobRole])) {
            throw new RuntimeException('Ruolo non valido.');
        }
        Database::execute(
            'UPDATE household_users SET job_role = ?, updated_at = ? WHERE household_id = ? AND user_id = ?',
            [$jobRole, date('Y-m-d H:i:s'), $hid, $targetId]
        );
        $roleRow = Database::fetch(
            'SELECT id FROM household_roles WHERE household_id = ? AND code = ? LIMIT 1',
            [$hid, $jobRole]
        );
        if ($roleRow !== null) {
            Database::execute(
                'UPDATE household_people SET role_id = ?, updated_at = ? WHERE household_id = ? AND user_id = ?',
                [(int) $roleRow['id'], date('Y-m-d H:i:s'), $hid, $targetId]
            );
        }
        Contact::syncColleagueFromUser($actorId, $targetId);
    }

    /** @return list<array<string, mixed>> */
    public static function members(int $userId): array
    {
        $hid = self::ensure($userId);
        return Database::fetchAll(
            'SELECT u.id, u.name, u.email, u.share_balance, hu.role, hu.job_role
             FROM household_users hu
             JOIN users u ON u.id = hu.user_id
             WHERE hu.household_id = ?
             ORDER BY CASE hu.role WHEN \'owner\' THEN 0 ELSE 1 END, u.name ASC',
            [$hid]
        );
    }

    /** @return list<int> */
    public static function memberIds(int $userId): array
    {
        return array_map(static fn (array $member): int => (int) $member['id'], self::members($userId));
    }

    /** Membri non-referente dell'azienda di cui $userId è owner. */
    public static function dependentMemberIds(int $userId): array
    {
        if (!self::isOwner($userId)) {
            return [];
        }

        return array_values(array_filter(
            self::memberIds($userId),
            static fn (int $id): bool => $id !== $userId
        ));
    }

    /**
     * Sposta un utente sotto un principale ($newOwnerId) oppure lo rende principale ($newOwnerId = 0).
     */
    public static function adminReassign(int $userId, int $newOwnerId): void
    {
        if ($userId < 1) {
            throw new RuntimeException('Utente non valido.');
        }
        if ($newOwnerId === $userId) {
            throw new RuntimeException('Non puoi spostare un utente sotto se stesso.');
        }
        $info = self::adminHierarchyInfo($userId) ?? [
            'is_owner' => true,
            'owner_id' => $userId,
            'owner_name' => '',
            'dependents' => 0,
        ];
        if (!empty($info['is_owner']) && (int) ($info['dependents'] ?? 0) > 0 && $newOwnerId > 0) {
            throw new RuntimeException(
                'Questo utente principale ha ancora utenze sotto di lui. Spostale prima, poi riprova.'
            );
        }
        if ($newOwnerId < 1) {
            if (!empty($info['is_owner'])) {
                return;
            }
            $houseId = self::ensure($userId);
            self::leaveHousehold($userId, $houseId);

            return;
        }
        if (!self::isOwner($newOwnerId)) {
            throw new RuntimeException('Puoi spostare un utente solo sotto un utente principale.');
        }
        $targetHouse = self::ensure($newOwnerId);
        self::joinHousehold($userId, $targetHouse);
    }

    /** @return array{is_owner:bool,owner_id:int,owner_name:string,dependents:int}|null */
    public static function adminHierarchyInfo(int $userId): ?array
    {
        $row = Database::fetch(
            'SELECT hu.household_id, hu.role
             FROM household_users hu
             WHERE hu.user_id = ? LIMIT 1',
            [$userId]
        );
        if ($row === null) {
            return [
                'is_owner' => true,
                'owner_id' => $userId,
                'owner_name' => '',
                'dependents' => 0,
            ];
        }
        $hid = (int) $row['household_id'];
        $isOwner = ($row['role'] ?? '') === 'owner';
        $owner = Database::fetch(
            'SELECT u.id, u.name
             FROM household_users hu
             JOIN users u ON u.id = hu.user_id
             WHERE hu.household_id = ? AND hu.role = ? LIMIT 1',
            [$hid, 'owner']
        );
        $dependents = (int) (Database::fetch(
            'SELECT COUNT(*) AS c FROM household_users WHERE household_id = ? AND role <> ?',
            [$hid, 'owner']
        )['c'] ?? 0);

        return [
            'is_owner' => $isOwner,
            'owner_id' => (int) ($owner['id'] ?? $userId),
            'owner_name' => (string) ($owner['name'] ?? ''),
            'dependents' => $dependents,
        ];
    }

    /**
     * Crea un invito. L'azienda non cambia finché l'altra persona non accetta.
     *
     * @return array{token:string,email:string}
     */
    public static function invite(int $actorId, string $email): array
    {
        if (!self::isOwner($actorId)) {
            throw new RuntimeException('Solo il referente può invitare un componente.');
        }
        \App\Services\Subscription::assertCanAddMember($actorId);
        $email = strtolower(trim($email));
        $target = User::findByEmail($email);
        if ($target === null || (int) $target['status'] !== 1) {
            throw new RuntimeException('Nessun utente attivo con questa email. Deve essere già registrato.');
        }
        $targetId = (int) $target['id'];
        if ($targetId === $actorId) {
            throw new RuntimeException('Non puoi invitare te stesso.');
        }
        $actorHouse = self::ensure($actorId);
        $targetHouse = self::ensure($targetId);
        if ($actorHouse === $targetHouse) {
            throw new RuntimeException('Questo utente fa già parte dell\'azienda condivisa.');
        }
        $now = date('Y-m-d H:i:s');
        $pending = Database::fetch(
            'SELECT id FROM household_invites WHERE household_id = ? AND email = ? AND status = ? AND expires_at >= ? LIMIT 1',
            [$actorHouse, $email, 'pending', $now]
        );
        if ($pending !== null) {
            throw new RuntimeException('C\'è già un invito in attesa per questa email.');
        }
        $token = bin2hex(random_bytes(32));
        Database::insert(
            'INSERT INTO household_invites (household_id, inviter_id, email, token_hash, status, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$actorHouse, $actorId, $email, hash('sha256', $token), 'pending', date('Y-m-d H:i:s', time() + 7 * 86400)]
        );

        return ['token' => $token, 'email' => $email];
    }

    public static function inviteAndNotify(int $actorId, string $email): string
    {
        if (RateLimiter::tooMany('invite:' . $actorId, 10, 3600)) {
            throw new RuntimeException('Troppi inviti. Riprova più tardi.');
        }
        $invite = self::invite($actorId, $email);
        if (!self::notify($invite['email'], $invite['token'], $actorId)) {
            return 'L\'invito è pronto, ma l\'email non è partita. La persona lo vede entrando in Azienda.';
        }

        return 'Invito inviato. La condivisione parte solo quando l\'altra persona accetta.';
    }

    public static function notify(string $email, string $token, int $fromUserId = 0): bool
    {
        $link = App::url('/invito?token=' . $token);
        $safe = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        if ($fromUserId > 0) {
            return Mailer::sendForUser(
                $fromUserId,
                $email,
                'Invito a un\'azienda su BizPlan',
                '<p>Qualcuno ti ha invitato a condividere calendario, spese e budget su BizPlan.</p>'
                . '<p><a href="' . $safe . '">Apri l\'invito</a></p>'
                . '<p>Non viene condiviso nulla finché non accetti. L\'invito scade tra 7 giorni. Se non ti aspettavi questo messaggio, puoi ignorarlo.</p>'
            );
        }

        return Mailer::send(
            $email,
            'Invito a un\'azienda su BizPlan',
            '<p>Qualcuno ti ha invitato a condividere calendario, spese e budget su BizPlan.</p>'
            . '<p><a href="' . $safe . '">Apri l\'invito</a></p>'
            . '<p>Non viene condiviso nulla finché non accetti. L\'invito scade tra 7 giorni. Se non ti aspettavi questo messaggio, puoi ignorarlo.</p>'
        );
    }

    /**
     * @return array{
     *   id:int,name:string,logo_path:string,company_email:string,privacy_text:string,
     *   smtp_host:string,smtp_port:string,smtp_user:string,smtp_pass:string,smtp_encryption:string,
     *   smtp_from_name:string,show_birthdays:int
     * }
     */
    public static function branding(int $userId): array
    {
        $hid = self::ensure($userId);
        $row = Database::fetch(
            'SELECT id, name, logo_path, company_email, privacy_text,
                    smtp_host, smtp_port, smtp_user, smtp_pass, smtp_encryption, smtp_from_name, show_birthdays,
                    warehouse_auto_unload
             FROM households WHERE id = ? LIMIT 1',
            [$hid]
        );

        return [
            'id' => (int) ($row['id'] ?? $hid),
            'name' => (string) ($row['name'] ?? 'Azienda'),
            'logo_path' => (string) ($row['logo_path'] ?? ''),
            'company_email' => (string) ($row['company_email'] ?? ''),
            'privacy_text' => (string) ($row['privacy_text'] ?? ''),
            'smtp_host' => (string) ($row['smtp_host'] ?? ''),
            'smtp_port' => (string) ($row['smtp_port'] ?? '587'),
            'smtp_user' => (string) ($row['smtp_user'] ?? ''),
            'smtp_pass' => (string) ($row['smtp_pass'] ?? ''),
            'smtp_encryption' => (string) ($row['smtp_encryption'] ?? 'tls'),
            'smtp_from_name' => (string) ($row['smtp_from_name'] ?? ''),
            'show_birthdays' => (int) ($row['show_birthdays'] ?? 0) === 1 ? 1 : 0,
            'warehouse_auto_unload' => (int) ($row['warehouse_auto_unload'] ?? 1) === 1 ? 1 : 0,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function updateBranding(int $userId, array $payload): void
    {
        $hid = self::ensure($userId);
        $fields = [];
        $params = [];
        $stringKeys = [
            'logo_path', 'company_email', 'name', 'privacy_text',
            'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_encryption', 'smtp_from_name',
        ];
        foreach ($stringKeys as $key) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            $fields[] = $key . ' = ?';
            $params[] = (string) $payload[$key];
        }
        if (array_key_exists('show_birthdays', $payload)) {
            $fields[] = 'show_birthdays = ?';
            $params[] = (int) $payload['show_birthdays'] === 1 ? 1 : 0;
        }
        if (array_key_exists('warehouse_auto_unload', $payload)) {
            $fields[] = 'warehouse_auto_unload = ?';
            $params[] = (int) $payload['warehouse_auto_unload'] === 1 ? 1 : 0;
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = date('Y-m-d H:i:s');
        $params[] = $hid;
        Database::execute(
            'UPDATE households SET ' . implode(', ', $fields) . ' WHERE id = ?',
            $params
        );
    }

    public static function showBirthdays(int $userId): bool
    {
        return (int) (self::branding($userId)['show_birthdays'] ?? 0) === 1;
    }

    /** @var array<string, string> */
    public const TAX_REGIMES = [
        'RF01' => 'RF01 Ordinario',
        'RF02' => 'RF02 Contribuenti minimi',
        'RF04' => 'RF04 Agricoltura e pesca',
        'RF05' => 'RF05 Vendita sali e tabacchi',
        'RF06' => 'RF06 Commercio fiammiferi',
        'RF07' => 'RF07 Editoria',
        'RF08' => 'RF08 Telefonia',
        'RF09' => 'RF09 Rivendita documenti di trasporto',
        'RF10' => 'RF10 Intrattenimenti',
        'RF11' => 'RF11 Agenzie viaggi e turismo',
        'RF12' => 'RF12 Agriturismo',
        'RF13' => 'RF13 Vendite a domicilio',
        'RF14' => 'RF14 Rivendita beni usati / art. 36 DL 41/1995',
        'RF15' => 'RF15 Agenzie vendite all’asta',
        'RF16' => 'RF16 IVA per cassa P.A.',
        'RF17' => 'RF17 IVA per cassa',
        'RF18' => 'RF18 Altro',
        'RF19' => 'RF19 Forfettario',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function fiscalProfile(int $userId): array
    {
        $branding = self::branding($userId);
        $hid = (int) $branding['id'];
        $row = Database::fetch('SELECT * FROM households WHERE id = ? LIMIT 1', [$hid]) ?? [];

        return [
            ...$branding,
            'fiscal_name' => (string) ($row['fiscal_name'] ?? ''),
            'fiscal_first_name' => (string) ($row['fiscal_first_name'] ?? ''),
            'fiscal_last_name' => (string) ($row['fiscal_last_name'] ?? ''),
            'vat_number' => (string) ($row['vat_number'] ?? ''),
            'tax_code' => (string) ($row['tax_code'] ?? ''),
            'tax_regime' => (string) ($row['tax_regime'] ?? ''),
            'fiscal_address' => (string) ($row['fiscal_address'] ?? ''),
            'fiscal_cap' => (string) ($row['fiscal_cap'] ?? ''),
            'fiscal_city' => (string) ($row['fiscal_city'] ?? ''),
            'fiscal_province' => (string) ($row['fiscal_province'] ?? ''),
            'fiscal_country' => (string) (($row['fiscal_country'] ?? '') !== '' ? $row['fiscal_country'] : 'IT'),
            'fiscal_pec' => (string) ($row['fiscal_pec'] ?? ''),
            'fiscal_iban' => (string) ($row['fiscal_iban'] ?? ''),
            'invoice_seq_start' => max(1, (int) ($row['invoice_seq_start'] ?? 1)),
            'pension_fund_type' => (string) ($row['pension_fund_type'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function updateFiscalProfile(int $userId, array $payload): void
    {
        $hid = self::ensure($userId);
        $keys = [
            'fiscal_name', 'fiscal_first_name', 'fiscal_last_name', 'vat_number', 'tax_code',
            'tax_regime', 'fiscal_address', 'fiscal_cap', 'fiscal_city', 'fiscal_province',
            'fiscal_country', 'fiscal_pec', 'fiscal_iban', 'pension_fund_type',
        ];
        $fields = [];
        $params = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            $fields[] = $key . ' = ?';
            $params[] = (string) $payload[$key];
        }
        if (array_key_exists('invoice_seq_start', $payload)) {
            $fields[] = 'invoice_seq_start = ?';
            $params[] = max(1, (int) $payload['invoice_seq_start']);
        }
        if ($fields === []) {
            return;
        }
        $fields[] = 'updated_at = ?';
        $params[] = date('Y-m-d H:i:s');
        $params[] = $hid;
        Database::execute('UPDATE households SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
    }

    /** @return array{0:?string,1:?string} */
    public static function mailFrom(int $userId): array
    {
        $branding = self::branding($userId);
        $email = trim($branding['company_email']);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, null];
        }
        $name = trim((string) ($branding['smtp_from_name'] !== '' ? $branding['smtp_from_name'] : $branding['name']));

        return [$email, $name !== '' ? $name : null];
    }

    /**
     * SMTP aziendale se configurato, altrimenti null (usa SMTP di sistema).
     *
     * @return array{host:string,port:int,user:string,pass:string,encryption:string}|null
     */
    public static function mailSmtp(int $userId): ?array
    {
        $branding = self::branding($userId);
        $host = trim($branding['smtp_host']);
        if ($host === '') {
            return null;
        }

        return [
            'host' => $host,
            'port' => (int) ($branding['smtp_port'] !== '' ? $branding['smtp_port'] : 587),
            'user' => (string) $branding['smtp_user'],
            'pass' => (string) $branding['smtp_pass'],
            'encryption' => in_array($branding['smtp_encryption'], ['tls', 'ssl', 'none'], true)
                ? $branding['smtp_encryption']
                : 'tls',
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function outgoing(int $userId): array
    {
        $house = self::ensure($userId);

        return Database::fetchAll(
            'SELECT * FROM household_invites WHERE household_id = ? AND status = ? AND expires_at >= ? ORDER BY id DESC',
            [$house, 'pending', date('Y-m-d H:i:s')]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function incoming(int $userId): array
    {
        $user = User::find($userId);
        if ($user === null) {
            return [];
        }

        return Database::fetchAll(
            'SELECT i.*, u.name AS inviter_name
             FROM household_invites i
             JOIN users u ON u.id = i.inviter_id
             WHERE i.email = ? AND i.status = ? AND i.expires_at >= ?
             ORDER BY i.id DESC',
            [strtolower((string) $user['email']), 'pending', date('Y-m-d H:i:s')]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findPendingByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = Database::fetch(
            'SELECT * FROM household_invites WHERE token_hash = ? AND status = ? LIMIT 1',
            [hash('sha256', $token), 'pending']
        );
        if ($row === null) {
            return null;
        }
        if ((string) $row['expires_at'] < date('Y-m-d H:i:s')) {
            Database::execute('UPDATE household_invites SET status = ? WHERE id = ?', ['expired', $row['id']]);

            return null;
        }

        return $row;
    }

    public static function acceptToken(int $userId, string $token): void
    {
        $invite = self::findPendingByToken($token);
        if ($invite === null) {
            throw new RuntimeException('Invito non valido oppure scaduto.');
        }
        self::acceptInvite($userId, $invite);
    }

    public static function acceptId(int $userId, int $inviteId): void
    {
        $user = User::find($userId);
        if ($user === null) {
            throw new RuntimeException('Invito non valido.');
        }
        $invite = Database::fetch(
            'SELECT * FROM household_invites WHERE id = ? AND email = ? AND status = ? LIMIT 1',
            [$inviteId, strtolower((string) $user['email']), 'pending']
        );
        if ($invite === null || (string) $invite['expires_at'] < date('Y-m-d H:i:s')) {
            throw new RuntimeException('Invito non valido oppure scaduto.');
        }
        self::acceptInvite($userId, $invite);
    }

    public static function declineToken(int $userId, string $token): void
    {
        $invite = self::findPendingByToken($token);
        if ($invite === null) {
            throw new RuntimeException('Invito non valido oppure scaduto.');
        }
        self::declineInvite($userId, $invite);
    }

    public static function declineId(int $userId, int $inviteId): void
    {
        $user = User::find($userId);
        if ($user === null) {
            throw new RuntimeException('Invito non valido.');
        }
        $invite = Database::fetch(
            'SELECT * FROM household_invites WHERE id = ? AND email = ? AND status = ? LIMIT 1',
            [$inviteId, strtolower((string) $user['email']), 'pending']
        );
        if ($invite === null) {
            throw new RuntimeException('Invito non valido oppure scaduto.');
        }
        self::declineInvite($userId, $invite);
    }

    public static function cancel(int $actorId, int $inviteId): void
    {
        if (!self::isOwner($actorId)) {
            throw new RuntimeException('Solo il referente può annullare un invito.');
        }
        $house = self::ensure($actorId);
        $invite = Database::fetch(
            'SELECT id FROM household_invites WHERE id = ? AND household_id = ? AND status = ? LIMIT 1',
            [$inviteId, $house, 'pending']
        );
        if ($invite === null) {
            throw new RuntimeException('Invito non trovato.');
        }
        Database::execute('UPDATE household_invites SET status = ? WHERE id = ?', ['cancelled', $inviteId]);
    }

    public static function detach(int $actorId, int $targetId): void
    {
        $houseId = self::ensure($actorId);
        $ids = self::memberIds($actorId);

        // Collegamento anagrafica orfano: badge «Accesso» senza riga in household_users.
        if (!in_array($targetId, $ids, true)) {
            if ($targetId !== $actorId && !self::isOwner($actorId)) {
                throw new RuntimeException('Solo il referente può rimuovere un componente.');
            }
            if (self::clearPersonAccess($houseId, $targetId)) {
                return;
            }
            throw new RuntimeException('Impossibile separare questo componente.');
        }

        if (count($ids) < 2) {
            throw new RuntimeException('Sei l\'unico con accesso in azienda: non puoi uscire.');
        }
        if ($targetId !== $actorId && !self::isOwner($actorId)) {
            throw new RuntimeException('Solo il referente può rimuovere un componente.');
        }
        self::leaveHousehold($targetId, $houseId);
    }

    /** Scollega l'account dalla scheda componente dell'azienda (senza cancellare l'anagrafica). */
    public static function clearPersonAccess(int $houseId, int $userId): bool
    {
        $row = Database::fetch(
            'SELECT id FROM household_people WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$houseId, $userId]
        );
        if ($row === null) {
            return false;
        }
        Database::execute(
            'UPDATE household_people SET user_id = NULL, updated_at = ? WHERE household_id = ? AND user_id = ?',
            [date('Y-m-d H:i:s'), $houseId, $userId]
        );

        return true;
    }

    /**
     * Rimuove l'utente dall'azienda senza creare una nuova azienda
     * (usato in eliminazione account admin).
     */
    public static function expel(int $userId): void
    {
        $row = Database::fetch(
            'SELECT household_id FROM household_users WHERE user_id = ? LIMIT 1',
            [$userId]
        );
        Database::execute(
            'UPDATE household_people SET user_id = NULL, updated_at = ? WHERE user_id = ?',
            [date('Y-m-d H:i:s'), $userId]
        );
        if ($row === null) {
            return;
        }
        $houseId = (int) $row['household_id'];
        Database::execute(
            'DELETE FROM household_users WHERE user_id = ? AND household_id = ?',
            [$userId, $houseId]
        );
        self::ensureOwner($houseId);
    }

    /** @param array<string, mixed> $invite */
    private static function acceptInvite(int $userId, array $invite): void
    {
        $user = User::find($userId);
        if ($user === null || strtolower((string) $user['email']) !== strtolower((string) $invite['email'])) {
            throw new RuntimeException('Questo invito è per un altro account. Esci e accedi con l\'email invitata.');
        }
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [(int) $invite['household_id'], 'owner']
        );
        $ownerId = (int) ($owner['user_id'] ?? 0);
        if ($ownerId > 0) {
            \App\Services\Subscription::assertCanAddMember($ownerId);
        }
        self::joinHousehold($userId, (int) $invite['household_id']);
        $now = date('Y-m-d H:i:s');
        Database::execute(
            'UPDATE household_invites SET status = ?, updated_at = ? WHERE id = ?',
            ['accepted', $now, $invite['id']]
        );
        Database::execute(
            'UPDATE household_invites SET status = ?, updated_at = ? WHERE email = ? AND status = ? AND id <> ?',
            ['cancelled', $now, strtolower((string) $invite['email']), 'pending', $invite['id']]
        );
    }

    /** @param array<string, mixed> $invite */
    private static function declineInvite(int $userId, array $invite): void
    {
        $user = User::find($userId);
        if ($user === null || strtolower((string) $user['email']) !== strtolower((string) $invite['email'])) {
            throw new RuntimeException('Questo invito è per un altro account.');
        }
        Database::execute(
            'UPDATE household_invites SET status = ?, updated_at = ? WHERE id = ?',
            ['declined', date('Y-m-d H:i:s'), $invite['id']]
        );
    }

    /**
     * Sposta un utente nell'azienda target (es. account creato dal referente).
     *
     * @param array<string, mixed> $options role_id opzionale per job_role
     */
    public static function attachMember(int $userId, int $targetHouse, array $options = []): void
    {
        $jobRole = 'collaboratore';
        $roleId = (int) ($options['role_id'] ?? 0);
        if ($roleId > 0) {
            $role = Database::fetch(
                'SELECT code FROM household_roles WHERE id = ? AND household_id = ? LIMIT 1',
                [$roleId, $targetHouse]
            );
            if ($role !== null && trim((string) ($role['code'] ?? '')) !== '') {
                $jobRole = (string) $role['code'];
            }
        }
        self::joinHousehold($userId, $targetHouse, $jobRole);
    }

    private static function joinHousehold(int $userId, int $targetHouse, string $jobRole = 'collaboratore'): void
    {
        $current = self::ensure($userId);
        if ($current === $targetHouse) {
            return;
        }
        $mates = self::memberIds($userId);
        Database::execute(
            'DELETE FROM household_users WHERE user_id = ? AND household_id = ?',
            [$userId, $current]
        );
        if (count($mates) <= 1) {
            Database::execute('DELETE FROM households WHERE id = ?', [$current]);
        } else {
            self::ensureOwner($current);
        }
        Database::insert(
            'INSERT INTO household_users (household_id, user_id, role, job_role) VALUES (?, ?, ?, ?)',
            [$targetHouse, $userId, 'member', $jobRole !== '' ? $jobRole : 'collaboratore']
        );
        Contact::syncHouseholdColleagues($userId);
    }

    private static function leaveHousehold(int $userId, int $houseId): void
    {
        Database::execute(
            'DELETE FROM household_users WHERE user_id = ? AND household_id = ?',
            [$userId, $houseId]
        );
        self::clearPersonAccess($houseId, $userId);
        $user = User::find($userId);
        $newId = Database::insert(
            'INSERT INTO households (name) VALUES (?)',
            ['Azienda di ' . ($user['name'] ?? 'utente')]
        );
        Database::insert(
            'INSERT INTO household_users (household_id, user_id, role) VALUES (?, ?, ?)',
            [$newId, $userId, 'owner']
        );
        self::ensureOwner($houseId);
    }

    private static function ensureOwner(int $houseId): void
    {
        $owner = Database::fetch(
            'SELECT id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$houseId, 'owner']
        );
        if ($owner !== null) {
            return;
        }
        $next = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? ORDER BY id ASC LIMIT 1',
            [$houseId]
        );
        if ($next) {
            Database::execute(
                'UPDATE household_users SET role = ? WHERE user_id = ?',
                ['owner', $next['user_id']]
            );
            return;
        }
        Database::execute('DELETE FROM households WHERE id = ?', [$houseId]);
    }
}
