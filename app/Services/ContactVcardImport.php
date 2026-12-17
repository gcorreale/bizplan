<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Models\Contact;
use App\Models\HouseholdAccess;
use RuntimeException;

/**
 * Importa contatti da file vCard esportati da Outlook (2.1 / 3.0 / 4.0),
 * anche multi-contact in un unico .vcf.
 */
final class ContactVcardImport
{
    public const MAX_CONTACTS = 500;
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const STAGE_PREFIX = 'vcard_import_';

    /**
     * @return array{token:string, contacts:list<array<string, mixed>>, duplicates:int, skipped:int}
     */
    public static function stageFromUpload(int $userId, array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Carica un file vCard (.vcf).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new RuntimeException('File temporaneo non valido.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new RuntimeException('Il file deve essere un .vcf entro 8 MB.');
        }
        $name = mb_strtolower((string) ($file['name'] ?? ''));
        if ($name !== '' && !str_ends_with($name, '.vcf') && !str_ends_with($name, '.vcard')) {
            throw new RuntimeException('Usa un file .vcf (vCard esportata da Outlook).');
        }
        $raw = (string) file_get_contents($tmp);
        if ($raw === '') {
            throw new RuntimeException('Il file è vuoto.');
        }

        $parsed = self::parse($raw);
        if ($parsed === []) {
            throw new RuntimeException('Nessun contatto trovato nel file vCard.');
        }
        if (count($parsed) > self::MAX_CONTACTS) {
            throw new RuntimeException('Troppi contatti: massimo ' . self::MAX_CONTACTS . ' per importazione.');
        }

        $annotated = self::annotateDuplicates($userId, $parsed);
        $token = bin2hex(random_bytes(16));
        $forStage = [];
        foreach ($annotated['contacts'] as $row) {
            if (!empty($row['_photo_bin'])) {
                $row['_photo_b64'] = base64_encode((string) $row['_photo_bin']);
            }
            unset($row['_photo_bin']);
            $forStage[] = $row;
        }
        $payload = [
            'user_id' => $userId,
            'created_at' => time(),
            'contacts' => $forStage,
        ];
        self::writeStage($userId, $token, $payload);

        $forPreview = [];
        foreach ($forStage as $row) {
            unset($row['_photo_b64']);
            $forPreview[] = $row;
        }

        return [
            'token' => $token,
            'contacts' => $forPreview,
            'duplicates' => $annotated['duplicates'],
            'skipped' => $annotated['skipped'],
        ];
    }

