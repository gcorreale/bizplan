<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;

final class Contact extends UserScopedModel
{
    protected static string $table = 'contacts';
    protected static array $fillable = [
        'user_id', 'linked_user_id', 'first_name', 'last_name', 'name_title', 'middle_name',
        'company', 'display_as', 'file_as_mode', 'job_title', 'photo_path',
        'address', 'address_type', 'is_mailing_address',
        'phone', 'phone_other', 'phone_business', 'phone_home', 'phone_business_fax', 'phone_mobile',
        'phone_row1_type', 'phone_row2_type', 'phone_row3_type', 'phone_row4_type',
        'email', 'email2', 'email3', 'email_display', 'pec', 'website', 'im_address',
        'notes', 'birth_date', 'latitude', 'longitude', 'shared_with_family',
        'subject_type', 'vat_number', 'tax_code',
        'address_street', 'address_number', 'postal_code', 'city', 'province', 'country',
        'sdi_code',
    ];

    /** @return array<string, string> */
    public static function phoneTypeLabels(): array
    {
        return [
            'business' => 'Ufficio',
            'home' => 'Abitazione',
            'business_fax' => 'Fax (uff.)',
            'mobile' => 'Cellulare',
            'assistant' => 'Assistente',
            'callback' => 'Richiamata',
            'car' => 'Auto',
            'company' => 'Aziendale',
            'home_fax' => 'Fax (ab.)',
            'other' => 'Altro',
            'pager' => 'Cercapersone',
            'primary' => 'Principale',
        ];
    }

    /** @return array<string, string> */
    public static function phoneTypeColumns(): array
    {
        return [
            'business' => 'phone_business',
            'home' => 'phone_home',
            'business_fax' => 'phone_business_fax',
            'mobile' => 'phone_mobile',
            'assistant' => 'phone_other',
            'callback' => 'phone_other',
            'car' => 'phone_other',
            'company' => 'phone_business',
            'home_fax' => 'phone_home',
            'other' => 'phone_other',
            'pager' => 'phone_other',
            'primary' => 'phone',
        ];
    }

    /** @return array<string, string> */
    public static function fileAsModes(): array
    {
        return [
            'last_first' => 'Cognome, Nome',
            'first_last' => 'Nome Cognome',
            'company' => 'Società',
            'last_first_company' => 'Cognome, Nome (Società)',
            'company_last_first' => 'Società (Cognome, Nome)',
            'custom' => 'Personalizzato',
        ];
    }

    /**
     * Etichette select «Memorizza come» con valore calcolato dai campi.
     *
     * @return array<string, string> mode => label con anteprima
     */
    public static function fileAsOptionLabels(string $firstName, string $lastName, string $company = ''): array
    {
        $out = [];
        foreach (self::fileAsModes() as $mode => $base) {
            if ($mode === 'custom') {
                $out[$mode] = $base;
                continue;
            }
            $value = self::computeDisplayAs($mode, $firstName, $lastName, $company);
            $out[$mode] = $value !== '' ? $base . ' — ' . $value : $base;
        }

        return $out;
    }

    /**
     * Divide un nome visualizzato in nome/cognome (retrofill).
     *
     * @return array{first_name:string,last_name:string,middle_name:string}
     */
    public static function splitDisplayName(string $raw): array
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
        if ($raw === '') {
            return ['first_name' => '', 'last_name' => '', 'middle_name' => ''];
        }
        // "Rossi, Mario" / "Rossi, Mario Luigi"
        if (str_contains($raw, ',')) {
            [$last, $rest] = array_map('trim', explode(',', $raw, 2));
            $parts = $rest !== '' ? (preg_split('/\s+/u', $rest) ?: []) : [];
            $first = (string) ($parts[0] ?? '');
            $middle = trim(implode(' ', array_slice($parts, 1)));

            return ['first_name' => $first, 'last_name' => $last, 'middle_name' => $middle];
        }
        $parts = preg_split('/\s+/u', $raw) ?: [];
        if (count($parts) === 1) {
            return ['first_name' => $parts[0], 'last_name' => '', 'middle_name' => ''];
        }
        $last = (string) array_pop($parts);
        $first = (string) array_shift($parts);
        $middle = trim(implode(' ', $parts));

