<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Core\Uploader;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Services\AddressLookup;
use App\Services\StorageQuota;

final class ContactController
{
    public function geocode(Request $request): void
    {
        $uid = Auth::userId();
        if (RateLimiter::tooMany('contact-geocode:' . $uid, 20, 60)) {
            Response::json([
                'ok' => false,
                'message' => 'Troppe ricerche indirizzo. Attendi un minuto e riprova, oppure inserisci il punto sulla mappa.',
            ], 429);
        }

        $latRaw = trim($request->string('lat'));
        $lonRaw = trim($request->string('lon'));
        if ($latRaw === '') {
            $latRaw = trim($request->string('latitude'));
        }
        if ($lonRaw === '') {
            $lonRaw = trim($request->string('longitude'));
        }
        // Reverse: coordinate → indirizzo (stesso endpoint, parametri lat/lon).
        if ($latRaw !== '' && $lonRaw !== '' && is_numeric($latRaw) && is_numeric($lonRaw)) {
            if (RateLimiter::tooMany('contact-reverse:' . $uid, 20, 60)) {
                Response::json([
                    'ok' => false,
                    'message' => 'Troppe richieste di reverse geocode. Attendi un minuto e riprova.',
                ], 429);
            }
            Response::json(AddressLookup::reverse((float) $latRaw, (float) $lonRaw));
        }

        $input = [
            'q' => mb_substr($request->string('q'), 0, 500),
            'street' => mb_substr($request->string('street'), 0, 200),
            'number' => mb_substr($request->string('number'), 0, 40),
            'postal_code' => mb_substr($request->string('postal_code'), 0, 20),
            'city' => mb_substr($request->string('city'), 0, 120),
            'province' => mb_substr($request->string('province'), 0, 10),
        ];
        $result = AddressLookup::search($input, true);
        Response::json($result);
    }

    public function index(Request $request): void
    {
        $uid = Auth::userId();
        Contact::syncHouseholdColleagues($uid);
        $ids = HouseholdAccess::visibleMemberIds($uid, 'contacts');
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        [$scopeIds, $chi, $scopeLabel] = $this->scope($request->string('chi', 'famiglia'), $uid, $shared, $ids);
        $q = mb_substr($request->string('q'), 0, 120);
        $letter = Contact::normalizeLetter($request->string('lettera'));
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $scoped = Contact::listed($scopeIds, $uid, $q);
        $letters = Contact::lettersPresent($scoped);
        $filtered = $letter === ''
            ? $scoped
            : array_values(array_filter(
                $scoped,
                static fn (array $row): bool => Contact::letterOf(Contact::sortLabel($row)) === $letter
            ));
        [$items, $page, $totalPages, $totalRows] = paginate_slice($filtered, $page, $perPage);
        View::render('app.contacts', [
            'title' => 'Clienti',
            'items' => $items,
            'query' => $q,
            'letter' => $letter,
            'letters' => $letters,
            'currentUserId' => $uid,
            'chi' => $chi,
            'scopeLabel' => $scopeLabel,
            'shared' => $shared,
            'perPage' => $perPage,
            'page' => $page,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'showBirthdays' => Household::showBirthdays($uid),
        ], 'app');
    }

