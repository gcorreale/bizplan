<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\FamilyMember;

final class MemberController
{
    public function index(Request $request): void
    {
        View::render('app.members', [
            'title' => 'Famiglia',
            'members' => FamilyMember::forUser(Auth::userId()),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:80',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        FamilyMember::create([
            'user_id' => Auth::userId(),
            'name' => $request->string('name'),
            'relationship' => $request->string('relationship'),
            'birthdate' => $request->string('birthdate') ?: null,
            'notes' => $request->string('notes'),
        ]);
        Session::flash('success', 'Membro aggiunto.');
        Response::redirect('/app/famiglia');
    }

    public function destroy(Request $request): void
    {
        FamilyMember::deleteOwned((int) $request->param('id'), Auth::userId());
        Session::flash('success', 'Membro rimosso.');
        Response::redirect('/app/famiglia');
    }
}
