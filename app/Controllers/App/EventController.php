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
use App\Models\Household;

final class EventController
{
    private const CHI_SESSION = 'calendar_chi';

    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $shared = Household::members($uid);
        $ids = array_map(static fn (array $member): int => (int) $member['id'], $shared);
        [$scopeIds, $chi, $scopeLabel] = $this->scope($this->resolveChi($request, $ids), $uid, $shared, $ids);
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
            'events' => Event::inRange($scopeIds, $start, $end, $uid),
            'people' => $shared,
            'shared' => $shared,
            'chi' => $chi,
            'scopeLabel' => $scopeLabel,
            'currentUserId' => $uid,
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

    /**
     * Ricorda la scelta del filtro Chi tra un mese e l'altro, e tra una visita e l'altra.
     * Con altri familiari, la prima volta apre "Tutta la famiglia" così i condivisi si vedono subito.
     *
     * @param list<int> $ids
     */
    private function resolveChi(Request $request, array $ids): string
    {
        if ($request->has('chi')) {
            $chi = $request->string('chi');
            Session::set(self::CHI_SESSION, $chi);

            return $chi;
        }
        $saved = Session::get(self::CHI_SESSION);
        if (is_string($saved) && $saved !== '') {
            return $saved;
        }

        return count($ids) > 1 ? 'famiglia' : 'io';
    }

    /**
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta la famiglia'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Tutti tranne te'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true) && $picked !== $uid) {
            $name = 'Questo familiare';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Appuntamenti di ' . $name];
        }

        return [[$uid], 'io', 'Solo i tuoi appuntamenti'];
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
        $color = $request->string('color', '#1F5C45');
        $interested = $request->int('interested_user_id');
        if (!in_array($interested, Household::memberIds($uid), true)) {
            $interested = $uid;
        }

        return [
            'interested_user_id' => $interested,
            'shared_with_family' => $request->bool('shared_with_family') ? 1 : 0,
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
        $query = [
            'year' => (int) date('Y', $when),
            'month' => (int) date('n', $when),
            'day' => (int) date('j', $when),
        ];
        $chi = Session::get(self::CHI_SESSION);
        if (is_string($chi) && $chi !== '') {
            $query['chi'] = $chi;
        }
        Response::redirect('/app/avvenimenti?' . http_build_query($query));
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findOwned((int) $request->param('id'), $uid);
        View::render('app.event-form', [
            'title' => 'Modifica avvenimento',
            'event' => $event,
            'people' => Household::members($uid),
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
        $query = [
            'year' => (int) date('Y', $when),
            'month' => (int) date('n', $when),
            'day' => (int) date('j', $when),
        ];
        $chi = Session::get(self::CHI_SESSION);
        if (is_string($chi) && $chi !== '') {
            $query['chi'] = $chi;
        }
        Response::redirect('/app/avvenimenti?' . http_build_query($query));
    }
}