        return ['first_name' => $first, 'last_name' => $last, 'middle_name' => $middle];
    }

    /** Nome + cognome senza titolo (per intestazioni). */
    public static function givenAndFamily(array $row): string
    {
        return trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
    }

    /** @return array<string, string> */
    public static function addressTypes(): array
    {
        return [
            'business' => 'Ufficio',
            'home' => 'Abitazione',
            'other' => 'Altro',
        ];
    }

    /** @return array<string, string> */
    public static function emailSlotLabels(): array
    {
        return [
            '1' => 'Email',
            '2' => 'Email 2',
            '3' => 'Email 3',
        ];
    }

    public static function fullName(array $row): string
    {
        $bits = array_filter([
            trim((string) ($row['name_title'] ?? '')),
            trim((string) ($row['first_name'] ?? '')),
            trim((string) ($row['middle_name'] ?? '')),
            trim((string) ($row['last_name'] ?? '')),
        ], static fn (string $v): bool => $v !== '');

        return implode(' ', $bits);
    }

    /**
     * Colonne usate nella ricerca elenco; ignora quelle non ancora migrate.
     *
     * @return list<string>
     */
    public static function listSearchColumns(): array
    {
        $candidates = [
            'display_as', 'first_name', 'last_name', 'middle_name', 'company', 'job_title',
            'phone', 'phone_other', 'phone_business', 'phone_home', 'phone_mobile',
            'email', 'email2', 'email3', 'pec', 'website', 'im_address',
        ];
        $out = [];
        foreach ($candidates as $col) {
            if (Database::columnExists('contacts', $col)) {
                $out[] = $col;
            }
        }

        return $out !== [] ? $out : ['display_as', 'first_name', 'last_name', 'company', 'phone', 'email'];
    }

    public static function computeDisplayAs(
        string $mode,
        string $firstName,
        string $lastName,
        string $company = '',
        string $custom = ''
    ): string {
        $first = trim($firstName);
        $last = trim($lastName);
        $co = trim($company);
        $nameComma = $last !== '' && $first !== ''
            ? $last . ', ' . $first
            : trim($last . ' ' . $first);
        $nameSpace = trim($first . ' ' . $last);
        return match ($mode) {
            'first_last' => $nameSpace !== '' ? $nameSpace : $co,
            'company' => $co !== '' ? $co : ($nameSpace !== '' ? $nameSpace : $nameComma),
            'last_first_company' => $nameComma !== ''
                ? ($co !== '' ? $nameComma . ' (' . $co . ')' : $nameComma)
                : $co,
            'company_last_first' => $co !== ''
                ? ($nameComma !== '' ? $co . ' (' . $nameComma . ')' : $co)
                : $nameComma,
            'custom' => trim($custom) !== '' ? trim($custom) : ($nameSpace !== '' ? $nameSpace : $co),
            default => $nameComma !== '' ? $nameComma : ($nameSpace !== '' ? $nameSpace : $co),
        };
    }

    public static function photoUrl(array $contact): string
    {
        $path = trim((string) ($contact['photo_path'] ?? ''));
        if ($path !== '' && str_starts_with($path, '/uploads/')) {
            return $path;
        }

        return '';
    }

    /**
     * Valori telefono per i 4 slot UI (tipo + numero).
     *
     * @return list<array{type:string,value:string}>
     */
    public static function phoneRows(array $contact): array
    {
        $defaults = ['business', 'home', 'business_fax', 'mobile'];
        $rows = [];
        for ($i = 1; $i <= 4; $i++) {
            $type = trim((string) ($contact['phone_row' . $i . '_type'] ?? ''));
            if ($type === '' || !isset(self::phoneTypeLabels()[$type])) {
                $type = $defaults[$i - 1];
            }
            $col = self::phoneTypeColumns()[$type] ?? 'phone_other';
            $value = trim((string) ($contact[$col] ?? ''));
            // Fallback legacy sulle prime due righe.
            if ($value === '' && $i === 1) {
                $value = trim((string) ($contact['phone'] ?? ''));
            }
            if ($value === '' && $i === 2) {
                $value = trim((string) ($contact['phone_other'] ?? ''));
            }
            $rows[] = ['type' => $type, 'value' => $value];
        }

        return $rows;
    }

    /**
     * @param list<array{type?:string,value?:string}> $rows
     * @return array<string, string>
     */
    public static function phonesFromRows(array $rows): array
    {
        $out = [
            'phone_business' => '',
            'phone_home' => '',
            'phone_business_fax' => '',
            'phone_mobile' => '',
            'phone_other' => '',
            'phone_row1_type' => 'business',
            'phone_row2_type' => 'home',
            'phone_row3_type' => 'business_fax',
            'phone_row4_type' => 'mobile',
        ];
        $labels = self::phoneTypeLabels();
        $columns = self::phoneTypeColumns();
        $defaults = ['business', 'home', 'business_fax', 'mobile'];
        foreach (array_values($rows) as $i => $row) {
            if ($i > 3) {
                break;
            }
            $type = trim((string) ($row['type'] ?? ''));
            if ($type === '' || !isset($labels[$type])) {
                $type = $defaults[$i];
            }
            $value = mb_substr(trim((string) ($row['value'] ?? '')), 0, 60);
            $out['phone_row' . ($i + 1) . '_type'] = $type;
            $col = $columns[$type] ?? 'phone_other';
            if ($value !== '') {
                $out[$col] = $value;
            }
        }
        $out['phone'] = $out['phone_business'] !== '' ? $out['phone_business'] : ($out['phone_mobile'] !== '' ? $out['phone_mobile'] : $out['phone_home']);
        if ($out['phone_other'] === '') {
            $out['phone_other'] = $out['phone_mobile'] !== '' && $out['phone_mobile'] !== $out['phone']
                ? $out['phone_mobile']
                : $out['phone_home'];
        }

        return $out;
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, string $query = '', string $letter = ''): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('c.user_id', 'c.shared_with_family', $viewerId);
        $sql = 'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.user_id IN (' . self::inClause($userIds) . ')' . $visSql;
        $params = [...$userIds, ...$visParams];
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $searchCols = self::listSearchColumns();
            $parts = [];
            foreach ($searchCols as $col) {
                $parts[] = 'LOWER(COALESCE(c.' . $col . ', \'\')) LIKE ?';
                $params[] = $like;
            }
            if ($parts !== []) {
                $sql .= ' AND (' . implode(' OR ', $parts) . ')';
            }
        }
        $sql .= ' ORDER BY LOWER(COALESCE(NULLIF(c.display_as, \'\'), c.company, c.last_name, c.first_name, \'\')) ASC, c.id ASC';

        try {
            $rows = Database::fetchAll($sql, $params);
        } catch (\Throwable $e) {
            error_log('Contact::listed SQL fallita: ' . $e->getMessage());
            // Fallback minimale: niente ricerca estesa, evita 500 se manca una colonna opzionale.
            $fallbackSql = 'SELECT c.*, u.name AS owner_name
                 FROM contacts c
                 LEFT JOIN users u ON u.id = c.user_id
                 WHERE c.user_id IN (' . self::inClause($userIds) . ')' . $visSql
                . ' ORDER BY c.id ASC';
            $rows = Database::fetchAll($fallbackSql, [...$userIds, ...$visParams]);
        }
        $letter = self::normalizeLetter($letter);
        if ($letter === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => self::letterOf(self::sortLabel($row)) === $letter
        ));
    }

    public static function sortLabel(array $row): string
    {
        $display = trim((string) ($row['display_as'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $company = trim((string) ($row['company'] ?? ''));
        if ($company !== '') {
            return $company;
        }

        return trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
    }

    public static function birthDateOf(array $row): string
    {
        $raw = trim((string) ($row['birth_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return '';
        }

        return $raw;
    }

    public static function isBirthdayToday(array $row, ?string $today = null): bool
    {
        $birth = self::birthDateOf($row);
        if ($birth === '') {
            return false;
        }
        $today ??= date('Y-m-d');

        return substr($birth, 5) === substr($today, 5);
    }

    public static function birthDayLabel(array $row): string
    {
        $birth = self::birthDateOf($row);
        if ($birth === '') {
            return '';
        }
        $ts = strtotime($birth);

        return $ts ? date('d/m', $ts) : '';
    }

    public static function normalizeLetter(string $letter): string
    {
        $letter = mb_strtoupper(trim($letter), 'UTF-8');
        if ($letter === '#' || $letter === '0-9') {
            return '#';
        }
        if (preg_match('/^[A-Z]$/', $letter) === 1) {
            return $letter;
        }

        return '';
    }

    public static function letterOf(string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '#';
        }
        $first = mb_strtoupper(mb_substr($label, 0, 1), 'UTF-8');
        $map = [
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Õ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ý' => 'Y', 'Ÿ' => 'Y', 'Ñ' => 'N', 'Ç' => 'C',
        ];
        $first = $map[$first] ?? $first;
        if (preg_match('/^[A-Z]$/', $first) === 1) {
            return $first;
        }

        return '#';
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, true>
     */
    public static function lettersPresent(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[self::letterOf(self::sortLabel($row))] = true;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function visibleTo(int $id, int $viewerId): ?array
    {
        $row = Database::fetch(
            'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = ?
             LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        if (!HouseholdAccess::canViewRecord($viewerId, $ownerId, 'contacts', $shared)) {
            return null;
        }

        return $row;
    }

    public static function defaultDisplayAs(string $firstName, string $lastName, string $company = ''): string
    {
        return self::computeDisplayAs('first_last', $firstName, $lastName, $company);
    }

    public static function unlinkPhoto(string $path): void
    {
        self::unlinkUpload($path);
    }

    /** @return list<array<string, mixed>> */
    public static function notesFor(int $contactId): array
    {
        return Database::fetchAll(
            'SELECT n.*, u.name AS author_name
             FROM contact_notes n
             LEFT JOIN users u ON u.id = n.user_id
             WHERE n.contact_id = ?
             ORDER BY n.id ASC',
            [$contactId]
        );
    }

    public static function addNote(int $contactId, int $authorId, string $body): int
    {
        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('La nota non può essere vuota.');
        }

        return Database::insert(
            'INSERT INTO contact_notes (contact_id, user_id, body) VALUES (?, ?, ?)',
            [$contactId, $authorId, mb_substr($body, 0, 2000)]
        );
    }

    /** @return array<string, mixed>|null */
    public static function noteById(int $noteId): ?array
    {
        return Database::fetch(
            'SELECT n.*, c.user_id AS contact_owner_id, c.shared_with_family
             FROM contact_notes n
             JOIN contacts c ON c.id = n.contact_id
             WHERE n.id = ?
             LIMIT 1',
            [$noteId]
        );
    }

    public static function deleteNote(int $noteId, int $actorId): bool
    {
        $note = self::noteById($noteId);
        if ($note === null) {
            return false;
        }
        $isAuthor = (int) $note['user_id'] === $actorId;
        $contactOwnerId = (int) $note['contact_owner_id'];
        $isContactOwner = $contactOwnerId === $actorId;
        $isPrincipal = HouseholdAccess::isPrincipalOf($actorId, $contactOwnerId);
        if (!$isAuthor && !$isContactOwner && !$isPrincipal) {
            return false;
        }
        Database::execute('DELETE FROM contact_notes WHERE id = ?', [$noteId]);

        return true;
    }

    public static function deleteNotesForContact(int $contactId): void
    {
        Database::execute('DELETE FROM contact_notes WHERE contact_id = ?', [$contactId]);
    }

    public static function mayWriteNotes(array $contact, int $viewerId): bool
    {
        $ownerId = (int) ($contact['user_id'] ?? 0);
        $shared = (int) ($contact['shared_with_family'] ?? 0) === 1;

        return HouseholdAccess::canViewRecord($viewerId, $ownerId, 'contacts', $shared);
    }

    public static function mayEdit(array $contact, int $viewerId): bool
    {
        $ownerId = (int) ($contact['user_id'] ?? 0);
        $shared = (int) ($contact['shared_with_family'] ?? 0) === 1;
        if (HouseholdAccess::canEditRecord($viewerId, $ownerId, 'contacts', $shared)) {
            return true;
        }
        // Schede collega: chi è in azienda può aggiornare la scheda condivisa collegata.
        $linked = (int) ($contact['linked_user_id'] ?? 0);
        if ($linked < 1 || !$shared) {
            return false;
        }
        $members = Household::memberIds($viewerId);

        return in_array($ownerId, $members, true)
            && in_array($linked, $members, true)
            && HouseholdAccess::can($viewerId, 'contacts', HouseholdAccess::ACTION_EDIT);
    }

    public static function isColleagueCard(array $contact): bool
    {
        return (int) ($contact['linked_user_id'] ?? 0) > 0;
    }

    /** Crea/aggiorna le schede Rubrica per tutti i colleghi dell'azienda. */
    public static function syncHouseholdColleagues(int $viewerId): void
    {
        $members = Household::members($viewerId);
        foreach ($members as $member) {
            self::ensureColleagueCard($viewerId, $member);
        }
    }

    public static function syncColleagueFromUser(int $actorId, int $targetUserId): void
    {
        foreach (Household::members($actorId) as $member) {
            if ((int) $member['id'] === $targetUserId) {
                self::ensureColleagueCard($actorId, $member);
                return;
            }
        }
    }

    /** @param array<string, mixed> $member */
    public static function ensureColleagueCard(int $viewerId, array $member): void
    {
        $linkedId = (int) ($member['id'] ?? 0);
        if ($linkedId < 1) {
            return;
        }
        $ownerId = $viewerId;
        foreach (Household::members($viewerId) as $person) {
            if (($person['role'] ?? '') === 'owner') {
                $ownerId = (int) $person['id'];
                break;
            }
        }
        $existing = Database::fetch(
            'SELECT * FROM contacts WHERE linked_user_id = ? AND user_id = ? LIMIT 1',
            [$linkedId, $ownerId]
        );
        $name = trim((string) ($member['name'] ?? ''));
        $parts = preg_split('/\s+/', $name, 2) ?: ['', ''];
        $first = (string) ($parts[0] ?? '');
        $last = (string) ($parts[1] ?? '');
        $job = Household::jobRoleLabel(
            isset($member['job_role']) ? (string) $member['job_role'] : null,
            (string) ($member['role'] ?? 'member'),
            $viewerId
        );
        $email = (string) ($member['email'] ?? '');
        if ($existing === null) {
            self::create([
                'user_id' => $ownerId,
                'linked_user_id' => $linkedId,
                'first_name' => $first,
                'last_name' => $last,
                'company' => '',
                'display_as' => $name !== '' ? $name : $email,
                'job_title' => $job,
                'address' => '',
                'phone' => '',
                'phone_other' => '',
                'email' => $email,
                'pec' => '',
                'notes' => '',
                'latitude' => null,
                'longitude' => null,
                'shared_with_family' => 1,
            ]);
            return;
        }
        // Aggiorna solo i campi “anagrafici” di base se ancora vuoti o allineati al collega.
        $patch = [
            'shared_with_family' => 1,
            'job_title' => $job,
        ];
        if (trim((string) ($existing['email'] ?? '')) === '' || (string) $existing['email'] === $email) {
            $patch['email'] = $email;
        }
        if (trim((string) ($existing['display_as'] ?? '')) === '' || (string) $existing['display_as'] === $name) {
            $patch['display_as'] = $name !== '' ? $name : $email;
            $patch['first_name'] = $first;
            $patch['last_name'] = $last;
        }
        self::updateById((int) $existing['id'], $patch);
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $contactId): array
    {
        if (!Database::tableExists('contact_attachments')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM contact_attachments WHERE contact_id = ? ORDER BY id ASC',
            [$contactId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $contactId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO contact_attachments (contact_id, user_id, original_name, path, mime, size_bytes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $contactId,
                $userId,
                mb_substr((string) ($file['original'] ?? 'file'), 0, 240),
                (string) $file['path'],
                mb_substr((string) ($file['mime'] ?? ''), 0, 120),
                (int) ($file['size'] ?? 0),
                date('Y-m-d H:i:s'),
            ]
        );
    }

    public static function deleteAttachmentOwned(int $attachmentId, int $userId): void
    {
        $row = Database::fetch(
            'SELECT a.*, c.user_id AS contact_owner
             FROM contact_attachments a
             INNER JOIN contacts c ON c.id = a.contact_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $contact = self::visibleTo((int) ($row['contact_id'] ?? 0), $userId);
        if ($contact === null) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        $uploader = (int) ($row['user_id'] ?? 0);
        if ($uploader !== $userId && !self::mayEdit($contact, $userId)) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM contact_attachments WHERE id = ?', [$attachmentId]);
        self::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForContact(int $contactId): void
    {
        if (!Database::tableExists('contact_attachments')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, path FROM contact_attachments WHERE contact_id = ?',
            [$contactId]
        );
        Database::execute('DELETE FROM contact_attachments WHERE contact_id = ?', [$contactId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    private static function unlinkUpload(string $path): void
    {
        if ($path === '' || !str_starts_with($path, '/uploads/')) {
            return;
        }
        $full = App::path('public' . $path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
