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
        View::render('app.members', [
            'title' => 'Famiglia',
            'members' => Household::members(Auth::userId()),
        ], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.member-form', [
            'title' => 'Aggiungi utente',
        ], 'app');
    }

    public function store(Request $request): void
    {
        $email = strtolower($request->string('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Inserisci l\'email di un utente già registrato sulla piattaforma.');
            Response::redirect('/app/famiglia/nuovo');
        }
        try {
            Household::addByEmail(Auth::userId(), $email);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/famiglia/nuovo');
        }
        Session::flash('success', 'Utente aggiunto. Spese e incassi ora sono in comune.');
        Response::redirect('/app/famiglia');
    }

    public function destroy(Request $request): void
    {
        try {
            Household::detach(Auth::userId(), (int) $request->param('id'));
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/famiglia');
        }
        Session::flash('success', 'Condivisione interrotta. I dati restano di ciascun account.');
        Response::redirect('/app/famiglia');
    }
}
