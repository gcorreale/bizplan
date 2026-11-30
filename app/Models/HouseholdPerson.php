<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Uploader;
use RuntimeException;

final class HouseholdPerson extends Model
{
    protected static string $table = 'household_people';
    protected static array $fillable = [
        'household_id', 'user_id', 'role_id', 'first_name', 'last_name', 'birth_date',
        'address', 'postal_code', 'city', 'province', 'email', 'phone',
        'contact_id', 'is_active', 'notes', 'created_by',
    ];

    public static function displayName(array $person): string
    {
        $name = trim(trim((string) ($person['first_name'] ?? '')) . ' ' . trim((string) ($person['last_name'] ?? '')));
        if ($name !== '') {
            return $name;
        }
        $email = trim((string) ($person['email'] ?? ''));

        return $email !== '' ? $email : 'Componente';
    }

    public static function formatAddress(array $person): string
    {
        $parts = [];
        $street = trim((string) ($person['address'] ?? ''));
        if ($street !== '') {
            $parts[] = $street;
        }
        $capCity = trim(trim((string) ($person['postal_code'] ?? '')) . ' ' . trim((string) ($person['city'] ?? '')));
        if ($capCity !== '') {
            $parts[] = $capCity;
        }
        $province = trim((string) ($person['province'] ?? ''));
        if ($province !== '') {
            $parts[] = '(' . mb_strtoupper($province) . ')';
        }

        return implode(', ', $parts);
    }