    /**
     * @param list<int> $indices Indici 0-based dei contatti da importare (salta duplicati già flaggati se non inclusi).
     * @return array{imported:int, skipped:int, duplicates:int, errors:list<string>}
     */
    public static function confirm(int $userId, string $token, array $indices, bool $shareWithCompany = false): array
    {
        $payload = self::readStage($userId, $token);
        $contacts = is_array($payload['contacts'] ?? null) ? $payload['contacts'] : [];
        if ($contacts === []) {
            throw new RuntimeException('Anteprima scaduta. Ricarica il file vCard.');
        }

        $want = [];
        foreach ($indices as $idx) {
            $i = (int) $idx;
            if ($i >= 0 && $i < count($contacts)) {
                $want[$i] = true;
            }
        }
        if ($want === []) {
            throw new RuntimeException('Seleziona almeno un contatto da importare.');
        }

        $imported = 0;
        $skipped = 0;
        $duplicates = 0;
        $errors = [];
        $shared = HouseholdAccess::sharedFlag($userId, 'contacts', $shareWithCompany);
        $seen = self::existingFingerprints($userId);

        foreach ($contacts as $i => $row) {
            if (!isset($want[$i])) {
                continue;
            }
            if (!empty($row['_duplicate'])) {
                $duplicates++;
                continue;
            }
            $fp = self::fingerprint($row);
            if ($fp !== '' && isset($seen[$fp])) {
                $duplicates++;
                continue;
            }
            try {
                $payloadRow = self::toContactPayload($row, $shared);
                $photoBin = '';
                if (!empty($row['_photo_b64'])) {
                    $decoded = base64_decode((string) $row['_photo_b64'], true);
                    $photoBin = $decoded !== false ? $decoded : '';
                } elseif (!empty($row['_photo_bin'])) {
                    $photoBin = (string) $row['_photo_bin'];
                }
                $photoMime = (string) ($row['_photo_mime'] ?? '');
                if ($photoBin !== '' && $photoMime !== '') {
                    $path = self::storePhotoBinary($photoBin, $photoMime);
                    if ($path !== '') {
                        $payloadRow['photo_path'] = $path;
                    }
                }
                Contact::create(['user_id' => $userId, ...$payloadRow]);
                if ($fp !== '') {
                    $seen[$fp] = true;
                }
                foreach (self::allFingerprints($row) as $extra) {
                    $seen[$extra] = true;
                }
                $imported++;
            } catch (\Throwable $e) {
                $errors[] = 'Contatto ' . ($i + 1) . ': ' . $e->getMessage();
                $skipped++;
            }
        }

        self::discard($userId, $token);

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
            'errors' => $errors,
        ];
    }

    public static function discard(int $userId, string $token): void
    {
        $path = self::stagePath($userId, $token);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array{user_id:int, created_at:int, contacts:list<array<string, mixed>>}
     */
    public static function readStage(int $userId, string $token): array
    {
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token)) ?? '';
        if (strlen($token) < 16) {
            throw new RuntimeException('Anteprima scaduta. Ricarica il file vCard.');
        }
        $path = self::stagePath($userId, $token);
        if (!is_file($path)) {
            throw new RuntimeException('Anteprima scaduta. Ricarica il file vCard.');
        }
        $raw = (string) file_get_contents($path);
        $data = json_decode($raw, true);
        if (!is_array($data) || (int) ($data['user_id'] ?? 0) !== $userId) {
            throw new RuntimeException('Anteprima non valida. Ricarica il file vCard.');
        }
        $age = time() - (int) ($data['created_at'] ?? 0);
        if ($age > 3600) {
            self::discard($userId, $token);
            throw new RuntimeException('Anteprima scaduta. Ricarica il file vCard.');
        }

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function parse(string $raw): array
    {
        $raw = self::normalizeNewlines($raw);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $unfolded = self::unfold($raw);
        $blocks = preg_split('/(?=BEGIN:VCARD)/i', $unfolded) ?: [];
        $out = [];
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '' || !preg_match('/^BEGIN:VCARD/i', $block)) {
                continue;
            }
            $card = self::parseCard($block);
            if ($card === null) {
                continue;
            }
            $out[] = $card;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return array{contacts:list<array<string, mixed>>, duplicates:int, skipped:int}
     */
    public static function annotateDuplicates(int $userId, array $contacts): array
    {
        $seen = self::existingFingerprints($userId);
        $fileSeen = [];
        $duplicates = 0;
        $skipped = 0;
        $annotated = [];
        foreach ($contacts as $row) {
            if (!empty($row['_photo_bin'])) {
                $row['_has_photo'] = true;
            }
            if (!self::hasIdentity($row)) {
                $row['_duplicate'] = false;
                $row['_skip_reason'] = 'manca nome o contatto';
                $row['_selectable'] = false;
                $skipped++;
                $annotated[] = $row;
                continue;
            }
            $fps = self::allFingerprints($row);
            $isDup = false;
            $reason = '';
            foreach ($fps as $fp) {
                if (isset($seen[$fp])) {
                    $isDup = true;
                    $reason = 'già in rubrica';
                    break;
                }
                if (isset($fileSeen[$fp])) {
                    $isDup = true;
                    $reason = 'duplicato nel file';
                    break;
                }
            }
            $row['_duplicate'] = $isDup;
            $row['_skip_reason'] = $reason;
            $row['_selectable'] = !$isDup;
            if ($isDup) {
                $duplicates++;
            } else {
                foreach ($fps as $fp) {
                    $fileSeen[$fp] = true;
                }
            }
            $annotated[] = $row;
        }

        return [
            'contacts' => $annotated,
            'duplicates' => $duplicates,
            'skipped' => $skipped,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function fingerprint(array $row): string
    {
        $fps = self::allFingerprints($row);

        return $fps[0] ?? '';
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    public static function allFingerprints(array $row): array
    {
        $out = [];
        foreach (['email', 'email2', 'email3'] as $key) {
            $email = self::normEmail((string) ($row[$key] ?? ''));
            if ($email !== '') {
                $out[] = 'e:' . $email;
            }
        }
        foreach (['phone', 'phone_business', 'phone_home', 'phone_mobile', 'phone_other', 'phone_business_fax'] as $key) {
            $phone = self::normPhone((string) ($row[$key] ?? ''));
            if ($phone !== '') {
                $out[] = 'p:' . $phone;
            }
        }
        $first = mb_strtolower(trim((string) ($row['first_name'] ?? '')));
        $last = mb_strtolower(trim((string) ($row['last_name'] ?? '')));
        if ($first !== '' && $last !== '') {
            $out[] = 'n:' . $last . '|' . $first;
        }

        return array_values(array_unique($out));
    }

    /** @return array<string, true> */
    public static function existingFingerprints(int $userId): array
    {
        $cols = [
            'first_name', 'last_name', 'email', 'email2', 'email3',
            'phone', 'phone_business', 'phone_home', 'phone_mobile', 'phone_other', 'phone_business_fax',
        ];
        $available = [];
        foreach ($cols as $col) {
            if (Database::columnExists('contacts', $col)) {
                $available[] = 'c.' . $col;
            }
        }
        if ($available === []) {
            return [];
        }
        $sql = 'SELECT ' . implode(', ', $available) . ' FROM contacts c WHERE c.user_id = ?';
        $rows = Database::fetchAll($sql, [$userId]);
        $out = [];
        foreach ($rows as $row) {
            foreach (self::allFingerprints($row) as $fp) {
                $out[$fp] = true;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function toContactPayload(array $row, int $sharedWithFamily): array
    {
        $first = mb_substr(trim((string) ($row['first_name'] ?? '')), 0, 120);
        $last = mb_substr(trim((string) ($row['last_name'] ?? '')), 0, 120);
        $middle = mb_substr(trim((string) ($row['middle_name'] ?? '')), 0, 120);
        $company = mb_substr(trim((string) ($row['company'] ?? '')), 0, 160);
        $nameTitle = mb_substr(trim((string) ($row['name_title'] ?? '')), 0, 40);
        $fileAsMode = (string) ($row['file_as_mode'] ?? 'last_first');
        if (!isset(Contact::fileAsModes()[$fileAsMode])) {
            $fileAsMode = 'last_first';
        }
        $display = Contact::computeDisplayAs($fileAsMode, $first, $last, $company);
        if ($display === '') {
            $display = Contact::defaultDisplayAs($first, $last, $company);
        }

        $phoneRows = [];
        foreach ($row['phone_rows'] ?? [] as $pr) {
            if (!is_array($pr)) {
                continue;
            }
            $phoneRows[] = [
                'type' => (string) ($pr['type'] ?? 'other'),
                'value' => (string) ($pr['value'] ?? ''),
            ];
        }
        if ($phoneRows === []) {
            $phoneRows = [
                ['type' => 'business', 'value' => (string) ($row['phone_business'] ?? '')],
                ['type' => 'home', 'value' => (string) ($row['phone_home'] ?? '')],
                ['type' => 'business_fax', 'value' => (string) ($row['phone_business_fax'] ?? '')],
                ['type' => 'mobile', 'value' => (string) ($row['phone_mobile'] ?? '')],
            ];
        }
        $phones = Contact::phonesFromRows($phoneRows);

        $email = mb_substr(trim((string) ($row['email'] ?? '')), 0, 190);
        $email2 = mb_substr(trim((string) ($row['email2'] ?? '')), 0, 190);
        $email3 = mb_substr(trim((string) ($row['email3'] ?? '')), 0, 190);

        return [
            'first_name' => $first,
            'last_name' => $last,
            'middle_name' => $middle,
            'name_title' => $nameTitle,
            'company' => $company,
            'display_as' => $display,
            'file_as_mode' => $fileAsMode,
            'job_title' => mb_substr(trim((string) ($row['job_title'] ?? '')), 0, 160),
            'address' => mb_substr(trim((string) ($row['address'] ?? '')), 0, 500),
            'address_type' => in_array((string) ($row['address_type'] ?? ''), ['business', 'home', 'other'], true)
                ? (string) $row['address_type']
                : 'business',
            'is_mailing_address' => !empty($row['is_mailing_address']) ? 1 : 0,
            ...$phones,
            'email' => $email,
            'email2' => $email2,
            'email3' => $email3,
            'email_display' => mb_substr(trim((string) ($row['email_display'] ?? $display)), 0, 200),
            'pec' => '',
            'website' => mb_substr(trim((string) ($row['website'] ?? '')), 0, 190),
            'im_address' => mb_substr(trim((string) ($row['im_address'] ?? '')), 0, 190),
            'notes' => mb_substr(trim((string) ($row['notes'] ?? '')), 0, 2000),
            'birth_date' => parse_date_ymd($row['birth_date'] ?? '') !== ''
                ? parse_date_ymd($row['birth_date'] ?? '')
                : null,
            'latitude' => null,
            'longitude' => null,
            'shared_with_family' => $sharedWithFamily,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function parseCard(string $block): ?array
    {
        $lines = preg_split('/\r\n|\n|\r/', $block) ?: [];
        $props = [];
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            $upper = strtoupper($line);
            if ($upper === 'BEGIN:VCARD' || $upper === 'END:VCARD' || str_starts_with($upper, 'VERSION:')) {
                continue;
            }
            [$namePart, $value] = explode(':', $line, 2);
            $parts = explode(';', $namePart);
            $name = strtoupper(trim((string) array_shift($parts)));
            // group.NAME → NAME
            if (str_contains($name, '.')) {
                $name = substr($name, (int) strrpos($name, '.') + 1);
            }
            $params = [];
            foreach ($parts as $param) {
                $param = trim($param);
                if ($param === '') {
                    continue;
                }
                if (str_contains($param, '=')) {
                    [$pk, $pv] = explode('=', $param, 2);
                    $params[strtoupper(trim($pk))][] = strtoupper(trim($pv));
                } else {
                    // vCard 2.1 bare TYPE tokens
                    $params['TYPE'][] = strtoupper($param);
                }
            }
            $value = self::decodeValue($value, $params);
            $props[] = ['name' => $name, 'params' => $params, 'value' => $value];
        }

        $row = [
            'first_name' => '',
            'last_name' => '',
            'middle_name' => '',
            'name_title' => '',
            'company' => '',
            'job_title' => '',
            'email' => '',
            'email2' => '',
            'email3' => '',
            'phone_business' => '',
            'phone_home' => '',
            'phone_business_fax' => '',
            'phone_mobile' => '',
            'phone_other' => '',
            'phone_rows' => [],
            'address' => '',
            'address_type' => 'business',
            'is_mailing_address' => 1,
            'notes' => '',
            'website' => '',
            'im_address' => '',
            'birth_date' => '',
            'file_as_mode' => 'last_first',
            '_photo_bin' => '',
            '_photo_mime' => '',
        ];

        $emails = [];
        $phones = [];
        $fn = '';

        foreach ($props as $prop) {
            $name = $prop['name'];
            $value = $prop['value'];
            $types = self::typesOf($prop['params']);
            if ($name === 'N') {
                $bits = array_pad(explode(';', $value), 5, '');
                $row['last_name'] = trim((string) $bits[0]);
                $row['first_name'] = trim((string) $bits[1]);
                $row['middle_name'] = trim((string) $bits[2]);
                $row['name_title'] = trim((string) $bits[3]);
                continue;
            }
            if ($name === 'FN') {
                $fn = trim($value);
                continue;
            }
            if ($name === 'ORG') {
                $orgBits = explode(';', $value);
                $row['company'] = trim((string) ($orgBits[0] ?? ''));
                continue;
            }
            if ($name === 'TITLE' || $name === 'ROLE') {
                if ($row['job_title'] === '') {
                    $row['job_title'] = trim($value);
                }
                continue;
            }
            if ($name === 'EMAIL') {
                $email = trim($value);
                if ($email !== '') {
                    $emails[] = $email;
                }
                continue;
            }
            if ($name === 'TEL') {
                $tel = trim($value);
                if ($tel === '') {
                    continue;
                }
                $phones[] = ['type' => self::mapTelType($types), 'value' => $tel];
                continue;
            }
            if ($name === 'ADR') {
                $addr = self::formatAdr($value);
                if ($addr !== '' && $row['address'] === '') {
                    $row['address'] = $addr;
                    $row['address_type'] = self::mapAdrType($types);
                }
                continue;
            }
            if ($name === 'NOTE') {
                $note = trim($value);
                if ($note !== '') {
                    $row['notes'] = $row['notes'] !== '' ? ($row['notes'] . "\n" . $note) : $note;
                }
                continue;
            }
            if ($name === 'URL') {
                if ($row['website'] === '') {
                    $row['website'] = trim($value);
                }
                continue;
            }
            if ($name === 'IMPP' || $name === 'X-AIM' || $name === 'X-MSN' || $name === 'X-JABBER') {
                if ($row['im_address'] === '') {
                    $row['im_address'] = trim($value);
                }
                continue;
            }
            if ($name === 'BDAY') {
                $row['birth_date'] = self::parseBday($value);
                continue;
            }
            if ($name === 'PHOTO') {
                [$bin, $mime] = self::decodePhoto($value, $prop['params']);
                if ($bin !== '') {
                    $row['_photo_bin'] = $bin;
                    $row['_photo_mime'] = $mime;
                }
            }
        }

        if (($row['first_name'] === '' && $row['last_name'] === '') && $fn !== '') {
            $split = Contact::splitDisplayName($fn);
            $row['first_name'] = $split['first_name'];
            $row['last_name'] = $split['last_name'];
            $row['middle_name'] = $split['middle_name'] !== '' ? $split['middle_name'] : $row['middle_name'];
        }

        foreach (array_slice($emails, 0, 3) as $i => $email) {
            $key = $i === 0 ? 'email' : ('email' . ($i + 1));
            $row[$key] = $email;
        }

        // Dedup telefoni per valore normalizzato, max 4 slot.
        $uniqPhones = [];
        $seenPhone = [];
        foreach ($phones as $ph) {
            $norm = self::normPhone($ph['value']);
            if ($norm === '' || isset($seenPhone[$norm])) {
                continue;
            }
            $seenPhone[$norm] = true;
            $uniqPhones[] = $ph;
            if (count($uniqPhones) >= 4) {
                break;
            }
        }
        $row['phone_rows'] = $uniqPhones;
        foreach ($uniqPhones as $ph) {
            $col = match ($ph['type']) {
                'business' => 'phone_business',
                'home' => 'phone_home',
                'business_fax' => 'phone_business_fax',
                'mobile' => 'phone_mobile',
                default => 'phone_other',
            };
            if ($row[$col] === '') {
                $row[$col] = $ph['value'];
            } elseif ($col !== 'phone_other' && $row['phone_other'] === '') {
                $row['phone_other'] = $ph['value'];
            }
        }

        if (!self::hasIdentity($row) && $row['company'] === '' && $row['notes'] === '') {
            return null;
        }

        return $row;
    }

    /** @param array<string, list<string>> $params */
    private static function decodeValue(string $value, array $params): string
    {
        $encodings = $params['ENCODING'] ?? [];
        $charsets = $params['CHARSET'] ?? [];
        $isQp = false;
        $isB64 = false;
        foreach ($encodings as $enc) {
            $enc = strtoupper($enc);
            if ($enc === 'QUOTED-PRINTABLE' || $enc === 'QP') {
                $isQp = true;
            }
            if ($enc === 'BASE64' || $enc === 'B') {
                $isB64 = true;
            }
        }
        if ($isQp) {
            $value = quoted_printable_decode(str_replace(["\r\n", "\n", "\r"], '', $value));
        } elseif ($isB64 && !in_array('URI', $params['VALUE'] ?? [], true)) {
            // Solo per TEXT base64 (raro); PHOTO gestito a parte.
            $decoded = base64_decode(preg_replace('/\s+/', '', $value) ?? '', true);
            if ($decoded !== false && $decoded !== '' && preg_match('/^[\x20-\x7E\r\n\t]*$/u', $decoded) === 1) {
                $value = $decoded;
            }
        }
        $charset = strtoupper((string) ($charsets[0] ?? ''));
        if ($charset !== '' && $charset !== 'UTF-8' && $charset !== 'UTF8') {
            $converted = @mb_convert_encoding($value, 'UTF-8', $charset);
            if (is_string($converted) && $converted !== '') {
                $value = $converted;
            }
        }
        // vCard 4.0 escape
        $value = str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $value);

        return $value;
    }

    /**
     * @param array<string, list<string>> $params
     * @return array{0:string,1:string} binary, mime
     */
    private static function decodePhoto(string $value, array $params): array
    {
        $value = trim($value);
        if ($value === '') {
            return ['', ''];
        }
        $types = self::typesOf($params);
        $mime = 'image/jpeg';
        foreach ($types as $t) {
            if (str_contains($t, 'PNG')) {
                $mime = 'image/png';
            } elseif (str_contains($t, 'GIF')) {
                $mime = 'image/gif';
            } elseif (str_contains($t, 'WEBP')) {
                $mime = 'image/webp';
            } elseif (str_contains($t, 'JPEG') || str_contains($t, 'JPG')) {
                $mime = 'image/jpeg';
            }
        }
        foreach ($params['TYPE'] ?? [] as $t) {
            $t = strtoupper($t);
            if ($t === 'PNG' || $t === 'GIF' || $t === 'WEBP' || $t === 'JPEG' || $t === 'JPG') {
                $mime = 'image/' . strtolower($t === 'JPG' ? 'jpeg' : $t);
            }
        }
        // data URI
        if (preg_match('#^data:(image/[a-z0-9.+-]+);base64,(.+)$#i', $value, $m) === 1) {
            $bin = base64_decode($m[2], true);
            return [$bin !== false ? $bin : '', strtolower($m[1])];
        }
        // URI remota: non scaricare (sicurezza).
        $values = $params['VALUE'] ?? [];
        if (in_array('URI', $values, true) || preg_match('#^https?://#i', $value) === 1) {
            return ['', ''];
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $value) ?? '', true);
        if ($bin === false || $bin === '') {
            return ['', ''];
        }
        if (strlen($bin) > 3 * 1024 * 1024) {
            return ['', ''];
        }
        // Sniff mime
        if (str_starts_with($bin, "\x89PNG")) {
            $mime = 'image/png';
        } elseif (str_starts_with($bin, "\xFF\xD8\xFF")) {
            $mime = 'image/jpeg';
        } elseif (str_starts_with($bin, 'GIF8')) {
            $mime = 'image/gif';
        } elseif (str_starts_with($bin, 'RIFF') && str_contains(substr($bin, 0, 16), 'WEBP')) {
            $mime = 'image/webp';
        }

        return [$bin, $mime];
    }

    private static function storePhotoBinary(string $bin, string $mime): string
    {
        $map = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        $ext = $map[strtolower($mime)] ?? '';
        if ($ext === '' || $bin === '') {
            return '';
        }
        if (strlen($bin) > 3145728) {
            return '';
        }
        $dir = App::path('public/uploads/contacts');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (file_put_contents($dest, $bin) === false) {
            return '';
        }

        return '/uploads/contacts/' . $name;
    }

    /** @param array<string, list<string>> $params @return list<string> */
    private static function typesOf(array $params): array
    {
        $out = [];
        foreach ($params['TYPE'] ?? [] as $t) {
            foreach (explode(',', $t) as $piece) {
                $piece = strtoupper(trim($piece));
                if ($piece !== '') {
                    $out[] = $piece;
                }
            }
        }

        return $out;
    }

    /** @param list<string> $types */
    private static function mapTelType(array $types): string
    {
        $joined = implode(',', $types);
        if (str_contains($joined, 'FAX')) {
            return 'business_fax';
        }
        if (str_contains($joined, 'CELL') || str_contains($joined, 'MOBILE')) {
            return 'mobile';
        }
        if (str_contains($joined, 'HOME')) {
            return 'home';
        }
        if (str_contains($joined, 'WORK') || str_contains($joined, 'BUSINESS')) {
            return 'business';
        }

        return 'other';
    }

    /** @param list<string> $types */
    private static function mapAdrType(array $types): string
    {
        $joined = implode(',', $types);
        if (str_contains($joined, 'HOME')) {
            return 'home';
        }
        if (str_contains($joined, 'WORK')) {
            return 'business';
        }

        return 'other';
    }

    private static function formatAdr(string $value): string
    {
        $bits = array_pad(explode(';', $value), 7, '');
        // PO;Ext;Street;City;Region;Postal;Country
        $street = trim((string) $bits[2]);
        $city = trim((string) $bits[3]);
        $region = trim((string) $bits[4]);
        $postal = trim((string) $bits[5]);
        $country = trim((string) $bits[6]);
        $ext = trim((string) $bits[1]);
        $line1 = trim($street . ($ext !== '' ? ', ' . $ext : ''));
        $line2 = trim($postal . ' ' . $city);
        if ($region !== '') {
            $line2 = trim($line2 . ' (' . $region . ')');
        }
        $parts = array_filter([$line1, $line2, $country], static fn (string $v): bool => $v !== '');

        return implode(', ', $parts);
    }

    private static function parseBday(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m) === 1) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $raw, $m) === 1) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }

        return '';
    }

    /** @param array<string, mixed> $row */
    private static function hasIdentity(array $row): bool
    {
        if (trim((string) ($row['first_name'] ?? '')) !== '' || trim((string) ($row['last_name'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($row['company'] ?? '')) !== '') {
            return true;
        }
        foreach (['email', 'email2', 'email3', 'phone_business', 'phone_home', 'phone_mobile', 'phone_other'] as $k) {
            if (trim((string) ($row[$k] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function normEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function normPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 7) {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        // Prefisso IT +39 spesso presente nelle vCard Outlook.
        if (str_starts_with($digits, '39') && strlen($digits) >= 11) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return $digits;
    }

    private static function normalizeNewlines(string $raw): string
    {
        return str_replace(["\r\n", "\r"], "\n", $raw);
    }

    private static function unfold(string $raw): string
    {
        // RFC 6350 / 2426: continuation lines start with space or tab.
        return preg_replace("/\n[ \t]/", '', $raw) ?? $raw;
    }

    /** @param array{user_id:int, created_at:int, contacts:list<array<string, mixed>>} $payload */
    private static function writeStage(int $userId, string $token, array $payload): void
    {
        $dir = App::path('storage/imports');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $path = self::stagePath($userId, $token);
        $json = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new RuntimeException('Impossibile preparare l\'anteprima import.');
        }
        if (file_put_contents($path, $json) === false) {
            throw new RuntimeException('Impossibile salvare l\'anteprima import.');
        }
    }

    private static function stagePath(int $userId, string $token): string
    {
        return App::path('storage/imports/' . self::STAGE_PREFIX . $userId . '_' . $token . '.json');
    }
}
