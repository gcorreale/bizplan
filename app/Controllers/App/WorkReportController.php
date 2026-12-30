<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Models\CommercialDoc;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Job;
use App\Models\Warehouse;
use App\Models\WorkReport;
use App\Services\DocumentFlow;
use App\Services\StorageQuota;

final class WorkReportController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'work_reports');
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        [$scopeIds, $chi, $scopeLabel] = $this->scope($request->string('chi', 'famiglia'), $uid, $shared, $ids);
        $q = mb_substr(trim($request->string('q')), 0, 120);
        $from = $request->string('from');
        $to = $request->string('to');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
            $from = '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1) {
            $to = '';
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $filtered = WorkReport::listed($ids, $uid, [
            'q' => $q,
            'from' => $from,
            'to' => $to,
            'owner_ids' => $scopeIds,
        ]);
        [$items, $page, $totalPages, $totalRows] = paginate_slice($filtered, $page, $perPage);
        View::render('app.work-reports', [
            'title' => 'Rapportini',
            'items' => $items,
            'currentUserId' => $uid,
            'shared' => $shared,
            'chi' => $chi,
            'scopeLabel' => $scopeLabel,
            'q' => $q,
            'from' => $from,
            'to' => $to,
            'perPage' => $perPage,
            'page' => $page,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
        ], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.work-report-form', $this->formVars(Auth::userId(), null, [
            'personnel' => [['role' => '', 'count' => '1', 'hours' => '8']],
            'equipment' => [['label' => '', 'count' => '1', 'hours' => '8']],
            'materials' => [['delivery_note' => '', 'description' => '', 'unit' => '', 'quantity' => '', 'origin' => '', 'via' => '']],
            'subcontractors' => [],
        ]), 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request);
        $id = WorkReport::create(['user_id' => $uid, ...$payload]);
        $this->storeAttachments($request, (int) $id, $uid);
        Session::flash('success', 'Rapportino salvato.');
        Response::redirect('/app/rapportini/' . (int) $id);
    }

    public function detail(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'work_reports');
        $report = WorkReport::findVisible((int) $request->param('id'), $uid, $ids);
        $heading = trim((string) ($report['work_description'] ?? ''));
        if ($heading === '') {
            $heading = 'Rapportino';
        }
        View::render('app.record-detail', [
            'kind' => 'report',
            'heading' => $heading,
            'record' => $report,
            'lines' => WorkReport::decodeLines($report),
            'attachments' => WorkReport::attachments((int) $report['id']),
            'currentUserId' => $uid,
        ], '');
    }

    public function show(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'work_reports');
        $report = WorkReport::findVisible((int) $request->param('id'), $uid, $ids);
        $lines = WorkReport::decodeLines($report);
        $signed = WorkReport::isSigned($report);
        $canEdit = !$signed && HouseholdAccess::canEditRecord(
            $uid,
            (int) ($report['user_id'] ?? 0),
            'work_reports',
            (int) ($report['shared_with_family'] ?? 0) === 1
        );
        $attachments = WorkReport::attachments((int) $report['id']);
        $printUrl = '/app/rapportini/' . (int) $report['id'] . '?stampa=1';
        if ($request->string('stampa') === '1') {
            View::render('app.work-report-print', [
                'title' => 'Stampa rapportino',
                'report' => $report,
                'lines' => $lines,
                'attachments' => $attachments,
            ], '');

            return;
        }
        View::render('app.work-report-show', [
            'title' => 'Rapportino',
            'report' => $report,
            'lines' => $lines,
            'attachments' => $attachments,
            'canEdit' => $canEdit,
            'canSign' => !$signed && HouseholdAccess::canEditRecord(
                $uid,
                (int) ($report['user_id'] ?? 0),
                'work_reports',
                (int) ($report['shared_with_family'] ?? 0) === 1
            ),
            'currentUserId' => $uid,
            'printUrl' => $printUrl,
        ], 'app');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $report = WorkReport::findManageable((int) $request->param('id'), $uid, 'work_reports', 'Rapportino non trovato.');
        if (WorkReport::isSigned($report)) {
            Session::flash('error', 'Il rapportino è firmato e non si modifica.');
            Response::redirect('/app/rapportini/' . (int) $report['id']);
        }
        View::render('app.work-report-form', $this->formVars($uid, $report, WorkReport::decodeLines($report)), 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $report = WorkReport::findManageable($id, $uid, 'work_reports', 'Rapportino non trovato.');
        if (WorkReport::isSigned($report)) {
            Session::flash('error', 'Il rapportino è firmato e non si modifica.');
            Response::redirect('/app/rapportini/' . $id);
        }
        WorkReport::updateById($id, $this->payload($request));
        $this->storeAttachments($request, $id, $uid);
        $remove = $request->input('remove_attachments');
        if (is_array($remove)) {
            foreach ($remove as $attachmentId) {
                $aid = (int) $attachmentId;
                if ($aid > 0) {
                    WorkReport::deleteAttachmentOwned($aid, $uid);
                }
            }
        }
        Session::flash('success', 'Rapportino aggiornato.');
        Response::redirect('/app/rapportini/' . $id);
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $report = WorkReport::findManageable($id, $uid, 'work_reports', 'Rapportino non trovato.');
        if (WorkReport::isSigned($report)) {
            Session::flash('error', 'Il rapportino è firmato e non si elimina.');
            Response::redirect('/app/rapportini/' . $id);
        }
        \App\Services\Trash::discardWorkReport($report, $uid);
        Session::flash('success', 'Rapportino spostato nel cestino.');
        Response::redirect('/app/rapportini');
    }

    private function storeAttachments(Request $request, int $reportId, int $userId): void
    {
        $shared = $request->bool('shared_with_family');
        foreach ($this->uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, 'work-reports', 10485760);
                WorkReport::addAttachment($reportId, $userId, $stored);
                $this->mirrorAttachmentToFiles($userId, $stored, $shared, $reportId);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /** @param array{path:string,mime:string,size:int,original:string} $stored */
    private function mirrorAttachmentToFiles(int $userId, array $stored, bool $shared, int $reportId): void
    {
        $sourcePath = (string) ($stored['path'] ?? '');
        if ($sourcePath === '' || !str_starts_with($sourcePath, '/uploads/')) {
            return;
        }
        $sourceFull = App::path('public' . $sourcePath);
        if (!is_file($sourceFull)) {
            return;
        }
        $ext = pathinfo($sourceFull, PATHINFO_EXTENSION);
        $dir = App::path('public/uploads/files');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . ($ext !== '' ? '.' . $ext : '');
        $destFull = $dir . DIRECTORY_SEPARATOR . $name;
        if (!@copy($sourceFull, $destFull)) {
            return;
        }
        $hid = Household::ensure($userId);
        $title = mb_substr((string) ($stored['original'] ?? 'Allegato rapportino'), 0, 200);
        CompanyAsset::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => $title !== '' ? $title : 'Allegato rapportino #' . $reportId,
            'original_name' => mb_substr((string) ($stored['original'] ?? ''), 0, 240),
            'path' => '/uploads/files/' . $name,
            'mime' => mb_substr((string) ($stored['mime'] ?? ''), 0, 120),
            'size_bytes' => (int) ($stored['size'] ?? 0),
            'share_mode' => $shared && HouseholdAccess::can($userId, 'files', HouseholdAccess::ACTION_EDIT) ? 'company' : 'private',
            'supplier' => '',
            'category' => 'Rapportini',
            'cost_center' => '',
            'description' => 'Caricato dal rapportino #' . $reportId,
            'invoice_number' => '',
            'document_date' => date('Y-m-d'),
            'currency' => 'EUR',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function uploadedFiles(Request $request, string $key): array
    {
        $file = $request->file($key);
        if ($file === null) {
            return [];
        }
        if (!isset($file['name']) || !is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach ($file['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$i] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta l\'azienda'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Solo degli altri'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true) && $picked !== $uid) {
            $name = 'Questo collega';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Rapportini di ' . $name];
        }

        return [[$uid], 'io', 'Solo i tuoi rapportini'];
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
            'shared_with_family' => HouseholdAccess::sharedFlag(Auth::userId(), 'work_reports', $request->bool('shared_with_family')),
            'contact_id' => $this->contactId($request),
            'job_id' => Job::idForHousehold($request->int('job_id'), Auth::userId()),
        ];
    }

    public function sign(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $report = WorkReport::findManageable($id, $uid, 'work_reports', 'Rapportino non trovato.');
        if (WorkReport::isSigned($report)) {
            Session::flash('error', 'Il rapportino è già firmato.');
            Response::redirect('/app/rapportini/' . $id);
        }
        $name = mb_substr(trim($request->string('signature_name')), 0, 160);
        $data = (string) $request->input('signature_data', '');
        if ($name === '' || !preg_match('#^data:image/png;base64,#', $data)) {
            Session::flash('error', 'Indica il nome e disegna la firma.');
            Response::redirect('/app/rapportini/' . $id);
        }
        $raw = base64_decode(substr($data, strlen('data:image/png;base64,')), true);
        if ($raw === false || strlen($raw) < 32 || strlen($raw) > 400000) {
            Session::flash('error', 'Firma non valida.');
            Response::redirect('/app/rapportini/' . $id);
        }
        $dir = App::path('public/uploads/work-reports');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = 'firma-' . $id . '-' . bin2hex(random_bytes(6)) . '.png';
        if (file_put_contents($dir . DIRECTORY_SEPARATOR . $file, $raw) === false) {
            Session::flash('error', 'Salvataggio firma non riuscito.');
            Response::redirect('/app/rapportini/' . $id);
        }
        WorkReport::updateById($id, [
            'signature_name' => $name,
            'signature_path' => '/uploads/work-reports/' . $file,
            'signed_at' => date('Y-m-d H:i:s'),
        ]);
        Session::flash('success', 'Rapportino firmato.');
        Response::redirect('/app/rapportini/' . $id);
    }

    public function invoice(Request $request): void
    {
        $uid = Auth::userId();
        if (!module_enabled(Auth::user(), 'invoices')) {
            Session::flash('error', 'Abilita il modulo Fatture nel profilo.');
            Response::redirect('/app/rapportini');
        }
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, '/app/rapportini');
        $ids = $request->input('report_ids');
        $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
        if ($ids === []) {
            Session::flash('error', 'Seleziona almeno un rapportino.');
            Response::redirect('/app/rapportini');
        }
        $visible = HouseholdAccess::visibleMemberIds($uid, 'work_reports');
        $reports = [];
        $customer = null;
        $jobId = null;
        $lines = [];
        foreach ($ids as $id) {
            $report = WorkReport::findVisible($id, $uid, $visible);
            if ((int) ($report['invoice_id'] ?? 0) > 0) {
                Session::flash('error', 'Un rapportino selezionato è già fatturato.');
                Response::redirect('/app/rapportini');
            }
            $name = mb_strtolower(trim((string) ($report['client_name'] ?? '')));
            if ($customer === null) {
                $customer = $name;
            } elseif ($name !== $customer) {
                Session::flash('error', 'Si possono fatturare insieme solo rapportini dello stesso cliente.');
                Response::redirect('/app/rapportini');
            }
            if ($jobId === null) {
                $jobId = (int) ($report['job_id'] ?? 0) ?: null;
            }
            $reports[] = $report;
            $decoded = WorkReport::decodeLines($report);
            foreach ($decoded['materials'] as $material) {
                $desc = trim((string) ($material['description'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                $qty = parse_amount_it((string) ($material['quantity'] ?? '')) ?? (float) str_replace(',', '.', (string) ($material['quantity'] ?? '1'));
                if ($qty <= 0) {
                    $qty = 1;
                }
                $line = [
                    'description' => mb_substr($desc, 0, 500),
                    'unit' => CommercialDoc::normalizeUnit((string) ($material['unit'] ?? 'Pz')),
                    'qty' => $qty,
                    'price' => 0,
                    'vat' => 22,
                ];
                $productId = (int) ($material['product_id'] ?? 0);
                if ($productId > 0) {
                    $line['product_id'] = $productId;
                    try {
                        $product = Warehouse::product($productId, Household::ensure($uid));
                        $line['price'] = (float) ($product['unit_cost'] ?? 0);
                        $line['description'] = (string) ($product['name'] ?? $desc);
                    } catch (\RuntimeException) {
                    }
                }
                $lines[] = $line;
            }
            $work = trim((string) ($report['work_description'] ?? ''));
            if ($work !== '') {
                $hours = round(((int) ($report['duration_minutes'] ?? 0)) / 60, 2);
                $lines[] = [
                    'description' => mb_substr('Lavori del ' . (string) ($report['report_date'] ?? '') . ': ' . $work, 0, 500),
                    'unit' => 'Pz',
                    'qty' => $hours > 0 ? $hours : 1,
                    'price' => 0,
                    'vat' => 22,
                ];
            }
        }
        if ($lines === []) {
            Session::flash('error', 'I rapportini selezionati non hanno materiali né lavori da fatturare.');
            Response::redirect('/app/rapportini');
        }
        $first = $reports[0];
        $invoiceId = CommercialDoc::create([
            'user_id' => $uid,
            'household_id' => Household::ensure($uid),
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => '',
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($first['client_name'] ?? ''),
            'customer_vat' => '',
            'customer_address' => (string) ($first['site_description'] ?? ''),
            'status' => 'bozza',
            'currency' => 'EUR',
            'notes' => 'Da rapportini ' . implode(', ', array_map(static fn (array $r): string => '#' . (int) $r['id'], $reports)),
            'lines_json' => CommercialDoc::encodeLines(DocumentFlow::withLineKeys($lines)),
            'total_amount' => CommercialDoc::sumLines($lines),
            'shared_with_family' => 1,
            'contact_id' => (int) ($first['contact_id'] ?? 0) ?: null,
            'job_id' => $jobId,
        ]);
        foreach ($reports as $report) {
            WorkReport::updateById((int) $report['id'], ['invoice_id' => $invoiceId]);
        }
        Session::flash('success', 'Bozza di fattura creata dai rapportini.');
        Response::redirect('/app/fatture/' . $invoiceId . '/modifica');
    }

    /**
     * @param array<string, mixed>|null $report
     * @param array<string, mixed> $lines
     * @return array<string, mixed>
     */
    private function formVars(int $uid, ?array $report, array $lines): array
    {
        $contacts = [];
        if (HouseholdAccess::can($uid, 'contacts', HouseholdAccess::ACTION_VIEW)) {
            $contacts = Contact::listed(HouseholdAccess::visibleMemberIds($uid, 'contacts'), $uid);
        }
        $products = [];
        if (module_enabled(Auth::user(), 'warehouse') && HouseholdAccess::can($uid, 'warehouse', HouseholdAccess::ACTION_VIEW)) {
            $products = Warehouse::products(Household::ensure($uid));
        }

        return [
            'title' => $report === null ? 'Nuovo rapportino' : 'Modifica rapportino',
            'report' => $report,
            'lines' => $lines,
            'attachments' => $report === null ? [] : WorkReport::attachments((int) $report['id']),
            'contacts' => $contacts,
            'warehouseProducts' => $products,
            'jobOptions' => Job::options($uid),
        ];
    }

    private function contactId(Request $request): ?int
    {
        $id = $request->int('contact_id');
        if ($id < 1 || Contact::visibleTo($id, Auth::userId()) === null) {
            return null;
        }

        return $id;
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
        $productIds = $request->input('material_product_id');
        $rows = [];
        foreach ($descriptions as $i => $description) {
            $description = trim((string) $description);
            $productId = is_array($productIds) ? (int) ($productIds[$i] ?? 0) : 0;
            if ($description === '' && $productId < 1) {
                continue;
            }
            if ($description === '' && $productId > 0) {
                try {
                    $description = (string) (Warehouse::product($productId, Household::ensure(Auth::userId()))['name'] ?? '');
                } catch (\RuntimeException) {
                    $description = '';
                }
            }
            if ($description === '') {
                continue;
            }
            $row = [
                'delivery_note' => mb_substr(trim((string) ($notes[$i] ?? '')), 0, 80),
                'description' => mb_substr($description, 0, 240),
                'unit' => mb_substr(trim((string) ($units[$i] ?? '')), 0, 20),
                'quantity' => mb_substr(trim((string) ($quantities[$i] ?? '')), 0, 40),
                'origin' => mb_substr(trim((string) ($origins[$i] ?? '')), 0, 160),
                'via' => mb_substr(trim((string) ($vias[$i] ?? '')), 0, 80),
            ];
            if ($productId > 0) {
                $row['product_id'] = $productId;
            }
            $rows[] = $row;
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