    /** Crea schede componente per gli utenti già in azienda. */
    public static function syncFromMembers(int $viewerId): void
    {
        $hid = Household::ensure($viewerId);
        HouseholdRole::ensureDefaults($hid);
        $rolesByCode = [];
        foreach (HouseholdRole::activeForSelect($hid) as $role) {
            $rolesByCode[(string) $role['code']] = (int) $role['id'];
        }
        foreach (Household::members($viewerId) as $member) {
            $userId = (int) ($member['id'] ?? 0);
            if ($userId < 1) {
                continue;
            }
            $existing = Database::fetch(
                'SELECT id FROM household_people WHERE household_id = ? AND user_id = ? LIMIT 1',
                [$hid, $userId]
            );
            if ($existing !== null) {
                continue;
            }
            $name = trim((string) ($member['name'] ?? ''));
            $parts = preg_split('/\s+/', $name, 2) ?: ['', ''];
            $job = (string) ($member['job_role'] ?? 'collaboratore');
            $roleId = $rolesByCode[$job] ?? ($rolesByCode['collaboratore'] ?? null);
            $contact = Database::fetch(
                'SELECT id FROM contacts WHERE linked_user_id = ? LIMIT 1',
                [$userId]
            );
            self::create([
                'household_id' => $hid,
                'user_id' => $userId,
                'role_id' => $roleId,
                'first_name' => (string) ($parts[0] ?? ''),
                'last_name' => (string) ($parts[1] ?? ''),
                'birth_date' => null,
                'address' => '',
                'postal_code' => '',
                'city' => '',
                'province' => '',
                'email' => (string) ($member['email'] ?? ''),
                'phone' => '',
                'contact_id' => $contact !== null ? (int) $contact['id'] : null,
                'is_active' => 1,
                'notes' => '',
                'created_by' => $viewerId,
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listed(
        int $householdId,
        string $query = '',
        string $stato = '',
        int $roleId = 0
    ): array {
        $sql = 'SELECT p.*,
                       r.name AS role_name,
                       r.code AS role_code,
                       hu.role AS membership_role
                FROM household_people p
                LEFT JOIN household_roles r ON r.id = p.role_id
                LEFT JOIN household_users hu ON hu.user_id = p.user_id AND hu.household_id = p.household_id
                WHERE p.household_id = ?';
        $params = [$householdId];
        if ($stato === 'attivi') {
            $sql .= ' AND p.is_active = 1';
        } elseif ($stato === 'disattivi') {
            $sql .= ' AND p.is_active = 0';
        }
        if ($roleId > 0) {
            $sql .= ' AND p.role_id = ?';
            $params[] = $roleId;
        }
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(p.first_name, \'\')) LIKE ?
                OR LOWER(COALESCE(p.last_name, \'\')) LIKE ?
                OR LOWER(COALESCE(p.email, \'\')) LIKE ?
                OR LOWER(COALESCE(p.phone, \'\')) LIKE ?
                OR LOWER(COALESCE(p.city, \'\')) LIKE ?
                OR LOWER(COALESCE(r.name, \'\')) LIKE ?
            )';
            for ($i = 0; $i < 6; $i++) {
                $params[] = $like;
            }
        }
        $sql .= ' ORDER BY p.is_active DESC,
                  CASE WHEN hu.role = \'owner\' THEN 0 ELSE 1 END,
                  LOWER(COALESCE(p.last_name, \'\')), LOWER(COALESCE(p.first_name, \'\')), p.id ASC';

        return Database::fetchAll($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public static function findInHousehold(int $id, int $householdId): ?array
    {
        return Database::fetch(
            'SELECT p.*, r.name AS role_name, r.code AS role_code, hu.role AS membership_role
             FROM household_people p
             LEFT JOIN household_roles r ON r.id = p.role_id
             LEFT JOIN household_users hu ON hu.user_id = p.user_id AND hu.household_id = p.household_id
             WHERE p.id = ? AND p.household_id = ?
             LIMIT 1',
            [$id, $householdId]
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $files
     */
    public static function createPerson(int $householdId, int $actorId, array $data, array $files = []): int
    {
        $payload = self::normalizePayload($data);
        if ($payload['first_name'] === '' && $payload['last_name'] === '') {
            throw new RuntimeException('Inserisci almeno nome o cognome.');
        }
        $roleId = (int) ($data['role_id'] ?? 0);
        if ($roleId > 0 && HouseholdRole::findInHousehold($roleId, $householdId) === null) {
            throw new RuntimeException('Ruolo non valido.');
        }
        $id = self::create([
            'household_id' => $householdId,
            'user_id' => null,
            'role_id' => $roleId > 0 ? $roleId : null,
            ...$payload,
            'contact_id' => null,
            'is_active' => 1,
            'created_by' => $actorId,
        ]);
        if (!empty($data['add_to_contacts'])) {
            self::syncContact($id, $householdId, $actorId, true);
        }
        self::storeDocuments($id, $householdId, $actorId, $files);

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $files
     */
    public static function updatePerson(int $id, int $householdId, int $actorId, array $data, array $files = []): void
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            throw new RuntimeException('Componente non trovato.');
        }
        $payload = self::normalizePayload($data);
        if ($payload['first_name'] === '' && $payload['last_name'] === '') {
            throw new RuntimeException('Inserisci almeno nome o cognome.');
        }
        $roleId = (int) ($data['role_id'] ?? 0);
        if ($roleId > 0 && HouseholdRole::findInHousehold($roleId, $householdId) === null) {
            throw new RuntimeException('Ruolo non valido.');
        }
        self::updateById($id, [
            'role_id' => $roleId > 0 ? $roleId : null,
            ...$payload,
        ]);
        $linkedUser = (int) ($row['user_id'] ?? 0);
        if ($linkedUser > 0 && $roleId > 0) {
            $role = HouseholdRole::findInHousehold($roleId, $householdId);
            if ($role !== null && ($row['membership_role'] ?? '') !== 'owner') {
                Database::execute(
                    'UPDATE household_users SET job_role = ?, updated_at = ? WHERE household_id = ? AND user_id = ?',
                    [(string) $role['code'], date('Y-m-d H:i:s'), $householdId, $linkedUser]
                );
                Contact::syncColleagueFromUser($actorId, $linkedUser);
            }
        }
        $wantContact = !empty($data['add_to_contacts']);
        if ($wantContact || (int) ($row['contact_id'] ?? 0) > 0) {
            self::syncContact($id, $householdId, $actorId, $wantContact || (int) ($row['contact_id'] ?? 0) > 0);
        }
        self::storeDocuments($id, $householdId, $actorId, $files);
    }

    public static function setActive(int $id, int $householdId, bool $active): void
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            throw new RuntimeException('Componente non trovato.');
        }
        self::updateById($id, ['is_active' => $active ? 1 : 0]);
    }

    /** @return list<array<string, mixed>> */
    public static function documents(int $personId): array
    {
        return Database::fetchAll(
            'SELECT * FROM household_person_documents WHERE person_id = ? ORDER BY id DESC',
            [$personId]
        );
    }

    public static function deleteDocument(int $docId, int $personId, int $householdId): void
    {
        $doc = Database::fetch(
            'SELECT * FROM household_person_documents WHERE id = ? AND person_id = ? AND household_id = ? LIMIT 1',
            [$docId, $personId, $householdId]
        );
        if ($doc === null) {
            throw new RuntimeException('Documento non trovato.');
        }
        $path = (string) ($doc['path'] ?? '');
        Database::execute('DELETE FROM household_person_documents WHERE id = ?', [$docId]);
        if ($path !== '' && str_starts_with($path, '/uploads/')) {
            $full = \App\Core\App::path('public' . $path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{
     *   first_name:string,last_name:string,birth_date:?string,address:string,
     *   postal_code:string,city:string,province:string,email:string,phone:string,notes:string
     * }
     */
    private static function normalizePayload(array $data): array
    {
        $birth = trim((string) ($data['birth_date'] ?? ''));
        if ($birth !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) {
            throw new RuntimeException('Data di nascita non valida.');
        }
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email non valida.');
        }

        return [
            'first_name' => mb_substr(trim((string) ($data['first_name'] ?? '')), 0, 120),
            'last_name' => mb_substr(trim((string) ($data['last_name'] ?? '')), 0, 120),
            'birth_date' => $birth !== '' ? $birth : null,
            'address' => mb_substr(trim((string) ($data['address'] ?? '')), 0, 500),
            'postal_code' => mb_substr(trim((string) ($data['postal_code'] ?? '')), 0, 20),
            'city' => mb_substr(trim((string) ($data['city'] ?? '')), 0, 120),
            'province' => mb_substr(trim((string) ($data['province'] ?? '')), 0, 10),
            'email' => mb_substr($email, 0, 190),
            'phone' => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 60),
            'notes' => mb_substr(trim((string) ($data['notes'] ?? '')), 0, 2000),
        ];
    }

    private static function syncContact(int $personId, int $householdId, int $actorId, bool $ensure): void
    {
        $person = self::findInHousehold($personId, $householdId);
        if ($person === null) {
            return;
        }
        $ownerId = $actorId;
        foreach (Household::members($actorId) as $member) {
            if (($member['role'] ?? '') === 'owner') {
                $ownerId = (int) $member['id'];
                break;
            }
        }
        $display = self::displayName($person);
        $address = self::formatAddress($person);
        $job = (string) ($person['role_name'] ?? '');
        $contactId = (int) ($person['contact_id'] ?? 0);
        $linkedUser = (int) ($person['user_id'] ?? 0);
        $payload = [
            'user_id' => $ownerId,
            'first_name' => (string) $person['first_name'],
            'last_name' => (string) $person['last_name'],
            'company' => '',
            'display_as' => $display,
            'job_title' => $job,
            'address' => $address,
            'phone' => (string) $person['phone'],
            'phone_other' => '',
            'email' => (string) $person['email'],
            'pec' => '',
            'notes' => (string) ($person['notes'] ?? ''),
            'shared_with_family' => 1,
        ];
        if ($linkedUser > 0) {
            $payload['linked_user_id'] = $linkedUser;
        }
        if ($contactId > 0) {
            $existing = Contact::find($contactId);
            if ($existing !== null) {
                Contact::updateById($contactId, $payload);
                return;
            }
        }
        if (!$ensure) {
            return;
        }
        if ($linkedUser > 0) {
            $byLink = Database::fetch(
                'SELECT id FROM contacts WHERE linked_user_id = ? AND user_id = ? LIMIT 1',
                [$linkedUser, $ownerId]
            );
            if ($byLink !== null) {
                Contact::updateById((int) $byLink['id'], $payload);
                self::updateById($personId, ['contact_id' => (int) $byLink['id']]);
                return;
            }
        }
        $newId = Contact::create($payload);
        self::updateById($personId, ['contact_id' => $newId]);
    }

    /**
     * @param list<array<string, mixed>> $files
     */
    private static function storeDocuments(int $personId, int $householdId, int $actorId, array $files): void
    {
        foreach ($files as $file) {
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $uploaded = Uploader::document($file, 'people');
            Database::insert(
                'INSERT INTO household_person_documents
                    (person_id, household_id, user_id, title, original_name, path, mime, size_bytes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $personId,
                    $householdId,
                    $actorId,
                    mb_substr((string) $uploaded['original'], 0, 200),
                    $uploaded['original'],
                    $uploaded['path'],
                    $uploaded['mime'],
                    $uploaded['size'],
                ]
            );
        }
    }
}
