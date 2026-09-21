<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Event;
use App\Models\FamilyMember;

final class EventController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $year = $request->int('year', (int) date('Y'));
        $month = $request->int('month', (int) date('n'));
        $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end = date('Y-m-t 23:59:59', strtotime($start) ?: time());
        View::render('app.events', [
            'title' => 'Avvenimenti',
            'events' => Event::inRange($uid, $start, $end),
            'members' => FamilyMember::forUser($uid),
            'year' => $year,
            'month' => $month,
            'daysInMonth' => (int) date('t', strtotime($start) ?: time()),
            'startWeekday' => (int) date('N', strtotime($start) ?: time()),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:120',
            'start_at' => 'required',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $memberId = $request->int('member_id');
        if ($memberId > 0) {
            FamilyMember::findOwned($memberId, $uid);
        }
        Event::create([
            'user_id' => $uid,
            'member_id' => $memberId > 0 ? $memberId : null,
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'location' => $request->string('location'),
            'start_at' => str_replace('T', ' ', $request->string('start_at')),
            'end_at' => $request->string('end_at') !== '' ? str_replace('T', ' ', $request->string('end_at')) : null,
            'all_day' => $request->bool('all_day') ? 1 : 0,
            'color' => $request->string('color', '#1F5C45'),
        ]);
        Session::flash('success', 'Avvenimento creato.');
        Response::redirect('/app/avvenimenti');
    }

    public function destroy(Request $request): void
    {
        Event::deleteOwned((int) $request->param('id'), Auth::userId());
        Session::flash('success', 'Avvenimento eliminato.');
        Response::redirect('/app/avvenimenti');
    }
}
