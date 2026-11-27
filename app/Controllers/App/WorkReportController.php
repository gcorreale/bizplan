<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Household;
use App\Models\WorkReport;

final class WorkReportController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = Household::memberIds($uid);
        View::render('app.work-reports', [
            'title' => 'Rapportini',
            'items' => WorkReport::listed($ids, $uid),
            'currentUserId' => $uid,
        ], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.work-report-form', [
            'title' => 'Nuovo rapportino',
            'report' => null,
            'lines' => [
                'personnel' => [['role' => '', 'count' => '1', 'hours' => '8']],
                'equipment' => [['label' => '', 'count' => '1', 'hours' => '8']],
                'materials' => [['delivery_note' => '', 'description' => '', 'unit' => '', 'quantity' => '', 'origin' => '', 'via' => '']],
                'subcontractors' => [],
            ],
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request);
        WorkReport::create(['user_id' => $uid, ...$payload]);
        Session::flash('success', 'Rapportino salvato.');
        Response::redirect('/app/rapportini');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $report = WorkReport::findOwned((int) $request->param('id'), $uid);
        View::render('app.work-report-form', [
            'title' => 'Modifica rapportino',
            'report' => $report,
            'lines' => WorkReport::decodeLines($report),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        WorkReport::findOwned($id, $uid);
        WorkReport::updateById($id, $this->payload($request));
        Session::flash('success', 'Rapportino aggiornato.');
        Response::redirect('/app/rapportini/' . $id);
    }

    public function destroy(Request $request): void
    {
        WorkReport::deleteOwned((int) $request->param('id'), Auth::userId());
        Session::flash('success', 'Rapportino eliminato.');
        Response::redirect('/app/rapportini');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $date = $request->string('report_date');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            Validator::fail($request, ['report_date' => 'Indica una data valida.']);
        }
        $hours = (float) str_replace(',', '.', $request->string('duration_hours'));
        $minutesPart = (int) $request->string('duration_minutes');
        $duration = (int) round(max(0, $hours) * 60) + max(0, $minutesPart);

        return [
            'report_date' => $date,
            'weather' => mb_substr($request->string('weather'), 0, 80),
            'job_number' => mb_substr($request->string('job_number'), 0, 80),
            'site_description' => mb_substr($request->string('site_description'), 0, 2000),
            'client_name' => mb_substr($request->string('client_name'), 0, 160),
            'supervisor_name' => mb_substr($request->string('supervisor_name'), 0, 160),
            'work_description' => mb_substr($request->string('work_description'), 0, 8000),
            'notes' => mb_substr($request->string('notes'), 0, 4000),
            'duration_minutes' => $duration,
            'personnel_json' => WorkReport::encodeJsonList($this->personnel($request)),
            'equipment_json' => WorkReport::encodeJsonList($this->equipment($request)),
            'materials_json' => WorkReport::encodeJsonList($this->materials($request)),
            'subcontractors_json' => WorkReport::encodeJsonList($this->subcontractors($request)),
            'shared_with_family' => $request->bool('shared_with_family') ? 1 : 0,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function personnel(Request $request): array
    {
        $roles = $request->input('personnel_role');
        $counts = $request->input('personnel_count');
        $hours = $request->input('personnel_hours');
        if (!is_array($roles)) {
            return [];
        }
        $rows = [];
        foreach ($roles as $i => $role) {
            $role = trim((string) $role);
            if ($role === '') {
                continue;
            }
            $rows[] = [
                'role' => mb_substr($role, 0, 120),
                'count' => max(0, (int) ($counts[$i] ?? 1)),
                'hours' => (float) str_replace(',', '.', (string) ($hours[$i] ?? '0')),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function equipment(Request $request): array
    {
        $labels = $request->input('equipment_label');
        $counts = $request->input('equipment_count');
        $hours = $request->input('equipment_hours');
        if (!is_array($labels)) {
            return [];
        }
        $rows = [];
        foreach ($labels as $i => $label) {
            $label = trim((string) $label);
            if ($label === '') {
                continue;
            }
            $rows[] = [
                'label' => mb_substr($label, 0, 200),
                'count' => max(0, (int) ($counts[$i] ?? 1)),
                'hours' => (float) str_replace(',', '.', (string) ($hours[$i] ?? '0')),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function materials(Request $request): array
    {
        $descriptions = $request->input('material_description');
        if (!is_array($descriptions)) {
            return [];
        }
        $notes = $request->input('material_delivery_note');
        $units = $request->input('material_unit');
        $quantities = $request->input('material_quantity');
        $origins = $request->input('material_origin');
        $vias = $request->input('material_via');
        $rows = [];
        foreach ($descriptions as $i => $description) {
            $description = trim((string) $description);
            if ($description === '') {
                continue;
            }
            $rows[] = [
                'delivery_note' => mb_substr(trim((string) ($notes[$i] ?? '')), 0, 80),
                'description' => mb_substr($description, 0, 240),
                'unit' => mb_substr(trim((string) ($units[$i] ?? '')), 0, 20),
                'quantity' => mb_substr(trim((string) ($quantities[$i] ?? '')), 0, 40),
                'origin' => mb_substr(trim((string) ($origins[$i] ?? '')), 0, 160),
                'via' => mb_substr(trim((string) ($vias[$i] ?? '')), 0, 80),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function subcontractors(Request $request): array
    {
        $labels = $request->input('sub_label');
        $counts = $request->input('sub_count');
        $hours = $request->input('sub_hours');
        if (!is_array($labels)) {
            return [];
        }
        $rows = [];
        foreach ($labels as $i => $label) {
            $label = trim((string) $label);
            if ($label === '') {
                continue;
            }
            $rows[] = [
                'label' => mb_substr($label, 0, 200),
                'count' => max(0, (int) ($counts[$i] ?? 1)),
                'hours' => (float) str_replace(',', '.', (string) ($hours[$i] ?? '0')),
            ];
        }

        return $rows;
    }
}
