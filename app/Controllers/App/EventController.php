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
use App\Models\Household;

final class EventController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = Household::memberIds($uid);
        $year = $request->int('year', (int) date('Y'));
        $month = $request->int('month', (int) date('n'));
        $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end = date('Y-m-t 23:59:59', strtotime($start) ?: time());
        $days = (int) date('t', strtotime($start) ?: time());
        $selectedDay = $request->int('day', 0);
        if ($selectedDay < 1 || $selectedDay > $days) {
            $selectedDay = 0;
        }
        View::render('app.events', [
            'title' => 'Calendario',
            'events' => Event::inRange($ids, $start, $end),
            'members' => FamilyMember::forUser($uid),
            'year' => $year,
            'month' => $month,
            'daysInMonth' => $days,
            'startWeekday' => (int) date('N', strtotime($start) ?: time()),
            'selectedDay' => $selectedDay,
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request, $uid);
        Event::create(['user_id' => $uid, ...$payload]);
        Session::flash('success', 'Avvenimento creato.');
        $this->redirectToEvent($payload['start_at']);
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, int $uid): array
    {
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
        $color = $request->string('color', '#1F5C45');

        return [
            'member_id' => $memberId > 0 ? $memberId : null,
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'location' => $request->string('location'),
            'start_at' => str_replace('T', ' ', $request->string('start_at')),
            'end_at' => $request->string('end_at') !== '' ? str_replace('T', ' ', $request->string('end_at')) : null,
            'all_day' => $request->bool('all_day') ? 1 : 0,
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : '#1F5C45',
        ];
    }

    private function redirectToEvent(string $startAt): never
    {
        $when = strtotime($startAt) ?: time();
        Response::redirect(sprintf(
            '/app/avvenimenti?year=%d&month=%d&day=%d',
            (int) date('Y', $when),
            (int) date('n', $when),
            (int) date('j', $when)
        ));
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findOwned((int) $request->param('id'), $uid);
        View::render('app.event-form', [
            'title' => 'Modifica avvenimento',
            'event' => $event,
            'members' => FamilyMember::forUser($uid),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findOwned((int) $request->param('id'), $uid);
        $payload = $this->payload($request, $uid);
        Event::updateById((int) $event['id'], $payload);
        Session::flash('success', 'Avvenimento aggiornato.');
        $this->redirectToEvent($payload['start_at']);
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findOwned((int) $request->param('id'), $uid);
        Event::deleteOwned((int) $event['id'], $uid);
        Session::flash('success', 'Avvenimento eliminato.');
        $when = strtotime((string) $event['start_at']) ?: time();
        Response::redirect(sprintf(
            '/app/avvenimenti?year=%d&month=%d&day=%d',
            (int) date('Y', $when),
            (int) date('n', $when),
            (int) date('j', $when)
        ));
    }
}
