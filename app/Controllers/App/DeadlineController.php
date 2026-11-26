<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Deadline;
use App\Models\Household;

final class DeadlineController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = Household::memberIds($uid);
        $items = Deadline::listed($ids, $uid, true);
        $today = date('Y-m-d');
        View::render('app.deadlines', [
            'title' => 'Scadenze',
            'items' => $items,
            'today' => $today,
            'alerts' => Deadline::alerting($ids, $uid, $today),
            'currentUserId' => $uid,
        ], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.deadline-form', [
            'title' => 'Nuova scadenza',
            'deadline' => null,
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        Deadline::create(['user_id' => $uid, ...$this->payload($request)]);
        Session::flash('success', 'Scadenza creata.');
        Response::redirect('/app/scadenze');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findOwned((int) $request->param('id'), $uid);
        View::render('app.deadline-form', [
            'title' => 'Modifica scadenza',
            'deadline' => $deadline,
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findOwned((int) $request->param('id'), $uid);
        Deadline::updateById((int) $deadline['id'], $this->payload($request));
        Session::flash('success', 'Scadenza aggiornata.');
        Response::redirect('/app/scadenze');
    }

    public function toggle(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findOwned((int) $request->param('id'), $uid);
        $active = (int) ($deadline['is_active'] ?? 0) === 1 ? 0 : 1;
        Deadline::updateById((int) $deadline['id'], [
            'is_active' => $active,
            'alert_muted' => $active === 1 ? 0 : 1,
        ]);
        Session::flash('success', $active === 1 ? 'Scadenza riattivata.' : 'Scadenza disattivata.');
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function mute(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        if ($id > 0) {
            $deadline = Deadline::findOwned($id, $uid);
            Deadline::updateById((int) $deadline['id'], ['alert_muted' => 1]);
            Session::flash('success', 'Allarme disattivato per questa scadenza.');
            Response::redirect($this->backTo($request, '/app/scadenze'));
        }
        $ids = Household::memberIds($uid);
        $today = date('Y-m-d');
        foreach (Deadline::alerting($ids, $uid, $today) as $row) {
            if ((int) $row['user_id'] !== $uid) {
                continue;
            }
            Deadline::updateById((int) $row['id'], ['alert_muted' => 1]);
        }
        Session::flash('success', 'Allarmi silenziati.');
        Response::redirect($this->backTo($request, '/app'));
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        Deadline::deleteOwned((int) $request->param('id'), $uid);
        Session::flash('success', 'Scadenza eliminata.');
        Response::redirect('/app/scadenze');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:120',
            'due_on' => 'required',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $color = $request->string('color', '#C45C26');
        $amountRaw = trim((string) $request->input('amount', ''));
        $amount = null;
        if ($amountRaw !== '') {
            if (!is_numeric($amountRaw)) {
                Validator::fail($request, ['amount' => 'Indica un importo valido.']);
            }
            $amount = abs((float) $amountRaw);
        }

        $active = $request->has('is_active_present')
            ? ($request->bool('is_active') ? 1 : 0)
            : 1;

        return [
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'due_on' => $request->string('due_on'),
            'amount' => $amount,
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : '#C45C26',
            'is_active' => $active,
            'alert_muted' => $request->bool('alert_muted') ? 1 : 0,
            'shared_with_family' => $request->bool('shared_with_family') ? 1 : 0,
            'remind_before_minutes' => remind_before_normalize($request->input('remind_before_minutes', 0)),
        ];
    }

    private function backTo(Request $request, string $fallback = '/app/scadenze'): string
    {
        $to = $request->string('to');
        if ($to === 'calendario') {
            return '/app/avvenimenti';
        }
        if ($to !== '' && str_starts_with($to, '/app')) {
            return $to;
        }

        return $fallback;
    }
}