    public function create(Request $request): void
    {
        $uid = Auth::userId();
        View::render('app.contact-form', [
            'title' => 'Nuovo contatto',
            'contact' => null,
            'attachments' => [],
            'currentUserId' => $uid,
            'storageUsed' => StorageQuota::usedBytes($uid),
            'storageQuota' => StorageQuota::quotaBytes($uid),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request);
        $id = Contact::create(['user_id' => $uid, ...$payload]);
        $this->storeAttachments($request, $id, $uid);
        Session::flash('success', 'Contatto salvato.');
        Response::redirect('/app/rubrica/' . $id);
    }

    public function show(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::visibleTo((int) $request->param('id'), $uid);
        if ($contact === null) {
            Response::abort(404, 'Contatto non trovato.');
        }
        View::render('app.contact-show', [
            'title' => (string) ($contact['display_as'] !== '' ? $contact['display_as'] : 'Contatto'),
            'contact' => $contact,
            'notes' => Contact::notesFor((int) $contact['id']),
            'attachments' => Contact::attachments((int) $contact['id']),
            'currentUserId' => $uid,
            'canEdit' => Contact::mayEdit($contact, $uid),
            'isColleague' => Contact::isColleagueCard($contact),
            'canWriteNotes' => Contact::mayWriteNotes($contact, $uid),
            'showBirthdays' => Household::showBirthdays($uid),
            'storageUsed' => StorageQuota::usedBytes($uid),
            'storageQuota' => StorageQuota::quotaBytes($uid),
        ], 'app');
    }

    public function storeNote(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::visibleTo((int) $request->param('id'), $uid);
        if ($contact === null || !Contact::mayWriteNotes($contact, $uid)) {
            Response::abort(404, 'Contatto non trovato.');
        }
        $body = trim($request->string('body'));
        if ($body === '') {
            Validator::fail($request, ['body' => 'Scrivi una nota.']);
        }
        try {
            Contact::addNote((int) $contact['id'], $uid, $body);
        } catch (\InvalidArgumentException) {
            Validator::fail($request, ['body' => 'Scrivi una nota.']);
        }
        Session::flash('success', 'Nota aggiunta.');
        Response::redirect('/app/rubrica/' . (int) $contact['id'] . '#note');
    }

    public function destroyNote(Request $request): void
    {
        $uid = Auth::userId();
        $contactId = (int) $request->param('id');
        $noteId = (int) $request->param('noteId');
        $contact = Contact::visibleTo($contactId, $uid);
        if ($contact === null) {
            Response::abort(404, 'Contatto non trovato.');
        }
        if (!Contact::deleteNote($noteId, $uid)) {
            Response::abort(404, 'Nota non trovata.');
        }
        Session::flash('success', 'Nota eliminata.');
        Response::redirect('/app/rubrica/' . $contactId . '#note');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::visibleTo((int) $request->param('id'), $uid);
        if ($contact === null || !Contact::mayEdit($contact, $uid)) {
            Response::abort(404, 'Contatto non trovato.');
        }
        View::render('app.contact-form', [
            'title' => Contact::isColleagueCard($contact) ? 'Modifica collega' : 'Modifica contatto',
            'contact' => $contact,
            'attachments' => Contact::attachments((int) $contact['id']),
            'currentUserId' => $uid,
            'isColleague' => Contact::isColleagueCard($contact),
            'storageUsed' => StorageQuota::usedBytes($uid),
            'storageQuota' => StorageQuota::quotaBytes($uid),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::visibleTo((int) $request->param('id'), $uid);
        if ($contact === null || !Contact::mayEdit($contact, $uid)) {
            Response::abort(404, 'Contatto non trovato.');
        }
        $payload = $this->payload($request);
        // Le schede collega restano condivise e collegate all'utente azienda.
        if (Contact::isColleagueCard($contact)) {
            $payload['shared_with_family'] = 1;
            $payload['linked_user_id'] = (int) $contact['linked_user_id'];
        }
        Contact::updateById((int) $contact['id'], $payload);
        $this->storeAttachments($request, (int) $contact['id'], $uid);
        Session::flash('success', 'Contatto aggiornato.');
        Response::redirect('/app/rubrica/' . (int) $contact['id']);
    }

    public function storeAttachmentsOnly(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::visibleTo((int) $request->param('id'), $uid);
        if ($contact === null || !Contact::mayEdit($contact, $uid)) {
            Response::abort(404, 'Contatto non trovato.');
        }
        $this->storeAttachments($request, (int) $contact['id'], $uid);
        Session::flash('success', 'Allegati caricati.');
        Response::redirect('/app/rubrica/' . (int) $contact['id'] . '#allegati');
    }

    public function destroyAttachment(Request $request): void
    {
        $uid = Auth::userId();
        $contactId = (int) $request->param('id');
        $contact = Contact::visibleTo($contactId, $uid);
        if ($contact === null) {
            Response::abort(404, 'Contatto non trovato.');
        }
        Contact::deleteAttachmentOwned((int) $request->param('attId'), $uid);
        Session::flash('success', 'Allegato eliminato.');
        $from = $request->string('from');
        Response::redirect($from === 'modifica'
            ? '/app/rubrica/' . $contactId . '/modifica'
            : '/app/rubrica/' . $contactId . '#allegati');
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $contact = Contact::findManageable((int) $request->param('id'), $uid, 'contacts', 'Contatto non trovato.');
        if (Contact::isColleagueCard($contact)) {
            Session::flash('error', 'La scheda di un collega non si elimina dalla Rubrica. Rimuovilo da Azienda.');
            Response::redirect('/app/rubrica/' . (int) $contact['id']);
        }
        \App\Services\Trash::discardContact($contact, $uid);
        Session::flash('success', 'Contatto spostato nel cestino.');
        Response::redirect('/app/rubrica');
    }

    /**
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta l\'azienda'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Contatti condivisi dagli altri'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true) && $picked !== $uid) {
            $name = 'Questo collega';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Contatti di ' . $name];
        }

        return [[$uid], 'io', 'Solo i tuoi contatti'];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $first = mb_substr(trim($request->string('first_name')), 0, 120);
        $last = mb_substr(trim($request->string('last_name')), 0, 120);
        $company = mb_substr(trim($request->string('company')), 0, 160);
        $display = mb_substr(trim($request->string('display_as')), 0, 200);
        if ($display === '') {
            $display = Contact::defaultDisplayAs($first, $last, $company);
        }
        $errors = [];
        if ($display === '' && $first === '' && $last === '' && $company === '') {
            $errors['display_as'] = 'Indica almeno nome, cognome, ragione sociale o come memorizzarlo.';
        }
        $email = mb_substr(trim($request->string('email')), 0, 190);
        $pec = mb_substr(trim($request->string('pec')), 0, 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Indirizzo email non valido.';
        }
        if ($pec !== '' && !filter_var($pec, FILTER_VALIDATE_EMAIL)) {
            $errors['pec'] = 'Indirizzo PEC non valido.';
        }
        $birthRaw = trim($request->string('birth_date'));
        $birthDate = null;
        if ($birthRaw !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthRaw) !== 1) {
                $errors['birth_date'] = 'Data di nascita non valida.';
            } else {
                $birthDate = $birthRaw;
            }
        }
        $latRaw = trim($request->string('latitude'));
        $lngRaw = trim($request->string('longitude'));
        $latitude = null;
        $longitude = null;
        if ($latRaw !== '' || $lngRaw !== '') {
            if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
                $errors['latitude'] = 'Seleziona un punto sulla mappa o lascia vuoto.';
            } else {
                $latitude = (float) $latRaw;
                $longitude = (float) $lngRaw;
                if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                    $errors['latitude'] = 'Coordinate non valide.';
                }
            }
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }

        $address = $this->composeAddress($request);

        return [
            'first_name' => $first,
            'last_name' => $last,
            'company' => $company,
            'display_as' => $display,
            'job_title' => mb_substr(trim($request->string('job_title')), 0, 160),
            'address' => $address,
            'phone' => mb_substr(trim($request->string('phone')), 0, 60),
            'phone_other' => mb_substr(trim($request->string('phone_other')), 0, 60),
            'email' => $email,
            'pec' => $pec,
            'notes' => mb_substr(trim($request->string('notes')), 0, 2000),
            'birth_date' => $birthDate,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'shared_with_family' => HouseholdAccess::sharedFlag(Auth::userId(), 'contacts', $request->bool('shared_with_family')),
        ];
    }

    private function composeAddress(Request $request): string
    {
        $parts = AddressLookup::partsFromInput([
            'street' => $request->string('address_street'),
            'number' => $request->string('address_number'),
            'postal_code' => $request->string('postal_code'),
            'city' => $request->string('city'),
            'province' => $request->string('province'),
            'q' => $request->string('address'),
        ]);
        $formatted = AddressLookup::formatAddress($parts);
        if ($formatted !== '') {
            return mb_substr($formatted, 0, 500);
        }

        return mb_substr(trim($request->string('address')), 0, 500);
    }

    private function storeAttachments(Request $request, int $contactId, int $userId): void
    {
        foreach ($this->uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, 'contacts', 10485760);
                Contact::addAttachment($contactId, $userId, $stored);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function uploadedFiles(Request $request, string $key): array
    {
        $file = $request->file($key);
        if ($file === null) {
            return [];
        }
        if (!isset($file['name']) || !is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach ($file['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$i] ?? 0,
            ];
        }

        return $out;
    }
}
