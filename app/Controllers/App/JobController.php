<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Job;

final class JobController
{
    public function index(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'jobs', HouseholdAccess::ACTION_VIEW, '/app');
        $q = mb_substr($request->string('q'), 0, 120);
        $status = mb_substr($request->string('stato'), 0, 40);
        View::render('app.jobs', [
            'title' => 'Commesse',
            'items' => Job::listed(Household::ensure($uid), $uid, ['q' => $q, 'status' => $status]),
            'q' => $q,
            'statusFilter' => $status,
            'canEdit' => HouseholdAccess::can($uid, 'jobs', HouseholdAccess::ACTION_EDIT),
        ], 'app');
    }

    public function create(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'jobs', HouseholdAccess::ACTION_EDIT, '/app/commesse');
        View::render('app.job-form', $this->formVars($uid, null), 'app');
    }

    public function store(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'jobs', HouseholdAccess::ACTION_EDIT, '/app/commesse');
        $id = Job::create($this->payload($request, $uid));
        Session::flash('success', 'Commessa creata.');
        Response::redirect('/app/commesse/' . $id);
    }

    public function show(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'jobs', HouseholdAccess::ACTION_VIEW, '/app/commesse');
        $job = Job::findAccessible((int) $request->param('id'), $uid);
        $canEdit = HouseholdAccess::canEditRecord(
            $uid,
            (int) ($job['user_id'] ?? 0),
            'jobs',
            (int) ($job['shared_with_family'] ?? 0) === 1
        );
        View::render('app.job-show', [
            'title' => 'Commessa',
            'job' => $job,
            'card' => Job::card((int) $job['id'], (int) $job['household_id']),
            'canEdit' => $canEdit,
        ], 'app');
    }

    public function edit(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        $job = Job::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        View::render('app.job-form', $this->formVars($uid, $job), 'app');
    }

    public function update(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        Job::findAccessible($id, $uid, HouseholdAccess::ACTION_EDIT);
        $payload = $this->payload($request, $uid);
        unset($payload['user_id'], $payload['household_id']);
        Job::updateById($id, $payload);
        Session::flash('success', 'Commessa aggiornata.');
        Response::redirect('/app/commesse/' . $id);
    }

    public function destroy(Request $request): void
    {
        $this->guard();
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        Job::findAccessible($id, $uid, HouseholdAccess::ACTION_EDIT);
        Job::deleteById($id);
        Session::flash('success', 'Commessa eliminata.');
        Response::redirect('/app/commesse');
    }

    private function guard(): void
    {
        if (!module_enabled(Auth::user(), 'jobs')) {
            Session::flash('error', 'Modulo disattivato nel profilo.');
            Response::redirect('/app');
        }
    }

    /** @return array<string, mixed> */
    private function formVars(int $uid, ?array $job): array
    {
        $contacts = [];
        if (HouseholdAccess::can($uid, 'contacts', HouseholdAccess::ACTION_VIEW)) {
            $contacts = Contact::listed(HouseholdAccess::visibleMemberIds($uid, 'contacts'), $uid);
        }

        return [
            'title' => $job === null ? 'Nuova commessa' : 'Modifica commessa',
            'job' => $job,
            'contacts' => $contacts,
            'members' => Household::members($uid),
        ];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, int $uid): array
    {
        $customer = mb_substr(trim($request->string('customer_name')), 0, 200);
        if ($customer === '') {
            Validator::fail($request, ['customer_name' => 'Indica il cliente.']);
        }
        $status = $request->string('status', 'aperta');
        if (!isset(Job::STATUSES[$status])) {
            $status = 'aperta';
        }
        $starts = $request->string('starts_on');
        $ends = $request->string('ends_on');
        $responsible = $request->int('responsible_user_id');
        if ($responsible > 0 && !in_array($responsible, Household::memberIds($uid), true)) {
            $responsible = $uid;
        }
        $contactId = $request->int('contact_id');
        if ($contactId > 0 && Contact::visibleTo($contactId, $uid) === null) {
            $contactId = 0;
        }

        return [
            'user_id' => $uid,
            'household_id' => Household::ensure($uid),
            'contact_id' => $contactId > 0 ? $contactId : null,
            'customer_name' => $customer,
            'site_address' => mb_substr(trim($request->string('site_address')), 0, 500),
            'status' => $status,
            'starts_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $starts) === 1 ? $starts : '',
            'ends_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $ends) === 1 ? $ends : '',
            'responsible_user_id' => $responsible > 0 ? $responsible : $uid,
            'notes' => mb_substr(trim($request->string('notes')), 0, 4000),
            'shared_with_family' => HouseholdAccess::sharedFlag($uid, 'jobs', $request->bool('shared_with_family')),
        ];
    }
}
