<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdParam;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\WorkShift;
use App\Controllers\App\DataPortabilityController;
use App\Core\Validator;

final class MemberController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        \App\Models\Contact::syncHouseholdColleagues($uid);
        HouseholdPerson::syncFromMembers($uid);
        HouseholdRole::ensureDefaults($hid);

        $tabRaw = $request->string('tab', 'componenti');
        $tab = in_array($tabRaw, ['dati-fiscali', 'componenti', 'ruoli', 'documenti', 'turni', 'parametri', 'configurazione', 'dati'], true) ? $tabRaw : 'componenti';
        $q = trim($request->string('q'));
        $stato = $request->string('stato');
        if (!in_array($stato, ['', 'attivi', 'disattivi'], true)) {
            $stato = '';
        }
        $roleId = $request->int('ruolo', 0);
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));

        if ($tab === 'dati-fiscali') {
            View::render('app.members', [
                'title' => 'Dati fiscali',
                'tab' => 'dati-fiscali',
                'isOwner' => Household::isOwner($uid),
                'canEditFiscal' => Household::isOwner($uid),
                'fiscal' => Household::fiscalProfile($uid),
                'incoming' => [],
                'outgoing' => [],
                'people' => [],
                'roles' => [],
                'roleOptions' => [],
                'filters' => ['q' => '', 'stato' => '', 'ruolo' => 0, 'per_page' => 25, 'page' => 1],
                'totalRows' => 0,
                'totalPages' => 1,
                'printUrl' => '/app/azienda?tab=dati-fiscali',
                'jobRoles' => [],
            ], 'app');
        }

        if ($tab === 'configurazione') {
            View::render('app.members', [
                'title' => 'Configurazione',
                'tab' => 'configurazione',
                'isOwner' => Household::isOwner($uid),
                'canEditConfig' => Household::isOwner($uid),
                'config' => Household::branding($uid),
                'incoming' => [],
                'outgoing' => [],
                'people' => [],
                'roles' => [],
                'roleOptions' => [],
                'filters' => ['q' => '', 'stato' => '', 'ruolo' => 0, 'per_page' => 25, 'page' => 1],
                'totalRows' => 0,
                'totalPages' => 1,
                'printUrl' => '/app/azienda?tab=configurazione',
                'jobRoles' => [],
            ], 'app');
        }

        if ($tab === 'parametri') {
            $catalogs = HouseholdParam::catalogs();
            $activeCatalog = $request->string('catalogo', HouseholdParam::CATALOG_RECIPIENT_TYPES);
            if (!isset($catalogs[$activeCatalog])) {
                $activeCatalog = HouseholdParam::CATALOG_RECIPIENT_TYPES;
            }
            $paramOptions = [];
            foreach (array_keys($catalogs) as $catalog) {
                $paramOptions[$catalog] = HouseholdParam::listed($hid, $catalog);
            }
            View::render('app.members', [
                'title' => 'Parametri',
                'tab' => 'parametri',
                'isOwner' => Household::isOwner($uid),
                'canEditParams' => Household::isOwner($uid),
                'paramCatalogs' => $catalogs,
                'paramOptions' => $paramOptions,
                'activeCatalog' => $activeCatalog,
                'incoming' => [],
                'outgoing' => [],
                'people' => [],
                'roles' => [],
                'roleOptions' => [],
                'filters' => ['q' => '', 'stato' => '', 'ruolo' => 0, 'per_page' => 25, 'page' => 1],
                'totalRows' => 0,
                'totalPages' => 1,
                'printUrl' => '/app/azienda?tab=parametri',
                'jobRoles' => [],
            ], 'app');
        }

        if ($tab === 'dati') {
            $panel = DataPortabilityController::panelData($request);
            View::render('app.members', [
                'title' => 'I miei dati',
                'tab' => 'dati',
                'isOwner' => Household::isOwner($uid),
                'incoming' => [],
                'outgoing' => [],
                'people' => [],
                'roles' => [],
                'roleOptions' => [],
                'sections' => $panel['sections'],
                'preview' => $panel['preview'],
                'dataTab' => $panel['dataTab'],
                'filters' => ['q' => '', 'stato' => '', 'ruolo' => 0, 'per_page' => 25, 'page' => 1],
                'totalRows' => 0,
                'totalPages' => 1,
                'printUrl' => '/app/azienda?tab=dati',
                'jobRoles' => [],
            ], 'app');
        }

        if ($tab === 'documenti') {
            Response::redirect('/app/documenti');
        }

        if ($tab === 'turni') {
            HouseholdAccess::require($uid, 'shifts', HouseholdAccess::ACTION_VIEW, '/app/azienda');
            $vistaRaw = $request->string('vista', 'griglia');
            $shiftVista = in_array($vistaRaw, ['griglia', 'collega'], true) ? $vistaRaw : 'griglia';
            $people = HouseholdPerson::listed($hid, '', 'attivi', 0);

            $monthRaw = $request->string('mese', '');
            if (preg_match('/^\d{4}-\d{2}$/', $monthRaw) !== 1) {
                $monthRaw = date('Y-m');
            }
            $colleagueId = $request->int('collega', 0);
            if ($colleagueId < 1 && $people !== []) {
                $colleagueId = (int) ($people[0]['id'] ?? 0);
            }
            $colleague = null;
            foreach ($people as $person) {
                if ((int) ($person['id'] ?? 0) === $colleagueId) {
                    $colleague = $person;
                    break;
                }
            }
            if ($colleague === null && $people !== []) {
                $colleague = $people[0];
                $colleagueId = (int) ($colleague['id'] ?? 0);
            }

            $weekRaw = $request->string('settimana', '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekRaw) !== 1) {
                $weekRaw = $monthRaw . '-01';
            }
            $week = WorkShift::weekMeta($weekRaw);
            $shifts = WorkShift::forWeek($hid, $week['start']);
            $grid = [];
            foreach ($people as $person) {
                $pid = (int) $person['id'];
                $grid[$pid] = array_fill_keys($week['dates'], null);
            }
            foreach ($shifts as $shift) {
                $pid = (int) ($shift['person_id'] ?? 0);
                $date = (string) ($shift['shift_date'] ?? '');
                if ($pid < 1 || !isset($grid[$pid]) || !array_key_exists($date, $grid[$pid])) {
                    continue;
                }
                if ($grid[$pid][$date] === null) {
                    $grid[$pid][$date] = $shift;
                }
            }

            $colleagueDays = [];
            $colleagueTitle = WorkShift::italianMonthTitle($monthRaw);
            if ($colleague !== null) {
                $colleagueDays = WorkShift::colleagueMonthDays($hid, $colleagueId, $monthRaw);
                $roleCode = trim((string) ($colleague['role_code'] ?? ''));
                $colleagueTitle .= ($roleCode !== '' ? ' ' . $roleCode : '')
                    . ' ' . HouseholdPerson::displayName($colleague);
            }

            if ($request->string('stampa') === '1') {
                if ($shiftVista === 'collega') {
                    View::render('app.shifts-colleague-print', [
                        'title' => 'Stampa turni',
                        'colleagueTitle' => $colleagueTitle,
                        'colleagueDays' => $colleagueDays,
                        'shiftMonth' => $monthRaw,
                        'colleague' => $colleague,
                    ], '');
                }
                View::render('app.shifts-grid-print', [
                    'title' => 'Stampa turni · Griglia',
                    'people' => $people,
                    'shiftWeek' => $week,
                    'shiftGrid' => $grid,
                ], '');
            }

            $printQuery = array_filter([
                'tab' => 'turni',
                'vista' => $shiftVista === 'collega' ? 'collega' : null,
                'mese' => $shiftVista === 'collega' ? $monthRaw : null,
                'collega' => $shiftVista === 'collega' && $colleagueId > 0 ? $colleagueId : null,
                'settimana' => $shiftVista === 'griglia' ? $week['start'] : null,
                'stampa' => '1',
            ], static fn ($v) => $v !== null && $v !== '');

            View::render('app.members', [
                'title' => 'Turni',
                'tab' => 'turni',
                'isOwner' => Household::isOwner($uid),
                'incoming' => [],
                'outgoing' => [],
                'people' => $people,
                'roles' => [],
                'roleOptions' => [],
                'shifts' => $shifts,
                'shiftWeek' => $week,
                'shiftGrid' => $grid,
                'shiftMonth' => $monthRaw,
                'shiftVista' => $shiftVista,
                'shiftColleagueId' => $colleagueId,
                'shiftColleague' => $colleague,
                'shiftColleagueDays' => $colleagueDays,
                'shiftColleagueTitle' => $colleagueTitle,
                'currentUserId' => $uid,
                'canEditShifts' => HouseholdAccess::can($uid, 'shifts', HouseholdAccess::ACTION_EDIT),
                'filters' => ['q' => '', 'stato' => '', 'ruolo' => 0, 'per_page' => 25, 'page' => 1],
                'totalRows' => $shiftVista === 'collega' ? count($colleagueDays) : count($shifts),
                'totalPages' => 1,
                'printUrl' => '/app/azienda?' . http_build_query($printQuery),
                'jobRoles' => [],
            ], 'app');
        }

        if ($tab === 'ruoli') {
            $roles = HouseholdRole::listed($hid, $q, $stato);
            if ($request->string('stampa') === '1') {
                View::render('app.household-roles-print', [
                    'title' => 'Stampa ruoli',
                    'roles' => $roles,
                    'filters' => compact('q', 'stato'),
                ], '');
            }
            [$slice, $page, $totalPages, $totalRows] = paginate_slice($roles, $page, $perPage);
            $printQuery = array_filter([
                'tab' => 'ruoli',
                'q' => $q !== '' ? $q : null,
                'stato' => $stato !== '' ? $stato : null,
                'stampa' => '1',
            ], static fn ($v) => $v !== null);
            View::render('app.members', [
                'title' => 'Azienda',
                'tab' => 'ruoli',
                'isOwner' => Household::isOwner($uid),
                'incoming' => Household::incoming($uid),
                'outgoing' => Household::outgoing($uid),
                'roles' => $slice,
                'people' => [],
                'roleOptions' => HouseholdRole::activeForSelect($hid),
                'filters' => [
                    'q' => $q,
                    'stato' => $stato,
                    'ruolo' => 0,
                    'per_page' => $perPage,
                    'page' => $page,
                ],
                'totalRows' => $totalRows,
                'totalPages' => $totalPages,
                'printUrl' => '/app/azienda?' . http_build_query($printQuery),
            ], 'app');
        }

        $people = HouseholdPerson::listed($hid, $q, $stato, $roleId);
        if ($request->string('stampa') === '1') {
            View::render('app.members-print', [
                'title' => 'Stampa componenti',
                'people' => $people,
                'filters' => compact('q', 'stato', 'roleId'),
                'roleOptions' => HouseholdRole::activeForSelect($hid),
            ], '');
        }
        [$slice, $page, $totalPages, $totalRows] = paginate_slice($people, $page, $perPage);
        $printQuery = array_filter([
            'tab' => 'componenti',
            'q' => $q !== '' ? $q : null,
            'stato' => $stato !== '' ? $stato : null,
            'ruolo' => $roleId > 0 ? $roleId : null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null);
        View::render('app.members', [
            'title' => 'Azienda',
            'tab' => 'componenti',
            'isOwner' => Household::isOwner($uid),
            'incoming' => Household::incoming($uid),
            'outgoing' => Household::outgoing($uid),
            'people' => $slice,
            'roles' => [],
            'roleOptions' => HouseholdRole::activeForSelect($hid),
            'filters' => [
                'q' => $q,
                'stato' => $stato,
                'ruolo' => $roleId,
                'per_page' => $perPage,
                'page' => $page,
            ],
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'printUrl' => '/app/azienda?' . http_build_query($printQuery),
            'jobRoles' => Household::jobRoleOptions($uid),
        ], 'app');
    }

    public function create(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può aggiungere componenti.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        HouseholdRole::ensureDefaults($hid);
        View::render('app.member-person-form', [
            'title' => 'Nuovo componente',
            'person' => null,
            'documents' => [],
            'roleOptions' => HouseholdRole::activeForSelect($hid),
            'old' => [],
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può aggiungere componenti.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        try {
            HouseholdPerson::createPerson(
                $hid,
                $uid,
                $this->personPayload($request),
                $this->uploadedDocuments($request),
                $request->file('photo')
            );
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Session::flash('old', $this->personPayload($request));
            Response::redirect('/app/azienda/nuovo');
        }
        Session::flash('success', 'Componente aggiunto.');
        Response::redirect('/app/azienda');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $person = HouseholdPerson::findInHousehold((int) $request->param('id'), $hid);
        if ($person === null) {
            Session::flash('error', 'Componente non trovato.');
            Response::redirect('/app/azienda');
        }
        View::render('app.member-person-form', [
            'title' => 'Modifica componente',
            'person' => $person,
            'documents' => HouseholdPerson::documents((int) $person['id']),
            'roleOptions' => HouseholdRole::activeForSelect($hid),
            'old' => [],
            'canManage' => Household::isOwner($uid),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può modificare i componenti.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        $id = (int) $request->param('id');
        try {
            HouseholdPerson::updatePerson(
                $id,
                $hid,
                $uid,
                $this->personPayload($request),
                $this->uploadedDocuments($request),
                $request->file('photo')
            );
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/componenti/' . $id . '/modifica');
        }
        Session::flash('success', 'Componente aggiornato.');
        Response::redirect('/app/azienda');
    }

    public function resetPasswordForm(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può resettare la password.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        $person = HouseholdPerson::findInHousehold((int) $request->param('id'), $hid);
        if ($person === null || (int) ($person['user_id'] ?? 0) < 1) {
            Session::flash('error', 'Componente senza accesso piattaforma.');
            Response::redirect('/app/azienda');
        }
        View::render('app.member-password-form', [
            'title' => 'Reset password',
            'person' => $person,
        ], 'app');
    }

    public function resetPassword(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può resettare la password.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        $id = (int) $request->param('id');
        try {
            HouseholdPerson::resetPassword(
                $id,
                $hid,
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', '')
            );
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/componenti/' . $id . '/password');
        }
        Session::flash('success', 'Password aggiornata. Al prossimo accesso dovrà sceglierne una nuova.');
        Response::redirect('/app/azienda');
    }

    public function activate(Request $request): void
    {
        $this->toggleActive($request, true);
    }

    public function deactivate(Request $request): void
    {
        $this->toggleActive($request, false);
    }

    public function destroyPerson(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può eliminare un componente.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        try {
            HouseholdPerson::deletePerson((int) $request->param('id'), $hid, $uid);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::flash('success', 'Componente rimosso dall\'azienda. Eventuale account resta autonomo.');
        Response::redirect('/app/azienda');
    }

    public function destroyDocument(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può eliminare i documenti.');
            Response::redirect('/app/azienda');
        }
        $hid = Household::ensure($uid);
        $personId = (int) $request->param('id');
        try {
            HouseholdPerson::deleteDocument((int) $request->param('docId'), $personId, $hid);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/componenti/' . $personId . '/modifica');
        }
        Session::flash('success', 'Documento eliminato.');
        Response::redirect('/app/azienda/componenti/' . $personId . '/modifica');
    }

    public function inviteForm(Request $request): void
    {
        if (!Household::isOwner(Auth::userId())) {
            Session::flash('error', 'Solo il referente può invitare un componente.');
            Response::redirect('/app/azienda');
        }
        View::render('app.member-form', [
            'title' => 'Invita utente',
        ], 'app');
    }

    public function inviteStore(Request $request): void
    {
        $email = strtolower($request->string('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Inserisci l\'email di un utente già registrato sulla piattaforma.');
            Response::redirect('/app/azienda/invita');
        }
        try {
            $message = Household::inviteAndNotify(Auth::userId(), $email);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/invita');
        }
        Session::flash('success', $message);
        Response::redirect('/app/azienda');
    }

    public function createRole(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i ruoli.');
            Response::redirect('/app/azienda?tab=ruoli');
        }
        View::render('app.household-role-form', [
            'title' => 'Nuovo ruolo',
            'role' => null,
            'old' => [],
        ], 'app');
    }

    public function storeRole(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i ruoli.');
            Response::redirect('/app/azienda?tab=ruoli');
        }
        $hid = Household::ensure($uid);
        try {
            HouseholdRole::createRole($hid, $this->rolePayload($request));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/ruoli/nuovo');
        }
        Session::flash('success', 'Ruolo creato.');
        Response::redirect('/app/azienda?tab=ruoli');
    }

    public function editRole(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $role = HouseholdRole::findInHousehold((int) $request->param('id'), $hid);
        if ($role === null) {
            Session::flash('error', 'Ruolo non trovato.');
            Response::redirect('/app/azienda?tab=ruoli');
        }
        View::render('app.household-role-form', [
            'title' => 'Modifica ruolo',
            'role' => $role,
            'old' => [],
            'canManage' => Household::isOwner($uid),
        ], 'app');
    }

    public function updateRole(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i ruoli.');
            Response::redirect('/app/azienda?tab=ruoli');
        }
        $hid = Household::ensure($uid);
        $id = (int) $request->param('id');
        try {
            HouseholdRole::updateRole($id, $hid, $this->rolePayload($request));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/ruoli/' . $id . '/modifica');
        }
        Session::flash('success', 'Ruolo aggiornato.');
        Response::redirect('/app/azienda?tab=ruoli');
    }

    public function destroyRole(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i ruoli.');
            Response::redirect('/app/azienda?tab=ruoli');
        }
        try {
            HouseholdRole::deleteRole((int) $request->param('id'), Household::ensure($uid));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda?tab=ruoli');
        }
        Session::flash('success', 'Ruolo eliminato.');
        Response::redirect('/app/azienda?tab=ruoli');
    }

    public function setRole(Request $request): void
    {
        try {
            Household::setJobRole(Auth::userId(), (int) $request->param('id'), $request->string('job_role'));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::flash('success', 'Ruolo aggiornato.');
        Response::redirect('/app/azienda');
    }

    public function showInvite(Request $request): void
    {
        $uid = Auth::userId();
        $token = $request->string('token');
        $invite = $token !== '' ? Household::findPendingByToken($token) : null;
        if ($token !== '' && $invite === null) {
            Session::forget('invite_token');
            Session::flash('error', 'Invito non valido oppure scaduto.');
            Response::redirect('/app/azienda');
        }
        View::render('app.invite', [
            'title' => 'Invito',
            'invite' => $invite,
            'token' => $token,
            'incoming' => Household::incoming($uid),
        ], 'app');
    }

    public function accept(Request $request): void
    {
        $uid = Auth::userId();
        try {
            if ($request->string('token') !== '') {
                Household::acceptToken($uid, $request->string('token'));
            } else {
                Household::acceptId($uid, $request->int('invite_id'));
            }
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::forget('invite_token');
        \App\Models\Contact::syncHouseholdColleagues(Auth::userId());
        HouseholdPerson::syncFromMembers(Auth::userId());
        Session::flash('success', 'Invito accettato. Calendario, spese e budget ora sono in comune.');
        Response::redirect('/app/azienda');
    }

    public function decline(Request $request): void
    {
        $uid = Auth::userId();
        try {
            if ($request->string('token') !== '') {
                Household::declineToken($uid, $request->string('token'));
            } else {
                Household::declineId($uid, $request->int('invite_id'));
            }
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::forget('invite_token');
        Session::flash('success', 'Invito rifiutato. Non è stato condiviso nulla.');
        Response::redirect('/app/azienda');
    }

    public function cancel(Request $request): void
    {
        try {
            Household::cancel(Auth::userId(), (int) $request->param('id'));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::flash('success', 'Invito annullato.');
        Response::redirect('/app/azienda');
    }

    public function destroy(Request $request): void
    {
        try {
            Household::detach(Auth::userId(), (int) $request->param('id'));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::flash('success', 'Condivisione interrotta. I dati restano di ciascun account.');
        Response::redirect('/app/azienda');
    }

    private function toggleActive(Request $request, bool $active): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può attivare o disattivare i componenti.');
            Response::redirect('/app/azienda');
        }
        try {
            HouseholdPerson::setActive((int) $request->param('id'), Household::ensure($uid), $active);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda');
        }
        Session::flash('success', $active ? 'Componente attivato.' : 'Componente disattivato.');
        Response::redirect('/app/azienda');
    }

    /** @return array<string, mixed> */
    private function personPayload(Request $request): array
    {
        return [
            'first_name' => $request->string('first_name'),
            'last_name' => $request->string('last_name'),
            'birth_date' => $request->string('birth_date'),
            'address' => $request->string('address'),
            'postal_code' => $request->string('postal_code'),
            'city' => $request->string('city'),
            'province' => $request->string('province'),
            'email' => $request->string('email'),
            'phone' => $request->string('phone'),
            'notes' => $request->string('notes'),
            'role_id' => $request->int('role_id', 0),
            'add_to_contacts' => $request->string('add_to_contacts') === '1',
            'username' => $request->string('username'),
            'password' => (string) $request->input('password', ''),
            'password_confirmation' => (string) $request->input('password_confirmation', ''),
            'create_access' => $request->string('create_access') === '1',
            'remove_photo' => $request->string('remove_photo') === '1',
        ];
    }

    /** @return array<string, mixed> */
    private function rolePayload(Request $request): array
    {
        $rawPerms = $request->input('permissions', []);
        $permissions = \App\Models\HouseholdAccess::permissionsFromInput(
            is_array($rawPerms) ? $rawPerms : []
        );

        return [
            'name' => $request->string('name'),
            'code' => $request->string('code'),
            'description' => $request->string('description'),
            'sort_order' => $request->int('sort_order', 0),
            'is_active' => $request->string('is_active') === '1',
            'permissions' => $permissions,
        ];
    }

    public function storeShift(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'shifts', HouseholdAccess::ACTION_EDIT, '/app/azienda?tab=turni');
        $hid = Household::ensure($uid);
        $date = $request->string('shift_date');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            Session::flash('error', 'Data turno non valida.');
            Response::redirect($this->shiftsReturnUrl($request, date('Y-m-d')));
        }
        $personId = $request->int('person_id', 0);
        $userId = 0;
        if ($personId > 0) {
            $person = HouseholdPerson::findInHousehold($personId, $hid);
            if ($person === null) {
                Session::flash('error', 'Componente non trovato.');
                Response::redirect($this->shiftsReturnUrl($request, $date));
            }
            $userId = (int) ($person['user_id'] ?? 0);
        }

        $absent = $request->string('absent') === '1'
            || $request->string('status') === 'absent';
        $start = trim($request->string('start_time', ''));
        $end = trim($request->string('end_time', ''));
        if ($personId > 0) {
            WorkShift::deleteForPersonDate($hid, $personId, $date);
        }
        if ($absent || $start === '' || $end === '') {
            Session::flash('success', 'Giorno segnato come ASSENTE.');
            Response::redirect($this->shiftsReturnUrl($request, $date, $personId));
        }
        if (preg_match('/^\d{2}:\d{2}$/', $start) !== 1) {
            $start = '09:00';
        }
        if (preg_match('/^\d{2}:\d{2}$/', $end) !== 1) {
            $end = '18:00';
        }
        if (WorkShift::hoursBetween($start, $end) <= 0) {
            Session::flash('error', 'Orario non valido: la fine deve essere dopo l\'inizio.');
            Response::redirect($this->shiftsReturnUrl($request, $date, $personId));
        }
        $color = $request->string('color', '#1F5C45');
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            $color = '#1F5C45';
        }
        $label = mb_substr(trim($request->string('label')), 0, 160);
        $notes = mb_substr(trim($request->string('notes')), 0, 2000);
        if ($notes === '' && $label !== '') {
            // Descrizione vista collega → label; notes resta allineata se vuota.
            $notes = '';
        }
        WorkShift::create([
            'household_id' => $hid,
            'person_id' => $personId > 0 ? $personId : null,
            'user_id' => $userId > 0 ? $userId : null,
            'created_by' => $uid,
            'shift_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'label' => $label,
            'color' => $color,
            'notes' => $notes,
        ]);
        Session::flash('success', 'Turno salvato.');
        Response::redirect($this->shiftsReturnUrl($request, $date, $personId));
    }

    public function saveWeekShifts(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'shifts', HouseholdAccess::ACTION_EDIT, '/app/azienda?tab=turni');
        $hid = Household::ensure($uid);
        $weekStart = $request->string('week_start');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) !== 1) {
            Session::flash('error', 'Settimana non valida.');
            Response::redirect('/app/azienda?tab=turni');
        }
        $week = WorkShift::weekMeta($weekStart);
        $starts = $request->input('start', []);
        $ends = $request->input('end', []);
        if (!is_array($starts)) {
            $starts = [];
        }
        if (!is_array($ends)) {
            $ends = [];
        }
        $people = HouseholdPerson::listed($hid, '', 'attivi', 0);
        $existing = [];
        foreach (WorkShift::forWeek($hid, $week['start']) as $row) {
            $pid = (int) ($row['person_id'] ?? 0);
            $date = (string) ($row['shift_date'] ?? '');
            if ($pid < 1 || $date === '' || isset($existing[$pid][$date])) {
                continue;
            }
            $existing[$pid][$date] = $row;
        }
        $saved = 0;
        foreach ($people as $person) {
            $pid = (int) $person['id'];
            $userId = (int) ($person['user_id'] ?? 0);
            foreach ($week['dates'] as $date) {
                $startRaw = trim((string) ($starts[$pid][$date] ?? ''));
                $endRaw = trim((string) ($ends[$pid][$date] ?? ''));
                $prev = is_array($existing[$pid][$date] ?? null) ? $existing[$pid][$date] : null;
                WorkShift::deleteForPersonDate($hid, $pid, $date);
                if ($startRaw === '' || $endRaw === '') {
                    continue;
                }
                if (preg_match('/^\d{2}:\d{2}$/', $startRaw) !== 1 || preg_match('/^\d{2}:\d{2}$/', $endRaw) !== 1) {
                    continue;
                }
                if (WorkShift::hoursBetween($startRaw, $endRaw) <= 0) {
                    continue;
                }
                $color = is_array($prev) ? (string) ($prev['color'] ?? '#1F5C45') : '#1F5C45';
                if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
                    $color = '#1F5C45';
                }
                WorkShift::create([
                    'household_id' => $hid,
                    'person_id' => $pid,
                    'user_id' => $userId > 0 ? $userId : null,
                    'created_by' => $uid,
                    'shift_date' => $date,
                    'start_time' => $startRaw,
                    'end_time' => $endRaw,
                    'label' => is_array($prev) ? mb_substr((string) ($prev['label'] ?? ''), 0, 160) : '',
                    'color' => $color,
                    'notes' => is_array($prev) ? mb_substr((string) ($prev['notes'] ?? ''), 0, 2000) : '',
                ]);
                $saved++;
            }
        }
        Session::flash('success', $saved > 0 ? ('Turni settimanali salvati (' . $saved . ').') : 'Settimana aggiornata.');
        Response::redirect('/app/azienda?tab=turni&settimana=' . rawurlencode($week['start']));
    }

    public function destroyShift(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'shifts', HouseholdAccess::ACTION_EDIT, '/app/azienda?tab=turni');
        $hid = Household::ensure($uid);
        $id = (int) $request->param('id');
        $row = WorkShift::find($id);
        if ($row === null || (int) ($row['household_id'] ?? 0) !== $hid) {
            Session::flash('error', 'Turno non trovato.');
            Response::redirect('/app/azienda?tab=turni');
        }
        $date = (string) ($row['shift_date'] ?? date('Y-m-d'));
        $personId = (int) ($row['person_id'] ?? 0);
        WorkShift::deleteById($id);
        Session::flash('success', 'Turno eliminato.');
        Response::redirect($this->shiftsReturnUrl($request, $date, $personId));
    }

    private function shiftsReturnUrl(Request $request, string $date, int $personId = 0): string
    {
        $vista = $request->string('return_vista', $request->string('vista', ''));
        if ($vista === 'collega') {
            $mese = $request->string('return_mese', $request->string('mese', ''));
            if (preg_match('/^\d{4}-\d{2}$/', $mese) !== 1) {
                $mese = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
                    ? substr($date, 0, 7)
                    : date('Y-m');
            }
            $collega = $request->int('return_collega', $request->int('collega', $personId));
            $query = array_filter([
                'tab' => 'turni',
                'vista' => 'collega',
                'mese' => $mese,
                'collega' => $collega > 0 ? $collega : null,
            ], static fn ($v) => $v !== null && $v !== '');

            return '/app/azienda?' . http_build_query($query);
        }
        $week = WorkShift::mondayOf(
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d')
        );

        return '/app/azienda?tab=turni&settimana=' . rawurlencode($week);
    }

    public function updateConfig(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può modificare la configurazione.');
            Response::redirect('/app/azienda?tab=configurazione');
        }
        $current = Household::branding($uid);
        $email = mb_substr(trim($request->string('company_email')), 0, 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Validator::fail($request, ['company_email' => 'Email non valida.']);
        }
        $enc = $request->string('smtp_encryption', 'tls');
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            $enc = 'tls';
        }
        $payload = [
            'company_email' => $email,
            'smtp_from_name' => mb_substr(trim($request->string('smtp_from_name')), 0, 120),
            'smtp_host' => mb_substr(trim($request->string('smtp_host')), 0, 190),
            'smtp_port' => mb_substr(trim($request->string('smtp_port', '587')), 0, 10),
            'smtp_user' => mb_substr(trim($request->string('smtp_user')), 0, 190),
            'smtp_encryption' => $enc,
            'show_birthdays' => $request->bool('show_birthdays') ? 1 : 0,
            'warehouse_auto_unload' => $request->bool('warehouse_auto_unload') ? 1 : 0,
        ];
        if ($request->bool('clear_smtp_pass')) {
            $payload['smtp_pass'] = '';
        } else {
            $pass = (string) $request->input('smtp_pass', '');
            if (trim($pass) !== '') {
                $payload['smtp_pass'] = mb_substr($pass, 0, 255);
            } else {
                $payload['smtp_pass'] = (string) ($current['smtp_pass'] ?? '');
            }
        }
        Household::updateBranding($uid, $payload);
        Session::flash('success', 'Configurazione salvata.');
        Response::redirect('/app/azienda?tab=configurazione');
    }

    public function updateFiscal(Request $request): void
    {
        $uid = Auth::userId();
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può modificare l’anagrafica fiscale.');
            Response::redirect('/app/azienda?tab=dati-fiscali');
        }
        $vat = \App\Services\ItalianFiscalId::normalizeVat($request->string('vat_number'));
        $cf = \App\Services\ItalianFiscalId::normalizeTaxCode($request->string('tax_code'));
        $errors = [];
        if ($vat !== '' && !\App\Services\ItalianFiscalId::isValidVat($vat)) {
            $errors['vat_number'] = 'Partita IVA italiana non valida.';
        }
        if ($cf !== '' && !\App\Services\ItalianFiscalId::isValidTaxCode($cf)) {
            $errors['tax_code'] = 'Codice fiscale non valido.';
        }
        $regime = strtoupper(trim($request->string('tax_regime')));
        if ($regime !== '' && !isset(Household::TAX_REGIMES[$regime])) {
            $errors['tax_regime'] = 'Regime fiscale non valido.';
        }
        $cap = preg_replace('/\D+/', '', $request->string('fiscal_cap')) ?? '';
        $country = strtoupper(mb_substr(trim($request->string('fiscal_country', 'IT')), 0, 2)) ?: 'IT';
        if ($cap !== '' && $country === 'IT' && preg_match('/^\d{5}$/', $cap) !== 1) {
            $errors['fiscal_cap'] = 'Il CAP deve avere 5 cifre.';
        }
        $pec = trim($request->string('fiscal_pec'));
        if ($pec !== '' && !filter_var($pec, FILTER_VALIDATE_EMAIL)) {
            $errors['fiscal_pec'] = 'PEC non valida.';
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        Household::updateFiscalProfile($uid, [
            'fiscal_name' => mb_substr(trim($request->string('fiscal_name')), 0, 80),
            'fiscal_first_name' => mb_substr(trim($request->string('fiscal_first_name')), 0, 60),
            'fiscal_last_name' => mb_substr(trim($request->string('fiscal_last_name')), 0, 60),
            'vat_number' => $vat,
            'tax_code' => $cf,
            'tax_regime' => $regime,
            'fiscal_address' => mb_substr(trim($request->string('fiscal_address')), 0, 60),
            'fiscal_cap' => $cap,
            'fiscal_city' => mb_substr(trim($request->string('fiscal_city')), 0, 60),
            'fiscal_province' => mb_substr(strtoupper(trim($request->string('fiscal_province'))), 0, 2),
            'fiscal_country' => $country,
            'fiscal_pec' => mb_substr($pec, 0, 200),
            'fiscal_iban' => mb_substr(strtoupper(preg_replace('/\s+/', '', $request->string('fiscal_iban')) ?? ''), 0, 34),
            'pension_fund_type' => mb_substr(strtoupper(trim($request->string('pension_fund_type'))), 0, 4),
            'invoice_seq_start' => max(1, $request->int('invoice_seq_start', 1)),
        ]);
        Session::flash('success', 'Anagrafica fiscale salvata.');
        Response::redirect('/app/azienda?tab=dati-fiscali');
    }

    public function storeParam(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i parametri.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $catalog = $request->string('catalog', HouseholdParam::CATALOG_RECIPIENT_TYPES);
        if (!isset(HouseholdParam::catalogs()[$catalog])) {
            Session::flash('error', 'Catalogo non valido.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $label = mb_substr(trim($request->string('label')), 0, 120);
        if ($label === '') {
            Validator::fail($request, ['label' => 'Indica un’etichetta.']);
        }
        HouseholdParam::addCustom($hid, $catalog, $label);
        Session::flash('success', 'Voce aggiunta ai parametri.');
        Response::redirect('/app/azienda?tab=parametri&catalogo=' . rawurlencode($catalog));
    }

    public function updateParam(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i parametri.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $id = (int) $request->param('id');
        $row = HouseholdParam::findInHousehold($id, $hid);
        if ($row === null) {
            Session::flash('error', 'Voce non trovata.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $catalog = (string) ($row['catalog'] ?? HouseholdParam::CATALOG_RECIPIENT_TYPES);
        $label = mb_substr(trim($request->string('label')), 0, 120);
        if ($label === '') {
            Validator::fail($request, ['label' => 'Indica un’etichetta.']);
        }
        $key = (string) ($row['option_key'] ?? '');
        $active = in_array($key, ['altro', 'other'], true) ? true : $request->bool('is_active');
        HouseholdParam::updateOption($id, $hid, $label, $active);
        Session::flash('success', 'Voce aggiornata.');
        Response::redirect('/app/azienda?tab=parametri&catalogo=' . rawurlencode($catalog));
    }

    public function destroyParam(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if (!Household::isOwner($uid)) {
            Session::flash('error', 'Solo il referente può gestire i parametri.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $id = (int) $request->param('id');
        $row = HouseholdParam::findInHousehold($id, $hid);
        if ($row === null) {
            Session::flash('error', 'Voce non trovata.');
            Response::redirect('/app/azienda?tab=parametri');
        }
        $catalog = (string) ($row['catalog'] ?? HouseholdParam::CATALOG_RECIPIENT_TYPES);
        if (!HouseholdParam::deleteOption($id, $hid)) {
            Session::flash('error', 'Questa voce non si può eliminare.');
            Response::redirect('/app/azienda?tab=parametri&catalogo=' . rawurlencode($catalog));
        }
        Session::flash('success', 'Voce aggiornata.');
        Response::redirect('/app/azienda?tab=parametri&catalogo=' . rawurlencode($catalog));
    }

    /** @return list<array<string, mixed>> */
    private function uploadedDocuments(Request $request): array
    {
        $bag = $_FILES['documents'] ?? null;
        if (!is_array($bag)) {
            return [];
        }
        if (isset($bag['name']) && is_array($bag['name'])) {
            $out = [];
            foreach ($bag['name'] as $i => $name) {
                $out[] = [
                    'name' => $name,
                    'type' => $bag['type'][$i] ?? '',
                    'tmp_name' => $bag['tmp_name'][$i] ?? '',
                    'error' => $bag['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $bag['size'][$i] ?? 0,
                ];
            }

            return $out;
        }
        if (isset($bag['name'])) {
            return [$bag];
        }

        return [];
    }
}
