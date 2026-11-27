<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Household;

final class MemberController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        \App\Models\Contact::syncHouseholdColleagues($uid);
        View::render('app.members', [
            'title' => 'Azienda',
            'members' => Household::members($uid),
            'isOwner' => Household::isOwner($uid),
            'outgoing' => Household::outgoing($uid),
            'incoming' => Household::incoming($uid),
            'jobRoles' => Household::jobRoleOptions(),
        ], 'app');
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

    public function create(Request $request): void
    {
        if (!Household::isOwner(Auth::userId())) {
            Session::flash('error', 'Solo il referente può invitare un componente.');
            Response::redirect('/app/azienda');
        }
        View::render('app.member-form', [
            'title' => 'Invita utente',
        ], 'app');
    }

    public function store(Request $request): void
    {
        $email = strtolower($request->string('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Inserisci l\'email di un utente già registrato sulla piattaforma.');
            Response::redirect('/app/azienda/nuovo');
        }
        try {
            $message = Household::inviteAndNotify(Auth::userId(), $email);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/azienda/nuovo');
        }
        Session::flash('success', $message);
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
}
