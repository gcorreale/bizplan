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
use App\Services\ContactCsvImport;
use App\Services\ContactVcardImport;
use App\Services\ItalianFiscalId;
use App\Services\StorageQuota;
use App\Services\ViesLookup;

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
        try {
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
        } catch (\App\Core\HttpFlowException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('ContactController::index fallita: ' . $e->getMessage());
            Response::abort(
                500,
                'Impossibile caricare la Rubrica. Se hai appena aggiornato BizPlan, ricarica la pagina; '
                . 'se il problema resta, controlla storage/logs/php.log (migrazione contatti).'
            );
        }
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

    public function importForm(Request $request): void
    {
        $uid = Auth::userId();
        $token = (string) Session::get('vcard_import_token', '');
        $preview = null;
        if ($token !== '') {
            try {
                $staged = ContactVcardImport::readStage($uid, $token);
                $contacts = is_array($staged['contacts'] ?? null) ? $staged['contacts'] : [];
                $previewContacts = [];
                $duplicates = 0;
                $skipped = 0;
                foreach ($contacts as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    unset($row['_photo_b64'], $row['_photo_bin']);
                    if (!empty($row['_duplicate'])) {
                        $duplicates++;
                    }
                    if (($row['_selectable'] ?? true) === false && empty($row['_duplicate'])) {
                        $skipped++;
                    }
                    $previewContacts[] = $row;
                }
                $preview = [
                    'token' => $token,
                    'contacts' => $previewContacts,
                    'duplicates' => $duplicates,
                    'skipped' => $skipped,
                ];
            } catch (\RuntimeException) {
                Session::forget('vcard_import_token');
            }
        }
        View::render('app.contact-import', [
            'title' => 'Importa vCard',
            'preview' => $preview,
        ], 'app');
    }

    public function importPreview(Request $request): void
    {
        $uid = Auth::userId();
        $old = (string) Session::get('vcard_import_token', '');
        if ($old !== '') {
            ContactVcardImport::discard($uid, $old);
            Session::forget('vcard_import_token');
        }
        $file = $request->file('file');
        if ($file === null) {
            Session::flash('error', 'Carica un file vCard (.vcf).');
            Response::redirect('/app/rubrica/importa');
        }
        try {
            if (RateLimiter::tooMany('contact-vcard:' . $uid, 8, 60)) {
                Session::flash('error', 'Troppe importazioni. Attendi un minuto e riprova.');
                Response::redirect('/app/rubrica/importa');
            }
            $result = ContactVcardImport::stageFromUpload($uid, $file);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/rubrica/importa');
        }
        Session::set('vcard_import_token', $result['token']);
        $msg = 'Trovati ' . count($result['contacts']) . ' contatti.';
        if ((int) $result['duplicates'] > 0) {
            $msg .= ' Possibili duplicati: ' . (int) $result['duplicates'] . ' (deselezionati).';
        }
        if ((int) $result['skipped'] > 0) {
            $msg .= ' Non validi: ' . (int) $result['skipped'] . '.';
        }
        Session::flash('success', $msg . ' Controlla l\'anteprima e conferma.');
        Response::redirect('/app/rubrica/importa');
    }

    public function importConfirm(Request $request): void
    {
        $uid = Auth::userId();
        $token = $request->string('token');
        $saved = (string) Session::get('vcard_import_token', '');
        if ($saved === '' || !hash_equals($saved, $token)) {
            Session::flash('error', 'Anteprima scaduta. Ricarica il file vCard.');
            Response::redirect('/app/rubrica/importa');
        }
        $indices = $request->input('import');
        if (!is_array($indices)) {
            $indices = [];
        }
        $indices = array_map('intval', $indices);
        try {
            $result = ContactVcardImport::confirm(
                $uid,
                $token,
                $indices,
                $request->bool('shared_with_family')
            );
            Session::forget('vcard_import_token');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/rubrica/importa');
        }
        $msg = 'Importati ' . (int) $result['imported'] . ' contatti.';
        if ((int) ($result['duplicates'] ?? 0) > 0) {
            $msg .= ' Duplicati saltati: ' . (int) $result['duplicates'] . '.';
        }
        if ((int) $result['skipped'] > 0) {
            $msg .= ' Non importati: ' . (int) $result['skipped'] . '.';
        }
        if ($result['errors'] !== []) {
            Session::flash('warn', implode(' ', array_slice($result['errors'], 0, 5)));
        }
        $ok = (int) $result['imported'] > 0
            || ((int) ($result['duplicates'] ?? 0) > 0 && (int) $result['skipped'] === 0);
        Session::flash($ok ? 'success' : 'error', $msg);
        Response::redirect((int) $result['imported'] > 0 ? '/app/rubrica' : '/app/rubrica/importa');
    }

    public function importCancel(Request $request): void
    {
        $uid = Auth::userId();
        $token = (string) Session::get('vcard_import_token', '');
        if ($token !== '') {
            ContactVcardImport::discard($uid, $token);
        }
        Session::forget('vcard_import_token');
        Session::flash('success', 'Importazione annullata. Nessun contatto è stato modificato.');
        Response::redirect('/app/rubrica/importa');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request);
        $payload = $this->applyPhoto($request, $payload, null);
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
            'supplierInvoices' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_VIEW)
                ? \App\Services\SupplierInvoiceArchive::forContact(Household::ensure($uid), (int) $contact['id'])
                : [],
            'supplierBalance' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_VIEW)
                ? \App\Services\SupplierInvoiceArchive::supplierBalance(Household::ensure($uid), (int) $contact['id'])
                : '0.00',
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
        $payload = $this->applyPhoto($request, $payload, $contact);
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
        $middle = mb_substr(trim($request->string('middle_name')), 0, 120);
        $nameTitle = mb_substr(trim($request->string('name_title')), 0, 40);
        $company = mb_substr(trim($request->string('company')), 0, 160);
        $modes = Contact::fileAsModes();
        $fileAsMode = trim($request->string('file_as_mode', 'last_first'));
        if (!isset($modes[$fileAsMode])) {
            $fileAsMode = 'last_first';
        }
        $display = mb_substr(trim($request->string('display_as')), 0, 200);
        if ($fileAsMode !== 'custom' || $display === '') {
            $display = Contact::computeDisplayAs($fileAsMode, $first, $last, $company, $display);
        }
        $errors = [];
        if ($display === '' && $first === '' && $last === '' && $company === '') {
            $errors['display_as'] = 'Indica almeno nome, cognome, società o come archiviarlo.';
        }
        $email = mb_substr(trim($request->string('email')), 0, 190);
        $email2 = mb_substr(trim($request->string('email2')), 0, 190);
        $email3 = mb_substr(trim($request->string('email3')), 0, 190);
        // Retrocompatibilità: pec resta allineata a email2 se non inviata separatamente.
        $pecRaw = trim($request->string('pec'));
        $pec = mb_substr($pecRaw !== '' ? $pecRaw : $email2, 0, 190);
        if ($email2 === '' && $pec !== '') {
            $email2 = $pec;
        }
        foreach ([['email', $email], ['email2', $email2], ['email3', $email3], ['pec', $pec]] as [$key, $value]) {
            if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$key === 'email2' ? 'email' : $key] = 'Indirizzo email non valido.';
            }
        }
        $website = mb_substr(trim($request->string('website')), 0, 255);
        if ($website !== '' && !preg_match('#^(https?://)?[\w.-]+\.[a-z]{2,}(/.*)?$#i', $website)) {
            $errors['website'] = 'Indirizzo web non valido.';
        }
        $country = strtoupper(mb_substr(trim($request->string('country', 'IT')), 0, 2)) ?: 'IT';
        $vatNumber = ItalianFiscalId::normalizeVat($request->string('vat_number'));
        $taxCode = ItalianFiscalId::normalizeTaxCode($request->string('tax_code'));
        if ($country === 'IT' && $vatNumber !== '') {
            $vatErr = ItalianFiscalId::vatError($vatNumber);
            if ($vatErr !== '') {
                $errors['vat_number'] = $vatErr;
            }
        }
        if ($taxCode !== '') {
            $cfErr = ItalianFiscalId::taxCodeError($taxCode);
            if ($cfErr !== '') {
                $errors['tax_code'] = $cfErr;
            }
        }
        $subjectType = trim($request->string('subject_type', 'company'));
        if (!in_array($subjectType, ['company', 'private', 'pa'], true)) {
            $subjectType = 'company';
        }
        $sdiCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $request->string('sdi_code')) ?? '');
        $sdiCode = mb_substr($sdiCode, 0, 7);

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
        $addressTypes = Contact::addressTypes();
        $addressType = trim($request->string('address_type', 'business'));
        if (!isset($addressTypes[$addressType])) {
            $addressType = 'business';
        }

        $phoneRows = [];
        $rawRows = $request->input('phone_rows');
        if (is_array($rawRows)) {
            foreach ($rawRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $phoneRows[] = [
                    'type' => (string) ($row['type'] ?? ''),
                    'value' => (string) ($row['value'] ?? ''),
                ];
            }
        }
        if ($phoneRows === []) {
            $phoneRows = [
                ['type' => 'business', 'value' => $request->string('phone')],
                ['type' => 'home', 'value' => $request->string('phone_other')],
                ['type' => 'business_fax', 'value' => ''],
                ['type' => 'mobile', 'value' => ''],
            ];
        }
        $phones = Contact::phonesFromRows($phoneRows);

        $emailDisplay = mb_substr(trim($request->string('email_display')), 0, 200);
        if ($emailDisplay === '' && $email !== '') {
            $emailDisplay = $display !== '' ? $display : Contact::fullName([
                'name_title' => $nameTitle,
                'first_name' => $first,
                'middle_name' => $middle,
                'last_name' => $last,
            ]);
        }

        return [
            'first_name' => $first,
            'last_name' => $last,
            'middle_name' => $middle,
            'name_title' => $nameTitle,
            'company' => $company,
            'display_as' => $display,
            'file_as_mode' => $fileAsMode,
            'job_title' => mb_substr(trim($request->string('job_title')), 0, 160),
            'address' => $address,
            'address_type' => $addressType,
            'is_mailing_address' => $request->bool('is_mailing_address') ? 1 : 0,
            ...$phones,
            'email' => $email,
            'email2' => $email2,
            'email3' => $email3,
            'email_display' => $emailDisplay,
            'pec' => $pec,
            'website' => $website,
            'im_address' => mb_substr(trim($request->string('im_address')), 0, 190),
            'notes' => mb_substr(trim($request->string('notes')), 0, 2000),
            'birth_date' => $birthDate,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'shared_with_family' => HouseholdAccess::sharedFlag(Auth::userId(), 'contacts', $request->bool('shared_with_family')),
            'subject_type' => $subjectType,
            'vat_number' => mb_substr($vatNumber !== '' ? $vatNumber : trim($request->string('vat_number')), 0, 28),
            'tax_code' => mb_substr($taxCode, 0, 16),
            'address_street' => mb_substr(trim($request->string('address_street')), 0, 200),
            'address_number' => mb_substr(trim($request->string('address_number')), 0, 40),
            'postal_code' => mb_substr(trim($request->string('postal_code')), 0, 20),
            'city' => mb_substr(trim($request->string('city')), 0, 120),
            'province' => mb_substr(strtoupper(trim($request->string('province'))), 0, 10),
            'country' => $country,
            'sdi_code' => $sdiCode,
        ];
    }

    public function csvForm(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'contacts', HouseholdAccess::ACTION_EDIT, '/app/rubrica');
        View::render('app.contact-csv', [
            'title' => 'Importa CSV',
            'result' => Session::get('csv_import_result'),
        ], 'app');
    }

    public function csvImport(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'contacts', HouseholdAccess::ACTION_EDIT, '/app/rubrica');
        $file = $request->file('csv');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            Session::flash('error', 'Carica un file CSV.');
            Response::redirect('/app/rubrica/csv');
        }
        $csv = (string) file_get_contents((string) ($file['tmp_name'] ?? ''));
        $result = ContactCsvImport::import($uid, $csv, $request->bool('shared_with_family'));
        Session::set('csv_import_result', $result);
        Session::flash('success', 'Importati ' . (int) $result['imported'] . ' contatti.');
        Response::redirect('/app/rubrica/csv');
    }

    public function vies(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'contacts', HouseholdAccess::ACTION_VIEW, '/app/rubrica');
        $result = ViesLookup::check($request->string('country', 'IT'), $request->string('vat_number'));
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        $back = $request->string('back', '/app/rubrica');
        if (!str_starts_with($back, '/app/')) {
            $back = '/app/rubrica';
        }
        Response::redirect($back);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function applyPhoto(Request $request, array $payload, ?array $existing): array
    {
        $photo = $request->file('photo');
        if ($photo !== null && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $path = Uploader::image($photo, 'contacts', 3145728);
                $old = trim((string) ($existing['photo_path'] ?? ''));
                if ($old !== '' && $old !== $path) {
                    Contact::unlinkPhoto($old);
                }
                $payload['photo_path'] = $path;
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        } elseif ($request->string('remove_photo') === '1') {
            $old = trim((string) ($existing['photo_path'] ?? ''));
            if ($old !== '') {
                Contact::unlinkPhoto($old);
            }
            $payload['photo_path'] = '';
        }

        return $payload;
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
